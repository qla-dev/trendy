export const activityXp = { questions: 1, answers: 2, flashcards: 2 } as const;
export type LearningActivity = keyof typeof activityXp;
type ActivityCounts = Record<LearningActivity, number>;
export type QuizScore = { answered: number; correct: number };

export const dailyXpGoal = 20;
const DAY_MS = 86_400_000;
const dayFormat = new Intl.DateTimeFormat('en', { timeZone: 'Europe/Sarajevo', year: 'numeric', month: 'numeric', day: 'numeric' });

export type LearningLedger = {
  events: Record<string, true>;
  counts: ActivityCounts;
  days: Record<number, number>;
  activityByDay?: Record<number, { counts: ActivityCounts; xp: number }>;
  quizGrades?: Record<number, boolean>;
  flashcardReviews?: number;
};

const emptyCounts = (): ActivityCounts => ({ questions: 0, answers: 0, flashcards: 0 });

export function emptyLearningLedger(): LearningLedger {
  return { events: {}, counts: emptyCounts(), days: {}, activityByDay: {} };
}

export const learningDate = (day: number) => new Date(day * DAY_MS);

export function learningDayFromDateString(value?: string): number | undefined {
  if (!value || !/^\d{4}-\d{2}-\d{2}$/.test(value)) return undefined;
  const day = Date.parse(`${value}T00:00:00Z`) / DAY_MS;
  return Number.isFinite(day) && learningDate(day).toISOString().slice(0, 10) === value ? day : undefined;
}

export function learningDay(date: Date) {
  const parts = dayFormat.formatToParts(date);
  const year = Number(parts.find(part => part.type === 'year')?.value);
  const month = Number(parts.find(part => part.type === 'month')?.value);
  const day = Number(parts.find(part => part.type === 'day')?.value);
  return Date.UTC(year, month - 1, day) / DAY_MS;
}

export function recordActivity(ledger: LearningLedger, kind: LearningActivity, id: string | number, day: number) {
  const key = `${kind}:${id}`;
  if (ledger.events[key]) return false;
  ledger.events[key] = true;
  ledger.counts[kind] += 1;
  const activity = creditDayXp(ledger, day, activityXp[kind]);
  activity.counts[kind] += 1;
  return true;
}

function creditDayXp(ledger: LearningLedger, day: number, xp: number) {
  ledger.days[day] = (ledger.days[day] ?? 0) + xp;
  const activityByDay = ledger.activityByDay ??= {};
  const activity = activityByDay[day] ??= { counts: emptyCounts(), xp: 0 };
  activity.xp += xp;
  return activity;
}

export function recordQuizGrade(ledger: LearningLedger, messageId: number, correct: boolean) {
  const grades = ledger.quizGrades ??= {};
  if (grades[messageId] !== undefined) return false;
  grades[messageId] = correct;
  return true;
}

export function recordFlashcardReview(ledger: LearningLedger, messageId: number, replayId?: string, day = learningDay(new Date())) {
  const key = replayId ? `flashcard-review:${replayId}:${messageId}` : `flashcard-review:${messageId}`;
  if (ledger.events[key]) return false;
  ledger.events[key] = true;
  ledger.flashcardReviews = (ledger.flashcardReviews ?? 0) + 1;
  if (replayId) creditDayXp(ledger, day, activityXp.flashcards);
  return true;
}

export function quizAccuracy(...scores: (QuizScore | undefined)[]) {
  let answered = 0;
  let correct = 0;
  for (const score of scores) {
    answered += score?.answered ?? 0;
    correct += score?.correct ?? 0;
  }
  return answered ? Math.round(correct / answered * 100) : null;
}

export function levelForXp(xp: number) {
  let xpInLevel = xp;
  let level = 1;
  while (xpInLevel >= level * 100) {
    xpInLevel -= level * 100;
    level += 1;
  }
  return { level, xpInLevel, levelGoal: level * 100 };
}

export function summarizeLearning(ledger: LearningLedger, now = new Date()) {
  const today = learningDay(now);
  const xp = Object.values(ledger.days).reduce((total, earned) => total + earned, 0);
  const grades = Object.values(ledger.quizGrades ?? {});
  return {
    counts: ledger.counts, xp, ...levelForXp(xp),
    xpByDay: ledger.days,
    activityByDay: ledger.activityByDay ?? {},
    quizScore: { answered: grades.length, correct: grades.filter(Boolean).length },
    missedQuizIds: Object.entries(ledger.quizGrades ?? {}).flatMap(([id, correct]) => correct ? [] : [Number(id)]).reverse(),
    flashcardReviews: ledger.flashcardReviews ?? 0,
    todayXp: ledger.days[today] ?? 0,
    week: Array.from({ length: 7 }, (_, index) => {
      const day = today - 6 + index;
      return { date: new Date(day * DAY_MS), today: day === today };
    }),
  };
}
