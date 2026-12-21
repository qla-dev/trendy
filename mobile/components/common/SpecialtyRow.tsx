import { useEffect } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import Animated, { cancelAnimation, ReduceMotion, useAnimatedStyle, useSharedValue, withRepeat, withTiming } from 'react-native-reanimated';
import { Search } from 'lucide-react-native';
import { useLanguage } from '@/context/LanguageContext';
import { useTheme } from '@/theme/ThemeProvider';
import type { HandbookField } from '@/hooks/useHandbook';
import { useHorizontalSnap } from '@/hooks/useHorizontalSnap';
import { HandbookFieldIcon } from './HandbookFieldIcon';

const TONES = ['red', 'cyan', 'blue', 'indigo', 'green', 'orange'] as const;
const CARD_WIDTH = 104;
const CARD_GAP = 12;

/**
 * A field that looks like search but is a button: the screen that owns the real search is
 * elsewhere, and two live search boxes over the same data would be two states to keep in step.
 */
export function SpecialtySearchField({ placeholder, onPress }: {
  placeholder: string;
  onPress: () => void;
}) {
  const { colors } = useTheme();

  const styles = StyleSheet.create({
    search: {
      flexDirection: 'row', alignItems: 'center', gap: 10,
      backgroundColor: colors.card, borderRadius: 16,
      paddingHorizontal: 14, minHeight: 50,
    },
    label: { color: colors.muted, fontSize: 15 },
  });

  return (
    <Pressable
      onPress={onPress}
      accessibilityRole="button"
      accessibilityLabel={placeholder}
      style={({ pressed }) => [styles.search, { opacity: pressed ? 0.75 : 1 }]}
    >
      <Search size={18} color={colors.muted} />
      <Text style={styles.label}>{placeholder}</Text>
    </Pressable>
  );
}

/** The branches, as a row of cards that scrolls sideways. */
export function SpecialtyCards({ fields, gutter, loading = false, onSelect }: {
  fields: HandbookField[]; gutter: number; loading?: boolean; onSelect: (fieldId: string) => void;
}) {
  const { colors } = useTheme();
  const { t } = useLanguage();
  const opacity = useSharedValue(1);
  useEffect(() => {
    if (!loading) return;
    opacity.value = withRepeat(withTiming(0.65, { duration: 850 }), -1, true, undefined, ReduceMotion.System);
    return () => cancelAnimation(opacity);
  }, [loading, opacity]);
  const pulse = useAnimatedStyle(() => ({ opacity: opacity.value }));
  const snapping = useHorizontalSnap(CARD_WIDTH + CARD_GAP, gutter, !loading);

  const styles = StyleSheet.create({
    scroller: { marginHorizontal: -gutter },
    row: { gap: CARD_GAP, paddingVertical: 2, paddingHorizontal: gutter },
    card: {
      width: CARD_WIDTH, minHeight: 96, borderRadius: 18,
      backgroundColor: colors.card, alignItems: 'center', justifyContent: 'center',
      gap: 9, paddingHorizontal: 8, paddingVertical: 12,
    },
    label: { color: colors.text, fontSize: 12, fontWeight: '700', textAlign: 'center' },
    placeholderIcon: { width: 26, height: 26, borderRadius: 7, backgroundColor: colors.separator },
    placeholderLabel: { width: 60, height: 12, borderRadius: 4, backgroundColor: colors.separator },
  });

  return (
    // Horizontal rather than wrapped: the row is a shortcut, not the whole catalogue, and a
    // cut-off card at the edge is what tells people it scrolls.
    <ScrollView
      horizontal
      scrollEnabled={!loading}
      showsHorizontalScrollIndicator={false}
      accessible={loading || undefined}
      accessibilityLabel={loading ? t('handbook.title') : undefined}
      accessibilityState={loading ? { busy: true } : undefined}
      style={[styles.scroller, snapping.style]}
      contentContainerStyle={styles.row}
      {...snapping.props}
    >
      {loading ? [0, 1, 2, 3, 4, 5, 6].map(index => (
        <View key={index} style={styles.card}>
          <Animated.View style={[styles.placeholderIcon, pulse]} />
          <Animated.View style={[styles.placeholderLabel, pulse]} />
        </View>
      )) : fields.map((field, index) => {
        const tone = TONES[index % TONES.length];
        return (
          <Pressable
            key={field.id}
            onPress={() => onSelect(field.id)}
            accessibilityRole="button"
            accessibilityLabel={field.name}
            style={({ pressed }) => [styles.card, { opacity: pressed ? 0.75 : 1 }]}
          >
            <HandbookFieldIcon icon={field.icon} size={26} color={colors[tone]} />
            <Text style={styles.label} numberOfLines={2}>{field.name}</Text>
          </Pressable>
        );
      })}
    </ScrollView>
  );
}
