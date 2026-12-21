import { router, Tabs } from 'expo-router';
import { NativeTabs } from 'expo-router/unstable-native-tabs';
import * as Haptics from 'expo-haptics';
import { ClipboardList, ScanLine, ShoppingCart, Sparkles } from 'lucide-react-native';
import { useTheme } from '@/theme/ThemeProvider';
import { useNativeIOSTabsActive } from '@/lib/nativeTabBarPreference';
import { FallbackTabBar } from '@/components/navigation/FallbackTabBar';

const TAB_SCREEN_LISTENERS = { tabPress: () => void Haptics.selectionAsync() };

/** The four eNalog tabs: three read-only data areas, then Sara on the far right. */
function IosTabs() {
  const { colors, resolvedMode } = useTheme();
  return (
    <NativeTabs
      key={resolvedMode}
      tintColor={colors.blue}
      iconColor={{ default: colors.muted, selected: colors.blue }}
      labelStyle={{ default: { color: colors.muted }, selected: { color: colors.blue } }}
      labelVisibilityMode="labeled"
      screenListeners={TAB_SCREEN_LISTENERS}
    >
      <NativeTabs.Trigger name="(orders)" disableAutomaticContentInsets>
        <NativeTabs.Trigger.Icon sf={{ default: 'cart', selected: 'cart.fill' } as any} />
        <NativeTabs.Trigger.Label>Narudžbe</NativeTabs.Trigger.Label>
      </NativeTabs.Trigger>
      <NativeTabs.Trigger name="ai-skenovi" disableAutomaticContentInsets>
        <NativeTabs.Trigger.Icon sf={{ default: 'doc.text.viewfinder', selected: 'doc.text.viewfinder' } as any} />
        <NativeTabs.Trigger.Label>AI skenovi</NativeTabs.Trigger.Label>
      </NativeTabs.Trigger>
      <NativeTabs.Trigger name="nalozi" disableAutomaticContentInsets>
        <NativeTabs.Trigger.Icon sf={{ default: 'list.clipboard', selected: 'list.clipboard.fill' } as any} />
        <NativeTabs.Trigger.Label>Nalozi</NativeTabs.Trigger.Label>
      </NativeTabs.Trigger>
      {/* Emit tabPress without selecting a tab behind the modal, so X returns to the current list. */}
      <NativeTabs.Trigger name="sara" role="search" disableAutomaticSearchActivation prominent disabled
        listeners={{ tabPress: () => router.navigate('/sara-chat') }}>
        <NativeTabs.Trigger.Icon sf={{ default: 'sparkles', selected: 'sparkles' } as any} />
        <NativeTabs.Trigger.Label>Sara</NativeTabs.Trigger.Label>
      </NativeTabs.Trigger>
    </NativeTabs>
  );
}

function FallbackTabs() {
  return (
    <Tabs
      screenListeners={TAB_SCREEN_LISTENERS}
      screenOptions={{ headerShown: false }}
      tabBar={props => <FallbackTabBar {...props} />}
    >
      <Tabs.Screen name="(orders)" options={{ title: 'Narudžbe', tabBarIcon: ({ color, size }) => <ShoppingCart color={color} size={size} /> }} />
      <Tabs.Screen name="ai-skenovi" options={{ title: 'AI skenovi', tabBarIcon: ({ color, size }) => <ScanLine color={color} size={size} /> }} />
      <Tabs.Screen name="nalozi" options={{ title: 'Nalozi', tabBarIcon: ({ color, size }) => <ClipboardList color={color} size={size} /> }} />
      <Tabs.Screen
        name="sara"
        options={{ title: 'Sara', tabBarIcon: ({ color, size }) => <Sparkles color={color} size={size} /> }}
        listeners={{ tabPress: e => { e.preventDefault(); router.navigate('/sara-chat'); } }}
      />
    </Tabs>
  );
}

export default function TabsLayout() {
  const usesNativeTabs = useNativeIOSTabsActive();
  return usesNativeTabs ? <IosTabs /> : <FallbackTabs />;
}
