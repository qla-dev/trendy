import { test } from 'node:test';
import assert from 'node:assert/strict';
import { saraSuggestions } from '../lib/saraSuggestions.ts';

test('new and restored chats always have actionable suggestions', () => {
  const starters = saraSuggestions();
  assert.equal(starters.length, 5);
  assert.equal(new Set(starters.map(item => item.prompt)).size, starters.length);
  assert.ok(starters.every(item => item.label && item.prompt.length > item.label.length));
  assert.deepEqual(saraSuggestions([]), starters);
  assert.deepEqual(saraSuggestions([{ label: 'Rokovi', prompt: '  ' }]), starters);
});

test('valid follow-ups preserve the complete question separately from its label', () => {
  const followUp = { label: 'Kupci', prompt: 'Prikaži pet najvećih kupaca u ovom periodu.' };
  assert.deepEqual(saraSuggestions([null, followUp, { prompt: 'Bez naziva' }]), [followUp]);
});
