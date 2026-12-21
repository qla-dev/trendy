import { useCallback, useEffect, useRef, useState } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { router, Stack, useLocalSearchParams } from 'expo-router';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import Animated, { cancelAnimation, ReduceMotion, useAnimatedStyle, useSharedValue, withRepeat, withTiming } from 'react-native-reanimated';
import { ChevronRight, ClipboardList } from 'lucide-react-native';
import * as Haptics from 'expo-haptics';
import { AppButton } from '@/components/common/AppButton';
import { GlassPanel } from '@/components/common/GlassPanel';
import { catalogTextByValue } from '@/i18n/catalogText';
import { useLanguage } from '@/context/LanguageContext';
import { randomAgeBand, type Difficulty } from '@/lib/caseGenerator';
import { caseTimerKey, DEFAULT_CASE_MINUTES, parseCaseMinutes } from '@/lib/caseTimer';
import { Practice, type PracticeScenario } from '@/services/practice';
import { caseHintsKey, caseStartOptionKey, conversationKey, conversationStorage } from '@/stores/conversationStorage';
import { useTheme } from '@/theme/ThemeProvider';
import { PatientPreferenceCards, type PatientPreferences } from './PatientPreferenceCards';
import { PatientPreferenceSheet } from './PatientPreferenceSheet';
import { PatientStartOptions, type PatientStartMode } from './PatientStartOptions';
import { PracticeScenarioSheet } from './PracticeScenarioSheet';

export function PracticeSetup({ workflowId }: { workflowId?: number }) {
  const { colors } = useTheme();
  const { t } = useLanguage();
  const { bottom } = useSafeAreaInsets();
  const { editedValue, editRevision } = useLocalSearchParams<{ editedValue?: string; editRevision?: string }>();
  const [patient, setPatient] = useState<PatientPreferences>({ gender: 'any', ageBand: '35-54' });
  const [editing, setEditing] = useState<keyof PatientPreferences | 'quick' | 'difficulty' | 'scenarios' | null>(null);
  const [scenarios, setScenarios] = useState<PracticeScenario[]>([]);
  const [selection, setSelection] = useState<number[] | null>(null);
  const [loading, setLoading] = useState(true);
  const [retry, setRetry] = useState(0);
  const [hints, setHints] = useState(false);
  const [minutes, setMinutes] = useState(DEFAULT_CASE_MINUTES);
  const [difficulty, setDifficulty] = useState<Difficulty>('medium');
  const [starting, setStarting] = useState<PatientStartMode | null>(null);
  const startingRef = useRef(false);
  const pendingTimer = useRef<string | null>(null);
  const [error, setError] = useState<{ message: string; retry: boolean } | null>(null);

  useEffect(() => {
    let active = true;
    setLoading(true);
    setError(null);
    void Practice.scenarios(workflowId).then(
      result => { if (active) setScenarios(result); },
      failure => { if (active) setError({ message: (failure as Error).message, retry: true }); },
    ).finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, [workflowId, retry]);

  const selectedScenarios = scenarios.filter(scenario => selection === null || selection.includes(scenario.id));
  const summary = selectedScenarios.length === 1
    ? catalogTextByValue(t, 'practiceScenarioNames', selectedScenarios[0].name)
    : t('practice.selected', { selected: selectedScenarios.length, total: scenarios.length });

  const start = useCallback(async (mode: PatientStartMode, level: Difficulty, duration?: number) => {
    if (startingRef.current || loading) return;
    const scenarioIds = scenarios.filter(scenario => selection === null || selection.includes(scenario.id)).map(scenario => scenario.id);
    if (!scenarioIds.length) return;
    startingRef.current = true;
    setStarting(mode);
    setError(null);
    try {
      const ageBand = patient.ageBand === 'any' ? randomAgeBand() : patient.ageBand;
      const conversation = await Practice.start({ workflowId, gender: patient.gender, ageBand, scenarioIds, difficulty: level });
      if (duration !== undefined) conversationStorage.set(conversationKey(caseTimerKey(conversation.id)), Date.now() + duration * 60_000);
      if (mode !== 'timer') conversationStorage.set(caseStartOptionKey(conversation.id), mode === 'quick' ? mode : level);
      if (hints) conversationStorage.set(caseHintsKey(conversation.id), true);
      router.push({ pathname: '/practice', params: { conversationId: String(conversation.id) } });
    } catch (e) {
      setError({ message: (e as Error).message, retry: false });
    } finally {
      startingRef.current = false;
      setStarting(null);
    }
  }, [hints, loading, patient, scenarios, selection, workflowId]);

  useEffect(() => {
    if (!editRevision || pendingTimer.current !== editRevision) return;
    pendingTimer.current = null;
    const duration = parseCaseMinutes(editedValue);
    if (duration === undefined) return;
    setMinutes(duration);
    void start('timer', difficulty, duration);
  }, [difficulty, editedValue, editRevision, start]);

  const openStartOptions = (mode: PatientStartMode) => {
    void Haptics.selectionAsync();
    if (mode !== 'timer') {
      setEditing(mode);
      return;
    }
    const revision = String(Date.now());
    pendingTimer.current = revision;
    router.push({ pathname: '/patient-preference', params: {
      value: String(minutes), revision, target: 'practice', workflowId: workflowId ? String(workflowId) : undefined,
    } });
  };

  return (
    <View style={[styles.screen, { backgroundColor: colors.background }]}>
      <Stack.Screen options={{ title: t('ai.practiceTitle') }} />
      <ScrollView contentInsetAdjustmentBehavior="automatic" contentContainerStyle={[styles.content, { paddingBottom: bottom + 24 }]} showsVerticalScrollIndicator={false}>
        <PatientPreferenceCards setup={patient} disabled={starting !== null} onEdit={setEditing} />
        {loading ? <ScenarioSkeleton /> : (
          <GlassPanel interactive={scenarios.length > 0} radius={16}>
            <Pressable
              accessibilityRole="button"
              accessibilityLabel={`${t('practice.scenarios')}, ${summary}`}
              disabled={starting !== null || scenarios.length === 0}
              onPress={() => { void Haptics.selectionAsync(); setEditing('scenarios'); }}
              style={({ pressed }) => [styles.scenarioRow, { opacity: pressed ? 0.65 : 1 }]}
            >
              <ClipboardList size={23} color={colors.indigo} />
              <View style={styles.scenarioText}>
                <Text style={[styles.label, { color: colors.muted }]}>{t('practice.scenarios')}</Text>
                <Text numberOfLines={2} style={[styles.value, { color: colors.text }]}>{summary}</Text>
              </View>
              <ChevronRight size={18} color={colors.muted} />
            </Pressable>
          </GlassPanel>
        )}
        {error ? (
          <>
            <Text accessibilityRole="alert" style={{ color: colors.red }}>{error.message}</Text>
            {error.retry ? <AppButton label={t('common.retry')} tone="secondary" full onPress={() => setRetry(value => value + 1)} /> : null}
          </>
        ) : !loading && scenarios.length === 0 ? (
          <Text style={{ color: colors.secondaryText }}>{t('practice.noScenarios')}</Text>
        ) : null}
        <PatientStartOptions
          hints={hints}
          onHintsChange={setHints}
          minutes={minutes}
          difficulty={difficulty}
          starting={starting}
          disabled={loading || starting !== null || selectedScenarios.length === 0}
          onOptions={openStartOptions}
          onStart={mode => void start(mode, mode === 'quick' ? 'medium' : difficulty, mode === 'timer' ? minutes : undefined)}
        />
      </ScrollView>
      {editing === 'scenarios' ? (
        <PracticeScenarioSheet scenarios={scenarios} selectedIds={selectedScenarios.map(scenario => scenario.id)} onSave={setSelection} onClose={() => setEditing(null)} />
      ) : editing ? (
        <PatientPreferenceSheet
          field={editing}
          setup={{ ...patient, difficulty }}
          onSave={patch => {
            if (editing === 'quick') void start('quick', 'medium');
            else if (patch.difficulty) {
              setDifficulty(patch.difficulty);
              void start('difficulty', patch.difficulty);
            } else setPatient(current => ({ ...current, ...patch }));
          }}
          onClose={() => setEditing(null)}
        />
      ) : null}
    </View>
  );
}

function ScenarioSkeleton() {
  const { colors } = useTheme();
  const { t } = useLanguage();
  const opacity = useSharedValue(1);
  useEffect(() => {
    opacity.value = withRepeat(withTiming(0.65, { duration: 850 }), -1, true, undefined, ReduceMotion.System);
    return () => cancelAnimation(opacity);
  }, [opacity]);
  const pulse = useAnimatedStyle(() => ({ opacity: opacity.value }));
  const placeholder = { backgroundColor: colors.separator };
  return (
    <GlassPanel radius={16}>
      <Animated.View accessible accessibilityLabel={t('practice.scenarios')} accessibilityState={{ busy: true }} style={[styles.scenarioRow, pulse]}>
        <View style={[styles.skeletonIcon, placeholder]} />
        <View style={[styles.scenarioText, styles.skeletonText]}>
          <View style={[styles.skeletonLabel, placeholder]} />
          <View style={[styles.skeletonValue, placeholder]} />
        </View>
      </Animated.View>
    </GlassPanel>
  );
}

const styles = StyleSheet.create({
  screen: { flex: 1 },
  content: { alignSelf: 'center', width: '100%', maxWidth: 740, paddingHorizontal: 16, paddingTop: 4, gap: 12 },
  scenarioRow: { flexDirection: 'row', alignItems: 'center', gap: 12, minHeight: 62, paddingHorizontal: 12, paddingVertical: 9 },
  scenarioText: { flex: 1, minWidth: 0 },
  label: { fontSize: 12 },
  value: { fontSize: 16, fontWeight: '700' },
  skeletonIcon: { width: 23, height: 23, borderRadius: 6 },
  skeletonText: { gap: 5 },
  skeletonLabel: { width: 68, height: 10, borderRadius: 4 },
  skeletonValue: { width: 106, height: 14, borderRadius: 4 },
});
