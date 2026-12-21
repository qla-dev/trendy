import { Platform } from 'react-native';
import { nativeApplicationVersion } from 'expo-application';
import type { NotificationPermissionsStatus, NotificationRequest } from 'expo-notifications';
import i18n from '@/i18n';
import type { ChallengeStatus } from '@/hooks/useDailyChallenge';
import { dailyXpGoal, learningDay } from '@/lib/learningProgress';
import { upcomingStudyReminders } from '@/lib/studyReminderSchedule';
import { conversationKey, conversationStorage } from '@/stores/conversationStorage';
import { readLearningChallengeCompletion, readLearningXpDays, recordLearningChallengeCompletion } from '@/stores/learningActivity';

const REMINDER_ID = 'abc-doctors-daily-study-reminder';
const DEFAULT_CHANNEL_ID = 'reviews';
const CHIME_CHANNEL_ID = 'study-reminders';
const CHIME = 'study_reminder.wav';
// Metro can serve this code to a dev build that predates the bundled sound.
const [major = 0, minor = 0, patch = 0] = nativeApplicationVersion?.split('.').map(Number) ?? [];
const hasChime = major > 1 || (major === 1 && (minor > 0 || patch >= 1));

type Notifications = Awaited<ReturnType<typeof loadStudyNotifications>>;
let updates = Promise.resolve();

export const studyReminderPreferencesKey = (userId: number) => `${userId}:study-reminders`;
export const studyRemindersSupported = Platform.OS === 'ios' || Platform.OS === 'android';
export const isStudyReminder = (identifier: string) => identifier === REMINDER_ID || identifier.startsWith(`${REMINDER_ID}:`);

export function loadStudyNotifications() {
  return import('expo-notifications');
}

function serializeUpdate<T>(action: () => Promise<T>) {
  const result = updates.then(action);
  updates = result.then(() => {}, () => {});
  return result;
}

function isActiveAccount(userId: number) {
  return studyReminderPreferencesKey(userId) === conversationKey('study-reminders');
}

function readReminderEnabled(userId: number, pending: NotificationRequest[]) {
  const stored = conversationStorage.getString(studyReminderPreferencesKey(userId));
  if (stored) {
    try {
      const { enabled } = JSON.parse(stored);
      if (typeof enabled === 'boolean') return enabled;
    } catch {
      // An unreadable preference can be replaced from Settings.
    }
  }

  const enabled = pending.some(request => request.identifier === REMINDER_ID);
  if (enabled) writeReminderEnabled(userId, enabled);
  return enabled;
}

function writeReminderEnabled(userId: number, enabled: boolean) {
  conversationStorage.set(studyReminderPreferencesKey(userId), JSON.stringify({ enabled }));
}

function canDeliver(notifications: Notifications, permission: NotificationPermissionsStatus) {
  return permission.granted || permission.ios?.status === notifications.IosAuthorizationStatus.PROVISIONAL;
}

async function reminderChannel(notifications: Notifications, create = false) {
  const id = hasChime ? CHIME_CHANNEL_ID : DEFAULT_CHANNEL_ID;
  if (Platform.OS !== 'android') return { id, blocked: false };

  const blockedImportance = notifications.AndroidImportance.NONE;
  const current = await notifications.getNotificationChannelAsync(id);
  if (current) return { id, blocked: current.importance === blockedImportance };

  const previous = hasChime ? await notifications.getNotificationChannelAsync(DEFAULT_CHANNEL_ID) : null;
  // Keep the old channel if the user blocked it or picked their own sound in Android settings.
  if (previous && (previous.importance === blockedImportance || previous.sound === 'custom')) {
    return { id: DEFAULT_CHANNEL_ID, blocked: previous.importance === blockedImportance };
  }

  if (create) {
    await notifications.setNotificationChannelAsync(id, {
      name: i18n.t('studyReminder.title'),
      importance: previous?.importance ?? notifications.AndroidImportance.DEFAULT,
      ...(hasChime ? { sound: previous?.sound === null ? null : CHIME } : {}),
      ...(previous ? { enableVibrate: previous.enableVibrate, vibrationPattern: previous.vibrationPattern } : {}),
    });
  }
  return { id, blocked: false };
}

function qualifiedStreakDay(now: Date, status?: ChallengeStatus) {
  const today = learningDay(now);
  const key = conversationKey('study-reminders-qualified-day');
  if (conversationStorage.getNumber(key) === today) return today;

  const serverIsToday = status?.progress.week.some(day => day.today && day.day === today);
  if (serverIsToday && status?.completed_today) recordLearningChallengeCompletion(today);
  const serverXp = serverIsToday ? status?.progress.today_xp ?? 0 : 0;
  const earned = Math.max(serverXp, readLearningXpDays()[today] ?? 0);
  if (readLearningChallengeCompletion() !== today || earned < (serverIsToday ? status?.progress.xp_goal ?? dailyXpGoal : dailyXpGoal)) {
    return undefined;
  }
  conversationStorage.set(key, today);
  return today;
}

async function finishAll(tasks: Promise<unknown>[]) {
  const settled = await Promise.allSettled(tasks);
  const failed = settled.find(result => result.status === 'rejected');
  if (failed) throw failed.reason;
}

async function reconcile(
  notifications: Notifications,
  pending: NotificationRequest[],
  userId: number | undefined,
  enabled = false,
  status?: ChallengeStatus,
  channelId = DEFAULT_CHANNEL_ID,
) {
  const ours = pending.filter(request => isStudyReminder(request.identifier));
  const now = new Date();
  const dates = enabled && userId && isActiveAccount(userId)
    ? upcomingStudyReminders(now, qualifiedStreakDay(now, status))
      .slice(0, Math.max(0, 64 - (pending.length - ours.length)))
    : [];
  // Replace notifications queued by a previous build so they pick up the new sound.
  const prefix = hasChime ? `${REMINDER_ID}:${channelId}:chime` : REMINDER_ID;
  const expected = new Map(dates.map(date => [`${prefix}:${userId}:${date.getTime()}`, date]));
  await finishAll(ours.filter(request => !expected.has(request.identifier))
    .map(request => notifications.cancelScheduledNotificationAsync(request.identifier)));

  const title = i18n.t('studyReminder.notificationTitle');
  const body = i18n.t('studyReminder.notificationBody');
  const existing = new Map(ours.map(request => [request.identifier, request.content]));
  if (!userId || !isActiveAccount(userId)) return;
  await finishAll([...expected].filter(([id]) => existing.get(id)?.title !== title || existing.get(id)?.body !== body)
    .map(([identifier, date]) => notifications.scheduleNotificationAsync({
      identifier,
      content: { title, body, sound: hasChime ? CHIME : 'default' },
      trigger: { type: notifications.SchedulableTriggerInputTypes.DATE, channelId, date },
    })));
}

export function refreshStudyReminders(userId: number, status?: ChallengeStatus) {
  return serializeUpdate(async () => {
    if (!isActiveAccount(userId)) return false;
    const notifications = await loadStudyNotifications();
    const pending = await notifications.getAllScheduledNotificationsAsync();
    if (!isActiveAccount(userId)) return false;
    const enabled = readReminderEnabled(userId, pending);
    const permission = await notifications.getPermissionsAsync();
    const allowed = canDeliver(notifications, permission);
    const channel = await reminderChannel(notifications, allowed && enabled);
    await reconcile(notifications, pending, userId, allowed && !channel.blocked && enabled, status, channel.id);
    return enabled;
  });
}

export function clearStudyReminderSchedule() {
  return serializeUpdate(async () => {
    if (conversationKey('') !== 'null:') return;
    const notifications = await loadStudyNotifications();
    const pending = await notifications.getAllScheduledNotificationsAsync();
    if (conversationKey('') === 'null:') await reconcile(notifications, pending, undefined);
  });
}

export function readStudyReminder(userId: number) {
  return serializeUpdate(async () => {
    const notifications = await loadStudyNotifications();
    const [pending, permission, channel] = await Promise.all([
      notifications.getAllScheduledNotificationsAsync(), notifications.getPermissionsAsync(), reminderChannel(notifications),
    ]);
    if (!isActiveAccount(userId)) throw new Error('Study reminder account changed');
    const enabled = readReminderEnabled(userId, pending);
    return {
      enabled,
      blocked: channel.blocked || (!canDeliver(notifications, permission) && (enabled || !permission.canAskAgain)),
    };
  });
}

export function updateStudyReminder(userId: number, enabled: boolean, status?: ChallengeStatus) {
  return serializeUpdate(async () => {
    if (!isActiveAccount(userId)) throw new Error('Study reminder account changed');
    const notifications = await loadStudyNotifications();
    const channel = await reminderChannel(notifications, enabled);
    if (enabled) {
      if (channel.blocked) return 'blocked';
      let permission = await notifications.getPermissionsAsync();
      if (!canDeliver(notifications, permission) && permission.canAskAgain) {
        permission = await notifications.requestPermissionsAsync({ ios: { allowAlert: true, allowSound: true } });
      }
      if (!canDeliver(notifications, permission)) return permission.canAskAgain ? 'permissionRequired' : 'blocked';
    }

    const pending = await notifications.getAllScheduledNotificationsAsync();
    if (!isActiveAccount(userId)) throw new Error('Study reminder account changed');
    const previous = readReminderEnabled(userId, pending);
    try {
      await reconcile(notifications, pending, userId, enabled, status, channel.id);
      if (!isActiveAccount(userId)) throw new Error('Study reminder account changed');
      writeReminderEnabled(userId, enabled);
    } catch (error) {
      try {
        const remaining = await notifications.getAllScheduledNotificationsAsync();
        await reconcile(notifications, remaining, userId, previous, status, channel.id);
      } catch {
        // The next refresh can recover the saved schedule.
      }
      throw error;
    }
    return 'updated';
  });
}
