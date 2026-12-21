import { useEffect, useRef, useState } from 'react';
import { Alert, AppState, Linking, Text } from 'react-native';
import { useQueryClient } from '@tanstack/react-query';
import { Bell } from 'lucide-react-native';
import { useAuth } from '@/context/AuthContext';
import { useLanguage } from '@/context/LanguageContext';
import { useTheme } from '@/theme/ThemeProvider';
import { dailyStatusQuery } from '@/hooks/useDailyChallenge';
import { STUDY_REMINDER_HOURS } from '@/lib/studyReminderSchedule';
import { readStudyReminder, studyRemindersSupported, updateStudyReminder } from '@/services/studyReminders';
import { AppButton } from './AppButton';
import { AppCard } from './AppCard';
import { List } from './List';
import { SettingsRow, SettingsSwitch } from './Rows';
import { SectionHeader } from './SectionHeader';

type ReminderStatus = Awaited<ReturnType<typeof readStudyReminder>>;
const REMINDER_TIMES = STUDY_REMINDER_HOURS.map(hour => `${String(hour).padStart(2, '0')}:00`).join(' · ');

export function StudyReminderSettings() {
  const { t } = useLanguage();
  const { colors } = useTheme();
  const { user } = useAuth();
  const userId = user?.id;
  const client = useQueryClient();
  const [status, setStatus] = useState<ReminderStatus | 'unavailable' | null>(null);
  const [busy, setBusy] = useState(false);
  const updating = useRef(false);
  const statusRevision = useRef(0);

  useEffect(() => {
    if (!studyRemindersSupported || !userId) return;

    let mounted = true;
    const refresh = async () => {
      if (updating.current) return;
      const revision = ++statusRevision.current;
      try {
        const next = await readStudyReminder(userId);
        if (mounted && revision === statusRevision.current) setStatus(next);
      } catch {
        if (mounted && revision === statusRevision.current) setStatus('unavailable');
      }
    };
    void refresh();
    const subscription = AppState.addEventListener('change', state => {
      if (state === 'active') void refresh();
    });
    return () => {
      mounted = false;
      subscription.remove();
    };
  }, [userId]);

  if (!status || !userId) return null;
  const title = t('studyReminder.title');
  const icon = <Bell size={18} color={colors.muted} />;
  if (status === 'unavailable') {
    return (
      <>
        <SectionHeader title={title} />
        <AppCard><Text style={{ color: colors.muted }}>{t('studyReminder.unavailable')}</Text></AppCard>
      </>
    );
  }

  const openSettings = () => {
    void Linking.openSettings().catch(() => Alert.alert(title, t('studyReminder.settingsFailed')));
  };

  const update = async (active: boolean) => {
    if (updating.current) return;
    updating.current = true;
    statusRevision.current++;
    setBusy(true);
    try {
      const result = await updateStudyReminder(userId, active, client.getQueryData(dailyStatusQuery.queryKey));
      if (result === 'updated') {
        setStatus({ enabled: active, blocked: !active && status.blocked });
      } else if (result === 'blocked') {
        setStatus({ ...status, blocked: true });
      } else {
        Alert.alert(title, t('studyReminder.permissionRetry'));
      }
    } catch {
      Alert.alert(title, t('studyReminder.updateFailed'));
    } finally {
      updating.current = false;
      setBusy(false);
    }
  };

  return (
    <>
      <SectionHeader title={title} />
      <List>
        <SettingsRow
          label={t('studyReminder.daily')}
          description={REMINDER_TIMES}
          leading={icon}
          trailing={<SettingsSwitch
            accessibilityLabel={t('studyReminder.daily')}
            value={status.enabled}
            disabled={busy || (status.blocked && !status.enabled)}
            onValueChange={active => void update(active)}
          />}
          last
        />
      </List>
      {status.blocked && (
        <AppCard style={{ gap: 12 }}>
          <Text style={{ color: colors.muted }}>{t('studyReminder.permissionRequired')}</Text>
          <AppButton label={t('studyReminder.openSettings')} tone="secondary" onPress={openSettings} full />
        </AppCard>
      )}
    </>
  );
}
