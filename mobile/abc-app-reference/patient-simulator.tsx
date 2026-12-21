import { useCallback, useEffect, useRef, useState } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { router, Stack, useLocalSearchParams } from 'expo-router';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { Shuffle } from 'lucide-react-native';
import * as Haptics from 'expo-haptics';
import { GlassPanel } from '@/components/common/GlassPanel';
import { HandbookFieldIcon } from '@/components/common/HandbookFieldIcon';
import { PatientPreferenceSheet } from '@/components/mark/PatientPreferenceSheet';
import { PatientPreferenceCards } from '@/components/mark/PatientPreferenceCards';
import { PatientStartOptions, type PatientStartMode } from '@/components/mark/PatientStartOptions';
import { PatientStartingView } from '@/components/mark/PatientStartingView';
import { useLanguage } from '@/context/LanguageContext';
import { useHandbook } from '@/hooks/useHandbook';
import type { CaseSetup, Difficulty } from '@/lib/caseGenerator';
import { caseTimerKey, DEFAULT_CASE_MINUTES, parseCaseMinutes } from '@/lib/caseTimer';
import { Mark } from '@/services/mark';
import { caseHintsKey, caseStartOptionKey, conversationKey, conversationStorage } from '@/stores/conversationStorage';
import { useTheme } from '@/theme/ThemeProvider';

export default function PatientSimulatorScreen() {
  const { colors } = useTheme();
  const { t } = useLanguage();
  const insets = useSafeAreaInsets();
  const title = t('skills.patient_simulator');
  const handbook = useHandbook();
  const specialties = [{ id: 'any', name: t('setup.randomize'), icon: null }, ...(handbook.data?.fields ?? [])];
  const { editedField, editedValue, editRevision } = useLocalSearchParams<{ editedField?: string; editedValue?: string; editRevision?: string }>();
  const [setup, setSetup] = useState<CaseSetup>({ difficulty: 'medium', specialty: 'any', gender: 'any', ageBand: '35-54' });
  const [editing, setEditing] = useState<'gender' | 'ageBand' | 'difficulty' | 'quick' | null>(null);
  const [hintsEnabled, setHintsEnabled] = useState(false);
  const [starting, setStarting] = useState(false);
  const [readyThread, setReadyThread] = useState<number | null>(null);
  const [minutes, setMinutes] = useState(DEFAULT_CASE_MINUTES);
  const startingRef = useRef(false);
  const mounted = useRef(false);
  const pendingEdit = useRef<string | null>(null);
  const [error, setError] = useState('');

  useEffect(() => {
    mounted.current = true;
    return () => { mounted.current = false; };
  }, []);

  useEffect(() => {
    if (readyThread === null) return;
    const transition = setTimeout(() => {
      router.replace({ pathname: '/mark', params: { conversationId: String(readyThread) } });
    }, 280);
    return () => clearTimeout(transition);
  }, [readyThread]);

  const start = useCallback(async (mode: PatientStartMode, difficulty: Difficulty, duration?: number) => {
    if (startingRef.current) return;
    startingRef.current = true;
    setStarting(true);
    setError('');
    try {
      const caseSetup = { ...setup, difficulty };
      const thread = await Mark.startConversation('patient_simulator', 'text', undefined, undefined, undefined, caseSetup);
      if (!mounted.current) return;
      if (duration !== undefined) conversationStorage.set(conversationKey(caseTimerKey(thread.id)), Date.now() + duration * 60_000);
      if (mode !== 'timer') conversationStorage.set(caseStartOptionKey(thread.id), mode === 'quick' ? mode : difficulty);
      if (hintsEnabled) conversationStorage.set(caseHintsKey(thread.id), true);
      setReadyThread(thread.id);
    } catch (e) {
      if (!mounted.current) return;
      setError((e as Error).message);
      startingRef.current = false;
      setStarting(false);
    }
  }, [hintsEnabled, setup]);

  useEffect(() => {
    if (!editRevision || pendingEdit.current !== editRevision) return;
    pendingEdit.current = null;
    if (editedField === 'timer') {
      const targetMinutes = parseCaseMinutes(editedValue);
      if (targetMinutes === undefined) return;
      setMinutes(targetMinutes);
      void start('timer', setup.difficulty, targetMinutes);
    }
  }, [editedField, editedValue, editRevision, setup.difficulty, start]);

  const openStartOptions = (field: PatientStartMode) => {
    void Haptics.selectionAsync();
    if (field !== 'timer') {
      setEditing(field);
      return;
    }
    const revision = String(Date.now());
    pendingEdit.current = revision;
    router.push({ pathname: '/patient-preference', params: { value: String(minutes), revision } });
  };

  if (starting) {
    return (
      <>
        <Stack.Screen options={{ title, headerShown: false }} />
        <PatientStartingView ready={readyThread !== null} />
      </>
    );
  }

  return (
    <View style={[styles.screen, { backgroundColor: colors.background }]}>
      <Stack.Screen options={{ title, headerShown: true }} />
      <ScrollView
        contentInsetAdjustmentBehavior="automatic"
        contentContainerStyle={[styles.content, { paddingBottom: insets.bottom + 24 }]}
        showsVerticalScrollIndicator={false}
      >
        <PatientPreferenceCards setup={setup} onEdit={setEditing} />

        <ScrollView horizontal showsHorizontalScrollIndicator={false} style={styles.chipScroll} contentContainerStyle={styles.chips}>
          {specialties.map(field => {
            const selected = setup.specialty === field.id;
            const tint = selected ? colors.blue : undefined;
            const foreground = selected ? '#FFF' : colors.text;
            return (
              <GlassPanel key={field.id} interactive radius={20} tintColor={tint} fallbackColor={tint}>
                <Pressable
                  accessibilityRole="button"
                  accessibilityState={{ selected }}
                  onPress={() => { void Haptics.selectionAsync(); setSetup(current => ({ ...current, specialty: field.id })); }}
                  style={styles.chip}
                >
                  {field.id === 'any' ? <Shuffle size={15} color={foreground} /> : <HandbookFieldIcon icon={field.icon} size={15} color={foreground} />}
                  <Text numberOfLines={1} style={[styles.chipText, { color: foreground }]}>{field.name}</Text>
                </Pressable>
              </GlassPanel>
            );
          })}
          {handbook.isPending ? [98, 112].map(width => (
            <View key={width} style={[styles.chipPlaceholder, { width, backgroundColor: colors.input }]} />
          )) : null}
          {handbook.isError && !handbook.data ? (
            <Pressable accessibilityRole="button" style={styles.chip} onPress={() => void handbook.refetch()}>
              <Text style={[styles.chipText, { color: colors.blue }]}>{t('common.retry')}</Text>
            </Pressable>
          ) : null}
        </ScrollView>

        {error ? <Text accessibilityRole="alert" style={[styles.feedback, { color: colors.red }]}>{error}</Text> : null}
        <PatientStartOptions
          hints={hintsEnabled}
          onHintsChange={setHintsEnabled}
          minutes={minutes}
          difficulty={setup.difficulty}
          starting={null}
          disabled={false}
          onOptions={openStartOptions}
          onStart={mode => void start(mode, mode === 'quick' ? 'medium' : setup.difficulty, mode === 'timer' ? minutes : undefined)}
        />
      </ScrollView>
      {editing ? (
        <PatientPreferenceSheet
          field={editing}
          setup={setup}
          onSave={patch => {
            if (editing === 'quick') {
              void start('quick', 'medium');
            } else {
              setSetup(current => ({ ...current, ...patch }));
              if (patch.difficulty) void start('difficulty', patch.difficulty);
            }
          }}
          onClose={() => setEditing(null)}
        />
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  screen: { flex: 1 },
  content: { alignSelf: 'center', width: '100%', maxWidth: 740, paddingHorizontal: 16, paddingTop: 4, gap: 12 },
  chipScroll: { marginHorizontal: -16 },
  chips: { gap: 8, paddingHorizontal: 16 },
  chip: { minHeight: 36, paddingHorizontal: 14, flexDirection: 'row', alignItems: 'center', gap: 6 },
  chipPlaceholder: { height: 36, borderRadius: 20 },
  chipText: { fontSize: 14, fontWeight: '600' },
  feedback: { fontSize: 14, paddingVertical: 8 },
});
