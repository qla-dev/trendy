import { useContext } from 'react';
import { Platform, View } from 'react-native';
import { router, Stack } from 'expo-router';
import { ScreenPresentationContext } from 'expo-router/build/react-navigation/native-stack/utils/ScreenPresentationContext';
import { X } from 'lucide-react-native';
import { FallbackTabHeader } from '@/components/common/TabHeader';
import { createNativeHeaderIconButtonItem } from '@/lib/nativeHeaderItems';
import { useNativeIOSHeadersActive } from '@/lib/nativeTabBarPreference';
import { useTheme } from '@/theme/ThemeProvider';

// Keep the sheet mounted when its Liquid Glass switch changes the inner navigation bar.
export default function ProfileLayout() {
  const { colors } = useTheme();
  const glass = useNativeIOSHeadersActive();
  const presentation = useContext(ScreenPresentationContext);
  const close = () => router.canGoBack() ? router.back() : router.replace('/');
  const action = { accessibilityLabel: 'Zatvori', onPress: close };

  return (
    <View style={{ flex: 1, backgroundColor: colors.background }} collapsable={false}>
      <FallbackTabHeader title="Račun" compact skipTopInset={Platform.OS === 'ios' && presentation === 'modal'}
        right={[{ ...action, icon: <X size={22} color={colors.blue} /> }]} />
      <Stack screenOptions={{
        title: 'Račun', headerShown: glass, headerBackVisible: false, headerLargeTitleEnabled: false,
        headerTransparent: glass, headerShadowVisible: false, headerTitleStyle: { color: colors.text },
        contentStyle: { backgroundColor: colors.background },
        unstable_headerRightItems: glass ? () => [createNativeHeaderIconButtonItem({
          ...action, sfSymbol: 'xmark', identifier: 'close', tintColor: colors.blue, separated: true,
        })] : undefined,
      }} />
    </View>
  );
}
