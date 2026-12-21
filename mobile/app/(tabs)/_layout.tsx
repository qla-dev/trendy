import { Redirect, Tabs } from 'expo-router';
import { ClipboardList, ScanLine, ShoppingCart, Sparkles } from 'lucide-react-native';
import { useTheme } from '@/theme/ThemeProvider';
import { useAuth } from '@/context/AuthContext';

/**
 * Four tabs, ABC-Doctors style: three read-only data views, with Sara AI chat on the far right.
 * The plain `Tabs` navigator (not the iOS-only native tabs) is used so the same bar renders in the
 * browser for the web preview. Guarded: a signed-out visitor is bounced back to the gate at `/`.
 */
export default function TabsLayout() {
  const { colors } = useTheme();
  const { ready, authenticated } = useAuth();

  if (ready && !authenticated) return <Redirect href="/" />;

  return (
    <Tabs
      screenOptions={{
        headerShown: false,
        tabBarActiveTintColor: colors.blue,
        tabBarInactiveTintColor: colors.muted,
        tabBarStyle: {
          backgroundColor: colors.card,
          borderTopColor: colors.separator ?? colors.muted + '33',
        },
      }}
    >
      <Tabs.Screen
        name="narudzbe"
        options={{ title: 'Narudžbe', tabBarIcon: ({ color, size }) => <ShoppingCart color={color} size={size} /> }}
      />
      <Tabs.Screen
        name="ai-skenovi"
        options={{ title: 'AI skenovi', tabBarIcon: ({ color, size }) => <ScanLine color={color} size={size} /> }}
      />
      <Tabs.Screen
        name="nalozi"
        options={{ title: 'Nalozi', tabBarIcon: ({ color, size }) => <ClipboardList color={color} size={size} /> }}
      />
      <Tabs.Screen
        name="chat"
        options={{ title: 'Sara AI', tabBarIcon: ({ color, size }) => <Sparkles color={color} size={size} /> }}
      />
    </Tabs>
  );
}
