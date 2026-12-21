import { useEffect } from 'react';
import { AppState } from 'react-native';
import { useQueryClient } from '@tanstack/react-query';
import { useLanguage } from '@/context/LanguageContext';
import { dailyXpGoal, learningDay } from '@/lib/learningProgress';
import { conversationStorage } from '@/stores/conversationStorage';
import { learningChallengeCompletionKey, readLearningXpDays, subscribeToLearningProgress } from '@/stores/learningActivity';
import { clearStudyReminderSchedule, refreshStudyReminders, studyReminderPreferencesKey, studyRemindersSupported } from '@/services/studyReminders';
import { dailyStatusQuery } from './useDailyChallenge';

export function useStudyReminderSchedule(ready: boolean, userId: number | undefined) {
  const client = useQueryClient();
  const { language } = useLanguage();

  useEffect(() => {
    if (!ready || !studyRemindersSupported) return;
    if (!userId) {
      void clearStudyReminderSchedule().catch(() => {});
      return;
    }

    let mounted = true;
    const completionKey = learningChallengeCompletionKey();
    const preferencesKey = studyReminderPreferencesKey(userId);
    const refresh = (fetchStatus = false) => {
      void refreshStudyReminders(userId, client.getQueryData(dailyStatusQuery.queryKey)).then(enabled => {
        if (mounted && fetchStatus && enabled) void client.prefetchQuery(dailyStatusQuery);
      }).catch(() => {
        // Reconcile again on the next foreground, status update, or preference change.
      });
    };

    const reachedXpGoal = () => (readLearningXpDays()[learningDay(new Date())] ?? 0) >= dailyXpGoal;
    let goalReached = reachedXpGoal();
    const activity = subscribeToLearningProgress(() => {
      const reached = reachedXpGoal();
      if (reached !== goalReached) {
        goalReached = reached;
        refresh();
      }
    });
    const storage = conversationStorage.addOnValueChangedListener(key => {
      if (key === preferencesKey || key === completionKey) refresh(key === preferencesKey);
    });
    const status = client.getQueryCache().subscribe(event => {
      if (event.type === 'updated' && event.action.type === 'success'
        && event.query.queryKey[0] === dailyStatusQuery.queryKey[0]) refresh();
    });
    const appState = AppState.addEventListener('change', state => {
      if (state === 'active') {
        goalReached = reachedXpGoal();
        refresh(true);
      }
    });
    refresh(true);

    return () => {
      mounted = false;
      activity.remove();
      storage.remove();
      status();
      appState.remove();
    };
  }, [client, language, ready, userId]);
}
