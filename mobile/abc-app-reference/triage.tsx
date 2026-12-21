import { useCallback } from 'react';
import { ActivityIndicator, Pressable, StyleSheet, Text, View } from 'react-native';
import { router, Stack, useFocusEffect } from 'expo-router';
import { useQueryClient } from '@tanstack/react-query';
import * as Haptics from 'expo-haptics';
import { Activity, ChevronRight } from 'lucide-react-native';
import { AppButton } from '@/components/common/AppButton';
import { Badge } from '@/components/common/Badge';
import { List } from '@/components/common/List';
import { TriageScenarioIcon } from '@/components/common/TriageScenarioIcon';
import { StackHeaderScrollView } from '@/components/navigation/StackScreenHeader';
import { useLanguage } from '@/context/LanguageContext';
import { triageScenariosQuery, useTriageScenarios } from '@/hooks/useTriageScenarios';
import { useTheme } from '@/theme/ThemeProvider';
import { createGlobalStyles } from '@/theme/styles';

export default function TriageScreen() {
  const { colors } = useTheme();
  const { t } = useLanguage();
  const g = createGlobalStyles(colors);
  const client = useQueryClient();
  const scenarios = useTriageScenarios();
  useFocusEffect(useCallback(() => { void client.prefetchQuery(triageScenariosQuery); }, [client]));

  return (
    <StackHeaderScrollView style={g.screen} contentContainerStyle={g.headerScrollContent} showsVerticalScrollIndicator={false}>
      <Stack.Screen options={{ title: t('triage.title') }} />
      <View style={[styles.intro, { backgroundColor: colors.blue + '16' }]}>
        <View style={[styles.tile, { backgroundColor: colors.blue + '22' }]}>
          <Activity size={23} color={colors.blue} />
        </View>
        <View style={styles.grow}>
          <Text style={[styles.title, { color: colors.text }]}>{t('triage.subtitle')}</Text>
          <Text style={[styles.note, { color: colors.secondaryText }]}>{t('triage.educational')}</Text>
        </View>
      </View>

      {scenarios.isPending ? <ActivityIndicator color={colors.blue} /> : null}
      {scenarios.isError && !scenarios.data ? (
        <>
          <Text accessibilityRole="alert" style={{ color: colors.red }}>{t('triage.loadFailed')}</Text>
          <AppButton label={t('common.retry')} tone="secondary" full onPress={() => void scenarios.refetch()} />
        </>
      ) : null}
      {scenarios.data?.length === 0 ? <Text style={{ color: colors.muted }}>{t('triage.empty')}</Text> : null}
      {scenarios.data?.length ? (
        <List>
          {scenarios.data.map((scenario, index, items) => {
            const flagCount = t('triage.flagCount', { count: scenario.redFlags.length });
            return (
              <View key={scenario.id} style={index < items.length - 1 && { borderBottomWidth: StyleSheet.hairlineWidth, borderColor: colors.separator }}>
                <Pressable
                  accessibilityRole="button"
                  accessibilityLabel={`${scenario.complaintName}, ${flagCount}`}
                  onPress={() => {
                    void Haptics.selectionAsync().catch(() => {});
                    router.push({ pathname: '/triage/[id]', params: { id: scenario.id } });
                  }}
                  style={({ pressed }) => [styles.scenario, pressed && { opacity: 0.65 }]}>
                  <View style={[styles.tile, { backgroundColor: colors.input }]}>
                    <TriageScenarioIcon name={scenario.iconName} size={21} color={colors.blue} />
                  </View>
                  <View style={styles.grow}>
                    <Text style={[styles.title, { color: colors.text }]}>{scenario.complaintName}</Text>
                    <Text style={[styles.note, { color: colors.secondaryText }]} numberOfLines={2}>{scenario.description}</Text>
                  </View>
                  <View style={styles.badgeSlot}>
                    <Badge label={flagCount} tone="red" singleLine />
                  </View>
                  <ChevronRight size={16} color={colors.muted} />
                </Pressable>
              </View>
            );
          })}
        </List>
      ) : null}
    </StackHeaderScrollView>
  );
}

const styles = StyleSheet.create({
  grow: { flex: 1, minWidth: 0 },
  intro: { flexDirection: 'row', alignItems: 'center', gap: 12, borderRadius: 18, padding: 14 },
  tile: { width: 42, height: 42, borderRadius: 12, justifyContent: 'center', alignItems: 'center' },
  title: { fontSize: 15, fontWeight: '700' },
  note: { fontSize: 13, lineHeight: 18, marginTop: 3 },
  scenario: { flexDirection: 'row', alignItems: 'center', gap: 9, padding: 14, minHeight: 86 },
  badgeSlot: { flexDirection: 'row', alignItems: 'center', flexShrink: 1, maxWidth: '38%' },
});
