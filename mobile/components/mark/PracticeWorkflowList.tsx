import { useCallback, useEffect, useState } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { router, Stack, useFocusEffect } from 'expo-router';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import Animated, { cancelAnimation, ReduceMotion, useAnimatedStyle, useSharedValue, withRepeat, withTiming } from 'react-native-reanimated';
import { ClipboardList, HeartPulse, Layers, Microscope, Search, Shuffle, Stethoscope, Syringe } from 'lucide-react-native';
import * as Haptics from 'expo-haptics';
import { AppButton } from '@/components/common/AppButton';
import { AppCard } from '@/components/common/AppCard';
import { BottomScrollEdge, useBottomScrollEdgeRef } from '@/components/common/BottomScrollEdge';
import { catalogTextByValue } from '@/i18n/catalogText';
import { useLanguage } from '@/context/LanguageContext';
import { useLiquidGlassActive } from '@/lib/nativeTabBarPreference';
import { Practice, type Workflow } from '@/services/practice';
import { useTheme } from '@/theme/ThemeProvider';
import { createGlobalStyles } from '@/theme/styles';

const ICONS = [ClipboardList, Stethoscope, Search, Microscope, HeartPulse, Syringe];

export function PracticeWorkflowList() {
  const { colors } = useTheme();
  const { t } = useLanguage();
  const { bottom } = useSafeAreaInsets();
  const glass = useLiquidGlassActive();
  const edgeRef = useBottomScrollEdgeRef();
  const Footer = glass ? BottomScrollEdge : View;
  const g = createGlobalStyles(colors);
  const [workflows, setWorkflows] = useState<Workflow[]>([]);
  const [scenarioCounts, setScenarioCounts] = useState<ReadonlyMap<number, number>>(() => new Map());
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [retry, setRetry] = useState(0);
  const [footerHeight, setFooterHeight] = useState(0);

  useFocusEffect(useCallback(() => {
    let active = true;
    const abort = new AbortController();
    setLoading(true);
    setError('');
    void Practice.workflows().then(
      result => {
        if (!active) return;
        setWorkflows(result);
        if (result.length) {
          void Practice.scenarioCounts(result, abort.signal)
            .then(counts => { if (active) setScenarioCounts(counts); })
            .catch(() => {});
        }
      },
      failure => { if (active) setError((failure as Error).message); },
    ).finally(() => { if (active) setLoading(false); });
    return () => { active = false; abort.abort(); };
  }, [retry]));

  const tints = [colors.indigo, colors.cyan, colors.orange, colors.blue, colors.red, colors.green];

  return (
    <View style={g.screen}>
      <Stack.Screen options={{ title: t('ai.practiceTitle') }} />
      <ScrollView
        ref={glass ? edgeRef : undefined}
        contentInsetAdjustmentBehavior="automatic"
        contentContainerStyle={[g.headerScrollContent, glass && { paddingBottom: footerHeight + 12 }]}
        showsVerticalScrollIndicator={false}
      >
        {error ? (
          <AppCard>
            <Text accessibilityRole="alert" style={{ color: colors.red, marginBottom: 8 }}>{error}</Text>
            <AppButton label={t('common.retry')} tone="secondary" onPress={() => setRetry(current => current + 1)} full />
          </AppCard>
        ) : null}
        {loading && workflows.length === 0 ? <WorkflowCardSkeletons /> : null}
        <View style={styles.list}>
          {workflows.map((workflow, index) => {
            const Icon = ICONS[index % ICONS.length];
            const tint = tints[index % tints.length];
            const name = catalogTextByValue(t, 'practiceWorkflowNames', workflow.name);
            const count = scenarioCounts.get(workflow.id);
            const countLabel = count === undefined ? undefined : t('practice.scenarioCount', { count });

            return (
              <Pressable
                key={workflow.id}
                accessibilityRole="button"
                accessibilityLabel={countLabel ? `${name}, ${countLabel}` : name}
                accessibilityHint={catalogTextByValue(t, 'practiceWorkflowPurposes', workflow.purpose)}
                onPress={() => {
                  void Haptics.selectionAsync();
                  router.push({ pathname: '/practice', params: { workflowId: String(workflow.id) } });
                }}
                style={({ pressed }) => [styles.card, { backgroundColor: tint + '1F', opacity: pressed ? 0.65 : 1 }]}
              >
                <View style={styles.cardTop} pointerEvents="none">
                  <View style={styles.icon}><Icon size={46} color={tint} /></View>
                  <View style={styles.cardActions}>
                    {countLabel && (
                      <View style={[styles.scenarioCount, { backgroundColor: colors.card + '99' }]}>
                        <Layers size={13} color={tint} />
                        <Text style={[styles.scenarioLabel, { color: colors.text }]} numberOfLines={1} maxFontSizeMultiplier={1.4}>{countLabel}</Text>
                      </View>
                    )}
                  </View>
                </View>
                <Text style={[styles.name, { color: colors.text }]} numberOfLines={2}>{name}</Text>
                {workflow.purpose ? (
                  <View style={[styles.description, { backgroundColor: colors.card + '99' }]}>
                    <Text style={[styles.purpose, { color: colors.secondaryText }]}>{catalogTextByValue(t, 'practiceWorkflowPurposes', workflow.purpose)}</Text>
                  </View>
                ) : null}
              </Pressable>
            );
          })}
        </View>
        {!loading && !error && workflows.length === 0 ? (
          <AppCard><Text style={{ color: colors.secondaryText }}>{t('practice.empty')}</Text></AppCard>
        ) : null}
      </ScrollView>
      <Footer
        pointerEvents="box-none"
        onLayout={glass ? event => setFooterHeight(event.nativeEvent.layout.height) : undefined}
        style={[styles.footer, glass && styles.floatingFooter, { paddingBottom: Math.max(bottom, 12) + 5 }]}
      >
        <AppButton
          label={t('practice.surprise')}
          icon={<Shuffle size={18} color="#FFF" />}
          disabled={workflows.length === 0}
          onPress={() => router.push({ pathname: '/practice', params: { setup: '1' } })}
          full
          glass
          rounded
        />
      </Footer>
    </View>
  );
}

function WorkflowCardSkeletons() {
  const { colors } = useTheme();
  const { t } = useLanguage();
  const opacity = useSharedValue(1);
  useEffect(() => {
    opacity.value = withRepeat(withTiming(0.65, { duration: 850 }), -1, true, undefined, ReduceMotion.System);
    return () => cancelAnimation(opacity);
  }, [opacity]);
  const pulse = useAnimatedStyle(() => ({ opacity: opacity.value }));
  const placeholder = { backgroundColor: colors.separator };

  return (
    <Animated.View accessible accessibilityLabel={t('practice.workflows')} accessibilityState={{ busy: true }} style={[styles.list, pulse]}>
      {[0, 1, 2].map(index => (
        <View key={index} style={[styles.card, { backgroundColor: colors.card }]}>
          <View style={styles.cardTop}>
            <View style={[styles.icon, styles.skeletonIcon, placeholder]} />
            <View style={[styles.skeletonCount, placeholder]} />
          </View>
          <View style={[styles.skeletonName, placeholder]} />
          <View style={[styles.description, placeholder]} />
        </View>
      ))}
    </Animated.View>
  );
}

const styles = StyleSheet.create({
  list: { gap: 12 },
  card: { borderRadius: 24, padding: 16, gap: 12 },
  cardTop: { flexDirection: 'row', alignItems: 'flex-start', justifyContent: 'space-between', gap: 12 },
  cardActions: { flexDirection: 'row', flexShrink: 1, alignItems: 'center', justifyContent: 'flex-end', gap: 8 },
  scenarioCount: { flexDirection: 'row', flexShrink: 1, alignItems: 'center', gap: 5, borderRadius: 999, paddingHorizontal: 9, paddingVertical: 5 },
  scenarioLabel: { flexShrink: 1, fontSize: 12, fontWeight: '600', fontVariant: ['tabular-nums'] },
  icon: { width: 56, height: 56, alignItems: 'center', justifyContent: 'center' },
  skeletonCount: { width: 92, height: 28, borderRadius: 999 },
  name: { fontSize: 24, fontWeight: '700' },
  description: { minHeight: 40, borderRadius: 16, paddingHorizontal: 12, paddingVertical: 8, justifyContent: 'center' },
  purpose: { fontSize: 14, lineHeight: 19 },
  skeletonIcon: { borderRadius: 16 },
  skeletonName: { height: 28, width: '65%', borderRadius: 8 },
  footer: { paddingHorizontal: 16, paddingTop: 8 },
  floatingFooter: { position: 'absolute', bottom: 0, left: 0, right: 0 },
});
