import { test } from 'node:test';
import assert from 'node:assert/strict';
import { thinkingMessages, thinkingStepInterval, lastThinkingStep } from '../lib/saraThinking.ts';
import { chartLabel, chartLayout, chartNumber, chartQuestion } from '../lib/saraCharts.ts';
import { readSaraStream } from '../lib/saraStream.ts';

test('SaraAI shows three phrases per row and leaves the previous row on its final phrase', () => {
  assert.equal(thinkingStepInterval, 2000);
  assert.equal(lastThinkingStep, 8);
  assert.equal(thinkingMessages(0, false)[0].text, 'SaraAI čita podatke…');
  for (const report of [false, true]) {
    for (let i = 0; i < 9; i++) {
      const rows = thinkingMessages(i, report);
      assert.equal(rows.length, Math.floor(i / 3) + 1);
      if (i >= 3) assert.deepEqual(rows[0], thinkingMessages(2, report)[0]);
      if (i >= 6) assert.deepEqual(rows[1], thinkingMessages(5, report)[1]);
    }
    assert.deepEqual(thinkingMessages(9, report), thinkingMessages(8, report));
  }
  assert.equal(thinkingMessages(8, true)[2].text, 'SaraAI priprema prikaz izvještaja…');
});

test('reads report events and chart results even when network chunks split Bosnian letters', async () => {
  const reply = {answer: 'Završeno', charts: [{ title: 'Čelik' }]};
  const text = '{"type":"progress","phase":"mj2"}\n' + JSON.stringify({type: 'result', reply});
  const stream = new ReadableStream({
    start(controller) {
      for (const byte of new TextEncoder().encode(text)) controller.enqueue(Uint8Array.of(byte));
      controller.close();
    },
  });
  let seen = 0;
  assert.deepEqual(await readSaraStream(new Response(stream), () => { seen++; }), reply);
  assert.equal(seen, 1);
  await assert.rejects(readSaraStream(new Response('{"type":"error","status":500,"message":"SQLSTATE"}'), () => {}), /trenutno nije dostupna/);
});

test('values are grouped per category and sign, with gaps for missing observations', () => {
  const dataset = {labels: ['A', 'B', 'C'], series: [{values:[2, -3, null]}, {values:[3, -2, 5]}]};
  const stacked = chartLayout({...dataset, type: 'stacked'});
  assert.equal(stacked.min, -5);
  assert.equal(stacked.max, 5);
  assert.deepEqual(stacked.series[1][0], {from: 2, to: 5});
  assert.deepEqual(stacked.series[1][1], {from: -3, to: -5});
  assert.equal(stacked.series[0][2], null);
  assert.equal(chartLayout({...dataset, type:'bar'}).series[1][0].from, 0);
  assert.equal(chartLabel('2026-03'), 'Mar 2026');
  assert.equal(chartLabel('2026-03-05'), '05.03.2026');
  assert.equal(chartNumber(null), '—');
  assert.equal(chartNumber(1000.25), '1.000,25');
  assert.match(chartQuestion('Prodaja', 'line'), /linijski grafikon/);
  assert.equal(chartQuestion('  ' , 'bar'), '');
  assert.equal(chartQuestion('Običan upit'), 'Običan upit');
});
