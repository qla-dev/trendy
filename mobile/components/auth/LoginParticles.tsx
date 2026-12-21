import { useEffect, useMemo } from 'react';
import { AccessibilityInfo, Animated, Easing, Platform, StyleSheet, View } from 'react-native';

const particles = [
  { left: '9%', top: '18%', size: 4, color: '#DEDEE0', x: 24, y: -54, duration: 7600 },
  { left: '19%', top: '34%', size: 3, color: '#FFFFFF', x: -18, y: -42, duration: 9200 },
  { left: '42%', top: '12%', size: 6, color: '#C7C7CC', x: 30, y: -68, duration: 10400 },
  { left: '68%', top: '29%', size: 3, color: '#E5E5EA', x: -22, y: -48, duration: 8200 },
  { left: '78%', top: '16%', size: 5, color: '#FFFFFF', x: 18, y: -58, duration: 9600 },
  { left: '90%', top: '38%', size: 4, color: '#DEDEE0', x: -28, y: -64, duration: 11200 },
  { left: '6%', top: '48%', size: 5, color: '#C7C7CC', x: 12, y: -58, duration: 9800 },
  { left: '21%', top: '61%', size: 3, color: '#FFFFFF', x: -16, y: -46, duration: 8600 },
  { left: '90%', top: '49%', size: 4, color: '#E5E5EA', x: 16, y: -62, duration: 10600 },
  { left: '85%', top: '60%', size: 3, color: '#FFFFFF', x: -20, y: -52, duration: 9000 },
  { left: '26%', top: '10%', size: 3, color: '#FFFFFF', x: -15, y: -40, duration: 8300 },
  { left: '61%', top: '9%', size: 4, color: '#DEDEE0', x: 21, y: -45, duration: 11600 },
  { left: '30%', top: '23%', size: 4, color: '#C7C7CC', x: 17, y: -56, duration: 9700 },
  { left: '92%', top: '25%', size: 3, color: '#FFFFFF', x: -14, y: -48, duration: 8800 },
  { left: '10%', top: '33%', size: 5, color: '#E5E5EA', x: -16, y: -63, duration: 10900 },
  { left: '78%', top: '35%', size: 4, color: '#C7C7CC', x: 19, y: -52, duration: 7900 },
  { left: '6%', top: '64%', size: 3, color: '#FFFFFF', x: 16, y: -60, duration: 9300 },
  { left: '34%', top: '70%', size: 5, color: '#C7C7CC', x: 24, y: -48, duration: 11400 },
  { left: '66%', top: '66%', size: 4, color: '#FFFFFF', x: -21, y: -54, duration: 8500 },
  { left: '91%', top: '73%', size: 4, color: '#DEDEE0', x: -25, y: -65, duration: 10100 },
] as const;

export function LoginParticles() {
  const values = useMemo(() => particles.map(() => new Animated.Value(0)), []);

  useEffect(() => {
    const loops = particles.map(({ duration }, i) => Animated.loop(
      Animated.timing(values[i], {
        toValue: 1, duration, easing: Easing.linear,
        isInteraction: false, useNativeDriver: Platform.OS !== 'web',
      }),
    ));
    let active = true;
    const updateMotion = (reduced: boolean) => {
      if (!active) return;
      loops.forEach(loop => {
        loop.stop();
        loop.reset();
        if (!reduced) loop.start();
      });
    };
    void AccessibilityInfo.isReduceMotionEnabled().then(updateMotion);
    const subscription = AccessibilityInfo.addEventListener('reduceMotionChanged', updateMotion);
    return () => {
      active = false;
      subscription?.remove();
      loops.forEach(loop => loop.stop());
    };
  }, [values]);

  return (
    <View pointerEvents="none" aria-hidden style={StyleSheet.absoluteFill}>
      {particles.map(({ left, top, size, color, x, y }, i) => {
        // Start at different points in the cycle so the first frame also works with reduced motion.
        const progress = Animated.modulo(Animated.add(values[i], (i * 7 + 1) / particles.length), 1);
        return (
          <Animated.View key={left + top} style={{
            position: 'absolute', left, top, width: size, height: size, borderRadius: size / 2,
            backgroundColor: color, boxShadow: '0 0 7px rgba(240, 244, 255, 0.52)',
            opacity: progress.interpolate({ inputRange: [0, 0.15, 0.72, 1], outputRange: [0, 0.5, 0.3, 0] }),
            transform: [
              { translateX: progress.interpolate({ inputRange: [0, 1], outputRange: [0, x] }) },
              { translateY: progress.interpolate({ inputRange: [0, 1], outputRange: [12, y] }) },
              { scale: progress.interpolate({ inputRange: [0, 0.5, 1], outputRange: [0.7, 1, 0.8] }) },
            ],
          }} />
        );
      })}
    </View>
  );
}
