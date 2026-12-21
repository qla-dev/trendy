import { useCallback, useEffect, useState } from 'react';
import { ActivityIndicator, ScrollView, StyleSheet, Text, View } from 'react-native';
import { router, Stack, useLocalSearchParams, useFocusEffect } from 'expo-router';
import {
  MessageCircle, CheckCircle, XCircle, AlertTriangle, Award, RefreshCw,
} from 'lucide-react-native';
import * as Haptics from 'expo-haptics';
import { Practice, type Attempt } from '@/services/practice';
import { useTheme } from '@/theme/ThemeProvider';
import { useLanguage } from '@/context/LanguageContext';
import { AppCard } from '@/components/common/AppCard';
import { AppButton } from '@/components/common/AppButton';
import { BottomScrollEdgeProvider } from '@/components/common/BottomScrollEdge';
import { SectionHeader } from '@/components/common/SectionHeader';
import { PracticeSetup } from '@/components/mark/PracticeSetup';
import { PracticeWorkflowList } from '@/components/mark/PracticeWorkflowList';
import { CaseTimer } from '@/components/mark/CaseTimer';
import { caseTimerKey } from '@/lib/caseTimer';
import { conversationKey, conversationStorage } from '@/stores/conversationStorage';
import { createGlobalStyles } from '@/theme/styles';

const SECTION_LABELS: Record<string, string> = {
  strengths: 'practice.strengths',
  improvements: 'practice.improvements',
  critical_errors: 'practice.criticalErrors',
};

const SECTION_COLORS: Record<string, (c: any) => string> = {
  strengths: (c) => c.green,
  improvements: (c) => c.orange,
  critical_errors: (c) => c.red,
};

export default function PracticeScreen() {
  const { conversationId, workflowId, setup } = useLocalSearchParams<{ conversationId?: string; workflowId?: string; setup?: string }>();
  const id = Number(conversationId);
  if (id) return <PracticeEncounter key={id} id={id} />;
  if (workflowId || setup === '1') return <PracticeSetup key={workflowId ?? 'all'} workflowId={Number(workflowId) || undefined} />;

  return (
    <BottomScrollEdgeProvider>
      <PracticeWorkflowList />
    </BottomScrollEdgeProvider>
  );
}

function PracticeEncounter({ id }: { id: number }) {
  const { colors } = useTheme();
  const { t } = useLanguage();
  const g = createGlobalStyles(colors);
  const [attempt, setAttempt] = useState<Attempt | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  const refresh = useCallback(async () => {
    try {
      setAttempt(await Practice.attempt(id));
      setError('');
    } catch (e) {
      setError((e as Error).message);
    }
  }, [id]);

  useFocusEffect(useCallback(() => { void refresh(); }, [refresh]));

  useEffect(() => {
    if (attempt?.status !== 'evaluating') return;
    const timer = setInterval(() => void refresh(), 3000);
    return () => clearInterval(timer);
  }, [attempt?.status, refresh]);

  const run = async (task: () => Promise<unknown>) => {
    setBusy(true);
    setError('');
    try { await task(); }
    catch (e) { setError((e as Error).message); }
    finally { setBusy(false); }
  };

  const finish = () =>
    run(async () => { await Practice.finish(id); await refresh(); });

  const report = attempt?.report;
  const timerEndsAt = conversationStorage.getNumber(conversationKey(caseTimerKey(id)));

  return (
    <View style={g.screen}>
      <Stack.Screen options={{ title: t('ai.practiceTitle') }} />
      <ScrollView
        contentInsetAdjustmentBehavior="automatic"
        contentContainerStyle={g.headerScrollContent}
        showsVerticalScrollIndicator={false}
      >

        {error ? (
          <AppCard>
            <View style={s.errorRow}>
              <AlertTriangle size={18} color={colors.red} />
              <Text style={[s.errorText, { color: colors.red }]}>{error}</Text>
            </View>
            <AppButton label={t('common.retry')} tone="danger" onPress={() => void refresh()} full />
          </AppCard>
        ) : null}

        {/* ── Active attempt ─────────────────────────────────── */}
        {attempt ? (
          <>
            <AppCard>
              <Text style={[s.briefText, { color: colors.text }]}>{attempt.brief}</Text>
            </AppCard>

            {attempt.status === 'active' ? (
              <>
                {timerEndsAt ? <CaseTimer endsAt={timerEndsAt} /> : null}
                <AppButton
                  label={t('practice.openConversation')}
                  icon={<MessageCircle size={18} color="#FFF" />}
                  onPress={() => {
                    void Haptics.selectionAsync();
                    router.push({ pathname: '/mark', params: { conversationId: String(id), practice: '1' } });
                  }}
                  full
                />
                <AppButton
                  label={t(busy ? 'sim.finishingPractice' : 'sim.finishAndReview')}
                  tone="dark"
                  icon={busy ? <ActivityIndicator size="small" /> : <CheckCircle size={18} color={colors.text} />}
                  disabled={busy}
                  onPress={() => void finish()}
                  full
                />
              </>
            ) : null}

            {attempt.status === 'evaluating' ? (
              <AppCard>
                <View style={s.evaluatingRow}>
                  <ActivityIndicator color={colors.blue} />
                  <Text style={[s.evaluatingText, { color: colors.muted }]}>{t('practice.preparingFeedback')}</Text>
                </View>
              </AppCard>
            ) : null}

            {attempt.status === 'evaluation_failed' ? (
              <AppCard>
                <View style={s.errorRow}>
                  <XCircle size={18} color={colors.red} />
                  <Text style={[s.errorText, { color: colors.red }]}>
                    {t('practice.feedbackFailed')}
                  </Text>
                </View>
                <View style={{ marginTop: 10 }}>
                  <AppButton
                    label={t('practice.retryEvaluation')}
                    tone="danger"
                    icon={<RefreshCw size={16} color={colors.red} />}
                    disabled={busy}
                    onPress={() => void finish()}
                    full
                  />
                </View>
              </AppCard>
            ) : null}
          </>
        ) : null}

        {/* ── Report / debrief ───────────────────────────────── */}
        {report ? (
          <>
            <AppCard>
              <View style={s.scoreHeader}>
                <View style={[s.scoreIcon, { backgroundColor: colors.green + '18' }]}>
                  <Award size={24} color={colors.green} />
                </View>
                <Text style={[s.scoreTitle, { color: colors.text }]}>
                  {t(report.provisional ? 'practice.provisional' : 'practice.feedback')}
                </Text>
                {report.score !== null && (
                  <View style={[s.scoreBadge, { backgroundColor: colors.blue + '18' }]}>
                    <Text style={[s.scoreValue, { color: colors.blue }]}>{report.score}/100</Text>
                  </View>
                )}
              </View>
              <Text style={[s.summaryText, { color: colors.text }]}>{report.summary}</Text>
            </AppCard>

            {(['strengths', 'improvements', 'critical_errors'] as const).map(key =>
              report[key].length ? (
                <View key={key}>
                  <SectionHeader title={t(SECTION_LABELS[key])} />
                  <AppCard>
                    {report[key].map((item, i) => (
                      <View key={i} style={s.bulletRow}>
                        <View style={[s.bulletDot, { backgroundColor: SECTION_COLORS[key](colors) }]} />
                        <Text style={[s.bulletText, { color: colors.text }]}>{item}</Text>
                      </View>
                    ))}
                  </AppCard>
                </View>
              ) : null,
            )}

            {report.criteria.length > 0 && <SectionHeader title={t('practice.criteria')} />}
            {report.criteria.map((c, i) => (
              <AppCard key={i}>
                <View style={s.criteriaHeader}>
                  <Text style={[s.criteriaTitle, { color: colors.text }]}>{c.text}</Text>
                  <View style={[s.statusBadge, {
                    backgroundColor: c.status === 'met' ? colors.green + '18'
                      : c.status === 'not_met' ? colors.red + '18'
                      : colors.orange + '18',
                  }]}>
                    <Text style={[s.statusText, {
                      color: c.status === 'met' ? colors.green
                        : c.status === 'not_met' ? colors.red
                        : colors.orange,
                    }]}>
                      {t(c.status === 'met' ? 'practice.criterionMet' : c.status === 'not_met' ? 'practice.criterionNotMet' : 'practice.criterionPartial')}
                    </Text>
                  </View>
                </View>
                <Text style={[s.criteriaFeedback, { color: colors.muted }]}>{c.feedback}</Text>
                {c.excerpts?.map((quote, q) => (
                  <View key={q} style={[s.quoteBox, { backgroundColor: colors.input }]}>
                    <Text style={[s.quoteRole, { color: colors.secondaryText }]}>{quote.role === 'user' ? t('practice.learner') : quote.role === 'assistant' ? t('practice.simulator') : quote.role}</Text>
                    <Text style={[s.quoteText, { color: colors.text }]}>"{quote.text}"</Text>
                  </View>
                ))}
              </AppCard>
            ))}

            <AppButton
              label={t('practice.evidence')}
              tone="secondary"
              icon={<MessageCircle size={16} color={colors.text} />}
              onPress={() => router.push({ pathname: '/mark', params: { conversationId: String(id) } })}
              full
            />
            <AppButton
              label={t('practice.anotherCase')}
              icon={<RefreshCw size={16} color="#FFF" />}
              onPress={() => router.push('/practice')}
              full
            />
          </>
        ) : null}
      </ScrollView>
    </View>
  );
}

const s = StyleSheet.create({
  errorRow: { flexDirection: 'row', alignItems: 'center', gap: 10, marginBottom: 8 },
  errorText: { fontSize: 14, fontWeight: '600', flex: 1 },
  briefText: { fontSize: 16, lineHeight: 24 },
  evaluatingRow: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  evaluatingText: { fontSize: 14, fontWeight: '600' },
  scoreHeader: { alignItems: 'center', gap: 8, paddingBottom: 12 },
  scoreIcon: { width: 48, height: 48, borderRadius: 16, alignItems: 'center', justifyContent: 'center' },
  scoreTitle: { fontSize: 18, fontWeight: '800' },
  scoreBadge: { paddingHorizontal: 12, paddingVertical: 4, borderRadius: 10 },
  scoreValue: { fontSize: 16, fontWeight: '800' },
  summaryText: { fontSize: 14, lineHeight: 21 },
  bulletRow: { flexDirection: 'row', alignItems: 'flex-start', gap: 10, paddingVertical: 5 },
  bulletDot: { width: 7, height: 7, borderRadius: 3.5, marginTop: 6 },
  bulletText: { fontSize: 14, lineHeight: 20, flex: 1 },
  criteriaHeader: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8, marginBottom: 6 },
  criteriaTitle: { fontSize: 15, fontWeight: '700', flex: 1 },
  statusBadge: { paddingHorizontal: 10, paddingVertical: 3, borderRadius: 8 },
  statusText: { fontSize: 11, fontWeight: '800', textTransform: 'uppercase' },
  criteriaFeedback: { fontSize: 13, lineHeight: 19 },
  quoteBox: { marginTop: 8, padding: 12, borderRadius: 12 },
  quoteRole: { fontSize: 11, fontWeight: '700', textTransform: 'uppercase', marginBottom: 2 },
  quoteText: { fontSize: 13, lineHeight: 19, fontStyle: 'italic' },
});
