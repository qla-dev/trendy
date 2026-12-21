import { useRef, useState } from 'react';
import { ActivityIndicator, ScrollView, StyleSheet, Text, View } from 'react-native';
import { router, Stack, useLocalSearchParams } from 'expo-router';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { CheckCheck, ClipboardList, Layers, MessageSquareText, Sparkles } from 'lucide-react-native';
import * as Haptics from 'expo-haptics';
import { AppButton } from '@/components/common/AppButton';
import { EmptyState } from '@/components/common/EmptyState';
import { HandbookTopicHeading } from '@/components/common/HandbookTopicHeading';
import { PatientStartCard } from '@/components/mark/PatientStartOptions';
import { useLanguage } from '@/context/LanguageContext';
import { useHandbook } from '@/hooks/useHandbook';
import { studySetSize } from '@/lib/handbookStudy';
import { Mark } from '@/services/mark';
import { useTheme } from '@/theme/ThemeProvider';

const actions = [
  { key: 'explain', label: 'topic.explainSimply', detail: 'topic.explainHint', prompt: 'topic.seedExplain', skill: 'consultant', icon: Sparkles, tone: 'blue' },
  { key: 'multiple', label: 'quiz.multipleChoice', detail: 'quiz.multipleChoiceHint', prompt: 'topic.seedQuiz', skill: 'study_buddy', icon: ClipboardList, tone: 'indigo' },
  { key: 'truefalse', label: 'quiz.trueFalse', detail: 'quiz.trueFalseHint', prompt: 'topic.seedQuiz', skill: 'study_buddy', icon: CheckCheck, tone: 'green' },
  { key: 'open', label: 'quiz.openQuestion', detail: 'quiz.openQuestionHint', prompt: 'topic.seedQuiz', skill: 'study_buddy', icon: MessageSquareText, tone: 'orange' },
  { key: 'flashcards', label: 'topic.makeCards', detail: 'topic.cardsHint', prompt: 'quiz.testSetup.seedCardsTopic', skill: 'study_buddy', icon: Layers, tone: 'cyan' },
] as const;

type Action = typeof actions[number];

export default function TopicAISetupScreen() {
  const { topicId } = useLocalSearchParams<{ topicId: string }>();
  const { t } = useLanguage();
  const { colors } = useTheme();
  const { bottom } = useSafeAreaInsets();
  const handbook = useHandbook();
  const topic = handbook.data?.topics.find(item => item.id === topicId);
  const startingRef = useRef(false);
  const [starting, setStarting] = useState<Action['key'] | null>(null);
  const [error, setError] = useState<string | null>(null);

  const start = async (action: Action) => {
    if (!topic || startingRef.current) return;
    startingRef.current = true;
    setStarting(action.key);
    setError(null);
    void Haptics.selectionAsync();
    try {
      const quiz = action.key !== 'explain';
      const thread = await Mark.startConversation(action.skill, 'text', quiz ? topic.title.slice(0, 120) : undefined, quiz ? `handbook-study:${action.key}:${topic.id}` : undefined);
      const seed = action.key === 'flashcards'
        ? t(action.prompt, { count: studySetSize, topic: topic.title })
        : `${t(action.prompt)} "${topic.title}" (${topic.category})`;
      router.push({ pathname: '/mark', params: { conversationId: String(thread.id), seed, quiz: quiz ? '1' : undefined } });
    } catch (failure) {
      setError((failure as Error).message);
    } finally {
      startingRef.current = false;
      setStarting(null);
    }
  };

  return (
    <ScrollView
      style={{ flex: 1, backgroundColor: colors.background }}
      contentInsetAdjustmentBehavior="automatic"
      contentContainerStyle={[styles.content, { paddingBottom: bottom + 24 }]}
      showsVerticalScrollIndicator={false}
    >
      <Stack.Screen options={{ title: t('topic.knowledgeCheck') }} />
      {topic ? (
        <>
          <HandbookTopicHeading topic={topic} />
          <View style={styles.actions}>
            {actions.map(action => (
              <PatientStartCard
                key={action.key}
                icon={action.icon}
                label={t(action.label)}
                detail={t(action.detail)}
                singleLineDetail={action.key === 'explain'}
                tint={colors[action.tone]}
                busy={starting === action.key}
                disabled={starting !== null}
                onPress={() => void start(action)}
              />
            ))}
          </View>
          {error ? <Text accessibilityRole="alert" style={{ color: colors.red }}>{error}</Text> : null}
        </>
      ) : handbook.isPending ? <ActivityIndicator color={colors.blue} /> : handbook.isError && !handbook.data ? (
        <>
          <Text accessibilityRole="alert" style={{ color: colors.red }}>{handbook.error.message}</Text>
          <AppButton label={t('common.retry')} tone="secondary" full onPress={() => void handbook.refetch()} />
        </>
      ) : <EmptyState title={t('handbook.empty')} />}
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  content: { alignSelf: 'center', width: '100%', maxWidth: 740, paddingHorizontal: 16, gap: 14 },
  actions: { marginTop: 12, gap: 14 },
});
