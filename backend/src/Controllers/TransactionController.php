<?php

namespace App\Controllers;

use App\Models\Transaction;
use App\Models\Category;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

class TransactionController
{
    private EntityManagerInterface $em;

    // Defensive caps to avoid heavy payloads
    private const DEFAULT_LIMIT = 100;
    private const MAX_LIMIT = 500;

    public function __construct(EntityManagerInterface $em)
    {
        $this->em = $em;
    }

    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $params = $request->getQueryParams();

        $skip = isset($params['skip']) ? (int) $params['skip'] : 0;
        $limit = isset($params['limit']) ? (int) $params['limit'] : self::DEFAULT_LIMIT;

        // Clamp values
        $skip = max(0, $skip);
        $limit = max(1, min(self::MAX_LIMIT, $limit));

        $transactionRepo = $this->em->getRepository(Transaction::class);

        /**
         * IMPORTANT:
         * Avoid N+1 queries by eager-loading the category relationship.
         */
        $transactions = $transactionRepo->createQueryBuilder('t')
            ->leftJoin('t.category', 'c')
            ->addSelect('c')
            ->orderBy('t.date', 'DESC')
            ->setFirstResult($skip)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        $data = array_map(
            static fn (Transaction $t) => $t->toArray(),
            $transactions
        );

        $response->getBody()->write(
            json_encode($data, JSON_PRESERVE_ZERO_FRACTION)
        );

        return $response->withHeader('Content-Type', 'application/json');
    }

    public function show(
        ServerRequestInterface $request,
        ResponseInterface $response,
        array $args
    ): ResponseInterface {
        $id = (int) $args['id'];

        $transactionRepo = $this->em->getRepository(Transaction::class);

        $transaction = $transactionRepo->createQueryBuilder('t')
            ->leftJoin('t.category', 'c')
            ->addSelect('c')
            ->where('t.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();

        if (!$transaction) {
            $response->getBody()->write(json_encode(['detail' => 'Transaction not found']));
            return $response
                ->withHeader('Content-Type', 'application/json')
                ->withStatus(404);
        }

        $response->getBody()->write(
            json_encode($transaction->toArray(), JSON_PRESERVE_ZERO_FRACTION)
        );

        return $response->withHeader('Content-Type', 'application/json');
    }

    public function create(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $data = json_decode($request->getBody()->getContents(), true);

        if (
            empty($data['description']) ||
            !isset($data['amount']) ||
            empty($data['type']) ||
            !isset($data['category_id']) ||
            !isset($data['user_id'])
        ) {
            $response->getBody()->write(json_encode(['detail' => 'Missing required fields']));
            return $response
                ->withHeader('Content-Type', 'application/json')
                ->withStatus(422);
        }

        $category = $this->em
            ->getRepository(Category::class)
            ->find($data['category_id']);

        if (!$category) {
            $response->getBody()->write(json_encode(['detail' => 'Category not found']));
            return $response
                ->withHeader('Content-Type', 'application/json')
                ->withStatus(422);
        }

        $transaction = new Transaction();
        $transaction->setDescription($data['description']);
        $transaction->setAmount((float) $data['amount']);
        $transaction->setType($data['type']);
        $transaction->setCategory($category);
        $transaction->setUserId((int) $data['user_id']);

        if (isset($data['date'])) {
            $transaction->setDate(new \DateTime($data['date']));
        }

        $this->em->persist($transaction);
        $this->em->flush();

        $response->getBody()->write(
            json_encode($transaction->toArray(), JSON_PRESERVE_ZERO_FRACTION)
        );

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(201);
    }

    public function update(
        ServerRequestInterface $request,
        ResponseInterface $response,
        array $args
    ): ResponseInterface {
        $id = (int) $args['id'];
        $data = json_decode($request->getBody()->getContents(), true);

        $transaction = $this->em
            ->getRepository(Transaction::class)
            ->find($id);

        if (!$transaction) {
            $response->getBody()->write(json_encode(['detail' => 'Transaction not found']));
            return $response
                ->withHeader('Content-Type', 'application/json')
                ->withStatus(404);
        }

        if (isset($data['description'])) {
            $transaction->setDescription($data['description']);
        }
        if (isset($data['amount'])) {
            $transaction->setAmount((float) $data['amount']);
        }
        if (isset($data['type'])) {
            $transaction->setType($data['type']);
        }
        if (isset($data['category_id'])) {
            $category = $this->em
                ->getRepository(Category::class)
                ->find($data['category_id']);

            if ($category) {
                $transaction->setCategory($category);
            }
        }
        if (isset($data['user_id'])) {
            $transaction->setUserId((int) $data['user_id']);
        }

        $this->em->flush();
        $this->em->refresh($transaction);

        $response->getBody()->write(
            json_encode($transaction->toArray(), JSON_PRESERVE_ZERO_FRACTION)
        );

        return $response->withHeader('Content-Type', 'application/json');
    }

    public function delete(
        ServerRequestInterface $request,
        ResponseInterface $response,
        array $args
    ): ResponseInterface {
        $id = (int) $args['id'];

        $transaction = $this->em
            ->getRepository(Transaction::class)
            ->createQueryBuilder('t')
            ->leftJoin('t.category', 'c')
            ->addSelect('c')
            ->where('t.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();

        if (!$transaction) {
            $response->getBody()->write(json_encode(['detail' => 'Transaction not found']));
            return $response
                ->withHeader('Content-Type', 'application/json')
                ->withStatus(404);
        }

        $data = $transaction->toArray();

        $this->em->remove($transaction);
        $this->em->flush();

        $response->getBody()->write(
            json_encode($data, JSON_PRESERVE_ZERO_FRACTION)
        );

        return $response->withHeader('Content-Type', 'application/json');
    }

    public function grid(\Psr\Http\Message\ServerRequestInterface $request, \Psr\Http\Message\ResponseInterface $response): \Psr\Http\Message\ResponseInterface
    {
        $params = $request->getQueryParams();

        $page = isset($params['page']) ? (int)$params['page'] : 1;
        $size = isset($params['size']) ? (int)$params['size'] : 10; 

        $page = max(1, $page);
        $size = max(1, min(100, $size));

        $sortBy = isset($params['sort_by']) ? (string)$params['sort_by'] : 'date';
        $sortOrder = isset($params['sort_order']) ? strtolower((string)$params['sort_order']) : 'desc';
        $sortOrder = $sortOrder === 'asc' ? 'asc' : 'desc';

        //SQL injection prevention
        $sortMap = [
            'date' => 't.date',
            'description' => 't.description',
            'amount' => 't.amount',
            'category' => 'c.name',
        ];
        $sortColumn = $sortMap[$sortBy] ?? $sortMap['date'];

        $offset = ($page - 1) * $size;

        $conn = $this->em->getConnection();

        $totalSql = "SELECT COUNT(*)::int AS total FROM transactions t";
        $total = (int)$conn->fetchOne($totalSql);

        $itemsSql = "
            SELECT
                t.id,
                t.date,
                t.description,
                t.amount,
                t.type,
                jsonb_build_object('id', c.id, 'name', c.name) AS category_rel,
                COALESCE(
                jsonb_agg(tag.name) FILTER (WHERE tag.id IS NOT NULL),
                '[]'::jsonb
                ) AS tags
            FROM transactions t
            JOIN categories c ON c.id = t.category_id
            LEFT JOIN transaction_tags tt ON tt.transaction_id = t.id
            LEFT JOIN tags tag ON tag.id = tt.tag_id
            GROUP BY t.id, c.id
            ORDER BY {$sortColumn} {$sortOrder}
            LIMIT :limit OFFSET :offset
        ";

        $stmt = $conn->prepare($itemsSql);
        $stmt->bindValue('limit', $size, \PDO::PARAM_INT);
        $stmt->bindValue('offset', $offset, \PDO::PARAM_INT);

        $rows = $stmt->executeQuery()->fetchAllAssociative();

        $items = array_map(static function (array $row): array {
            if (is_string($row['category_rel'])) {
                $row['category_rel'] = json_decode($row['category_rel'], true);
            }
            if (is_string($row['tags'])) {
                $row['tags'] = json_decode($row['tags'], true);
            }
            return $row;
        }, $rows);

        $payload = ['items' => $items, 'total' => $total];

        $response->getBody()->write(json_encode($payload, JSON_PRESERVE_ZERO_FRACTION));
        return $response->withHeader('Content-Type', 'application/json');
    }

}
