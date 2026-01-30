<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/config/doctrine.php';

use App\Models\Transaction;
use App\Models\Category;

echo "Clearing existing data..." . PHP_EOL;

$em = createEntityManager();
$conn = $em->getConnection();

//Create tags + pivot tables
$conn->executeStatement("
    CREATE TABLE IF NOT EXISTS tags (
        id BIGSERIAL PRIMARY KEY,
        name VARCHAR(64) NOT NULL UNIQUE
    )
");

$conn->executeStatement("
    CREATE TABLE IF NOT EXISTS transaction_tags (
        transaction_id BIGINT NOT NULL REFERENCES transactions(id) ON DELETE CASCADE,
        tag_id BIGINT NOT NULL REFERENCES tags(id) ON DELETE CASCADE,
        PRIMARY KEY (transaction_id, tag_id)
    )
");

//Clear data
$conn->executeStatement("TRUNCATE TABLE transaction_tags, tags, transactions, categories RESTART IDENTITY CASCADE");

echo "Loading seed data from centralized JSON files..." . PHP_EOL;

$seedDataPath = __DIR__ . '/../data';
$categoriesData = json_decode((string)file_get_contents($seedDataPath . '/categories.json'), true);
$transactionsData = json_decode((string)file_get_contents($seedDataPath . '/transactions.json'), true);

if (!is_array($categoriesData) || !is_array($transactionsData)) {
    throw new RuntimeException("Invalid seed JSON data. Ensure categories.json and transactions.json are valid arrays.");
}

echo "Seeding database with initial data..." . PHP_EOL;

// 1) Categories
$categories = [];
foreach ($categoriesData as $catName) {
    $category = new Category();
    $category->setName((string)$catName);
    $em->persist($category);
    $categories[(string)$catName] = $category;
}
$em->flush();

// 2) Transactions
$minTransactionsForPagination = 25;

$baseTransactions = $transactionsData;
if (count($baseTransactions) < $minTransactionsForPagination && count($baseTransactions) > 0) {
    $expanded = [];
    $i = 0;
    while (count($expanded) < $minTransactionsForPagination) {
        $src = $baseTransactions[$i % count($baseTransactions)];
        $copy = $src;

        $copy['description'] = (string)$src['description'] . " #" . (string)(intdiv($i, count($baseTransactions)) + 1);
        $copy['amount'] = (float)$src['amount'] + ((($i % 7) - 3) * 1.25);

        $date = new DateTime((string)$src['date']);
        $date->modify('+' . $i . ' days');
        $copy['date'] = $date->format('Y-m-d');

        $expanded[] = $copy;
        $i++;
    }
    $transactionsData = $expanded;
}

$transactionIds = [];

foreach ($transactionsData as $data) {
    $transaction = new Transaction();
    $transaction->setDescription((string)$data['description']);
    $transaction->setAmount((float)$data['amount']);
    $transaction->setType((string)$data['type']);
    $transaction->setCategory($categories[(string)$data['category']]);
    $transaction->setUserId((int)$data['user_id']);
    $transaction->setDate(new DateTime((string)$data['date']));

    $em->persist($transaction);
}

$em->flush();

$transactionIds = $conn->fetchFirstColumn("SELECT id FROM transactions ORDER BY id");
$transactionCount = count($transactionIds);

// 3) Tags
$tagNames = [
    'work',
    'travel',
    'reimbursable',
    'groceries',
    'subscriptions',
    'payroll',
    'taxes',
];

echo "Seeding tags..." . PHP_EOL;

$tagIdByName = [];
foreach ($tagNames as $name) {
    $id = $conn->fetchOne(
        "INSERT INTO tags (name) VALUES (:name) RETURNING id",
        ['name' => $name]
    );
    $tagIdByName[$name] = (int)$id;
}

// 4) Transaction <-> Tags (many-to-many pivot)
echo "Assigning tags to transactions..." . PHP_EOL;

$insertPivotSql = "
    INSERT INTO transaction_tags (transaction_id, tag_id)
    VALUES (:transaction_id, :tag_id)
    ON CONFLICT DO NOTHING
";

$tagNameList = array_values($tagNames);
$tagTotal = count($tagNameList);

foreach ($transactionIds as $idx => $txId) {
    $numTags = $idx % 4; // 0,1,2,3 repeating

    for ($j = 0; $j < $numTags; $j++) {
        $tagName = $tagNameList[($idx + $j) % $tagTotal];
        $conn->executeStatement($insertPivotSql, [
            'transaction_id' => (int)$txId,
            'tag_id' => $tagIdByName[$tagName],
        ]);
    }
}

echo "Database seeded successfully." . PHP_EOL;
echo "Seeded " . count($categoriesData) . " categories, " . $transactionCount . " transactions, and " . count($tagNames) . " tags" . PHP_EOL;

