import assert from 'node:assert/strict';
import { test } from 'node:test';
import { emptyLearningLedger, learningDay, quizAccuracy, recordActivity, recordFlashcardReview, recordQuizGrade, summarizeLearning } from '../lib/learningProgress.ts';

test('retrying an activity does not award XP again and levels carry surplus XP forward', () => {
  const ledger = emptyLearningLedger();
  const now = new Date(2026, 11, 1, 12);
  const day = learningDay(now);
  for (let id = 0; id < 50; id++) recordActivity(ledger, 'answers', id, day);
  assert.equal(recordActivity(ledger, 'answers', 0, day), false);
  recordActivity(ledger, 'questions', 0, day);
  recordActivity(ledger, 'flashcards', 0, day);

  const summary = summarizeLearning(ledger, now);
  assert.deepEqual(summary.counts, { questions: 1, answers: 50, flashcards: 1 });
  assert.equal(summary.xp, 103);
  assert.equal(summary.level, 2);
  assert.equal(summary.xpInLevel, 3);
  assert.equal(summary.levelGoal, 200);
});

test('XP accrues on the Sarajevo challenge day across midnight', () => {
  const ledger = emptyLearningLedger();
  const before = new Date('2026-11-30T22:59:00Z');
  const after = new Date('2026-11-30T23:00:00Z');
  const previousDay = learningDay(before);
  const nextDay = learningDay(after);
  recordActivity(ledger, 'answers', 1, previousDay);
  assert.equal(recordActivity(ledger, 'answers', 1, nextDay), false);
  recordActivity(ledger, 'questions', 2, nextDay);
  const summary = summarizeLearning(ledger, after);
  assert.equal(summary.xpByDay[previousDay], 2);
  assert.equal(summary.todayXp, 1);
  assert.deepEqual(summary.activityByDay[previousDay].counts, { questions: 0, answers: 1, flashcards: 0 });
  assert.deepEqual(summary.activityByDay[nextDay].counts, { questions: 1, answers: 0, flashcards: 0 });
});

test('new rates preserve XP previously credited to an activity day', () => {
  const ledger = emptyLearningLedger();
  const now = new Date(2026, 11, 1, 12);
  const day = learningDay(now);
  ledger.days[day] = 10;
  ledger.counts.answers = 1;
  delete ledger.activityByDay;
  recordActivity(ledger, 'answers', 2, day);

  const summary = summarizeLearning(ledger, now);
  assert.equal(summary.xp, 12);
  assert.equal(summary.counts.answers, 2);
  assert.deepEqual(summary.activityByDay[day], { xp: 2, counts: { questions: 0, answers: 1, flashcards: 0 } });
});

test('quiz accuracy weights each graded answer and ignores duplicate grades', () => {
  const ledger = emptyLearningLedger();
  assert.equal(quizAccuracy(summarizeLearning(ledger).quizScore), null);
  recordQuizGrade(ledger, 100, false);
  assert.equal(recordQuizGrade(ledger, 100, true), false);
  assert.equal(quizAccuracy(summarizeLearning(ledger).quizScore), 0);
  recordQuizGrade(ledger, 101, true);

  assert.equal(quizAccuracy(summarizeLearning(ledger).quizScore, { answered: 3, correct: 1 }), 40);
  assert.equal(summarizeLearning(ledger).xp, 0);
});

test('replays earn XP once per item per run without counting as new flashcards', () => {
  const ledger = emptyLearningLedger();
  const day = learningDay(new Date());
  assert.equal(recordFlashcardReview(ledger, 10), true);
  assert.equal(recordFlashcardReview(ledger, 10), false);
  assert.equal(recordFlashcardReview(ledger, 10, 'run-one', day), true);
  assert.equal(recordFlashcardReview(ledger, 10, 'run-one', day), false);
  assert.equal(recordFlashcardReview(ledger, 10, 'run-two', day), true);
  assert.equal(recordActivity(ledger, 'answers', 'replay:run-two:11', day), true);
  assert.equal(recordActivity(ledger, 'answers', 'replay:run-two:11', day), false);
  const summary = summarizeLearning(ledger);
  assert.equal(summary.flashcardReviews, 3);
  assert.equal(summary.counts.flashcards, 0);
  assert.equal(summary.counts.answers, 1);
  assert.equal(summary.xpByDay[day], 6);
  assert.equal(summary.activityByDay[day].xp, 6);
});
