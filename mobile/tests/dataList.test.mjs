import { test } from 'node:test';
import assert from 'node:assert/strict';
import { matchesCatalogSearch } from '../lib/catalogSearch.ts';
import { categoryFor, feedFilter, feedSummary, formatAmount, listDate, mergeFeedItems, searchFields, statusFilters, supplierFor, workStatusFilter } from '../lib/dataList.ts';

test('pagination keeps supplier, production, grouped scan and other status filters', () => {
  assert.equal(feedFilter('orders', 'A&B'), 'A&B');
  assert.equal(feedFilter('workOrders', 'working'), 'E,P');
  assert.equal(feedFilter('scans', 'failed'), 'failed,error');
  assert.equal(feedFilter('workOrders', 'other', ['E', '-', 'U']), '-,U');
  assert.equal(feedFilter('scans', undefined), undefined);
});

test('overlapping pages do not double count rows or amounts in the final summary', () => {
  const pages = [
    { items: [{id: '3', value: 1.25}, {id: '2', value: 4, item_count: 3}], stats: [{label: 'Total', value: '100'}] },
    { items: [{id: 2, value: 4, item_count: 3}, {id: '1', value: 5, item_count: 2}], stats: [] },
  ];
  const rows = mergeFeedItems(pages);
  assert.deepEqual(rows.map(row => String(row.id)), ['3', '2', '1']);
  assert.deepEqual(feedSummary('orders', pages, rows).map(tile => tile.value), ['3', '5', '10,25']);
  assert.equal(feedSummary('workOrders', pages, rows)[0].value, '3');
  assert.deepEqual(feedSummary('scans', pages, rows), pages[0].stats);
});

test('categories use the status vocabulary of each feed', () => {
  for (const code of ['1', '2', ' E ']) assert.equal(categoryFor('orders', code).id, 'open');
  assert.equal(categoryFor('orders', 'Z').id, 'done');
  for (const code of ['uploaded', 'extracting', 'processing', 'transferring']) {
    assert.equal(categoryFor('scans', code).id, 'processing');
  }
  assert.equal(categoryFor('scans', 'transferred').id, 'transferred');
  assert.equal(categoryFor('scans', 'failed').id, 'failed');
  assert.equal(categoryFor('workOrders', '6001').id, 'other');
  assert.equal(categoryFor('workOrders', '6000').id, 'other');
  assert.equal(categoryFor('orders', '6001').id, 'other');
  assert.equal(categoryFor('scans', undefined).id, 'other');
});

test('work orders filter on production status even when the first page only contains open orders', () => {
  const filters = statusFilters('workOrders', ['O', 'D', 'E', 'R', 'Z', 'Z']);
  assert.deepEqual(filters.map(item => item.name), ['Otvoreni', 'Raspisani', 'U radu', 'Djelomično zaključeni', 'Zaključeni']);
  assert.equal(workStatusFilter(), undefined);
  assert.equal(workStatusFilter('working'), 'E,P');
  assert.equal(categoryFor('workOrders', ' r ').badge, 'Djelomično zaključen');
});

test('supplier is independent of order status and searchable', () => {
  const item = { id: 1, title: '0110', status: '2', supplier: 'Čelik', subtitle: 'Kupac', receiver: 'Primalac' };
  assert.equal(supplierFor(item), 'Čelik');
  assert.equal(supplierFor({ ...item, supplier: ' ' }), 'Kupac');
  assert.ok(matchesCatalogSearch('celik', ...searchFields(item, categoryFor('orders', item.status))));
});

test('search matches the recipient, document, translated status and local date across fields', () => {
  const order = {
    id: 12, title: '0110-25-00412', status: 'Z', subtitle: 'Čelik', receiver: 'Montaža',
    created_at: '2026-12-20 23:59:59', value: 18450, currency: 'BAM',
  };
  const fields = searchFields(order, categoryFor('orders', order.status));
  assert.ok(matchesCatalogSearch('montaza 00412 CELIK', ...fields));
  assert.ok(matchesCatalogSearch('zavrsena 20.12.2026', ...fields));
  assert.ok(matchesCatalogSearch('18.450,00 bam', ...fields));
  assert.ok(!matchesCatalogSearch('otvorena', ...fields));
  const scan = { id: 3, title: 'scan.jpg', status: 'failed', error: 'Nečitljiv dokument' };
  assert.ok(matchesCatalogSearch('greska necitljiv', ...searchFields(scan, categoryFor('scans', scan.status))));
});

test('amounts and dates preserve zero values and the recorded calendar date', () => {
  assert.equal(formatAmount(0, 'BAM'), '0,00 BAM');
  assert.equal(formatAmount(null), '');
  assert.equal(listDate('2026-12-20T23:59:59Z'), '20.12.2026.');
  assert.equal(listDate(null), '');
});
