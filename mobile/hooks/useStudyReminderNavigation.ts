import { useEffect } from 'react';
import { useRootNavigationState, useRouter } from 'expo-router';
import type { NotificationResponse } from 'expo-notifications';
import { isStudyReminder, loadStudyNotifications, studyRemindersSupported } from '@/services/studyReminders';

export function useStudyReminderNavigation() {
  const router = useRouter();
  const navigationReady = Boolean(useRootNavigationState()?.key);

  useEffect(() => {
    if (!studyRemindersSupported || !navigationReady) return;

    let mounted = true;
    let subscription: { remove: () => void } | undefined;
    let lastHandledDate: number | undefined;
    void loadStudyNotifications().then(notifications => {
      if (!mounted) return;

      const openReview = (response: NotificationResponse | null) => {
        if (!response || !isStudyReminder(response.notification.request.identifier)
          || response.actionIdentifier !== notifications.DEFAULT_ACTION_IDENTIFIER
          || response.notification.date === lastHandledDate) return;

        lastHandledDate = response.notification.date;
        router.navigate('/(tabs)/quiz');
        notifications.clearLastNotificationResponse();
      };

      subscription = notifications.addNotificationResponseReceivedListener(openReview);
      openReview(notifications.getLastNotificationResponse());
    }).catch(() => {
      // Installed binaries without expo-notifications can still run this update.
    });

    return () => {
      mounted = false;
      subscription?.remove();
    };
  }, [navigationReady, router]);
}
