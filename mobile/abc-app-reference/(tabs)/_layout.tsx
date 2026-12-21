import { Tabs } from 'expo-router';
import { NativeTabs } from 'expo-router/unstable-native-tabs';
import * as Haptics from 'expo-haptics';
import { BookOpen, Home, ListChecks, Sparkles } from 'lucide-react-native';
import { useTheme } from '@/theme/ThemeProvider';
import { useLanguage } from '@/context/LanguageContext';
import { useNativeIOSTabsActive } from '@/lib/nativeTabBarPreference';
import { FallbackTabBar } from '@/components/navigation/FallbackTabBar';

const TAB_SCREEN_LISTENERS = { tabPress: () => void Haptics.selectionAsync() };

function IosTabs() {
  const { colors, resolvedMode } = useTheme();
  const { t } = useLanguage();
  return (
    <NativeTabs
        key={resolvedMode}
        tintColor={colors.blue}
        iconColor={{ default: colors.muted, selected: colors.blue }}
        labelStyle={{ default: { color: colors.muted }, selected: { color: colors.blue } }}
        labelVisibilityMode="labeled"
        screenListeners={TAB_SCREEN_LISTENERS}
      >
        {/* `(home)` is a group, not a folder name: that is what keeps this tab's index at `/`,
            so the launch URL resolves instead of falling through to Unmatched Route. */}
        <NativeTabs.Trigger name="(home)">
          <NativeTabs.Trigger.Icon sf={{ default: 'house', selected: 'house.fill' } as any} />
          <NativeTabs.Trigger.Label>{t('tabs.home')}</NativeTabs.Trigger.Label>
        </NativeTabs.Trigger>
        <NativeTabs.Trigger name="quiz">
          <NativeTabs.Trigger.Icon sf={{ default: 'checklist', selected: 'checklist' } as any} />
          <NativeTabs.Trigger.Label>{t('tabs.tests')}</NativeTabs.Trigger.Label>
        </NativeTabs.Trigger>
        <NativeTabs.Trigger name="handbook" disableAutomaticContentInsets>
          <NativeTabs.Trigger.Icon sf={{ default: 'book', selected: 'book.fill' } as any} />
          <NativeTabs.Trigger.Label>{t('tabs.handbook')}</NativeTabs.Trigger.Label>
        </NativeTabs.Trigger>
        <NativeTabs.Trigger name="ai" role="search" disableAutomaticSearchActivation prominent>
          <NativeTabs.Trigger.Icon sf={{ default: 'sparkles', selected: 'sparkles' } as any} />
          <NativeTabs.Trigger.Label>{t('tabs.ai')}</NativeTabs.Trigger.Label>
        </NativeTabs.Trigger>
    </NativeTabs>
  );
}

/**
 * The bar Android draws, and the one iOS falls back to — either because the device predates the
 * glass APIs or because the user turned the toggle off. fitness splits the same way, in
 * TabsLayout's NativeTabsLayout / FallbackTabsLayout pair.
 */
function FallbackTabs() {
  const { t } = useLanguage();
  return (
    <Tabs
      screenListeners={TAB_SCREEN_LISTENERS}
      screenOptions={{ headerShown: false }}
      tabBar={props => <FallbackTabBar {...props} />}
    >
      <Tabs.Screen name="(home)" options={{ title: t('tabs.home'), tabBarIcon: ({ color, size }) => <Home color={color} size={size} /> }} />
      <Tabs.Screen name="quiz" options={{ title: t('tabs.tests'), tabBarIcon: ({ color, size }) => <ListChecks color={color} size={size} /> }} />
      <Tabs.Screen name="handbook" options={{ title: t('tabs.handbook'), tabBarIcon: ({ color, size }) => <BookOpen color={color} size={size} /> }} />
      <Tabs.Screen name="ai" options={{ title: t('tabs.ai'), tabBarIcon: ({ color, size }) => <Sparkles color={color} size={size} /> }} />
    </Tabs>
  );
}

/**
 * Which bar is on is a property of the device and the preference, not of the platform: iOS
 * before the glass APIs, and iOS 26 with the toggle off, both take the fallback. Switching on
 * `Platform.OS === 'ios'` alone left the glass tab bar under the fallback headers.
 */
export default function TabsLayout() {
  const usesNativeTabs = useNativeIOSTabsActive();
  return usesNativeTabs ? <IosTabs /> : <FallbackTabs />;
}
