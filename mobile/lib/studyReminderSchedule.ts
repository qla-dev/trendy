import { learningDay } from './learningProgress';

export const STUDY_REMINDER_HOURS = [9, 14, 19] as const;

export function upcomingStudyReminders(now: Date, qualifiedDay?: number) {
  const dates: Date[] = [];
  // Queue at most 60 dated notifications to stay below the iOS pending limit.
  for (let offset = 0; offset < 20; offset++) {
    for (const hour of STUDY_REMINDER_HOURS) {
      const date = new Date(now.getFullYear(), now.getMonth(), now.getDate() + offset, hour);
      if (date > now && learningDay(date) !== qualifiedDay) dates.push(date);
    }
  }
  return dates;
}
