export const studyKindLabels = {
  multiple: 'quiz.multipleChoice',
  truefalse: 'quiz.trueFalse',
  open: 'quiz.openQuestion',
  flashcards: 'quiz.flashcards',
} as const;

export type StudyKind = keyof typeof studyKindLabels;
export type TestMode = 'quick' | 'topic' | 'exam' | 'weak' | 'custom';
export type StudyCounts = Record<StudyKind, number>;
export const studyKinds = Object.keys(studyKindLabels) as StudyKind[];
export const studySetSize = 10;
export const examCounts: StudyCounts = { multiple: 10, truefalse: 10, open: 10, flashcards: 10 };
const kindCodes = { multiple: 'm', truefalse: 't', open: 'o', flashcards: 'f' } as const;
const codeKinds = { m: 'multiple', t: 'truefalse', o: 'open', f: 'flashcards' } as const;

export function studyCountsForKind(kind: StudyKind): StudyCounts {
  return { multiple: 0, truefalse: 0, open: 0, flashcards: 0, [kind]: studySetSize };
}

export function studySetProgress(generated: number, target = studySetSize) {
  return Math.floor(Math.min(target, generated) * 4 / target) / 4;
}

export function isStudyKind(value?: string): value is StudyKind {
  return value !== undefined && Object.hasOwn(studyKindLabels, value);
}

export function studyKindFromContext(context?: string | null): StudyKind | undefined {
  const plan = testPlanFromContext(context);
  if (plan) return plan.kinds.every(kind => kind === plan.kinds[0]) ? plan.kinds[0] : undefined;
  if (context && /^handbook-quiz:[\w-]+$/.test(context)) return 'multiple';
  const match = context?.match(/^handbook-study:([^:]+):([\w-]+)$/);
  return isStudyKind(match?.[1]) ? match[1] : undefined;
}

export function testPlanFromContext(context?: string | null) {
  const match = context?.match(/^test-study:(quick|topic|exam|weak|custom):(any|field|topic|topics):([\w-]+(?:,[\w-]+)*):([mtof]{1,80})(?::[\d,]+)?$/);
  if (!match) return undefined;
  return { mode: match[1] as TestMode, kinds: [...match[4]].map(code => codeKinds[code as keyof typeof codeKinds]) };
}

export function studySetTarget(context?: string | null) {
  return testPlanFromContext(context)?.kinds.length ?? studySetSize;
}

export function makeTestStudyContext(mode: TestMode, scope: { field?: string; topic?: string; topics?: string[] }, counts: StudyCounts, missedIds: number[] = []) {
  const codes = studyKinds.flatMap(kind => Array.from({ length: counts[kind] }, () => kindCodes[kind]));
  for (let index = codes.length - 1; index > 0; index--) {
    const pick = Math.floor(Math.random() * (index + 1));
    [codes[index], codes[pick]] = [codes[pick], codes[index]];
  }
  const topics = scope.topics ?? (scope.topic ? [scope.topic] : []);
  const target = topics.length > 1 ? `topics:${topics.join(',')}`
    : topics.length === 1 ? `topic:${topics[0]}`
    : scope.field ? `field:${scope.field}` : 'any:any';
  const missed = missedIds.length ? `:${missedIds.join(',')}` : '';
  return `test-study:${mode}:${target}:${codes.join('')}${missed}`;
}

export const testModeLabels = {
  quick: 'quiz.quickFire', topic: 'quiz.byTopic', exam: 'quiz.examMode', weak: 'quiz.weakAreas', custom: 'quiz.custom',
} as const;
