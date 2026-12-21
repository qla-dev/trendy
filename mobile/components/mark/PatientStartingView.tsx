import { useEffect, useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import Animated, { cancelAnimation, Easing, ReduceMotion, useAnimatedStyle, useSharedValue, withRepeat, withTiming } from 'react-native-reanimated';
import { Check } from 'lucide-react-native';
import { useLanguage } from '@/context/LanguageContext';
import { useTheme } from '@/theme/ThemeProvider';

export function PatientStartingView({ ready }: { ready: boolean }) {
  const { t } = useLanguage();
  const { colors } = useTheme();
  const [elapsed, setElapsed] = useState(0);
  const rotation = useSharedValue(0);

  useEffect(() => {
    if (ready) return;
    const start = Date.now();
    const interval = setInterval(() => setElapsed(Date.now() - start), 300);
    return () => clearInterval(interval);
  }, [ready]);

  useEffect(() => {
    if (ready) return;
    rotation.value = withRepeat(withTiming(360, { duration: 1050, easing: Easing.linear }), -1, false, undefined, ReduceMotion.System);
    return () => cancelAnimation(rotation);
  }, [ready, rotation]);

  // The API returns one response. During generation, the bar estimates progress and stays short of completion.
  const progress = ready ? 100 : Math.round(6 + 84 * (1 - Math.exp(-elapsed / 13_000)));
  const message = ready ? 'opening' : elapsed >= 30_000 ? 'stillPreparing' : elapsed >= 7_000 ? 'case' : elapsed >= 2_000 ? 'patient' : 'setup';
  const progressStyle = useAnimatedStyle(() => ({ width: withTiming(`${progress}%`, { duration: 240 }) }));
  const ringStyle = useAnimatedStyle(() => ({ transform: [{ rotate: `${rotation.value}deg` }] }));

  return (
    <View style={[styles.screen, { backgroundColor: colors.background }]}>
      <View style={styles.content}>
        <View accessible={false} style={styles.spinner}>
          {ready ? <Check size={28} color={colors.blue} /> : (
            <Animated.View style={[styles.ring, { borderTopColor: colors.blue, borderLeftColor: colors.blue + '70' }, ringStyle]} />
          )}
        </View>
        <Text accessibilityRole="header" style={[styles.title, { color: colors.text }]}>{t('setup.preparing.title')}</Text>
        <Text accessibilityLiveRegion="polite" style={[styles.message, { color: colors.secondaryText }]}>{t(`setup.preparing.${message}`)}</Text>
        <View accessible accessibilityRole="progressbar" accessibilityLabel={t('setup.preparing.estimated')} accessibilityValue={{ min: 0, max: 100, now: progress }} style={styles.progress}>
          <View style={[styles.track, { backgroundColor: colors.input }]}>
            <Animated.View style={[styles.fill, { backgroundColor: colors.blue }, progressStyle]} />
          </View>
          <Text style={[styles.percent, { color: colors.muted }]}>{progress}%</Text>
        </View>
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  screen: { flex: 1, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 24 },
  content: { width: '100%', maxWidth: 300, alignItems: 'center', gap: 12 },
  spinner: { width: 50, height: 50, alignItems: 'center', justifyContent: 'center', marginBottom: 6 },
  ring: { width: 44, height: 44, borderRadius: 22, borderWidth: 2.5, borderColor: 'transparent' },
  title: { fontSize: 22, fontWeight: '700', textAlign: 'center' },
  message: { fontSize: 14, lineHeight: 20, minHeight: 40, textAlign: 'center' },
  progress: { flexDirection: 'row', alignItems: 'center', width: '100%', gap: 10 },
  track: { flex: 1, height: 6, borderRadius: 3, overflow: 'hidden' },
  fill: { height: '100%', borderRadius: 3 },
  percent: { minWidth: 38, textAlign: 'right', fontSize: 12, fontVariant: ['tabular-nums'] },
});
