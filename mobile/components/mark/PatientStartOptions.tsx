import { ActivityIndicator, Pressable, StyleSheet, Switch, Text, View } from 'react-native';
import { CircleCheck, Lightbulb, Play, Timer, Zap, type LucideIcon } from 'lucide-react-native';
import * as Haptics from 'expo-haptics';
import { GlassPanel } from '@/components/common/GlassPanel';
import { useLanguage } from '@/context/LanguageContext';
import type { Difficulty } from '@/lib/caseGenerator';
import { useTheme } from '@/theme/ThemeProvider';

export type PatientStartMode = 'quick' | 'timer' | 'difficulty';

export function PatientStartOptions({ hints, onHintsChange, minutes, difficulty, starting, disabled, onOptions, onStart }: {
  hints: boolean;
  onHintsChange: (value: boolean) => void;
  minutes: number;
  difficulty: Difficulty;
  starting: PatientStartMode | null;
  disabled: boolean;
  onOptions: (mode: PatientStartMode) => void;
  onStart: (mode: PatientStartMode) => void;
}) {
  const { colors } = useTheme();
  const { t } = useLanguage();
  const cards = [
    { mode: 'quick', Icon: CircleCheck, label: t('setup.quickStart'), color: colors.green, value: t('setup.quickStartHint') },
    { mode: 'timer', Icon: Timer, label: t('setup.timer'), color: colors.orange, value: `${minutes} ${t('common.minutes')}` },
    { mode: 'difficulty', Icon: Zap, label: t('setup.difficulty'), color: colors.blue, value: t(`setup.${difficulty}`) },
  ] as const;

  return (
    <>
      <View style={[styles.row, styles.hintsRow, { backgroundColor: colors.card }]}>
        <Lightbulb size={30} color={colors.blue} />
        <View style={styles.text}>
          <Text style={[styles.label, { color: colors.text }]}>{t('setup.hints')}</Text>
          <Text style={[styles.value, { color: colors.secondaryText }]}>{t(hints ? 'setup.guided' : 'setup.unguided')}</Text>
        </View>
        <View style={styles.endControl}>
          <Switch
            accessibilityLabel={t('setup.hints')}
            value={hints}
            disabled={starting !== null}
            trackColor={{ false: colors.input, true: colors.blue }}
            onValueChange={value => { void Haptics.selectionAsync(); onHintsChange(value); }}
          />
        </View>
      </View>
      {cards.map(({ mode, Icon, label, color, value }) => (
        <PatientStartCard
          key={mode}
          icon={Icon}
          label={label}
          detail={value}
          tint={color}
          busy={starting === mode}
          disabled={disabled}
          dimmed={disabled && !starting}
          onOptions={() => onOptions(mode)}
          onPress={() => {
            void Haptics.selectionAsync();
            onStart(mode);
          }}
        />
      ))}
    </>
  );
}

export function PatientStartCard({ icon: Icon, label, detail, singleLineDetail, tint, busy, disabled, dimmed, onOptions, onPress }: {
  icon: LucideIcon;
  label: string;
  detail: string;
  singleLineDetail?: boolean;
  tint: string;
  busy: boolean;
  disabled: boolean;
  dimmed?: boolean;
  onOptions?: () => void;
  onPress: () => void;
}) {
  const { colors } = useTheme();
  const { t } = useLanguage();
  const body = (
    <>
      <Icon size={30} color={tint} />
      <View style={styles.text}>
        <Text style={[styles.label, { color: colors.text }]}>{label}</Text>
        <Text numberOfLines={singleLineDetail ? 1 : undefined} adjustsFontSizeToFit={singleLineDetail} style={[styles.value, { color: tint }]}>{detail}</Text>
      </View>
    </>
  );
  const play = (
    <View pointerEvents="none" style={styles.endControl}>
      <GlassPanel radius={28} tintColor={tint} fallbackColor={tint} style={styles.endControl}>
        {busy ? <ActivityIndicator color="#FFF" /> : <Play size={23} color="#FFF" fill="#FFF" />}
      </GlassPanel>
    </View>
  );
  const surface = { backgroundColor: tint + '29', opacity: dimmed ? 0.5 : 1 };

  if (onOptions) {
    return (
      <View style={[styles.row, styles.split, surface]}>
        <Pressable
          accessibilityRole="button"
          accessibilityLabel={`${label}, ${detail}`}
          accessibilityState={{ disabled }}
          disabled={disabled}
          onPress={onOptions}
          style={({ pressed }) => [styles.optionsArea, pressed && styles.pressed]}
        >
          {body}
        </Pressable>
        <Pressable
          accessibilityRole="button"
          accessibilityLabel={`${t('setup.start')}, ${label}`}
          accessibilityState={{ disabled, busy }}
          disabled={disabled}
          onPress={onPress}
          style={({ pressed }) => pressed && styles.pressed}
        >
          {play}
        </Pressable>
      </View>
    );
  }

  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={`${label}, ${detail}`}
      accessibilityState={{ disabled, busy }}
      disabled={disabled}
      onPress={onPress}
      style={({ pressed }) => [styles.row, surface, pressed && styles.pressed]}
    >
      {body}
      {play}
    </Pressable>
  );
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', alignItems: 'center', gap: 12, padding: 16, borderRadius: 24 },
  split: { padding: 0, paddingRight: 16, gap: 0 },
  optionsArea: { flex: 1, minHeight: 88, padding: 16, paddingRight: 12, flexDirection: 'row', alignItems: 'center', gap: 12 },
  pressed: { opacity: 0.7 },
  hintsRow: { paddingRight: 28 },
  text: { flex: 1 },
  label: { fontSize: 20, fontWeight: '700' },
  value: { fontSize: 16, fontWeight: '600', marginTop: 2 },
  endControl: { height: 56, width: 56, flexShrink: 0, alignItems: 'center', justifyContent: 'center' },
});
