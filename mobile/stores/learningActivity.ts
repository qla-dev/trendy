import { activityXp, emptyLearningLedger, learningDay, recordActivity, recordFlashcardReview, recordQuizGrade, summarizeLearning, type LearningActivity, type LearningLedger } from '@/lib/learningProgress';
import { conversationKey, conversationStorage } from './conversationStorage';

export const learningActivityKey = () => conversationKey('learning-activity');
export const learningChallengeCompletionKey = () => conversationKey('learning-challenge-completed-day');

export function recordLearningChallengeCompletion(day: number) {
  const key = learningChallengeCompletionKey();
  if ((conversationStorage.getNumber(key) ?? 0) < day) conversationStorage.set(key, day);
}

export const readLearningChallengeCompletion = () => conversationStorage.getNumber(learningChallengeCompletionKey());

function read(key: string): LearningLedger {
  try {
    const data = conversationStorage.getString(key);
    return data ? JSON.parse(data) as LearningLedger : emptyLearningLedger();
  } catch {
    return emptyLearningLedger();
  }
}

export function trackLearning(kind: LearningActivity, id: string | number, date = new Date(), key = learningActivityKey()) {
  try {
    const ledger = read(key);
    const day = learningDay(Number.isNaN(date.getTime()) ? new Date() : date);
    if (recordActivity(ledger, kind, id, day)) {
      conversationStorage.set(key, JSON.stringify(ledger));
      return activityXp[kind];
    }
  } catch {
    // Counting activity must not interrupt a completed answer or a delivered message.
  }
  return 0;
}

export function trackQuizGrade(messageId: number, correct: boolean) {
  try {
    const key = learningActivityKey();
    const ledger = read(key);
    if (recordQuizGrade(ledger, messageId, correct)) conversationStorage.set(key, JSON.stringify(ledger));
  } catch {
    // The grade can be recovered from the saved answer when the conversation is reopened.
  }
}

export function trackFlashcardReview(messageId: number, replayId?: string) {
  try {
    const key = learningActivityKey();
    const ledger = read(key);
    if (recordFlashcardReview(ledger, messageId, replayId)) {
      conversationStorage.set(key, JSON.stringify(ledger));
      return replayId ? activityXp.flashcards : 0;
    }
  } catch {
    // Tracking must not interrupt the review.
  }
  return 0;
}

export const readLearningProgress = () => summarizeLearning(read(learningActivityKey()));
export const readLearningXpDays = () => Object.fromEntries(Object.entries(read(learningActivityKey()).days).filter(([, xp]) => xp > 0));
export const resetLearningProgress = () => conversationStorage.remove(learningActivityKey());

export function subscribeToLearningProgress(onChange: () => void) {
  const key = learningActivityKey();
  return conversationStorage.addOnValueChangedListener(changedKey => {
    if (changedKey === key) onChange();
  });
}
