import assert from 'node:assert/strict';
import { test } from 'node:test';
import { examCounts, makeTestStudyContext, studyCountsForKind, studyKindFromContext, studySetTarget, testPlanFromContext } from '../lib/handbookStudy.ts';

test('exam plans contain ten of each of the four formats and have a forty-item target', () => {
  const context = makeTestStudyContext('exam', {}, examCounts);
  assert.equal(studySetTarget(context), 40);
  const kinds = testPlanFromContext(context).kinds;
  for (const kind of Object.keys(examCounts)) assert.equal(kinds.filter(item => item === kind).length, 10);
});

test('quick checks use the selected format across topics while topic checks keep the chosen topic', () => {
  const quick = makeTestStudyContext('quick', {}, studyCountsForKind('flashcards'));
  assert.match(quick, /^test-study:quick:any:any:f{10}$/);
  assert.equal(studyKindFromContext(quick), 'flashcards');
  const topic = makeTestStudyContext('topic', { field: 'cardiology', topic: 'ami' }, studyCountsForKind('open'));
  assert.match(topic, /^test-study:topic:topic:ami:o{10}$/);
  assert.equal(studyKindFromContext(topic), 'open');
  const topics = makeTestStudyContext('topic', { topics: ['ami', 'asthma'] }, studyCountsForKind('flashcards'));
  assert.match(topics, /^test-study:topic:topics:ami,asthma:f{10}$/);
  assert.equal(studyKindFromContext(topics), 'flashcards');
});
