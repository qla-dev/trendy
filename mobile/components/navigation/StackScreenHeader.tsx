import { useContext, type ComponentProps, type ReactNode } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { Stack, type NativeStackHeaderItem } from 'expo-router';
import { HeaderHeightContext } from 'expo-router/build/react-navigation/elements/Header/HeaderHeightContext';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { HeaderCircleButton } from '@/components/common/HeaderCircleButton';
import { createNativeHeaderIconButtonItem, createNativeHeaderTextButtonItem } from '@/lib/nativeHeaderItems';
import { useNativeIOSHeadersActive } from '@/lib/nativeTabBarPreference';
import { useTheme } from '@/theme/ThemeProvider';

type HeaderAction = {
  identifier: string;
  accessibilityLabel: string;
  onPress: () => void;
} & ({ sfSymbol: string; icon: ReactNode } | { label: string });

export function StackScreenHeader({ title, left, right }: { title: string; left: HeaderAction; right?: HeaderAction | HeaderAction[] }) {
  const glass = useNativeIOSHeadersActive();
  const { colors } = useTheme();
  const actions = Array.isArray(right) ? right : right ? [right] : [];
  const nativeItem = (action: HeaderAction): NativeStackHeaderItem => 'label' in action
    ? createNativeHeaderTextButtonItem({ ...action, tintColor: colors.blue })
    : createNativeHeaderIconButtonItem({ ...action, tintColor: colors.blue });
  const plainItem = (action: HeaderAction) => 'label' in action ? (
    <Pressable
      key={action.identifier}
      accessibilityRole="button"
      accessibilityLabel={action.accessibilityLabel}
      onPress={action.onPress}
      style={headerStyles.textAction}
    >
      <Text style={{ color: colors.blue, fontSize: 15, fontWeight: '600' }}>{action.label}</Text>
    </Pressable>
  ) : (
    <HeaderCircleButton key={action.identifier} accessibilityLabel={action.accessibilityLabel} onPress={action.onPress}>
      {action.icon}
    </HeaderCircleButton>
  );

  return <Stack.Screen options={{
    title,
    headerBackVisible: false,
    headerLargeTitleEnabled: false,
    unstable_headerLeftItems: glass ? () => [nativeItem(left)] : undefined,
    unstable_headerRightItems: glass && actions.length ? () => [...actions].reverse().map(nativeItem) : undefined,
    headerLeft: glass ? undefined : () => plainItem(left),
    headerRight: !glass && actions.length ? () => (
      actions.length === 1 ? plainItem(actions[0]) : <View style={headerStyles.actions}>{actions.map(plainItem)}</View>
    ) : undefined,
  }} />;
}

const headerStyles = StyleSheet.create({
  actions: { flexDirection: 'row', alignItems: 'center', gap: 6 },
  textAction: { minHeight: 44, justifyContent: 'center', paddingHorizontal: 5 },
});

export function StackHeaderScrollView({ contentContainerStyle, contentInset, scrollIndicatorInsets, ...props }: ComponentProps<typeof ScrollView>) {
  const glass = useNativeIOSHeadersActive();
  const headerHeight = useContext(HeaderHeightContext) ?? 0;
  const { bottom } = useSafeAreaInsets();
  const paddingTop = StyleSheet.flatten(contentContainerStyle)?.paddingTop;
  // Use the measured height once, even when UIKit changes its scroll-edge appearance.
  return (
    <ScrollView
      {...props}
      contentInsetAdjustmentBehavior={glass ? 'never' : 'automatic'}
      automaticallyAdjustsScrollIndicatorInsets={!glass}
      contentContainerStyle={[
        contentContainerStyle,
        glass && { paddingTop: headerHeight + (typeof paddingTop === 'number' ? paddingTop : 0) },
      ]}
      contentInset={glass ? { ...contentInset, bottom: contentInset?.bottom ?? bottom } : contentInset}
      scrollIndicatorInsets={glass ? { ...scrollIndicatorInsets, top: headerHeight, bottom } : scrollIndicatorInsets}
    />
  );
}
