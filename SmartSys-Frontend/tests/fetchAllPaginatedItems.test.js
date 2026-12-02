import assert from 'node:assert/strict';
import test from 'node:test';
import { fetchAllPaginatedItems } from '../src/utils/fetchAllPaginatedItems.js';

test('fetchAllPaginatedItems follows the server page limit and returns every item', async () => {
  const allItems = ['one', 'two', 'three', 'four', 'five'];
  const requests = [];
  const fetchPage = async ({ page, perPage, query }) => {
    requests.push({ page, perPage, query });
    return {
      status: 'success',
      data: { items: allItems.slice((page - 1) * 2, page * 2) },
      meta: { total: allItems.length, perPage: 2 },
    };
  };

  const items = await fetchAllPaginatedItems(fetchPage, { perPage: 1000, query: 'campaign' });

  assert.deepEqual(items, allItems);
  assert.deepEqual(requests.map(request => request.page), [1, 2, 3]);
  assert.deepEqual(requests.map(request => request.perPage), [1000, 2, 2]);
  assert.ok(requests.every(request => request.query === 'campaign'));
});

test('fetchAllPaginatedItems rejects failed later pages instead of returning partial data', async () => {
  const fetchPage = async ({ page }) => page === 1
    ? { status: 'success', data: { items: ['one'] }, meta: { total: 2, perPage: 1 } }
    : { status: 'error', message: 'Page request failed' };

  await assert.rejects(
    fetchAllPaginatedItems(fetchPage, { perPage: 1 }),
    /Page request failed/
  );
});
