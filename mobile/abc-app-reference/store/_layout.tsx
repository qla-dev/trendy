import { Stack, router } from 'expo-router';
import { X } from 'lucide-react-native';
import { HeaderCircleButton } from '@/components/common/HeaderCircleButton';
import { plainStackHeaderWhenGlassOff } from '@/components/navigation/PlainStackHeader';
import { useLanguage } from '@/context/LanguageContext';
import { createNativeHeaderIconButtonItem } from '@/lib/nativeHeaderItems';
import { useLiquidGlassActive } from '@/lib/nativeTabBarPreference';
import { useTheme } from '@/theme/ThemeProvider';

function closeStoreScreen() {
  if (router.canGoBack()) router.back();
  else router.replace('/');
}

export default function StoreLayout() {
  const { colors } = useTheme();
  const { t } = useLanguage();
  const glass = useLiquidGlassActive();
  const closeLabel = t('common.close');

  return (
    <Stack
      screenOptions={{
        header: plainStackHeaderWhenGlassOff(glass),
        title: t('store.title'),
        headerShadowVisible: false,
        headerBackVisible: false,
        headerTintColor: colors.blue,
        headerTitleAlign: 'center',
        headerTitleStyle: { color: colors.text },
        headerTransparent: glass,
        headerStyle: { backgroundColor: glass ? 'transparent' : colors.card },
        scrollEdgeEffects: glass ? { top: 'hidden' } : undefined,
        unstable_headerLeftItems: glass ? () => [createNativeHeaderIconButtonItem({
          sfSymbol: 'xmark',
          identifier: 'store-close',
          tintColor: colors.text,
          accessibilityLabel: closeLabel,
          onPress: closeStoreScreen,
        })] : undefined,
        headerLeft: glass ? undefined : () => (
          <HeaderCircleButton accessibilityLabel={closeLabel} onPress={closeStoreScreen}>
            <X size={23} color={colors.text} />
          </HeaderCircleButton>
        ),
        contentStyle: { backgroundColor: colors.background },
      }}
    />
  );
}
