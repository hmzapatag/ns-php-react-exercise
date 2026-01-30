import React, { useEffect, useMemo, useState } from 'react';

type SortOrder = 'asc' | 'desc';
type SortBy = 'date' | 'description' | 'amount' | 'category';

interface GridItem {
  id: number;
  date: string;
  description: string;
  amount: number;
  type: string;
  category_rel: { id: number; name: string };
  tags: string[];
}

interface GridResponse {
  items: GridItem[];
  total: number;
}

const PAGE_SIZE = 10;

const TransactionGrid: React.FC = () => {
  const [items, setItems] = useState<GridItem[]>([]);
  const [total, setTotal] = useState<number>(0);

  const [page, setPage] = useState<number>(1);
  const [size] = useState<number>(PAGE_SIZE);

  const [sortBy, setSortBy] = useState<SortBy>('date');
  const [sortOrder, setSortOrder] = useState<SortOrder>('desc');

  const [loading, setLoading] = useState<boolean>(true);
  const [error, setError] = useState<string | null>(null);

  const totalPages = useMemo(() => Math.max(1, Math.ceil(total / size)), [total, size]);

  useEffect(() => {
    const fetchGrid = async () => {
      try {
        setLoading(true);
        setError(null);

        const backendUrl = import.meta.env.VITE_BACKEND_URL;
        if (!backendUrl) throw new Error('VITE_BACKEND_URL is not set');

        const url = new URL('/api/v1/transactions/grid', backendUrl);
        url.searchParams.set('page', String(page));
        url.searchParams.set('size', String(size));
        url.searchParams.set('sort_by', sortBy);
        url.searchParams.set('sort_order', sortOrder);

        const res = await fetch(url.toString());
        if (!res.ok) throw new Error(`HTTP error! status: ${res.status}`);

        const data: GridResponse = await res.json();
        setItems(data.items);
        setTotal(data.total);
      } catch (e: unknown) {
        setError(e instanceof Error ? e.message : 'An unexpected error occurred');
      } finally {
        setLoading(false);
      }
    };

    fetchGrid();
  }, [page, size, sortBy, sortOrder]);

  const requestSort = (column: SortBy) => {
    // Toggle order if same column, else default to asc for new column
    if (column === sortBy) {
      setSortOrder(prev => (prev === 'asc' ? 'desc' : 'asc'));
    } else {
      setSortBy(column);
      setSortOrder('asc');
    }
    setPage(1);
  };

  const sortIndicator = (column: SortBy) => {
    if (column !== sortBy) return '';
    return sortOrder === 'asc' ? ' ▲' : ' ▼';
  };

  if (loading) return <div className="text-gray-700">Loading grid...</div>;
  if (error) return <div className="text-red-500">Error: {error}</div>;

  return (
    <div className="bg-white shadow overflow-hidden sm:rounded-lg mt-8">
      <div className="px-4 py-5 sm:px-6 flex items-center justify-between">
        <h3 className="text-lg leading-6 font-medium text-gray-900">Transaction Tags Grid</h3>
        <div className="text-sm text-gray-700">
          Page {page} of {totalPages} ({total} total)
        </div>
      </div>

      <div className="border-t border-gray-200">
        <table className="min-w-full divide-y divide-gray-200">
          <thead className="bg-gray-50">
            <tr>
              <th
                className="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase w-[15%] cursor-pointer select-none"
                onClick={() => requestSort('date')}
              >
                Date{sortIndicator('date')}
              </th>
              <th
                className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase w-[35%] cursor-pointer select-none"
                onClick={() => requestSort('description')}
              >
                Description{sortIndicator('description')}
              </th>
              <th
                className="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase w-[15%] cursor-pointer select-none"
                onClick={() => requestSort('amount')}
              >
                Amount{sortIndicator('amount')}
              </th>
              <th
                className="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase w-[15%] cursor-pointer select-none"
                onClick={() => requestSort('category')}
              >
                Category{sortIndicator('category')}
              </th>
              <th className="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase w-[20%]">
                Tags
              </th>
            </tr>
          </thead>

          <tbody className="bg-white divide-y divide-gray-200">
            {items.map((t, idx) => (
              <tr key={t.id} className={idx % 2 === 0 ? 'bg-gray-50' : 'bg-white'}>
                <td className="px-6 py-4 text-center text-sm text-gray-500">
                  {new Date(t.date).toLocaleDateString()}
                </td>
                <td className="px-6 py-4 text-left text-sm font-medium text-gray-900">
                  {t.description}
                </td>
                <td className="px-6 py-4 text-center text-sm text-gray-900">
                  ${Number(t.amount).toFixed(2)}
                </td>
                <td className="px-6 py-4 text-center text-sm text-gray-500">
                  {t.category_rel?.name ?? '-'}
                </td>
                <td className="px-6 py-4 text-center">
                  <div className="flex flex-wrap gap-1 justify-center">
                    {(t.tags ?? []).length === 0 ? (
                      <span className="text-xs text-gray-400">—</span>
                    ) : (
                      t.tags.map(tag => (
                        <span
                          key={`${t.id}-${tag}`}
                          className="px-2 py-0.5 text-xs rounded-full bg-blue-100 text-blue-800"
                        >
                          {tag}
                        </span>
                      ))
                    )}
                  </div>
                </td>
              </tr>
            ))}

            {items.length === 0 && (
              <tr>
                <td colSpan={5} className="px-6 py-4 text-center text-gray-500">
                  No transactions found.
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>

      <div className="px-4 py-3 bg-gray-50 border-t border-gray-200 sm:px-6 flex items-center justify-between">
        <button
          type="button"
          onClick={() => setPage(p => Math.max(1, p - 1))}
          disabled={page === 1}
          className={`px-3 py-1 rounded text-sm font-medium ${
            page === 1 ? 'bg-gray-200 text-gray-400 cursor-not-allowed' : 'bg-blue-500 text-white hover:bg-blue-600'
          }`}
        >
          Previous
        </button>

        <button
          type="button"
          onClick={() => setPage(p => Math.min(totalPages, p + 1))}
          disabled={page >= totalPages}
          className={`px-3 py-1 rounded text-sm font-medium ${
            page >= totalPages ? 'bg-gray-200 text-gray-400 cursor-not-allowed' : 'bg-blue-500 text-white hover:bg-blue-600'
          }`}
        >
          Next
        </button>
      </div>
    </div>
  );
};

export default TransactionGrid;
