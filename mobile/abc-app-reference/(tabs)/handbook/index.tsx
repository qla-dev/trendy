import { useContext, useEffect, useMemo, useRef, useState } from 'react';
import { router, useLocalSearchParams } from 'expo-router';
import { ActivityIndicator, ScrollView, StyleSheet, Text, View, type ScrollViewInstance } from 'react-native';
import { HeaderHeightContext } from 'expo-router/build/react-navigation/elements/Header/HeaderHeightContext';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { FallbackTabHeader, useTabScrollPadding } from '@/components/common/TabHeader';
import { useScreenHeader } from '@/hooks/useScreenHeader';
import { useStreakControl } from '@/hooks/useStreakControl';
import { useHistoryProfileControls } from '@/hooks/useHistoryProfileControls';
import { BookOpen } from 'lucide-react-native';
import { useTheme } from '@/theme/ThemeProvider';
import { useLanguage } from '@/context/LanguageContext';
import { createGlobalStyles } from '@/theme/styles';
import { CatalogSearchField } from '@/components/common/CatalogSearchField';
import { List } from '@/components/common/List';
import { ListItem } from '@/components/common/ListItem';
import { Badge } from '@/components/common/Badge';
import { EmptyState } from '@/components/common/EmptyState';
import { SectionHeader } from '@/components/common/SectionHeader';
import { AppButton } from '@/components/common/AppButton';
import { HandbookFieldTabs } from '@/components/common/HandbookFieldTabs';
import { useHandbook } from '@/hooks/useHandbook';

export default function HandbookScreen() {
  const { colors } = useTheme();
  const { t } = useLanguage();

  const bottomPad = useTabScrollPadding();
  const insets = useSafeAreaInsets();
  const headerHeight = useContext(HeaderHeightContext) ?? 0;
  const [accessoryHeight, setAccessoryHeight] = useState(0);
  const resultsScroll = useRef<ScrollViewInstance>(null);
  const streak = useStreakControl();
  const historyProfile = useHistoryProfileControls();
  const usesNativeHeader = useScreenHeader({ title: t('tabs.handbook'),
    left: [streak.native],
    right: historyProfile.native,
    nativeOptions: { headerLargeTitleEnabled: false, headerTransparent: true, headerShadowVisible: false },
  });
  const g = createGlobalStyles(colors);
  // Seeded by Home's specialty row, so tapping a branch there lands here already filtered.
  const { q, field } = useLocalSearchParams<{ q?: string; field?: string }>();
  const [query, setQuery] = useState(q ?? '');
  const [fieldId, setFieldId] = useState(field);
  const handbook = useHandbook();
  const fields = handbook.data?.fields;
  const topics = handbook.data?.topics;

  useEffect(() => { setQuery(q ?? ''); setFieldId(field); }, [q, field]);
  useEffect(() => { resultsScroll.current?.scrollTo({ y: 0, animated: false }); }, [query, fieldId]);

  const results = useMemo(() => {
    const needle = query.trim().toLowerCase();
    return (topics ?? []).filter(topic => {
      if (fieldId && topic.fieldId !== fieldId) return false;
      if (!needle) return true;
      return [
        topic.title, topic.subtitle, topic.category, topic.overview, topic.definitions, topic.mechanisms,
        ...Object.values(topic.clinicalPresentation ?? {}).flat(),
        ...Object.values(topic.diagnosis ?? {}).flat(), ...Object.values(topic.treatment ?? {}).flat(),
        ...(topic.clinicalPearls ?? []), ...(topic.keyPoints ?? []),
      ].join(' ').toLowerCase().includes(needle);
    });
  }, [topics, query, fieldId]);

  const styles = StyleSheet.create({
    floatingAccessory: { position: 'absolute', left: 0, right: 0, zIndex: 10 },
    count: { color: colors.muted, fontSize: 12.5 },
  });

  return (
    <View style={g.screen} collapsable={false}>
      <FallbackTabHeader
        title={t('tabs.handbook')}
        left={[streak.fallback]}
        right={historyProfile.fallback}
      />
      <View
        pointerEvents="box-none"
        onLayout={event => setAccessoryHeight(event.nativeEvent.layout.height)}
        style={usesNativeHeader ? [styles.floatingAccessory, { top: headerHeight }] : undefined}
      >
        <CatalogSearchField value={query} onChangeText={setQuery} placeholder={t('handbook.search')} />
        {fields?.length ? (
          <HandbookFieldTabs fields={fields} value={fieldId} allLabel={t('handbook.allCategories')} onChange={setFieldId} />
        ) : null}
      </View>

      <ScrollView
        ref={resultsScroll}
        style={{ flex: 1 }}
        contentInsetAdjustmentBehavior="never"
        keyboardShouldPersistTaps="handled"
        contentContainerStyle={{
          // The measured accessory already includes the gap after the last control.
          paddingTop: usesNativeHeader ? headerHeight + accessoryHeight : 0,
          paddingBottom: Math.max(bottomPad, insets.bottom + 16),
        }}
        showsVerticalScrollIndicator={false}
      >
        <View style={g.scrollContent}>
          {handbook.data ? <SectionHeader
            compact
            title={fields?.find(item => item.id === fieldId)?.name ?? t('handbook.title')}
            action={<Text style={styles.count}>{results.length}</Text>}
          /> : null}
          {handbook.isPending ? <ActivityIndicator color={colors.blue} /> : handbook.isError && !handbook.data ? (
            <>
              <Text accessibilityRole="alert" style={{ color: colors.red }}>{handbook.error.message}</Text>
              <AppButton label={t('common.retry')} tone="secondary" full onPress={() => void handbook.refetch()} />
            </>
          ) : results.length === 0 ? (
            <EmptyState icon={<BookOpen size={34} color={colors.muted} />} title={t('handbook.empty')} />
          ) : (
            <List>
              {results.map((topic, index) => (
                <ListItem
                  key={topic.id}
                  title={topic.title}
                  subtitle={topic.subtitle}
                  trailing={<Badge label={topic.category} tone="indigo" singleLine />}
                  compact
                  onPress={() => router.push(`/topic/${topic.id}`)}
                  last={index === results.length - 1}
                />
              ))}
            </List>
          )}
        </View>
      </ScrollView>
      {/* No footer here. A quiz or a set of cards is made OF something, and on this screen
          nothing has been chosen yet — the same two commands sit at the foot of every topic,
          where they know what they are about. */}
    </View>
  );
}
