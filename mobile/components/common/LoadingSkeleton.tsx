import { useEffect, useRef, type ReactNode } from 'react';
import { Animated, Platform, StyleSheet, View } from 'react-native';
import { useReducedMotion } from 'react-native-reanimated';
import { useTheme } from '@/theme/ThemeProvider';

function Placeholder({ width, height, radius = height / 2 }: {
  width: number | `${number}%`; height: number; radius?: number;
}) {
  const { colors } = useTheme();
  return <View style={{ width, height, borderRadius: radius, backgroundColor: colors.separator }} />;
}

// Same pulse as Putni nalozi, shared by all the placeholders on one surface.
function Shimmer({ children, label }: { children: ReactNode; label: string }) {
  const reduced = useReducedMotion();
  const opacity = useRef(new Animated.Value(0.42)).current;
  useEffect(() => {
    if (reduced) return;
    const fade = (toValue: number) => Animated.timing(opacity, {
      toValue, duration: 750, useNativeDriver: Platform.OS !== 'web', isInteraction: false,
    });
    const loop = Animated.loop(Animated.sequence([fade(0.9), fade(0.42)]));
    loop.start();
    return () => loop.stop();
  }, [opacity, reduced]);

  return (
    <Animated.View accessible accessibilityLabel={label} accessibilityState={{ busy: true }}
      pointerEvents="none" style={{ opacity: reduced ? 0.7 : opacity }}>
      {children}
    </Animated.View>
  );
}

function Rows({ count, history = false }: { count: number; history?: boolean }) {
  const { colors } = useTheme();
  return (
    <View style={{ borderRadius: 18, backgroundColor: colors.card }}>
      {Array.from({ length: count }, (_, i) => (
        <View key={i} style={styles.row}>
          {!history && <Placeholder width={38} height={38} radius={12} />}
          <View style={styles.copy}>
            <Placeholder width={i % 2 ? '64%' : '54%'} height={14} />
            <Placeholder width={i % 2 ? '78%' : '86%'} height={11} />
            {!history && <Placeholder width="42%" height={10} />}
          </View>
          {!history && <Placeholder width={62} height={20} />}
        </View>
      ))}
    </View>
  );
}

export function ListSkeleton({ count = 8, history = false }: { count?: number; history?: boolean }) {
  return (
    <Shimmer label={history ? 'Učitavanje historije' : 'Učitavanje liste'}>
      <Rows count={count} history={history} />
    </Shimmer>
  );
}

export function ProfileSkeleton() {
  return (
    <Shimmer label="Učitavanje računa">
      <View style={styles.hero}>
        <Placeholder width={76} height={76} />
        <Placeholder width={146} height={18} />
        <Placeholder width={190} height={12} />
      </View>
      {[2, 1, 2].map((count, i) => (
        <View key={i} style={styles.section}>
          <Placeholder width={85} height={11} />
          <Rows count={count} />
        </View>
      ))}
    </Shimmer>
  );
}

export function ConversationSkeleton() {
  return (
    <Shimmer label="Učitavanje razgovora">
      {[0, 1].map(i => (
        <View key={i} style={styles.turn}>
          <View style={{ alignItems: 'flex-end', marginBottom: 12 }}>
            <Placeholder width={i ? '43%' : '61%'} height={40} radius={18} />
          </View>
          <Placeholder width="84%" height={14} />
          <Placeholder width="96%" height={14} />
          <Placeholder width={i ? '62%' : '48%'} height={14} />
        </View>
      ))}
    </Shimmer>
  );
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', alignItems: 'center', gap: 10, paddingHorizontal: 13, paddingVertical: 14 },
  copy: { flex: 1, gap: 6 },
  hero: { alignItems: 'center', gap: 10, paddingVertical: 6 },
  section: { gap: 10, marginTop: 22 },
  turn: { paddingHorizontal: 16, paddingVertical: 12, gap: 10 },
});
