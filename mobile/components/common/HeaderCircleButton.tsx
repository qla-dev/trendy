import type { ReactNode } from 'react';
import { Pressable, StyleSheet, type PressableProps } from 'react-native';
import * as Haptics from 'expo-haptics';
import { useLiquidGlassActive } from '@/lib/nativeTabBarPreference';
import { useTheme } from '@/theme/ThemeProvider';

export const HEADER_CIRCLE_SIZE = 44;

export function HeaderCircleButton({ children, onPress, hapticOnPress = true, ...props }: Omit<PressableProps, 'children' | 'style'> & {
  children: ReactNode;
  hapticOnPress?: boolean;
}) {
  const { colors, resolvedMode } = useTheme();
  const glass = useLiquidGlassActive();
  const fill = colors.text + (resolvedMode === 'dark' ? '14' : '0D');

  return (
    <Pressable
      accessibilityRole="button"
      hitSlop={6}
      {...props}
      onPress={onPress && hapticOnPress ? event => { void Haptics.selectionAsync().catch(() => {}); onPress(event); } : onPress}
      style={glass ? undefined : ({ pressed }) => [
        styles.button,
        { backgroundColor: fill, borderColor: colors.text + (resolvedMode === 'dark' ? '54' : '33'), borderWidth: 1 },
        pressed && styles.pressed,
        props.disabled && styles.disabled,
      ]}
    >
      {children}
    </Pressable>
  );
}

const styles = StyleSheet.create({
  button: { width: HEADER_CIRCLE_SIZE, height: HEADER_CIRCLE_SIZE, borderRadius: HEADER_CIRCLE_SIZE / 2, alignItems: 'center', justifyContent: 'center' },
  pressed: { opacity: 0.82, transform: [{ translateY: 1 }] },
  disabled: { opacity: 0.4 },
});
