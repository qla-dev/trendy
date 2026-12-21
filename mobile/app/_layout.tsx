import { useEffect, useMemo } from 'react';
import { Image, View } from 'react-native';
import { useFonts } from 'expo-font';
import { StatusBar } from 'expo-status-bar';
import { DarkTheme, DefaultTheme, Stack, ThemeProvider as NavigationThemeProvider } from 'expo-router';
import type { Theme } from 'expo-router';
import * as SystemUI from 'expo-system-ui';
import { GestureHandlerRootView } from 'react-native-gesture-handler';
import { KeyboardProvider } from 'react-native-keyboard-controller';
import { BottomSheetModalProvider } from '@gorhom/bottom-sheet';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { ThemeProvider, useTheme } from '@/theme/ThemeProvider';
import { LanguageProvider } from '@/context/LanguageContext';
import { useNativeIOSHeadersActive } from '@/lib/nativeTabBarPreference';
import { AuthProvider, useAuth } from '@/context/AuthContext';
import { AuthScreen } from '@/components/auth/AuthScreen';
import { ErrorBoundary } from '@/components/common/ErrorBoundary';
import '@/i18n';

const queryClient = new QueryClient({
  defaultOptions: { queries: { staleTime: 60_000, retry: 2 } },
});

function RootStack() {
  const { colors, resolvedMode } = useTheme();
  const glass = useNativeIOSHeadersActive();
  const isDark = resolvedMode === 'dark';

  const navigationTheme = useMemo<Theme>(() => {
    const base = isDark ? DarkTheme : DefaultTheme;
    return {
      ...base,
      dark: isDark,
      colors: {
        ...base.colors,
        primary: colors.blue,
        background: colors.background,
        card: colors.background,
        text: colors.text,
        border: colors.separator,
        notification: colors.blue,
      },
    };
  }, [isDark, colors]);

  useEffect(() => {
    void SystemUI.setBackgroundColorAsync(colors.background);
  }, [colors.background]);

  return (
    <NavigationThemeProvider value={navigationTheme}>
      <StatusBar style={isDark ? 'light' : 'dark'} />
      <Stack
        screenOptions={{
          headerShown: false,
          headerBackButtonDisplayMode: 'minimal',
          headerShadowVisible: false,
          headerTintColor: colors.blue,
          headerTitleStyle: { color: colors.text },
          contentStyle: { backgroundColor: colors.background },
        }}
      >
        <Stack.Screen name="(tabs)" />
        {/* Set up the native bar before the transition. Toggling a modal header remounts its content on iOS. */}
        <Stack.Screen name="sara-chat" options={{
          presentation: 'card', animation: 'slide_from_bottom', title: 'Sara',
          headerShown: glass, headerBackVisible: false, headerLargeTitleEnabled: false, headerTransparent: glass,
        }} />
        <Stack.Screen name="profil" options={{ presentation: 'modal' }} />
      </Stack>
    </NavigationThemeProvider>
  );
}

function LaunchScreen() {
  return (
    <View style={{ flex: 1, backgroundColor: '#2C2C2E', alignItems: 'center', justifyContent: 'center' }}>
      <Image accessibilityLabel="eNalog" source={require('../assets/enalog-foreground.png')} style={{ width: 274, height: 274 }} />
    </View>
  );
}

function AuthGate() {
  const { authenticated, ready } = useAuth();

  if (!ready) return <LaunchScreen />;
  if (!authenticated) return <AuthScreen />;

  return (
    <BottomSheetModalProvider>
      <ErrorBoundary>
        <RootStack />
      </ErrorBoundary>
    </BottomSheetModalProvider>
  );
}

export default function RootLayout() {
  const [fontsLoaded] = useFonts({
    FacebookSansBold: require('../assets/fonts/FacebookSansBold.ttf'),
  });

  if (!fontsLoaded) return <LaunchScreen />;

  return (
    <GestureHandlerRootView style={{ flex: 1 }}>
      <KeyboardProvider>
        <SafeAreaProvider>
          <QueryClientProvider client={queryClient}>
            <ThemeProvider>
              <LanguageProvider>
                <AuthProvider>
                  <AuthGate />
                </AuthProvider>
              </LanguageProvider>
            </ThemeProvider>
          </QueryClientProvider>
        </SafeAreaProvider>
      </KeyboardProvider>
    </GestureHandlerRootView>
  );
}
