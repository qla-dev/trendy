import { useEffect } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import * as Haptics from 'expo-haptics';
import Animated, {
  cancelAnimation, Easing, useAnimatedStyle, useReducedMotion, useSharedValue, withRepeat, withTiming,
} from 'react-native-reanimated';
import { ArrowUpRight, ChartNoAxesCombined, ClipboardList, Factory, Sparkles, Truck, UsersRound } from 'lucide-react-native';
import { useTheme } from '@/theme/ThemeProvider';
import type { SaraSuggestion } from '@/services/enalog';
import { saraSuggestions } from '@/lib/saraSuggestions';

const icons = [ClipboardList, Truck, UsersRound, Factory, ChartNoAxesCombined];

function SaraMark() {
  const { colors } = useTheme();
  const reducedMotion = useReducedMotion();
  const pulse = useSharedValue(0);
  const breath = useSharedValue(0);
  useEffect(() => {
    if (reducedMotion) return;
    pulse.value = withRepeat(withTiming(1, { duration: 1800 }), -1);
    breath.value = withRepeat(withTiming(1, { duration: 1400, easing: Easing.inOut(Easing.sin) }), -1, true);
    return () => {
      cancelAnimation(pulse);
      cancelAnimation(breath);
    };
  }, [pulse, breath, reducedMotion]);

  const halo = useAnimatedStyle(() => ({
    opacity: 0.4 * (1 - pulse.value),
    transform: [{ scale: 1 + pulse.value * 0.7 }],
  }));
  const glyph = useAnimatedStyle(() => ({
    transform: [{ scale: 0.94 + breath.value * 0.1 }, { rotate: `${(breath.value - 0.5) * 12}deg` }],
  }));
  return (
    <View style={styles.mark} accessible={false} importantForAccessibility="no-hide-descendants">
      <Animated.View style={[styles.halo, { borderColor: colors.blue }, halo]} />
      <View style={[styles.disc, { backgroundColor: colors.card }]}>
        <Animated.View style={glyph}><Sparkles size={32} color={colors.blue} /></Animated.View>
      </View>
    </View>
  );
}

export function SaraSuggestions({ suggestions, onSelect, disabled, initial = false }: {
  suggestions?: SaraSuggestion[];
  onSelect: (prompt: string) => void;
  disabled: boolean;
  initial?: boolean;
}) {
  const { colors } = useTheme();
  const choices = saraSuggestions(suggestions);
  const pills = choices.map(({ label, prompt }, index) => {
    const Icon = suggestions?.length ? ArrowUpRight : icons[index] ?? Sparkles;
    return (
      <Pressable key={prompt} accessibilityRole="button" accessibilityHint={prompt} disabled={disabled}
        onPress={() => { void Haptics.selectionAsync(); onSelect(prompt); }}
        style={({ pressed }) => [styles.pill, { backgroundColor: colors.card, opacity: disabled ? 0.6 : pressed ? 0.7 : 1 }]}>
        <Icon size={15} color={colors.blue} />
        <Text style={[styles.label, { color: colors.text }]}>{label}</Text>
      </Pressable>
    );
  });
  if (initial) {
    return (
      <View style={styles.welcome}>
        <SaraMark />
        <View style={styles.choices}>{pills}</View>
      </View>
    );
  }
  return (
    <ScrollView horizontal showsHorizontalScrollIndicator={false} keyboardShouldPersistTaps="handled"
      contentContainerStyle={styles.followUps}>
      {pills}
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  welcome: { alignItems: 'center', gap: 24, maxWidth: 400, alignSelf: 'center', width: '100%' },
  mark: { width: 96, height: 96, alignItems: 'center', justifyContent: 'center' },
  halo: { position: 'absolute', width: 72, height: 72, borderRadius: 36, borderWidth: 2 },
  disc: { width: 64, height: 64, borderRadius: 32, alignItems: 'center', justifyContent: 'center' },
  choices: { flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'center', gap: 8, alignSelf: 'stretch' },
  followUps: { gap: 8, paddingHorizontal: 12, paddingTop: 4 },
  pill: { minHeight: 36, paddingHorizontal: 12, paddingVertical: 8, borderRadius: 24, flexDirection: 'row', gap: 6, alignItems: 'center' },
  label: { fontSize: 12, fontWeight: '500', flexShrink: 1 },
});
