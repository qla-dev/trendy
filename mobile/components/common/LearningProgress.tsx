import { useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { CalendarCheck, Layers, ListChecks, MessageCircle } from 'lucide-react-native';
import { useLanguage } from '@/context/LanguageContext';
import { activityXp, dailyXpGoal, learningDate, learningDay, learningDayFromDateString, levelForXp } from '@/lib/learningProgress';
import { useDailyChallenge } from '@/hooks/useDailyChallenge';
import { useLearningProgressSnapshot } from '@/hooks/useLearningProgressSnapshot';
import { useTheme } from '@/theme/ThemeProvider';
import { AppCard } from './AppCard';
import { StreakWeeks } from './StreakWeeks';

const activities = [
  { key: 'questions', icon: MessageCircle, tone: 'blue' },
  { key: 'answers', icon: ListChecks, tone: 'green' },
  { key: 'flashcards', icon: Layers, tone: 'indigo' },
] as const;

export function LearningProgress({ streakDay }: { streakDay?: string }) {
  const { t, language } = useLanguage();
  const { colors } = useTheme();
  const daily = useDailyChallenge();
  const server = daily.data?.progress;
  const progress = useLearningProgressSnapshot();
  const initialDay = learningDayFromDateString(streakDay);
  const [selectedDay, setSelectedDay] = useState(initialDay);
  const today = server?.week.find(day => day.today)?.day ?? learningDay(new Date());
  const day = selectedDay ?? today;
  const selectedDate = learningDate(day);
  const dayLabel = new Intl.DateTimeFormat(language, {
    day: 'numeric', month: 'short', year: selectedDate.getUTCFullYear() === learningDate(today).getUTCFullYear() ? undefined : 'numeric',
    timeZone: 'UTC',
  }).format(selectedDate);
  const localXp = progress.xpByDay[day];
  const serverXp = day === today ? server?.today_xp : server?.xp_by_day && (server.xp_by_day[day] ?? 0);
  const dayXp = Math.max(localXp ?? 0, serverXp ?? 0);
  const xpKnown = day >= today || localXp !== undefined || serverXp !== undefined;
  const activity = progress.activityByDay[day];
  const countsKnown = xpKnown && dayXp === (activity?.xp ?? 0);
  const challengeCompleted = day === today
    ? daily.data?.completed_today
    : daily.data?.history.some(attempt => attempt.day === selectedDate.toISOString().slice(0, 10));
  const challengeCount = challengeCompleted === undefined ? '—' : `${Number(challengeCompleted)}/1`;

  const xp = Math.max(server?.xp ?? 0, progress.xp);
  const { level, xpInLevel, levelGoal } = levelForXp(xp);

  function meter(label: string, value: number, goal: number, color: string) {
    const achieved = Math.min(value, goal);
    const fraction = achieved / goal;
    return (
      <View style={styles.meter} accessibilityRole="progressbar" accessibilityLabel={label} accessibilityValue={{ min: 0, max: goal, now: achieved }}>
        <View style={styles.line}>
          <Text style={[styles.body, { color: colors.text }]}>{label}</Text>
          <Text style={[styles.note, { color: colors.muted }]}>{value} / {goal} XP</Text>
        </View>
        <View style={[styles.track, { backgroundColor: colors.input }]}>
          <View style={[styles.fill, { backgroundColor: color, width: `${fraction * 100}%` }]} />
        </View>
      </View>
    );
  }

  return (
    <AppCard>
      <View style={styles.card}>
        <View style={styles.line}>
          <Text accessibilityRole="header" style={[styles.level, { color: colors.text }]}>{t('learning.level', { level })}</Text>
          <Text style={[styles.xp, { color: colors.blue }]}>{xp} XP</Text>
        </View>
        <StreakWeeks progress={server} today={today} initialDay={initialDay} selectedDay={day} onSelectDay={setSelectedDay} />
        {meter(t('learning.nextLevel'), xpInLevel, levelGoal, colors.blue)}
        {meter(`${t('learning.dailyGoal')} · ${dayLabel}`, dayXp, dailyXpGoal, colors.green)}
        <Text style={[styles.note, { color: colors.muted }]}>{t('challenge.status', {
          xp: Math.min(dailyXpGoal, dayXp), goal: dailyXpGoal,
          challenge: challengeCompleted === undefined
            ? `${t('challenge.title')} —`
            : t(challengeCompleted ? 'challenge.statusDone' : 'challenge.statusIncomplete'),
        })}</Text>

        <View style={[styles.activity, { borderColor: colors.separator }]}>
          <View style={styles.line}>
            <CalendarCheck size={17} color={colors.orange} />
            <Text style={[styles.body, styles.activityLabel, { color: colors.text }]}>{t('challenge.title')}</Text>
            <Text style={[styles.count, { color: colors.text }]}>{challengeCount}</Text>
          </View>
          <View style={[styles.activityDivider, { backgroundColor: colors.separator }]} />
          {activities.map(({ key, icon: Icon, tone }) => {
            const count = activity?.counts[key] ?? 0;
            return (
              <View key={key} style={styles.line}>
                <Icon size={17} color={colors[tone]} />
                <Text style={[styles.body, styles.activityLabel, { color: colors.text }]}>{t(`learning.${key}`)}</Text>
                <Text style={[styles.note, { color: colors.muted }]}>+{activityXp[key]} XP</Text>
                <Text style={[styles.count, { color: colors.text }]}>{countsKnown ? count : count ? `≥${count}` : '—'}</Text>
              </View>
            );
          })}
        </View>
      </View>
    </AppCard>
  );
}

const styles = StyleSheet.create({
  card: { gap: 13 },
  line: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 8 },
  level: { fontSize: 21, fontWeight: '800' },
  xp: { fontSize: 15, fontWeight: '800' },
  meter: { gap: 5 },
  body: { fontSize: 13, fontWeight: '600', flexShrink: 1 },
  note: { fontSize: 11, fontWeight: '600' },
  track: { height: 7, borderRadius: 4, overflow: 'hidden' },
  fill: { height: '100%', borderRadius: 4 },
  activity: { borderTopWidth: StyleSheet.hairlineWidth, paddingTop: 12, gap: 11 },
  activityDivider: { height: StyleSheet.hairlineWidth },
  activityLabel: { flex: 1 },
  count: { fontSize: 14, fontWeight: '800', minWidth: 27, textAlign: 'right', fontVariant: ['tabular-nums'] },
});
