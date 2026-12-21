import { useEffect, useState } from 'react';
import { ActivityIndicator, ScrollView, StyleSheet, Text, View } from 'react-native';
import { router, Stack, useLocalSearchParams } from 'expo-router';
import { Bookmark, BookmarkCheck, ClipboardList, Lightbulb } from 'lucide-react-native';
import { useTheme } from '@/theme/ThemeProvider';
import { useLanguage } from '@/context/LanguageContext';
import { createGlobalStyles } from '@/theme/styles';
import { AppCard } from '@/components/common/AppCard';
import { AppButton } from '@/components/common/AppButton';
import { BottomScrollEdge, BottomScrollEdgeProvider, useBottomScrollEdgeRef } from '@/components/common/BottomScrollEdge';
import { HandbookTopicHeading } from '@/components/common/HandbookTopicHeading';
import { SectionHeader } from '@/components/common/SectionHeader';
import { HeaderCircleButton } from '@/components/common/HeaderCircleButton';
import { EmptyState } from '@/components/common/EmptyState';
import { useHandbook } from '@/hooks/useHandbook';
import { Bookmarks, Progress } from '@/services/storage';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

export default function TopicDetailScreen() {
  return <BottomScrollEdgeProvider><TopicDetail /></BottomScrollEdgeProvider>;
}

function TopicDetail() {
  const { id, challengeId } = useLocalSearchParams<{ id: string; challengeId?: string }>();
  const { colors } = useTheme();
  const { t } = useLanguage();
  const g = createGlobalStyles(colors);
  const insets = useSafeAreaInsets();
  const scrollEdgeRef = useBottomScrollEdgeRef();
  const [footerHeight, setFooterHeight] = useState(0);
  const handbook = useHandbook();
  const topic = handbook.data?.topics.find(item => item.id === id);

  const [bookmarked, setBookmarked] = useState(() => (id ? Bookmarks.has(id) : false));

  // Opening a topic counts as having read it. Progress.set only ever raises the stored value,
  // so re-reading a finished topic cannot undo it.
  useEffect(() => {
    if (topic) Progress.set(topic.id, Math.max(25, Progress.get(topic.id)));
  }, [topic]);

  useEffect(() => {
    setBookmarked(id ? Bookmarks.has(id) : false);
  }, [id]);

  const styles = StyleSheet.create({
    body: { color: colors.text, fontSize: 14.5, lineHeight: 21 },
    bullet: { color: colors.text, fontSize: 14, lineHeight: 21, marginBottom: 3 },
    pearlRow: { flexDirection: 'row', gap: 9 },
    pearl: { color: colors.text, fontSize: 13.5, lineHeight: 20, flex: 1 },
    footer: { position: 'absolute', bottom: 0, left: 0, right: 0, paddingHorizontal: 16, paddingTop: 8, gap: 10 },
    error: { color: colors.red, fontSize: 13 },
  });

  if (!topic) {
    return (
      <View style={g.screen}>
        <Stack.Screen options={{ title: t('topic.details') }} />
        {handbook.isPending ? <ActivityIndicator color={colors.blue} /> : handbook.isError && !handbook.data ? (
          <View style={g.headerScrollContent}>
            <Text accessibilityRole="alert" style={styles.error}>{handbook.error.message}</Text>
            <AppButton label={t('common.retry')} tone="secondary" full onPress={() => void handbook.refetch()} />
          </View>
        ) : <EmptyState title={t('handbook.empty')} />}
      </View>
    );
  }

  const sections = [
    { title: 'topic.overview', content: topic.overview },
    { title: 'topic.definitions', content: topic.definitions },
    { title: 'topic.mechanisms', content: topic.mechanisms },
    { title: 'topic.symptoms', content: topic.clinicalPresentation?.symptoms },
    { title: 'topic.signs', content: topic.clinicalPresentation?.physicalSigns },
    { title: 'topic.clinicalPatterns', content: topic.clinicalPresentation?.triadsOrPeculiarities },
    { title: 'topic.diagnosis', content: topic.diagnosis?.criteria },
    { title: 'topic.firstLineLabs', content: topic.diagnosis?.firstLineLabs },
    { title: 'topic.imaging', content: topic.diagnosis?.imagingGoldStandard },
    { title: 'topic.acuteManagement', content: topic.treatment?.acuteManagement },
    { title: 'topic.longTermManagement', content: topic.treatment?.longTermManagement },
    { title: 'topic.contraindications', content: topic.treatment?.contraindications },
    { title: 'topic.keyPoints', content: topic.keyPoints },
  ];
  const related = (handbook.data?.topics ?? []).filter(item => item.id !== topic.id && topic.relatedTopicIds?.includes(item.id));

  return (
    <View style={g.screen}>
      <ScrollView
        ref={scrollEdgeRef}
        contentInsetAdjustmentBehavior="automatic"
        style={{ flex: 1 }}
        contentContainerStyle={[g.scrollContent, { paddingBottom: footerHeight + 12 }]}
        showsVerticalScrollIndicator={false}>
        <Stack.Screen
          options={{
            title: t('topic.details'),
            headerRight: () => (
              <HeaderCircleButton
                accessibilityRole="button"
                accessibilityLabel={t('handbook.bookmarked')}
                onPress={() => { if (id) setBookmarked(Bookmarks.toggle(id)); }}
                hitSlop={10}
              >
                {bookmarked
                  ? <BookmarkCheck size={21} color={colors.blue} />
                  : <Bookmark size={21} color={colors.muted} />}
              </HeaderCircleButton>
            ),
          }}
        />

        <HandbookTopicHeading topic={topic} />

        {sections.filter(section => section.content?.length).map(({ title, content }) => (
          <View key={title} style={{ gap: 8 }}>
            <SectionHeader title={t(title)} />
            <AppCard>
              {Array.isArray(content) ? content.map((item, index) => (
                <Text key={index} style={styles.bullet}>• {item}</Text>
              )) : <Text style={styles.body}>{content}</Text>}
            </AppCard>
          </View>
        ))}

        {topic.clinicalPearls?.length ? <SectionHeader title={t('topic.pearls')} /> : null}
        {topic.clinicalPearls?.map((pearl, index) => (
          <AppCard key={index}>
            <View style={styles.pearlRow}>
              <Lightbulb size={17} color={colors.yellow} />
              <Text style={styles.pearl}>{pearl}</Text>
            </View>
          </AppCard>
        ))}

        {related.length ? <SectionHeader title={t('topic.related')} /> : null}
        {related.map(item => (
          <AppCard key={item.id} onPress={() => router.push(`/topic/${item.id}`)}>
            <Text style={styles.body}>{item.title}</Text>
          </AppCard>
        ))}
      </ScrollView>

      <BottomScrollEdge
        pointerEvents="box-none"
        style={[styles.footer, { paddingBottom: Math.max(insets.bottom, 12) + 5 }]}
        onLayout={event => setFooterHeight(event.nativeEvent.layout.height)}
      >
        <AppButton
          label={t(challengeId ? 'challenge.start' : 'topic.knowledgeCheck')}
          icon={<ClipboardList size={18} color="#FFF" />}
          onPress={() => router.push(challengeId
            ? { pathname: '/daily-challenge', params: { id: challengeId } }
            : { pathname: '/topic-ai', params: { topicId: topic.id } })}
          full glass rounded
        />
      </BottomScrollEdge>
    </View>
  );
}
