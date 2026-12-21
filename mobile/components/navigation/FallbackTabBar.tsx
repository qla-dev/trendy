import { Platform, StyleSheet, Text, View } from 'react-native';
import type { BottomTabBarProps } from 'expo-router/build/react-navigation/bottom-tabs/types';
import { PlatformPressable } from 'expo-router/build/react-navigation/elements/PlatformPressable';
import { useLinkBuilder } from 'expo-router/build/react-navigation/native/useLinkBuilder';
import { BottomScrollEdge } from '@/components/common/BottomScrollEdge';
import { useTheme } from '@/theme/ThemeProvider';

const PILL_HEIGHT = 60;
const PILL_GAP = 8;

export function fallbackTabBarInset(bottom: number) {
  return PILL_HEIGHT + Math.max(bottom, PILL_GAP);
}

export function FallbackTabBar({ state, descriptors, emitter, navigateToTab, insets }: BottomTabBarProps) {
  const { colors, resolvedMode } = useTheme();
  const { buildHref } = useLinkBuilder();
  const dark = resolvedMode === 'dark';
  const chrome = {
    backgroundColor: dark ? 'rgba(0, 0, 0, 0.9)' : '#FFFFFF',
    borderColor: dark ? '#171B21' : '#DADEE7',
  };
  const tabs = state.routes.filter(route => route.name !== 'sara');
  const mark = state.routes.find(route => route.name === 'sara');

  const renderTab = (route: (typeof state.routes)[number], separated = false) => {
    const { options } = descriptors[route.key];
    const focused = state.routes[state.index]?.key === route.key;
    const label = typeof options.tabBarLabel === 'string' ? options.tabBarLabel : options.title ?? route.name;
    const tint = focused ? colors.blue : separated ? colors.text : colors.muted;
    return (
      <PlatformPressable
        key={route.key}
        href={buildHref(route.name, route.params)}
        role={Platform.OS === 'ios' ? 'button' : 'tab'}
        aria-selected={focused}
        accessibilityLabel={options.tabBarAccessibilityLabel ?? label}
        testID={options.tabBarButtonTestID}
        pressOpacity={0.82}
        onPress={() => {
          const event = emitter.emit({ type: 'tabPress', target: route.key, canPreventDefault: true });
          if (!focused && !event.defaultPrevented) navigateToTab(route.key);
        }}
        onLongPress={() => emitter.emit({ type: 'tabLongPress', target: route.key })}
        style={separated
          ? [styles.surface, styles.separated, chrome]
          : [styles.tab, focused && { backgroundColor: colors.blue + '1F' }]}
      >
        {options.tabBarIcon?.({ focused, color: tint, size: separated ? 24 : 22 })}
        {!separated ? (
          <Text numberOfLines={1} style={[styles.label, { color: tint, fontWeight: focused ? '600' : '500' }]}>
            {label}
          </Text>
        ) : null}
      </PlatformPressable>
    );
  };

  return (
    <BottomScrollEdge style={styles.overlay} fadeBelow={0} pointerEvents="box-none">
      <View
        accessibilityRole="tablist"
        pointerEvents="box-none"
        style={[styles.row, {
          paddingLeft: insets.left + 12,
          paddingRight: insets.right + 12,
          paddingBottom: Math.max(insets.bottom, PILL_GAP),
        }]}
      >
        <View style={[styles.surface, styles.main, chrome]}>
          {tabs.map(route => renderTab(route))}
        </View>
        {mark ? renderTab(mark, true) : null}
      </View>
    </BottomScrollEdge>
  );
}

const shadow = { shadowColor: '#000000', shadowOffset: { width: 0, height: 2 }, shadowRadius: 8 };

const styles = StyleSheet.create({
  overlay: { position: 'absolute', left: 0, right: 0, bottom: 0 },
  row: { flexDirection: 'row', alignItems: 'flex-end', gap: PILL_GAP },
  surface: { height: PILL_HEIGHT, borderRadius: PILL_HEIGHT / 2, borderWidth: StyleSheet.hairlineWidth },
  main: {
    flex: 1, flexDirection: 'row', alignItems: 'center', padding: 5,
    ...Platform.select({ ios: { ...shadow, shadowOpacity: 0.12 }, android: { elevation: 3 } }),
  },
  separated: {
    width: PILL_HEIGHT, alignItems: 'center', justifyContent: 'center',
    ...Platform.select({ ios: { ...shadow, shadowOpacity: 0.18 }, android: { elevation: 4 } }),
  },
  tab: { flex: 1, height: PILL_HEIGHT - 10, borderRadius: (PILL_HEIGHT - 10) / 2, alignItems: 'center', justifyContent: 'center', gap: 2 },
  label: { fontSize: 11 },
});
