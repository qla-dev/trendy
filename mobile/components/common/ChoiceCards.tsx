import { useRef } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, useWindowDimensions, View, type ScrollViewInstance } from 'react-native';
import { ScrollView as GestureScrollView } from 'react-native-gesture-handler';
import Animated, { LinearTransition, ReduceMotion, useReducedMotion } from 'react-native-reanimated';
import * as Haptics from 'expo-haptics';
import { Check } from 'lucide-react-native';
import { useHorizontalSnap } from '@/hooks/useHorizontalSnap';
import { useTheme } from '@/theme/ThemeProvider';

export type Choice<T extends string> = {
  value: T;
  label: string;
  hint?: string;
  icon: (props: { size: number; color: string }) => React.ReactNode;
  tone?: 'blue' | 'indigo' | 'green' | 'orange' | 'red' | 'cyan';
};

const CARD_GAP = 10;
const selectionTransition = LinearTransition.duration(240).reduceMotion(ReduceMotion.System);

/**
 * A row of choice cards that scrolls sideways.
 *
 * The setups used segmented controls, which are fine for two or three words and wrong for a
 * choice you want someone to look at: every option read the same, and nothing about "Ispitni
 * režim" versus "Slabe tačke" was visible until you had read both. Each option gets an icon, a
 * colour and room for a line of explanation instead.
 */
export function ChoiceCards<T extends string>({ options, value, getChecked, onChange, inBottomSheet = false, snap = inBottomSheet, horizontalPadding, singleLineLabels = false, ellipsizeLabel = false, selectedFirst = false }: {
  options: Choice<T>[];
  onChange: (value: T) => void;
  inBottomSheet?: boolean;
  snap?: boolean;
  horizontalPadding?: number;
  singleLineLabels?: boolean;
  // Keep the label to a single line and cut it with an ellipsis, rather than shrinking it to fit.
  ellipsizeLabel?: boolean;
  selectedFirst?: boolean;
} & ({ value: T; getChecked?: never } | { value?: never; getChecked: (value: T) => boolean })) {
  const { colors } = useTheme();
  const reduceMotion = useReducedMotion();
  const HorizontalScrollView = inBottomSheet ? GestureScrollView : ScrollView;
  const { fontScale } = useWindowDimensions();
  const cardWidth = singleLineLabels ? 160 * Math.max(1, fontScale) : 132;
  const snapping = useHorizontalSnap(cardWidth + CARD_GAP, horizontalPadding, snap);
  const scroller = useRef<Pick<ScrollViewInstance, 'scrollTo'> | null>(null);

  const styles = StyleSheet.create({
    scroller: { flexGrow: 0 },
    row: { gap: CARD_GAP, paddingVertical: 2, paddingLeft: horizontalPadding ?? 0, paddingRight: horizontalPadding ?? 4 },
    card: {
      width: cardWidth, minHeight: 112, borderRadius: 18, padding: 12,
      backgroundColor: colors.card, gap: 7, justifyContent: 'flex-start',
      // The ring is kept in the layout and only coloured in when the card is chosen: a border
      // that appears on selection would nudge everything beside it by a point.
      borderWidth: 1, borderColor: 'transparent',
    },
    iconWrap: { width: 34, height: 34, borderRadius: 11, alignItems: 'center', justifyContent: 'center' },
    label: { color: colors.text, fontSize: 13.5, fontWeight: '700' },
    hint: { color: colors.muted, fontSize: 11.5, lineHeight: 15 },
    // The selected card says so twice — a tinted border and a tick — because on a dark screen a
    // border alone is easy to miss at a glance.
    tick: { position: 'absolute', top: 10, right: 10 },
  });

  const activeOption = selectedFirst ? options.find(option => option.value === value) : undefined;
  const orderedOptions = activeOption ? [activeOption, ...options.filter(option => option !== activeOption)] : options;
  const cards = orderedOptions.map(option => {
    const tint = colors[option.tone ?? 'blue'];
    const selected = getChecked ? getChecked(option.value) : option.value === value;

    const card = (
      <Pressable
        key={option.value}
        onPress={() => {
          void Haptics.selectionAsync();
          onChange(option.value);
          if (selectedFirst) {
            snapping.resetOffset();
            scroller.current?.scrollTo({ x: 0, animated: !reduceMotion });
          }
        }}
        accessibilityRole={getChecked ? 'checkbox' : 'radio'}
        accessibilityState={{ checked: selected }}
        accessibilityLabel={option.label}
        accessibilityHint={option.hint?.replace(/\n/g, ' ')}
        style={({ pressed }) => [
          styles.card,
          selected && { borderColor: tint, backgroundColor: tint + '1A' },
          { opacity: pressed ? 0.75 : 1 },
        ]}
      >
        <View style={[styles.iconWrap, { backgroundColor: tint + '22' }]}>
          {option.icon({ size: 19, color: tint })}
        </View>
        <Text style={styles.label} numberOfLines={ellipsizeLabel || singleLineLabels ? 1 : 2} adjustsFontSizeToFit={singleLineLabels && !ellipsizeLabel} ellipsizeMode="tail">{option.label}</Text>
        {option.hint ? <Text style={styles.hint} numberOfLines={2}>{option.hint}</Text> : null}
        {selected ? <Check size={15} color={tint} style={styles.tick} /> : null}
      </Pressable>
    );
    return selectedFirst ? (
      <Animated.View key={option.value} layout={selectionTransition}>{card}</Animated.View>
    ) : card;
  });

  return (
    <HorizontalScrollView
      ref={node => { scroller.current = node; }}
      horizontal
      showsHorizontalScrollIndicator={false}
      style={[styles.scroller, snapping.style]}
      contentContainerStyle={styles.row}
      {...snapping.props}
    >
      {cards}
    </HorizontalScrollView>
  );
}
