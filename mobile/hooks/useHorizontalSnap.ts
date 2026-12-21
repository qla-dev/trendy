import { useRef } from 'react';
import { Platform, type NativeScrollEvent, type NativeSyntheticEvent, type ViewStyle } from 'react-native';
import * as Haptics from 'expo-haptics';

type ScrollEvent = NativeSyntheticEvent<NativeScrollEvent>;

export function useHorizontalSnap(interval: number, leadingInset = 0, enabled = true) {
  const lastOffset = useRef(0);
  const web = Platform.OS === 'web';
  const webInset: ViewStyle & { scrollPaddingLeft: number } = { scrollPaddingLeft: leadingInset };

  const settle = ({ nativeEvent }: ScrollEvent) => {
    const offset = Math.max(0, nativeEvent.contentOffset.x);
    if (Math.abs(lastOffset.current - offset) < 1) return;
    lastOffset.current = offset;
    void Haptics.selectionAsync();
  };

  return {
    resetOffset: () => { lastOffset.current = 0; },
    style: enabled && web ? webInset : undefined,
    props: enabled ? {
      pagingEnabled: web || undefined,
      snapToInterval: web ? undefined : interval,
      decelerationRate: web ? undefined : 'fast' as const,
      onMomentumScrollEnd: settle,
      onScrollEndDrag: (event: ScrollEvent) => {
        const { contentOffset, targetContentOffset } = event.nativeEvent;
        if (targetContentOffset && Math.abs(targetContentOffset.x - contentOffset.x) < 1) settle(event);
      },
    } : {},
  };
}
