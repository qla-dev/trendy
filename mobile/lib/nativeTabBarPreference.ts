import { useAppPreferencesStore } from '@/stores/appPreferencesStore';
import { canUseLiquidGlass } from '@/lib/liquidGlass';

/**
 * Reactive "effective" flag for the native iOS tab bar: true only when the
 * device supports the iOS 26 glass APIs AND the user has enabled the toggle.
 * The preference hook must run every render, so it is hoisted out of the `&&`
 * to satisfy `react-hooks/rules-of-hooks`.
 */
export function useNativeIOSTabsActive(): boolean {
  return useLiquidGlassActive();
}

/** All glass surfaces follow the same persisted preference as the tab bar. */
export function useLiquidGlassActive(): boolean {
  const enabled = useAppPreferencesStore((s) => s.liquidGlassTabBarEnabled);
  return canUseLiquidGlass() && enabled;
}

/**
 * Screen-owned headers provide the same controls on all platforms without Liquid Glass.
 */
export function useNativeIOSHeadersActive(): boolean {
  return useLiquidGlassActive();
}
