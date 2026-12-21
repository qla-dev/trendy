import { useEffect, useMemo } from 'react';
import { Platform } from 'react-native';
import { ChevronLeft } from 'lucide-react-native';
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
import { LanguageProvider, useLanguage } from '@/context/LanguageContext';
import { HeaderCircleButton } from '@/components/common/HeaderCircleButton';
import { plainStackHeaderWhenGlassOff } from '@/components/navigation/PlainStackHeader';
import { PracticeLogin } from '@/components/mark/PracticeLogin';
import { AuthProvider, useAuth } from '@/context/AuthContext';
import { AuthScreen } from '@/components/auth/AuthScreen';
import { ErrorBoundary } from '@/components/common/ErrorBoundary';
import { StreakSheetProvider } from '@/components/common/StreakSheet';
import { configurePurchases, purchasesAvailable, identifyUser } from '@/lib/purchases';
import { useOTAUpdate } from '@/hooks/useOTAUpdate';
import { useLearningXpSync } from '@/hooks/useDailyChallenge';
import { useStudyReminderNavigation } from '@/hooks/useStudyReminderNavigation';
import { useStudyReminderSchedule } from '@/hooks/useStudyReminderSchedule';
import { useVoucherLink } from '@/hooks/useVoucherLink';
import '@/i18n';
import { useLiquidGlassActive } from '@/lib/nativeTabBarPreference';
import { createNativeHeaderIconButtonItem } from '@/lib/nativeHeaderItems';

const queryClient = new QueryClient({
  defaultOptions: { queries: { staleTime: 60_000, retry: 2 } },
});

function RootStack() {
  useStudyReminderNavigation();
  const { ready, authenticated } = useAuth();
  const { colors, resolvedMode } = useTheme();
  const { t } = useLanguage();
  const glassActive = useLiquidGlassActive();
  const isDark = resolvedMode === 'dark';

  /**
   * react-navigation's own theme, which expo-router reads in the places our ThemeProvider cannot
   * reach: the native tab scene paints itself from `colors.background` (ScreenContent in
   * NativeTabsView.shared) and the header from `colors.card` (useHeaderConfigProps). Left unset it
   * is the LIGHT default — that is the white that showed through mid-transition on a dark screen,
   * and the light chrome on the header buttons.
   *
   * `card` is set to the background rather than to our card colour on purpose: iOS 26's glass
   * samples it during tab and header transitions, so it has to be solid and in step with what is
   * behind it. fitness's App.tsx keeps the two equal for exactly this reason.
   */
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
    // Without this the window behind the navigator flashes white on a cold start in dark mode.
    void SystemUI.setBackgroundColorAsync(colors.background);
  }, [colors.background]);

  if (!ready) return null;
  if (!authenticated) return <PracticeLogin />;
  return (
    <NavigationThemeProvider value={navigationTheme}>
      <StatusBar style={isDark ? 'light' : 'dark'} />
      <Stack
        screenOptions={({ navigation }) => ({
          header: plainStackHeaderWhenGlassOff(glassActive),
          // Chevron only: the route group name is an implementation detail.
          headerBackButtonDisplayMode: 'minimal',
          headerBackVisible: glassActive ? false : undefined,
          unstable_headerLeftItems: glassActive ? ({ canGoBack }) => canGoBack ? [createNativeHeaderIconButtonItem({
            sfSymbol: 'chevron.backward',
            accessibilityLabel: t('common.back'),
            identifier: 'stack-back',
            tintColor: colors.blue,
            onPress: () => navigation.goBack(),
          })] : [] : undefined,
          headerLeft: glassActive ? undefined : ({ canGoBack }) => canGoBack ? (
            <HeaderCircleButton accessibilityLabel={t('common.back')} onPress={() => navigation.goBack()}>
              <ChevronLeft size={22} color={colors.blue} />
            </HeaderCircleButton>
          ) : null,
          headerShadowVisible: false,
          headerTintColor: colors.blue,
          headerTitleStyle: { color: colors.text },
          contentStyle: { backgroundColor: colors.background },
          /**
           * No painted bar. A tab's header is transparent because a large title forces it to be,
           * and a pushed screen has to be told — otherwise the app is glass everywhere except the
           * screens you push, which is exactly where the seam shows.
           *
           * Screens under this stack scroll with `contentInsetAdjustmentBehavior="automatic"`, so
           * iOS insets them below the bar and lets the content pass under it.
           */
          // Browser ScrollViews do not apply native automatic header insets.
          headerTransparent: glassActive,
          headerStyle: { backgroundColor: glassActive ? 'transparent' : colors.background },
        })}
      >
        <Stack.Screen name="(tabs)" options={{ headerShown: false }} />
        {/* Chat and voice live outside the tab navigator, as freightbook does with app/lena.tsx:
            an immersive full-bleed surface, not a themed screen with a tab bar under it. */}
        <Stack.Screen name="chat" options={{ headerShown: false, animation: "slide_from_bottom", animationDuration: 280 }} />
        <Stack.Screen name="settings" options={{ presentation: "modal" }} />
        <Stack.Screen name="usage" options={{ presentation: "modal" }} />
        <Stack.Screen name="voucher" options={{ presentation: "modal" }} />
        <Stack.Screen name="patient-preference" options={{
          presentation: 'formSheet',
          sheetAllowedDetents: [0.75],
          sheetCornerRadius: 32,
          sheetGrabberVisible: true,
          gestureEnabled: true,
          headerBackVisible: false,
          ...(Platform.OS === 'android' ? { animation: 'slide_from_bottom' } : {}),
        }} />
        <Stack.Screen name="store" options={{ headerShown: false, presentation: "modal" }} />
        <Stack.Screen name="voice" options={{ headerShown: false, presentation: "fullScreenModal", animation: "fade" }} />
      </Stack>
    </NavigationThemeProvider>
  );
}

function AuthGate() {
  const { authenticated, ready, user } = useAuth();
  useOTAUpdate();
  useVoucherLink(ready && authenticated);
  useLearningXpSync(authenticated ? user?.id : undefined);
  useStudyReminderSchedule(ready, authenticated ? user?.id : undefined);

  useEffect(() => {
    if (purchasesAvailable()) configurePurchases();
  }, []);

  useEffect(() => {
    if (authenticated && user && purchasesAvailable()) {
      void identifyUser(user.id);
    }
  }, [authenticated, user]);

  if (!ready) return null;
  if (!authenticated) return <AuthScreen />;

  return (
    <BottomSheetModalProvider>
      <ErrorBoundary>
        <StreakSheetProvider>
          <RootStack />
        </StreakSheetProvider>
      </ErrorBoundary>
    </BottomSheetModalProvider>
  );
}

export default function RootLayout() {
  const [fontsLoaded] = useFonts({
    FacebookSansBold: require('../assets/fonts/FacebookSansBold.ttf'),
  });

  if (!fontsLoaded) return null;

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
