import { useState } from 'react';
import { Pressable, RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import { router, Stack, useLocalSearchParams } from 'expo-router';
import { ClipboardList, Layers, MessageSquare, Mic, Play, Sparkles } from 'lucide-react-native';
import * as Haptics from 'expo-haptics';
import { useTheme } from '@/theme/ThemeProvider';
import { catalogTopicTitle, skillName as localizedSkillName } from '@/i18n/catalogText';
import { useLanguage } from '@/context/LanguageContext';
import { createGlobalStyles } from '@/theme/styles';
import { AppCard } from '@/components/common/AppCard';
import { EmptyContent } from '@/components/common/EmptyContent';
import { Badge } from '@/components/common/Badge';
import { StudyHistorySkeleton } from '@/components/common/StudyHistorySkeleton';
import { useStudyHistory } from '@/hooks/useStudyHistory';
import { usePurchaseState } from '@/hooks/usePurchases';
import type { MarkConversation } from '@/services/mark';
import { formatDateLabel, localeFor, toDateString } from '@/lib/dateLabel';
import { isStudyKind, studyKindFromContext, studyKindLabels, studySetTarget, testModeLabels, testPlanFromContext, type StudyKind } from '@/lib/handbookStudy';

/**
 * Every thread Mark has held, newest first, and a way back into any of them.
 *
 * Re-reads on focus rather than once on mount: a consultation started, backed out of, and looked
 * for here a second later has to be in the list, and it was not there when this screen first ran.
 */
export default function HistoryScreen() {
  const { studyKind } = useLocalSearchParams<{ studyKind?: string }>();
  const kind = isStudyKind(studyKind) ? studyKind : undefined;
  return <HistoryList key={kind ?? 'all'} kind={kind} />;
}

function HistoryList({ kind }: { kind?: StudyKind }) {
  const { colors } = useTheme();
  const { t, language } = useLanguage();
  const g = createGlobalStyles(colors);

  const { data: threads, error, isPending, refetch } = useStudyHistory(kind);
  const { data: credits } = usePurchaseState();
  const [pullRefreshing, setPullRefreshing] = useState(false);
  const refreshFromPull = async () => {
    setPullRefreshing(true);
    try {
      await refetch({ cancelRefetch: false });
    } finally {
      setPullRefreshing(false);
    }
  };

  const open = (thread: MarkConversation, action: 'chat' | 'generate' | 'replay') => {
    router.push({
      pathname: action === 'replay' ? '/study-replay' : '/mark',
      params: {
        conversationId: String(thread.id),
        generateNext: action === 'generate' ? '1' : undefined,
        studyKind: action === 'replay' ? studyKindFromContext(thread.context) : undefined,
      },
    });
  };

  const styles = StyleSheet.create({
    row: { flexDirection: 'row', alignItems: 'center', gap: 11 },
    title: { color: colors.text, fontSize: 15, fontWeight: '700' },
    meta: { color: colors.muted, fontSize: 12.5, marginTop: 2 },
    error: { color: colors.red, fontSize: 13.5 },
    savedBody: { paddingHorizontal: 16, paddingTop: 16, paddingBottom: 12 },
    savedActions: { flexDirection: 'row', gap: 8, marginHorizontal: 16, paddingTop: 10, paddingBottom: 16, borderTopWidth: StyleSheet.hairlineWidth, borderColor: colors.separator },
    savedAction: { flex: 1, minHeight: 36, borderRadius: 10, backgroundColor: colors.input, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, paddingHorizontal: 8 },
    savedActionText: { color: colors.blue, fontSize: 12, fontWeight: '600', flexShrink: 1 },
  });

  return (
    <View style={g.screen}>
      <Stack.Screen options={{ title: t(kind === 'flashcards' ? 'quiz.myCards' : kind ? 'quiz.myQuizzes' : 'history.title') }} />
      {threads?.length === 0 && !error ? (
        <EmptyContent
          icon={kind === 'flashcards' ? Layers : kind ? ClipboardList : MessageSquare}
          title={t(kind ? 'quiz.emptySavedSets' : 'history.empty')}
        />
      ) : (
        <ScrollView
          contentInsetAdjustmentBehavior="automatic"
          contentContainerStyle={{ padding: 16, gap: 12 }}
          refreshControl={
            <RefreshControl
              refreshing={pullRefreshing}
              tintColor={colors.blue}
              onRefresh={() => void refreshFromPull()}
            />
          }
        >
          {error ? <Text style={styles.error}>{error.message}</Text> : null}

          {isPending ? [0, 1, 2, 3].map(index => <StudyHistorySkeleton key={index} />) : null}

          {threads?.map(thread => {
            const day = thread.last_message_at
              ? formatDateLabel(toDateString(new Date(thread.last_message_at)), t, localeFor(language))
              : null;
            const spoken = thread.modality === 'voice';
            const skillName = thread.patient ? t('skills.patient_simulator') : thread.skill ? localizedSkillName(t, thread.skill) : undefined;
            const title = thread.title && thread.title !== thread.skill?.name ? catalogTopicTitle(t, thread.title) : skillName;
            const format = studyKindFromContext(thread.context);
            const plan = testPlanFromContext(thread.context);
            const formatLabel = plan ? t(testModeLabels[plan.mode]) : format ? t(studyKindLabels[format]) : null;
            const count = thread.study_item_count;
            const target = studySetTarget(thread.context);
            const finished = count !== undefined && count >= target;
            const canGenerate = !finished && Boolean(format) && thread.skill?.supports_text !== false && (credits?.messages ?? 1) > 0;
            const cardAction = canGenerate ? 'generate' : finished ? 'replay' : 'chat';

            const row = (
                <View style={styles.row}>
                  {kind === 'flashcards' ? <Layers size={19} color={colors.blue} /> : kind ? <ClipboardList size={19} color={colors.blue} /> : spoken
                    ? <Mic size={19} color={colors.indigo} />
                    : <MessageSquare size={19} color={colors.blue} />}
                  <View style={{ flex: 1 }}>
                    <Text style={styles.title} numberOfLines={1}>
                      {thread.patient?.name ?? title ?? `#${thread.id}`}
                    </Text>
                    <Text style={styles.meta} numberOfLines={1}>
                      {[formatLabel ?? skillName, day, formatLabel ? null : thread.context].filter(Boolean).join(' · ')}
                    </Text>
                  </View>
                  {kind ? <View accessible accessibilityLabel={finished ? `${t('quiz.setFinished')} · ${count}/${target}` : undefined}>
                    <Badge label={`${count ?? '—'}/${target}`} tone={finished ? 'green' : 'muted'} />
                  </View>
                    : <Badge label={spoken ? t('setup.modeVoice') : t('setup.modeText')} tone={spoken ? 'indigo' : 'blue'} />}
                </View>
            );

            return (
              <AppCard key={thread.id} padded={!kind} onPress={kind ? undefined : () => open(thread, 'chat')}>
                {kind ? (
                  <Pressable accessibilityRole="button"
                    accessibilityHint={t(canGenerate ? 'quiz.continueGenerating' : finished ? 'quiz.replay' : 'quiz.openConversation')}
                    onPress={() => {
                      void Haptics.selectionAsync();
                      open(thread, cardAction);
                    }}
                    style={({ pressed }) => [styles.savedBody, pressed && { opacity: 0.65 }]}>
                    {row}
                  </Pressable>
                ) : row}
                {kind ? (
                  <View style={styles.savedActions}>
                    {[
                      { action: 'replay' as const, Icon: Play, label: t('quiz.replay') },
                      ...(canGenerate ? [{ action: 'generate' as const, Icon: Sparkles, label: t('quiz.continueGenerating') }] : []),
                    ].map(action => (
                      <Pressable key={action.label} accessibilityRole="button" style={styles.savedAction}
                        onPress={() => {
                          void Haptics.selectionAsync();
                          open(thread, action.action);
                        }}>
                        <action.Icon size={15} color={colors.blue} />
                        <Text style={styles.savedActionText}>{action.label}</Text>
                      </Pressable>
                    ))}
                  </View>
                ) : null}
              </AppCard>
            );
          })}
        </ScrollView>
      )}
    </View>
  );
}
