import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { formatCalendarDate, localeFor } from '../lib/dateLabel.ts';

function readJson(path) {
  return JSON.parse(readFileSync(new URL(path, import.meta.url), 'utf8'));
}

function flatten(object, prefix = '') {
  return Object.fromEntries(Object.entries(object).flatMap(([name, value]) => {
    const key = prefix + name;
    return typeof value === 'string' ? [[key, value]] : Object.entries(flatten(value, key + '.'));
  }));
}

const { source, locales } = readJson('../i18n/localeRegistry.json');
const copy = Object.fromEntries(Object.keys(locales).map(code => [
  code, flatten(readJson(`../i18n/locales/${code}.json`)),
]));

test('shipped locales cover the same messages, required plural forms and interpolation variables', () => {
  const pluralSuffix = /_(zero|one|two|few|many|other)$/;
  const names = catalog => [...new Set(Object.keys(catalog).map(key => key.replace(pluralSuffix, '')))].sort();
  const variables = text => [...text.matchAll(/\{\{\s*(\w+)\b[^}]*\}\}/g)].map(match => match[1]).sort();

  for (const [code, catalog] of Object.entries(copy)) {
    assert.deepEqual(names(catalog), names(copy[source]), code);
    for (const [key, value] of Object.entries(copy[source])) {
      const plural = key.match(pluralSuffix);
      const keys = plural ? locales[code].plurals.map(form => key.replace(pluralSuffix, `_${form}`)) : [key];
      for (const translatedKey of keys) {
        assert.ok(catalog[translatedKey]?.trim(), `${code} is missing ${translatedKey}`);
        const sourceValue = copy[source][translatedKey] ?? value;
        assert.deepEqual(variables(catalog[translatedKey]), variables(sourceValue), `${code} ${translatedKey}`);
      }
    }
  }
});

test('each quiz format subtitle has two nonempty lines in every shipped language', () => {
  for (const [code, catalog] of Object.entries(copy)) {
    for (const key of ['flashcardsHint', 'multipleChoiceHint', 'trueFalseHint', 'openQuestionHint']) {
      assert.match(catalog['quiz.' + key], /^[^\n]*\S[^\n]*\n[^\n]*\S[^\n]*$/, code + ' ' + key);
    }
  }
});

test('earlier challenge dates retain the calendar day and use the selected language', () => {
  assert.equal(formatCalendarDate('2026-12-04', localeFor('bs')), '4. decembar 2026.');
  assert.equal(formatCalendarDate('2026-12-04', localeFor('en')), 'December 4, 2026');
  assert.equal(formatCalendarDate('2026-12-04', localeFor('de')), '4. Dezember 2026');
  assert.equal(formatCalendarDate('2026-02-30', localeFor('bs')), '');
});
