import { useEffect, useRef, useState } from 'react';
import { Keyboard, StyleSheet, Text, TextInput, View } from 'react-native';
import { AppButton } from '@/components/common/AppButton';
import { AppCard } from '@/components/common/AppCard';
import { QuizOptionRow } from '@/components/common/QuizOptionRow';
import { FlashcardFlipCard } from '@/components/common/FlashcardFlipCard';
import { useLanguage } from '@/context/LanguageContext';
import { conversationKey, conversationStorage } from '@/stores/conversationStorage';
import { trackFlashcardReview, trackLearning, trackQuizGrade } from '@/stores/learningActivity';
import { useTheme } from '@/theme/ThemeProvider';

type Quiz =
  | { kind: 'multiple' | 'truefalse'; question: string; options: string[]; correctIndex: number; explanation: string }
  | { kind: 'open'; question: string; answer: string }
  | { kind: 'flashcards'; question: string; answer: string };
const letters = ['A', 'B', 'C', 'D'];

export function readMarkQuiz(value: unknown): Quiz | null {
  if (typeof value !== 'object' || value === null) return null;
  const { kind = 'multiple', question, answer, options, correctIndex, explanation } = value as Record<string, unknown>;
  if (typeof question !== 'string') return null;
  if (kind === 'open' || kind === 'flashcards') return typeof answer === 'string' ? { kind, question, answer } : null;
  if (kind !== 'multiple' && kind !== 'truefalse') return null;
  const count = kind === 'multiple' ? 4 : 2;
  if (typeof explanation !== 'string' || typeof correctIndex !== 'number' || !Number.isInteger(correctIndex) || correctIndex < 0 || correctIndex >= count) return null;
  if (kind === 'multiple' && (!Array.isArray(options) || options.length !== 4 || !options.every(option => typeof option === 'string'))) return null;
  return { kind, question, options: kind === 'multiple' ? options as string[] : [], correctIndex, explanation };
}

export function MarkQuizCard({ quiz, messageId, onNext, nextLabel, busy = false, disabled = false, replayId, fillFlashcard = false, onEarnXp }: {
  quiz: Quiz; messageId: number; onNext?: () => void; nextLabel?: string; busy?: boolean; disabled?: boolean; replayId?: string; fillFlashcard?: boolean;
  onEarnXp?: (xp: number) => void;
}) {
  const { t } = useLanguage();
  const { colors } = useTheme();
  const replay = Boolean(replayId);
  const activityId = replayId ? `replay:${replayId}:${messageId}` : messageId;
  const answerKey = conversationKey(`quiz-answer:${messageId}`);
  const [selected, setSelected] = useState(() => !replay && (quiz.kind === 'multiple' || quiz.kind === 'truefalse') ? conversationStorage.getNumber(answerKey) : undefined);
  const [submitted, setSubmitted] = useState(() => !replay && quiz.kind === 'open' ? conversationStorage.getString(answerKey) : undefined);
  const [draft, setDraft] = useState('');
  const [flipped, setFlipped] = useState(() => !replay && quiz.kind === 'flashcards' && conversationStorage.getBoolean(answerKey) === true);
  const [seenAnswer, setSeenAnswer] = useState(flipped);
  const reviewed = useRef(seenAnswer);
  const trackAnswer = () => {
    const xp = trackLearning('answers', activityId);
    onEarnXp?.(xp);
  };
  const correctIndex = 'correctIndex' in quiz ? quiz.correctIndex : undefined;
  useEffect(() => {
    if (!replay && selected !== undefined && correctIndex !== undefined) {
      trackQuizGrade(messageId, selected === correctIndex);
    }
  }, [correctIndex, messageId, replay, selected]);
  useEffect(() => {
    if (quiz.kind === 'flashcards' && !replay && seenAnswer) trackFlashcardReview(messageId);
  }, [messageId, quiz.kind, replay, seenAnswer]);
  const next = onNext ? (
    <AppButton label={nextLabel ?? t(quiz.kind === 'flashcards' ? 'flashcards.nextCard' : 'quiz.next')} full glass rounded loading={busy} disabled={disabled || (quiz.kind === 'flashcards' && !seenAnswer)} onPress={onNext} />
  ) : null;

  if (quiz.kind === 'flashcards') {
    return (
      <View style={[styles.card, fillFlashcard && styles.fill]}>
        <FlashcardFlipCard front={quiz.question} back={quiz.answer} hintLabel={t('flashcards.hint')} flipped={flipped} fill={fillFlashcard} onFlip={() => {
          if (!reviewed.current) {
            reviewed.current = true;
            if (!replay) conversationStorage.set(answerKey, true);
            const xp = trackFlashcardReview(messageId, replayId);
            onEarnXp?.(xp);
            setSeenAnswer(true);
          }
          setFlipped(value => !value);
        }} />
        {next}
      </View>
    );
  }

  if (quiz.kind === 'open') {
    return (
      <AppCard>
        <View style={styles.card}>
          <Text accessibilityRole="header" style={[styles.question, { color: colors.text }]}>{quiz.question}</Text>
          {submitted !== undefined ? (
            <View accessibilityLiveRegion="polite" style={styles.card}>
              <Text style={[styles.explanation, { color: colors.secondaryText }]}>{t('quiz.yourAnswer')}</Text>
              <Text style={[styles.explanation, { color: colors.text }]}>{submitted}</Text>
              <Text style={[styles.explanation, { color: colors.secondaryText }]}>{t('quiz.sampleAnswer')}</Text>
              <Text style={[styles.explanation, { color: colors.text }]}>{quiz.answer}</Text>
              {next}
            </View>
          ) : (
            <>
              <TextInput
                accessibilityLabel={t('quiz.yourAnswer')}
                placeholder={t('quiz.yourAnswer')}
                placeholderTextColor={colors.muted}
                style={[styles.input, { color: colors.text, backgroundColor: colors.input }]}
                value={draft}
                onChangeText={setDraft}
                multiline
                maxLength={2000}
              />
              <AppButton label={t('quiz.submit')} full glass rounded disabled={!draft.trim()} onPress={() => {
                const answer = draft.trim();
                if (!answer) return;
                Keyboard.dismiss();
                if (!replay) conversationStorage.set(answerKey, answer);
                trackAnswer();
                setSubmitted(answer);
              }} />
            </>
          )}
        </View>
      </AppCard>
    );
  }

  const revealed = selected !== undefined;
  const choices = quiz.kind === 'truefalse' ? [t('quiz.trueOption'), t('quiz.falseOption')] : quiz.options;

  return (
    <AppCard>
      <View style={styles.card}>
        <Text accessibilityRole="header" style={[styles.question, { color: colors.text }]}>{quiz.question}</Text>
        {choices.map((option, index) => (
          <QuizOptionRow
            key={letters[index]}
            letter={letters[index]}
            text={option}
            selected={selected === index}
            revealed={revealed}
            correct={quiz.correctIndex === index}
            onPress={() => {
              if (revealed) return;
              if (!replay) {
                conversationStorage.set(answerKey, index);
                trackQuizGrade(messageId, index === quiz.correctIndex);
              }
              trackAnswer();
              setSelected(index);
            }}
          />
        ))}
        {revealed ? (
          <View style={styles.card} accessibilityLiveRegion="polite">
            <Text style={[styles.explanation, { color: colors.secondaryText }]}>{quiz.explanation}</Text>
            {next}
          </View>
        ) : null}
      </View>
    </AppCard>
  );
}

const styles = StyleSheet.create({
  card: { gap: 9 },
  fill: { flex: 1, minHeight: 0 },
  question: { fontSize: 17, fontWeight: '700', lineHeight: 24 },
  explanation: { fontSize: 14, lineHeight: 20 },
  input: { borderRadius: 12, padding: 12, minHeight: 72, textAlignVertical: 'top' },
});
