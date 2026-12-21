import { Fragment, type ComponentType, type ReactElement } from 'react';
import { Platform, StyleSheet, View, type ViewProps } from 'react-native';
import { requireOptionalNativeModule } from 'expo';
import { BlurView } from 'expo-blur';
import { LinearGradient } from 'expo-linear-gradient';
import MaskedView from '@react-native-masked-view/masked-view';
import { useLiquidGlassActive } from '@/lib/nativeTabBarPreference';
import { useTheme } from '@/theme/ThemeProvider';

// Older development builds can load the JavaScript before the native view has been compiled in.
const nativeEdge = Platform.OS === 'ios'
  && Number.parseInt(String(Platform.Version), 10) >= 26
  && requireOptionalNativeModule('ExpoScrollEdgeEffect')
  ? require('@bsky.app/expo-scroll-edge-effect') as typeof import('@bsky.app/expo-scroll-edge-effect')
  : null;

export const BottomScrollEdgeProvider = nativeEdge?.ScrollEdgeEffectProvider ?? Fragment;
export const useBottomScrollEdgeRef = nativeEdge?.useScrollEdgeEffectRef ?? (() => undefined);

const BlurMask = MaskedView as unknown as ComponentType<ViewProps & { maskElement: ReactElement }>;

export function BottomScrollEdge({ children, fadeBelow, ...props }: ViewProps & { fadeBelow?: number }) {
  const glassActive = useLiquidGlassActive();
  const { colors, resolvedMode } = useTheme();

  if (glassActive && nativeEdge) {
    const { ScrollEdgeEffect } = nativeEdge;
    return <ScrollEdgeEffect edge="bottom" effect="soft" {...props}>{children}</ScrollEdgeEffect>;
  }

  const backdrop = [styles.backdrop, { bottom: -(fadeBelow ?? 0) }];
  return (
    <View {...props}>
      {glassActive ? (
        <BlurMask
          pointerEvents="none"
          style={backdrop}
          maskElement={<LinearGradient style={StyleSheet.absoluteFill} colors={['transparent', '#000D']} locations={[0, 0.8]} />}
        >
          <BlurView style={StyleSheet.absoluteFill} intensity={30} tint={resolvedMode} />
        </BlurMask>
      ) : fadeBelow !== undefined ? (
        <LinearGradient
          pointerEvents="none"
          style={backdrop}
          colors={[colors.background + '00', colors.background + '8C', colors.background + 'EB', colors.background]}
          locations={[0, 0.35, 0.7, 1]}
        />
      ) : null}
      {children}
    </View>
  );
}

const styles = StyleSheet.create({
  backdrop: { position: 'absolute', left: 0, right: 0, top: -32 },
});
