import { useCallback, useRef, useState } from 'react';
import { ActivityIndicator, StyleSheet, Text, View } from 'react-native';
import { router, Stack, useFocusEffect, useLocalSearchParams } from 'expo-router';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { ChevronRight, CircleHelp, Sparkles, TriangleAlert } from 'lucide-react-native';
import { AppButton } from '@/components/common/AppButton';
import { AppCard } from '@/components/common/AppCard';
import { Badge } from '@/components/common/Badge';
import { BottomScrollEdge, BottomScrollEdgeProvider, useBottomScrollEdgeRef } from '@/components/common/BottomScrollEdge';
import { List } from '@/components/common/List';
import { SettingsRow } from '@/components/common/Rows';
import { SectionHeader } from '@/components/common/SectionHeader';
import { TriageScenarioIcon } from '@/components/common/TriageScenarioIcon';
import { MarkAIAdvisory } from '@/components/mark/MarkAIAdvisory';
import { StackHeaderScrollView } from '@/components/navigation/StackScreenHeader';
import { useLanguage } from '@/context/LanguageContext';
import { useTriageScenarios } from '@/hooks/useTriageScenarios';
import { Mark } from '@/services/mark';
import { useTheme } from '@/theme/ThemeProvider';
import { createGlobalStyles } from '@/theme/styles';

export default function TriageScenarioScreen() {
  return <BottomScrollEdgeProvider><TriageScenarioDetail /></BottomScrollEdgeProvider>;
}

function TriageScenarioDetail() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const { t } = useLanguage();
  const { colors } = useTheme();
  const { bottom } = useSafeAreaInsets();
  const scrollEdgeRef = useBottomScrollEdgeRef();
  const [footerHeight, setFooterHeight] = useState(0);
  const g = createGlobalStyles(colors);
  const catalog = useTriageScenarios();
  const scenario = catalog.data?.find(item => item.id === id);
  const startingRef = useRef(false);
  const [starting, setStarting] = useState(false);
  const [error, setError] = useState<string>();
  const focusSession = useRef(0);
  useFocusEffect(useCallback(() => () => { focusSession.current++; }, []));

  const startPractice = async (question?: string) => {
    if (!scenario || startingRef.current) return;
    const session = focusSession.current;
    startingRef.current = true;
    setStarting(true);
    setError(undefined);
    try {
      const thread = await Mark.startConversation('study_buddy', 'text', scenario.complaintName.slice(0, 120));
      if (session !== focusSession.current) return;
      const seed = t(question ? 'triage.practiceQuestionPrompt' : 'triage.practicePrompt', {
        complaint: scenario.complaintName,
        description: scenario.description,
        question,
      });
      router.push({ pathname: '/mark', params: { conversationId: String(thread.id), seed, triage: '1' } });
    } catch (failure) {
      if (session === focusSession.current) setError(failure instanceof Error ? failure.message : t('triage.practiceFailed'));
    } finally {
      startingRef.current = false;
      setStarting(false);
    }
  };

  return (
    <View style={g.screen}>
      <Stack.Screen options={{ title: t('triage.title') }} />
      <StackHeaderScrollView
        ref={scrollEdgeRef}
        style={g.screen}
        contentContainerStyle={[g.headerScrollContent, scenario && { paddingBottom: footerHeight + 12 }]}
        contentInset={scenario ? { bottom: 0 } : undefined}
      >
        {scenario ? (
          <>
            <View style={[styles.hero, { backgroundColor: colors.blue + '12', borderColor: colors.blue + '28' }]}>
              <View style={styles.heroTop}>
                <View style={[styles.icon, { backgroundColor: colors.blue + '20' }]}>
                  <TriageScenarioIcon name={scenario.iconName} size={30} color={colors.blue} />
                </View>
                {scenario.redFlags.length > 0 && (
                  <View>
                    <Badge label={t('triage.flagCount', { count: scenario.redFlags.length })} tone="red" />
                  </View>
                )}
              </View>
              <Text accessibilityRole="header" style={g.title}>{scenario.complaintName}</Text>
              <Text style={[styles.body, { color: colors.secondaryText }]}>{scenario.description}</Text>
            </View>

            {scenario.typicalCases ? (
              <>
                <SectionHeader title={t('triage.typicalCases')} />
                <AppCard>
                  <Text style={[styles.body, { color: colors.text }]}>{scenario.typicalCases}</Text>
                </AppCard>
              </>
            ) : null}

            {scenario.basicQuestions.length > 0 && (
              <>
                <SectionHeader title={t('triage.basicQuestions')} />
                <List>
                  {scenario.basicQuestions.map((question, index) => (
                    <SettingsRow
                      key={question.id}
                      label={question.question}
                      leading={<CircleHelp size={18} color={colors.blue} />}
                      tileStyle={{ backgroundColor: colors.blue + '18' }}
                      trailing={<ChevronRight size={16} color={colors.muted} />}
                      onPress={() => void startPractice(question.question)}
                      last={index === scenario.basicQuestions.length - 1}
                    />
                  ))}
                </List>
              </>
            )}

            {scenario.redFlags.length > 0 && (
              <>
                <SectionHeader title={t('triage.redFlags')} />
                <View style={styles.flags}>
                  {scenario.redFlags.map(flag => (
                    <View key={flag.id} style={[styles.flag, { backgroundColor: colors.red + '12', borderColor: colors.red + '2A' }]}>
                      <TriangleAlert size={19} color={colors.red} />
                      <View style={styles.grow}>
                        <Text style={[styles.question, { color: colors.text }]}>{flag.question}</Text>
                        <Text style={[styles.body, { color: colors.secondaryText }]}>{flag.warning}</Text>
                      </View>
                    </View>
                  ))}
                </View>
              </>
            )}

            <MarkAIAdvisory />
          </>
        ) : catalog.isFetching ? (
          <ActivityIndicator color={colors.blue} />
        ) : catalog.isError ? (
          <>
            <Text accessibilityRole="alert" style={{ color: colors.red }}>{t('triage.loadFailed')}</Text>
            <AppButton label={t('common.retry')} tone="secondary" full onPress={() => void catalog.refetch()} />
          </>
        ) : (
          <Text style={g.subtitle}>{t('triage.scenarioUnavailable')}</Text>
        )}
      </StackHeaderScrollView>
      {scenario && (
        <BottomScrollEdge
          pointerEvents="box-none"
          style={[styles.footer, { paddingBottom: Math.max(bottom, 12) + 5 }]}
          onLayout={event => setFooterHeight(event.nativeEvent.layout.height)}
        >
          {error && <Text accessibilityRole="alert" style={{ color: colors.red }}>{error}</Text>}
          <AppButton
            label={t('triage.practice')}
            icon={<Sparkles size={18} color="#FFF" />}
            loading={starting}
            onPress={() => void startPractice()}
            full glass rounded
          />
        </BottomScrollEdge>
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  hero: { borderRadius: 24, borderWidth: StyleSheet.hairlineWidth, padding: 20, gap: 10 },
  heroTop: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 12, marginBottom: 4 },
  icon: { width: 57, height: 57, borderRadius: 17, alignItems: 'center', justifyContent: 'center' },
  grow: { flex: 1, minWidth: 0 },
  body: { fontSize: 14, lineHeight: 21 },
  flags: { gap: 8 },
  flag: { flexDirection: 'row', alignItems: 'flex-start', gap: 10, padding: 13, borderRadius: 14, borderWidth: StyleSheet.hairlineWidth },
  question: { fontSize: 15, lineHeight: 20, fontWeight: '700', marginBottom: 3 },
  footer: { position: 'absolute', bottom: 0, left: 0, right: 0, paddingHorizontal: 16, paddingTop: 8, gap: 8 },
});
