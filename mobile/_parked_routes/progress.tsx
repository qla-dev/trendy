import { ActivityIndicator, StyleSheet, Text, View } from 'react-native';
import { useRouter } from 'expo-router';
import { LinearGradient } from 'expo-linear-gradient';
import { CalendarCheck, ChartNoAxesCombined, ChevronLeft, ChevronRight, Flame, Layers, ListChecks, MessageCircle, Target } from 'lucide-react-native';
import { AppButton } from '@/components/common/AppButton';
import { AppCard } from '@/components/common/AppCard';
import { HandbookFieldIcon } from '@/components/common/HandbookFieldIcon';
import { SectionHeader } from '@/components/common/SectionHeader';
import { useStreakSheet } from '@/components/common/StreakSheet';
import { StackHeaderScrollView, StackScreenHeader } from '@/components/navigation/StackScreenHeader';
import { useLanguage } from '@/context/LanguageContext';
import { useDailyChallenge } from '@/hooks/useDailyChallenge';
import { useHandbook, type HandbookField } from '@/hooks/useHandbook';
import { useLearningProgressSnapshot } from '@/hooks/useLearningProgressSnapshot';
import { levelForXp } from '@/lib/learningProgress';
import { Progress, QuizHistory, Reviews } from '@/services/storage';
import { useTheme } from '@/theme/ThemeProvider';
import { createGlobalStyles } from '@/theme/styles';

export default function ProgressScreen() {
  const router = useRouter();
  const { t, language } = useLanguage();
  const { colors } = useTheme();
  const g = createGlobalStyles(colors);
  const handbook = useHandbook();
  const daily = useDailyChallenge();
  const openStreak = useStreakSheet();
  const local = useLearningProgressSnapshot();
  const xp = Math.max(daily.data?.progress.xp ?? 0, local.xp);
  const { level, xpInLevel, levelGoal } = levelForXp(xp);
  const numberFormat = new Intl.NumberFormat(language);
  const format = (value: number) => numberFormat.format(value);
  const accuracy = QuizHistory.accuracy(local.quizScore, daily.data?.quiz_score);
  const stored = Progress.all();
  const fieldLookup = new Map((handbook.data?.fields ?? []).map(field => [field.id, field]));
  const fields = new Map<string, { field: HandbookField; total: number; opened: number }>();
  for (const topic of handbook.data?.topics ?? []) {
    const field = fieldLookup.get(topic.fieldId) ?? { id: topic.fieldId, name: topic.category };
    const entry = fields.get(field.id) ?? { field, total: 0, opened: 0 };
    entry.total += 1;
    if ((stored[topic.id] ?? 0) > 0) entry.opened += 1;
    fields.set(field.id, entry);
  }

  const streak = daily.data?.progress.streak;
  const metrics = [
    { icon: Target, label: t('progress.accuracy'), value: accuracy === null ? '—' : `${format(accuracy)}%`, color: colors.blue },
    { icon: Layers, label: t('progress.reviews'), value: format(Reviews.count() + local.flashcardReviews), color: colors.indigo },
  ];
  const activities = [
    { icon: CalendarCheck, label: t('challenge.title'), value: daily.data ? `${Number(daily.data.completed_today)}/1` : '—', color: colors.orange },
    { icon: MessageCircle, label: t('learning.questions'), value: format(local.counts.questions), color: colors.blue },
    { icon: ListChecks, label: t('learning.answers'), value: format(local.counts.answers), color: colors.green },
    { icon: Layers, label: t('learning.flashcards'), value: format(local.counts.flashcards), color: colors.indigo },
  ];

  return (
    <StackHeaderScrollView style={g.screen} contentContainerStyle={g.headerScrollContent} showsVerticalScrollIndicator={false}>
      <StackScreenHeader
        title={t('progress.title')}
        left={{
          identifier: 'progress-back',
          sfSymbol: 'chevron.backward',
          accessibilityLabel: t('common.back'),
          icon: <ChevronLeft size={22} color={colors.blue} />,
          onPress: () => { if (router.canGoBack()) router.back(); else router.replace('/'); },
        }}
      />
      <LinearGradient colors={['#172955', '#111A33']} start={{ x: 0, y: 0 }} end={{ x: 1, y: 1 }} style={styles.hero}>
        <View style={styles.row}>
          <View style={styles.grow}>
            <Text accessibilityRole="header" style={styles.level}>{t('learning.level', { level })}</Text>
            <Text style={styles.totalXp}>{format(xp)} XP</Text>
          </View>
          <View style={styles.heroIcon}><ChartNoAxesCombined size={26} color="#B9CEFF" /></View>
        </View>
        <View accessibilityRole="progressbar" accessibilityLabel={t('learning.nextLevel')} accessibilityValue={{ min: 0, max: levelGoal, now: xpInLevel }} style={styles.meter}>
          <View style={styles.heroTrack}>
            <View style={[styles.fill, { width: `${(xpInLevel / levelGoal) * 100}%`, backgroundColor: '#9EBBFF' }]} />
          </View>
          <View style={styles.row}>
            <Text style={[styles.heroLabel, styles.grow]}>{t('learning.nextLevel')}</Text>
            <Text style={styles.heroLabel}>{format(xpInLevel)} / {format(levelGoal)} XP</Text>
          </View>
        </View>
      </LinearGradient>

      <AppCard onPress={openStreak}>
        <View style={styles.row}>
          <View style={[styles.icon, { backgroundColor: colors.orange + '22' }]}><Flame size={21} color={colors.orange} /></View>
          <View style={styles.grow}>
            <Text style={[styles.label, { color: colors.text }]}>{t('learning.streakTracker')}</Text>
            <Text style={[styles.note, { color: colors.secondaryText }]}>{streak === undefined ? '—' : t('home.streak', { count: streak })}</Text>
          </View>
          <ChevronRight size={17} color={colors.muted} />
        </View>
      </AppCard>

      <View style={styles.metrics}>
        {metrics.map(({ icon: Icon, label, value, color }) => (
          <AppCard key={label} style={styles.metric}>
            <View style={styles.row}>
              <View style={[styles.icon, { backgroundColor: color + '22' }]}><Icon size={21} color={color} /></View>
              <View style={styles.grow}>
                <Text style={[styles.label, { color: colors.text }]}>{value}</Text>
                <Text numberOfLines={1} adjustsFontSizeToFit style={[styles.note, { color: colors.secondaryText }]}>{label}</Text>
              </View>
            </View>
          </AppCard>
        ))}
      </View>

      <SectionHeader title={t('progress.activity')} />
      <AppCard>
        {activities.map(({ icon: Icon, label, value, color }, index) => (
          <View
            key={label}
            style={[
              styles.activity,
              index === 0 ? styles.firstActivity : { borderTopWidth: StyleSheet.hairlineWidth, borderColor: colors.separator },
              index === activities.length - 1 && styles.lastActivity,
            ]}
          >
            <View style={[styles.smallIcon, { backgroundColor: color + '22' }]}><Icon size={16} color={color} /></View>
            <Text style={[styles.label, styles.grow, { color: colors.text }]}>{label}</Text>
            <Text style={[styles.count, { color: colors.text }]}>{value}</Text>
          </View>
        ))}
      </AppCard>

      <SectionHeader title={t('progress.byCategory')} />
      {handbook.isPending ? <ActivityIndicator color={colors.blue} /> : handbook.isError && !handbook.data ? (
        <AppButton label={t('common.retry')} onPress={() => void handbook.refetch()} full />
      ) : (
        <AppCard style={styles.fields}>
          {fields.size === 0 ? <Text style={{ color: colors.secondaryText }}>{t('progress.noTopics')}</Text> : Array.from(fields.values(), entry => {
            const percent = Math.round(entry.opened / entry.total * 100);
            return (
              <View key={entry.field.id} style={styles.field}>
                <View style={styles.row}>
                  <View style={[styles.smallIcon, { backgroundColor: colors.blue + '22' }]}>
                    <HandbookFieldIcon icon={entry.field.icon} size={16} color={colors.blue} />
                  </View>
                  <View style={styles.grow}>
                    <Text style={[styles.label, { color: colors.text }]}>{entry.field.name}</Text>
                    <Text style={[styles.note, { color: colors.secondaryText }]}>
                      {t('progress.topicsOpened', { opened: format(entry.opened), total: format(entry.total) })}
                    </Text>
                  </View>
                  <Text style={[styles.count, { color: colors.blue }]}>{format(percent)}%</Text>
                </View>
                <View accessibilityRole="progressbar" accessibilityLabel={entry.field.name} accessibilityValue={{ min: 0, max: 100, now: percent }} style={[styles.fieldTrack, { backgroundColor: colors.input }]}>
                  <View style={[styles.fill, { width: `${percent}%`, backgroundColor: colors.blue }]} />
                </View>
              </View>
            );
          })}
        </AppCard>
      )}
    </StackHeaderScrollView>
  );
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  grow: { flex: 1 },
  hero: { padding: 20, borderRadius: 22, gap: 18 },
  heroIcon: { width: 53, height: 53, borderRadius: 16, alignItems: 'center', justifyContent: 'center', backgroundColor: '#FFFFFF1F' },
  level: { color: '#FFFFFF', fontSize: 28, fontWeight: '800' },
  totalXp: { color: '#C4D5FF', fontSize: 15, fontWeight: '700', marginTop: 3 },
  heroLabel: { color: '#DCE6FF', fontSize: 13, fontWeight: '600' },
  heroTrack: { height: 8, borderRadius: 4, backgroundColor: '#FFFFFF26' },
  meter: { gap: 7 },
  fill: { height: '100%', borderRadius: 4 },
  icon: { width: 39, height: 39, borderRadius: 12, alignItems: 'center', justifyContent: 'center' },
  smallIcon: { width: 31, height: 31, borderRadius: 9, alignItems: 'center', justifyContent: 'center' },
  label: { fontSize: 14, fontWeight: '600' },
  note: { fontSize: 12, marginTop: 2 },
  metrics: { flexDirection: 'row', flexWrap: 'wrap', gap: 12 },
  metric: { flexGrow: 1, flexBasis: '46%', minWidth: 156 },
  count: { fontSize: 14, fontWeight: '800', fontVariant: ['tabular-nums'] },
  activity: { flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 9 },
  firstActivity: { paddingTop: 0 },
  lastActivity: { paddingBottom: 0 },
  fields: { gap: 18 },
  field: { gap: 8 },
  fieldTrack: { height: 6, borderRadius: 3 },
});
