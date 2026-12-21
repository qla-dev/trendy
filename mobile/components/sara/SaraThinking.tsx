import { useEffect, useRef, useState } from 'react';
import { Animated, Easing, Platform, StyleSheet, View } from 'react-native';
import { useReducedMotion } from 'react-native-reanimated';
import { BarChart3, Bot, Database, ListChecks, ScanSearch, Table2, TrendingUp } from 'lucide-react-native';
import { useTheme } from '@/theme/ThemeProvider';
import { markReplyTypography } from '@/components/mark/MarkThinking';
import { lastThinkingStep, thinkingMessages, thinkingStepInterval } from '@/lib/saraThinking';

const icons = { BarChart3, Bot, Database, ListChecks, ScanSearch, Table2, TrendingUp };

function Phrase({ text }: { text: string }) {
  const { colors } = useTheme();
  const reduced = useReducedMotion();
  const opacity = useRef(new Animated.Value(reduced ? 1 : 0.55)).current;
  useEffect(() => {
    if (reduced) return;
    const fade = (toValue: number) => Animated.timing(opacity, {
      toValue, duration: 1600, easing: Easing.inOut(Easing.ease),
      useNativeDriver: Platform.OS !== 'web', isInteraction: false,
    });
    const loop = Animated.loop(Animated.sequence([fade(1), fade(0.55)]));
    loop.start();
    return () => loop.stop();
  }, [opacity, reduced]);
  return <Animated.Text style={[styles.phrase, { color: colors.muted, opacity }]}>{text}</Animated.Text>;
}

export function SaraThinking({ report }: { report: boolean }) {
  const { colors } = useTheme();
  const [step, setStep] = useState(0);
  const [inReport, setInReport] = useState(false);
  useEffect(() => {
    if (step > lastThinkingStep) return;
    const timer = setTimeout(() => setStep(step + 1), thinkingStepInterval);
    return () => clearTimeout(timer);
  }, [step]);
  // A late MJ2 signal starts the second cycle immediately without extending the first.
  useEffect(() => {
    if (report && !inReport && step > lastThinkingStep) {
      setInReport(true);
      setStep(0);
    }
  }, [step, report, inReport]);

  return (
    <View accessibilityLiveRegion="polite" accessibilityLabel="SaraAI priprema odgovor" style={styles.rows}>
      {thinkingMessages(step, inReport).map(({ icon, text }, index) => {
        const Icon = icons[icon];
        return (
          <View key={index} style={styles.row}>
            <Icon size={18} color={colors.muted} />
            <Phrase key={text} text={text} />
          </View>
        );
      })}
    </View>
  );
}

const styles = StyleSheet.create({
  rows: { gap: 6 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 7 },
  phrase: { flexShrink: 1, ...markReplyTypography },
});
