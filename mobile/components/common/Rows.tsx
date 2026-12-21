import { ReactNode } from 'react';
import { Platform, Pressable, StyleSheet, Switch, Text, View, type PressableProps, type SwitchProps, type ViewStyle } from 'react-native';
import * as Haptics from 'expo-haptics';
import { SymbolView } from 'expo-symbols';
import { Check, ChevronRight } from 'lucide-react-native';
import { useTheme } from '@/theme/ThemeProvider';
import { playClickSound } from '@/lib/sound';
import { useLanguage } from '@/context/LanguageContext';

/** A togglable row: a checkbox that fills the width, for settings and multi-select lists. */
export function CheckRow({ label, description, checked, onToggle, last }: {
  label: string; description?: string; checked: boolean; onToggle: () => void; last?: boolean;
}) {
  const { colors } = useTheme();
  const styles = StyleSheet.create({
    row: { flexDirection: 'row', alignItems: 'center', gap: 12, paddingVertical: 13, paddingHorizontal: 14 },
    box: {
      width: 22, height: 22, borderRadius: 7, alignItems: 'center', justifyContent: 'center',
      borderWidth: 1.5,
      borderColor: checked ? colors.blue : colors.separator,
      backgroundColor: checked ? colors.blue : 'transparent',
    },
    label: { color: colors.text, fontSize: 15, fontWeight: '600' },
    description: { color: colors.muted, fontSize: 12.5, lineHeight: 17, marginTop: 2 },
    divider: { height: StyleSheet.hairlineWidth, backgroundColor: colors.separator, marginLeft: 48 },
  });
  return (
    <>
      <Pressable
        accessibilityRole="checkbox"
        accessibilityState={{ checked }}
        onPress={() => { void Haptics.selectionAsync(); onToggle(); }}
        style={({ pressed }) => [styles.row, { opacity: pressed ? 0.6 : 1 }]}
      >
        <View style={styles.box}>{checked ? <Check size={14} color="#FFFFFF" strokeWidth={3} /> : null}</View>
        <View style={{ flex: 1 }}>
          <Text style={styles.label}>{label}</Text>
          {description ? <Text style={styles.description}>{description}</Text> : null}
        </View>
      </Pressable>
      {last ? null : <View style={styles.divider} />}
    </>
  );
}

export function SettingsRow({ label, labelColor, description, leading, tileStyle, trailing, badge, onPress, disabled, accessibilityRole = 'button', accessibilityState, last }: {
  label: string;
  labelColor?: string;
  description?: string;
  leading: ReactNode;
  tileStyle?: ViewStyle;
  trailing?: ReactNode;
  badge?: { label: string; tone?: 'blue' | 'green' };
  onPress?: () => void;
  disabled?: boolean;
  accessibilityRole?: PressableProps['accessibilityRole'];
  accessibilityState?: PressableProps['accessibilityState'];
  last?: boolean;
}) {
  const { colors } = useTheme();
  const styles = StyleSheet.create({
    row: { flexDirection: 'row', alignItems: 'center', gap: 12, paddingVertical: 13, paddingStart: 14, paddingEnd: 16, minHeight: 56 },
    tile: { width: 36, height: 36, borderRadius: 10, alignItems: 'center', justifyContent: 'center', backgroundColor: colors.input },
    body: { flex: 1, minWidth: 0 },
    label: { color: labelColor ?? colors.text, fontSize: 15, fontWeight: '600' },
    description: { color: colors.muted, fontSize: 12.5, marginTop: 1 },
    pill: { minHeight: 24, paddingHorizontal: 9, borderRadius: 12, justifyContent: 'center' },
    pillText: { fontSize: 11.5, fontWeight: '700' },
    divider: { height: StyleSheet.hairlineWidth, backgroundColor: colors.separator, marginLeft: 62 },
  });
  const tint = colors[badge?.tone ?? 'blue'];
  const content = (
    <>
      <View style={[styles.tile, tileStyle]}>{leading}</View>
      <View style={styles.body}>
        <Text style={styles.label}>{label}</Text>
        {description ? <Text style={styles.description} numberOfLines={1}>{description}</Text> : null}
      </View>
      {badge ? (
        <View style={[styles.pill, { backgroundColor: tint + '22' }]}>
          <Text style={[styles.pillText, { color: tint }]}>{badge.label}</Text>
        </View>
      ) : trailing ? <View style={settingsTrailing}>{trailing}</View> : null}
    </>
  );
  return (
    <>
      {onPress ? (
        <Pressable
          accessibilityRole={accessibilityRole}
          accessibilityState={accessibilityState}
          disabled={disabled}
          onPress={() => { void Haptics.selectionAsync(); onPress(); }}
          style={({ pressed }) => [styles.row, { opacity: pressed ? 0.65 : 1 }]}
        >
          {content}
        </Pressable>
      ) : <View style={styles.row}>{content}</View>}
      {last ? null : <View style={styles.divider} />}
    </>
  );
}

export function OptionRow({ label, leading, selected, onSelect, last }: {
  label: string; leading: ReactNode; selected: boolean; onSelect: () => void; last?: boolean;
}) {
  const { t } = useLanguage();
  return (
    <SettingsRow
      label={label}
      leading={leading}
      badge={selected ? { label: t('settings.selected'), tone: 'green' } : undefined}
      accessibilityRole="radio"
      accessibilityState={{ checked: selected }}
      onPress={() => { void playClickSound(); onSelect(); }}
      last={last}
    />
  );
}

const settingsTrailing: ViewStyle = { flexShrink: 0, alignItems: 'flex-end', justifyContent: 'center' };

export function SettingsSwitch(props: Pick<SwitchProps, 'accessibilityLabel' | 'disabled' | 'onValueChange' | 'value'>) {
  const { colors } = useTheme();
  return <Switch {...props} trackColor={{ true: colors.blue, false: colors.input }} ios_backgroundColor={colors.input} />;
}

export function SettingsChevron() {
  const { colors } = useTheme();
  if (Platform.OS === 'ios') {
    return <SymbolView name="chevron.right" size={12} tintColor={colors.muted} />;
  }
  return <ChevronRight size={12} color={colors.muted} style={settingsChevronFallback} />;
}

// Line up the visible SVG stroke with the edge of the native accessory frame.
const settingsChevronFallback: ViewStyle = { marginEnd: -4 };

/** A category chip. Colour is derived from the name so a category keeps its colour everywhere. */
export function CategoryChip({ category }: { category: string }) {
  const { colors, resolvedMode } = useTheme();
  const palette = [colors.blue, colors.indigo, colors.green, colors.orange, colors.cyan, colors.red];
  // A cheap stable hash: the same category must not change colour between screens or renders.
  const hash = Array.from(category).reduce((total, character) => total + character.charCodeAt(0), 0);
  const tint = palette[hash % palette.length];
  return (
    <View style={{
      paddingHorizontal: 9, paddingVertical: 4, borderRadius: 999,
      backgroundColor: tint + (resolvedMode === 'dark' ? '2E' : '1F'), alignSelf: 'flex-start',
    }}>
      <Text style={{ color: tint, fontSize: 11, fontWeight: '800' }}>{category}</Text>
    </View>
  );
}
