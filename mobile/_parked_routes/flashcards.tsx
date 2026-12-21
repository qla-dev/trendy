import { useContext, useMemo, useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { Stack } from 'expo-router';
import { HeaderHeightContext } from 'expo-router/build/react-navigation/elements/Header/HeaderHeightContext';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { CheckCircle2 } from 'lucide-react-native';
import { useTheme } from '@/theme/ThemeProvider';
import { useLanguage } from '@/context/LanguageContext';
import { createGlobalStyles } from '@/theme/styles';
import { FlashcardFlipCard } from '@/components/common/FlashcardFlipCard';
import { AppButton } from '@/components/common/AppButton';
import { EmptyState } from '@/components/common/EmptyState';
import { Badge } from '@/components/common/Badge';
import { FLASHCARDS_DATA } from '@/data/flashcardsData';
import { fromStored, review, toStored, newState, type ReviewState } from '@/lib/scheduler';
import { Reviews, Streak } from '@/services/storage';
import { useLiquidGlassActive } from '@/lib/nativeTabBarPreference';

export default function FlashcardsScreen() {
  const { bottom } = useSafeAreaInsets();
  const glass = useLiquidGlassActive();
  const headerHeight = useContext(HeaderHeightContext) ?? 0;
  const { colors } = useTheme();
  const { t } = useLanguage();
  const g = createGlobalStyles(colors);

  // The queue is whatever is due right now, computed once on entry. Recomputing it after each
  // review would pull a just-rated card back in the moment its interval is under a minute.
  const queue = useMemo(
    () => FLASHCARDS_DATA.filter(card => Reviews.isDue(card.id)),
    []
  );

  const [index, setIndex] = useState(0);
  const [flipped, setFlipped] = useState(false);
  const [seenAnswer, setSeenAnswer] = useState(false);

  const card = queue[index];

  // Each card resumes from its saved schedule, so a card seen three times is not treated as new.
  const state: ReviewState = useMemo(() => {
    if (!card) return newState();
    const saved = Reviews.get(card.id);
    return saved ? fromStored(saved) : newState();
  }, [card]);

  const styles = StyleSheet.create({
    body: { paddingHorizontal: 16, paddingTop: (glass ? headerHeight : 0) + 16, paddingBottom: Math.max(bottom, 12), gap: 16 },
    meta: { flexDirection: 'row', alignItems: 'center', gap: 8 },
    counter: { color: colors.muted, fontSize: 12.5, fontWeight: '700', marginLeft: 'auto' },
  });

  if (!card) {
    return (
      <View style={g.screen}>
        <Stack.Screen options={{ title: t('flashcards.title') }} />
        <EmptyState
          icon={<CheckCircle2 size={38} color={colors.green} />}
          title={t('flashcards.allDone')}
          body={t('flashcards.allDoneBody')}
        />
      </View>
    );
  }

  const nextCard = () => {
    if (!seenAnswer) return;
    Reviews.save(toStored(card.id, review(state, 'good'), 'good'));
    Streak.touch();
    setFlipped(false);
    setSeenAnswer(false);
    setIndex(index + 1);
  };

  return (
    <View style={[g.screen, styles.body]}>
      <Stack.Screen options={{ title: t('flashcards.title') }} />
      <View style={styles.meta}>
        <Badge label={card.category} tone="indigo" />
        <Badge label={`${t('flashcards.due')} ${index}/${queue.length}`} tone="muted" />
        <Text style={styles.counter}>{index + 1}/{queue.length}</Text>
      </View>

      <FlashcardFlipCard
        key={card.id}
        front={card.frontPrompt}
        back={card.backAnswer}
        hint={card.clinicalHint}
        hintLabel={t('flashcards.hint')}
        fill
        flipped={flipped}
        onFlip={() => { if (!flipped) setSeenAnswer(true); setFlipped(!flipped); }}
      />

      <AppButton label={t('flashcards.nextCard')} full glass rounded disabled={!seenAnswer} onPress={nextCard} />
    </View>
  );
}
