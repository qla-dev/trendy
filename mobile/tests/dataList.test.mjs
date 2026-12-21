import { test } from 'node:test';
import assert from 'node:assert/strict';
import { matchesCatalogSearch } from '../lib/catalogSearch.ts';
import { categoryFor, formatAmount, listDate, searchFields } from '../lib/dataList.ts';

test('categories use the status vocabulary of each feed', () => {
  for (const code of ['1', '2', ' E ']) assert.equal(categoryFor('orders', code).id, 'open');
  assert.equal(categoryFor('orders', 'Z').id, 'done');
  for (const code of ['uploaded', 'extracting', 'processing', 'transferring']) {
    assert.equal(categoryFor('scans', code).id, 'processing');
  }
  assert.equal(categoryFor('scans', 'transferred').id, 'transferred');
  assert.equal(categoryFor('scans', 'failed').id, 'failed');
  assert.equal(categoryFor('workOrders', '6001').id, '6001');
  assert.equal(categoryFor('workOrders', '6000').id, '6000');
  assert.equal(categoryFor('orders', '6001').id, 'other');
  assert.equal(categoryFor('scans', undefined).id, 'other');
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
