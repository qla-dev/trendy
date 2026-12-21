export const DEFAULT_CASE_MINUTES = 3;
export const MIN_CASE_MINUTES = 1;
export const MAX_CASE_MINUTES = 600;
export const CASE_MINUTE_STEP = 5;

export function parseCaseMinutes(value: string | undefined): number | undefined {
  const minutes = Number(value);
  if (Number.isInteger(minutes) && minutes >= MIN_CASE_MINUTES && minutes <= MAX_CASE_MINUTES) return minutes;
}

export function caseTimerKey(conversationId: number) {
  return `case-timer:${conversationId}`;
}
