import { test } from 'node:test';
import assert from 'node:assert/strict';
import { saraAnswerBlocks } from '../lib/saraTables.ts';

test('renders an inline work order without interpreting product names as markup', () => {
  const blocks = saraAnswerBlocks('Nalog je otvoren.\r\n\r\n| Radni nalog | Proizvod | Količina |\r\n| --- | --- | ---: |\r\n| 0008 | MDF &#124; A &amp; B | 1.231,80 |\r\n\r\nSažetak');
  assert.equal(blocks[0].content, 'Nalog je otvoren.');
  assert.deepEqual(blocks[1], { kind: 'table', columns: ['Radni nalog', 'Proizvod', 'Količina'],
    align: ['left', 'left', 'right'], rows: [['0008', 'MDF | A & B', '1.231,80']] });
  assert.equal(blocks[2].content, 'Sažetak');
});

test('supports multiple independent report previews, escaped pipes and numeric columns', () => {
  const blocks = saraAnswerBlocks('Naziv | Iznos\n:---|---:\nA\\|B | 1450.20 KM\nC | 0\n\nDruga tabela\n\n| Datum | Šifra |\n| :--: | --- |\n| 2026-12-21 | 0045.20 |');
  assert.deepEqual(blocks[0].rows, [['A|B', '1.450,2 KM'], ['C', '0']]);
  assert.equal(blocks[1].content, 'Druga tabela');
  assert.deepEqual(blocks[2].rows, [['21.12.2026', '0045.20']]);
  assert.equal(blocks[2].align[0], 'center');
});

test('plain text, incomplete tables and code blocks stay readable', () => {
  for (const content of ['O | E | Z', 'A | B\n--- | ---', 'A | B\n--- | --- | ---\n1 | 2',
    '~~~\nA | B\n-- | --\n1 | 2\n~~~']) {
    assert.deepEqual(saraAnswerBlocks(content), [{ kind: 'text', content }]);
  }
  assert.deepEqual(saraAnswerBlocks(''), []);
});
