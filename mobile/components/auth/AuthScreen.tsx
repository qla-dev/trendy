import { useEffect, useRef, useState } from 'react';
import { Trans } from 'react-i18next';
import { ActivityIndicator, Alert, Animated, Easing, Image, Keyboard, KeyboardAvoidingView, Platform, Pressable, ScrollView, StyleSheet, Text, TextInput, useWindowDimensions, View } from 'react-native';
import * as AppleAuthentication from 'expo-apple-authentication';
import * as Google from 'expo-auth-session/providers/google';
import { makeRedirectUri } from 'expo-auth-session';
import * as Haptics from 'expo-haptics';
import * as WebBrowser from 'expo-web-browser';
import Constants from 'expo-constants';
import { LinearGradient } from 'expo-linear-gradient';
import { useReanimatedKeyboardAnimation } from 'react-native-keyboard-controller';
import Reanimated, { useAnimatedStyle, useSharedValue } from 'react-native-reanimated';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useAuth } from '@/context/AuthContext';
import { AppleIcon, GoogleIcon } from '@/components/auth/SocialIcons';
import { LoginParticles } from '@/components/auth/LoginParticles';
import { AppButton } from '@/components/common/AppButton';
import { LegalLinks } from '@/components/common/LegalLinks';
import { useLanguage } from '@/context/LanguageContext';
import { openLegalPage } from '@/lib/publicSite';
import { useTheme } from '@/theme/ThemeProvider';
import { Auth } from '@/services/auth';
import { playClickSound } from '@/lib/sound';
import { Mail } from 'lucide-react-native';

const googleExtra = Constants.expoConfig?.extra?.googleAuth ?? {};
const normalizeGoogleClientId = (value?: string) => value?.trim().replace(/\/+$/, '') || '';
const googleConfig = {
  webClientId: normalizeGoogleClientId(googleExtra.webClientId),
  iosClientId: normalizeGoogleClientId(googleExtra.iosClientId),
  androidClientId: normalizeGoogleClientId(googleExtra.androidClientId),
};
const googleRequestConfig = {
  webClientId: googleConfig.webClientId || 'unconfigured.apps.googleusercontent.com',
  iosClientId: googleConfig.iosClientId || 'unconfigured.apps.googleusercontent.com',
  androidClientId: googleConfig.androidClientId || 'unconfigured.apps.googleusercontent.com',
};
const reversedGoogleClientId = googleConfig.iosClientId
  ? `com.googleusercontent.apps.${googleConfig.iosClientId.replace('.apps.googleusercontent.com', '')}`
  : null;
const reversedAndroidGoogleClientId = googleConfig.androidClientId
  ? `com.googleusercontent.apps.${googleConfig.androidClientId.replace('.apps.googleusercontent.com', '')}`
  : null;

WebBrowser.maybeCompleteAuthSession();

export function AuthScreen() {
  const { signIn } = useAuth();
  const { language, t } = useLanguage();
  const { colors, resolvedMode } = useTheme();
  const insets = useSafeAreaInsets();
  const { width } = useWindowDimensions();
  const [promptingProvider, setPromptingProvider] = useState<'apple' | 'google' | null>(null);
  const [signingInProvider, setSigningInProvider] = useState<'apple' | 'google' | null>(null);
  const [showEmailLogin, setShowEmailLogin] = useState(false);
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [signingInEmail, setSigningInEmail] = useState(false);
  const { height: keyboardHeight } = useReanimatedKeyboardAnimation();
  const providerFooterHeight = useSharedValue(0);
  const providerFooterStyle = useAnimatedStyle(() => ({
    height: providerFooterHeight.value > 0
      ? Math.max(0, providerFooterHeight.value - Math.abs(keyboardHeight.value))
      : undefined,
  }));
  const processedGoogleToken = useRef<string | null>(null);
  const passwordRef = useRef<any>(null);
  const transitionX = useRef(new Animated.Value(width)).current;
  const googleRedirectUri = Platform.OS === 'ios' && reversedGoogleClientId
    ? `${reversedGoogleClientId}:/oauthredirect`
    : Platform.OS === 'android' && reversedAndroidGoogleClientId
      ? `${reversedAndroidGoogleClientId}:/oauthredirect`
      : Platform.OS === 'web'
        ? makeRedirectUri({ path: 'oauthredirect' })
        : undefined;
  const [, googleResponse, promptGoogleSignIn] = Google.useIdTokenAuthRequest({
    ...googleRequestConfig,
    redirectUri: googleRedirectUri,
    selectAccount: true,
  });
  const primaryProvider = Platform.OS === 'ios' ? 'apple' : 'google';
  const providers = Platform.OS === 'ios' ? (['apple', 'google'] as const) : (['google'] as const);
  const providerLabel = (provider: 'apple' | 'google') => t('auth.continueProvider', { provider: provider === 'apple' ? 'Apple' : 'Google' });
  const providerIcon = (provider: 'apple' | 'google', color: string) => provider === 'apple'
    ? <AppleIcon color={color} />
    : <GoogleIcon color={color} />;

  const finishSignIn = async (result: { token: string; user: { id: number; name: string; email: string } }) => {
    await signIn(result.token, result.user);
    transitionX.setValue(width);
    await new Promise<void>(resolve => {
      Animated.timing(transitionX, {
        toValue: 0,
        duration: 360,
        easing: Easing.out(Easing.cubic),
        useNativeDriver: true,
      }).start(() => resolve());
    });
  };

  const showAuthError = (error: unknown) => {
    setPromptingProvider(null);
    setSigningInProvider(null);
    Alert.alert(t('auth.failed'), error instanceof Error ? error.message : t('auth.retry'));
  };

  const showAuthCancelled = () => {
    setPromptingProvider(null);
    setSigningInProvider(null);
  };

  const isAuthCancellation = (error: unknown) => {
    if (!error || typeof error !== 'object') return false;
    const code = 'code' in error ? String(error.code).toUpperCase() : '';
    return code === 'ERR_REQUEST_CANCELED' || code === 'ERR_REQUEST_CANCELLED';
  };

  const openPrivacy = () => {
    void Haptics.selectionAsync();
    void playClickSound();
    void openLegalPage('privacy', language).catch(() => Alert.alert(t('legal.openFailed')));
  };

  const handleSignIn = async (provider: 'apple' | 'google') => {
    Keyboard.dismiss();
    try {
      setPromptingProvider(provider);
      if (provider === 'google') {
        const platformClientId = Platform.OS === 'ios'
          ? googleConfig.iosClientId
          : Platform.OS === 'android'
            ? googleConfig.androidClientId
            : googleConfig.webClientId;
        if (!platformClientId) {
          throw new Error(t('auth.providerNotConfigured', { provider: 'Google' }));
        }
        const result = await promptGoogleSignIn();
        setPromptingProvider(null);
        if (result.type === 'success') {
          setSigningInProvider('google');
        } else if (result.type === 'cancel' || result.type === 'dismiss') {
          showAuthCancelled();
        }
        return;
      }

      if (Platform.OS !== 'ios' || !(await AppleAuthentication.isAvailableAsync())) {
        throw new Error(t('auth.providerNotConfigured', { provider: 'Apple' }));
      }
      const credential = await AppleAuthentication.signInAsync({
        requestedScopes: [
          AppleAuthentication.AppleAuthenticationScope.FULL_NAME,
          AppleAuthentication.AppleAuthenticationScope.EMAIL,
        ],
      });
      if (!credential.identityToken) throw new Error(t('auth.providerTokenMissing', { provider: 'Apple' }));
      setPromptingProvider(null);
      setSigningInProvider('apple');
      const fullName = [credential.fullName?.givenName, credential.fullName?.familyName].filter(Boolean).join(' ');
      await finishSignIn(await Auth.apple(credential.identityToken, fullName, credential.authorizationCode));
    } catch (error) {
      if (isAuthCancellation(error)) {
        showAuthCancelled();
      } else {
        showAuthError(error);
      }
    }
  };

  const providerButton = (provider: 'apple' | 'google', tone: 'dark' | 'secondary', compact = false) => {
    const signingIn = signingInProvider === provider;
    const tint = tone === 'secondary' ? colors.text : resolvedMode === 'dark' ? '#000000' : '#FFFFFF';

    return <AppButton
      key={provider}
      tone={tone}
      label={signingIn ? t('auth.signingIn') : compact ? (provider === 'apple' ? 'Apple' : 'Google') : providerLabel(provider)}
      icon={signingIn ? <ActivityIndicator size="small" color={tint} /> : providerIcon(provider, tint)}
      disabled={signingInEmail || promptingProvider !== null || signingInProvider !== null}
      onPress={() => void handleSignIn(provider)}
    />;
  };

  const handleEmailLogin = async () => {
    const trimmedEmail = email.trim();
    if (!trimmedEmail || !password || signingInEmail || promptingProvider || signingInProvider) return;
    try {
      setSigningInEmail(true);
      const result = await Auth.login(trimmedEmail, password);
      await finishSignIn(result);
    } catch {
      setSigningInEmail(false);
      Alert.alert(t('auth.failed'), t('auth.checkCredentials'));
    }
  };

  useEffect(() => {
    if (!googleResponse) return;
    if (googleResponse.type !== 'success') {
      setPromptingProvider(null);
      setSigningInProvider(null);
      return;
    }
    const idToken = googleResponse.params?.id_token || googleResponse.authentication?.idToken;
    if (!idToken) {
      showAuthError(new Error(t('auth.providerTokenMissing', { provider: 'Google' })));
      return;
    }
    if (processedGoogleToken.current === idToken) return;
    setPromptingProvider(null);
    setSigningInProvider('google');
    processedGoogleToken.current = idToken;
    void Auth.google(idToken)
      .then(finishSignIn)
      .catch(error => {
        processedGoogleToken.current = null;
        showAuthError(error);
      });
  }, [googleResponse]);

  if (showEmailLogin) {
    return (
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : 'height'} style={{ flex: 1, backgroundColor: colors.card }}>
        <ScrollView
          contentContainerStyle={a.emailContent}
          keyboardShouldPersistTaps="handled"
          keyboardDismissMode="on-drag"
        >
          <LinearGradient colors={['#11182A', '#080B12', '#05070B']} style={StyleSheet.absoluteFill} />
          <LoginParticles />
          <View style={[a.emailBrand, { paddingTop: insets.top + 18 }]}>
            <Image source={require('../../assets/icon.png')} style={a.logo} />
            <View style={{ alignItems: 'center', gap: 3 }}>
              <Text style={a.brand}>ABC Doctors</Text>
              <Text style={a.subtitle}>{t('auth.tagline')}</Text>
              <Text style={a.suiteText} numberOfLines={1} adjustsFontSizeToFit minimumFontScale={0.78}>
                <Text style={a.cognipulseText}>Cognipulse.ai</Text>
                <Text> · </Text>
                <Text style={a.qlaText}>qla</Text>
                <Text style={a.devText}>.dev</Text>
              </Text>
            </View>
          </View>

          <View style={[a.sheet, { backgroundColor: colors.card, paddingBottom: 0 }]}>
            <Text style={{ color: colors.text, fontSize: 17, fontWeight: '800', textAlign: 'center' }}>
              {t('auth.emailSignIn')}
            </Text>
            <TextInput
              value={email}
              onChangeText={setEmail}
              placeholder={t('auth.emailAddress')}
              placeholderTextColor={colors.muted}
              keyboardType="email-address"
              autoCapitalize="none"
              autoComplete="email"
              autoFocus
              returnKeyType="next"
              onSubmitEditing={() => passwordRef.current?.focus()}
              editable={!signingInEmail}
              style={[a.input, { backgroundColor: colors.input, color: colors.text }]}
            />
            <TextInput
              ref={passwordRef}
              value={password}
              onChangeText={setPassword}
              placeholder={t('auth.password')}
              placeholderTextColor={colors.muted}
              secureTextEntry
              autoComplete="password"
              returnKeyType="go"
              onSubmitEditing={() => void handleEmailLogin()}
              editable={!signingInEmail}
              style={[a.input, { backgroundColor: colors.input, color: colors.text }]}
            />
            <AppButton
              tone="dark"
              label={t(signingInEmail ? 'auth.signingIn' : 'auth.signIn')}
              icon={signingInEmail ? <ActivityIndicator size="small" color={resolvedMode === 'dark' ? '#000000' : '#FFFFFF'} /> : <Mail size={18} color={resolvedMode === 'dark' ? '#000000' : '#FFFFFF'} />}
              disabled={signingInEmail || promptingProvider !== null || signingInProvider !== null || !email.trim() || !password}
              onPress={() => void handleEmailLogin()}
              full
            />
            <View>
              <View style={a.divider}>
                <View style={[a.dividerLine, { backgroundColor: colors.separator }]} />
                <Text style={[a.dividerLabel, { color: colors.muted }]}>{t('auth.orContinueWith')}</Text>
                <View style={[a.dividerLine, { backgroundColor: colors.separator }]} />
              </View>
              {/* Let the keyboard cover the providers before it starts moving the email controls. */}
              <Reanimated.View style={[a.providerFooter, providerFooterStyle]}>
                <View
                  onLayout={event => { providerFooterHeight.value = event.nativeEvent.layout.height; }}
                  style={[a.providerFooterContent, { paddingBottom: insets.bottom + 26 }]}
                >
                  <View style={a.providerRow}>
                    {providers.map(provider => <View key={provider} style={a.providerCell}>
                      {providerButton(provider, 'secondary', true)}
                    </View>)}
                  </View>
                </View>
              </Reanimated.View>
            </View>
          </View>
        </ScrollView>
        <Animated.View
          pointerEvents="none"
          style={[StyleSheet.absoluteFill, a.transition, { backgroundColor: colors.background, transform: [{ translateX: transitionX }] }]}
        >
          <Image source={require('../../assets/icon.png')} style={a.transitionLogo} />
          <Text style={[a.transitionText, { color: colors.text }]}>ABC Doctors</Text>
        </Animated.View>
      </KeyboardAvoidingView>
    );
  }

  return (
    <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : 'height'} style={{ flex: 1 }}>
      <LinearGradient colors={['#11182A', '#080B12', '#05070B']} style={[StyleSheet.absoluteFill]} />
      <LoginParticles />
      <View style={{ flex: 1, paddingTop: insets.top + 18, paddingBottom: insets.bottom + 14, paddingHorizontal: 18, justifyContent: 'space-between' }}>
        <View style={{ alignItems: 'center', justifyContent: 'center', flex: 1, gap: 7, transform: [{ translateY: -22 }] }}>
          <Image source={require('../../assets/icon.png')} style={a.logo} />
          <View style={{ alignItems: 'center', gap: 3 }}>
            <Text style={a.brand}>ABC Doctors</Text>
            <Text style={a.subtitle}>{t('auth.tagline')}</Text>
            <Text style={a.suiteText} numberOfLines={1} adjustsFontSizeToFit minimumFontScale={0.78}>
              <Text style={a.cognipulseText}>Cognipulse.ai</Text>
              <Text> · </Text>
              <Text style={a.qlaText}>qla</Text>
              <Text style={a.devText}>.dev</Text>
            </Text>
          </View>
        </View>
        <View style={a.loginFooter}>
          <Pressable
            accessibilityRole="link"
            accessibilityLabel={t('auth.privacyLink')}
            onPress={openPrivacy}
            style={({ pressed }) => [a.consentRow, pressed && { opacity: .55 }]}
          >
            <Text style={a.consentText}>
              <Trans i18nKey="auth.consent" components={{ policy: <Text style={[a.consentLink, { color: colors.blue }]} /> }} />
            </Text>
          </Pressable>
          <View style={[a.sheet, {
            backgroundColor: colors.card,
            marginHorizontal: -18,
            marginBottom: -(insets.bottom + 14),
            paddingBottom: 13,
          }]}>
            {providers.map(provider => providerButton(provider, provider === primaryProvider ? 'dark' : 'secondary'))}
            <View style={a.divider}>
              <View style={[a.dividerLine, { backgroundColor: colors.separator }]} />
              <Text style={[a.dividerLabel, { color: colors.muted }]}>{t('auth.or')}</Text>
              <View style={[a.dividerLine, { backgroundColor: colors.separator }]} />
            </View>
            <AppButton
              tone="ghost"
              label={t('auth.emailSignIn')}
              icon={<Mail size={18} color={colors.blue} />}
              onPress={() => { void Haptics.selectionAsync(); setShowEmailLogin(true); }}
            />
            <LegalLinks />
          </View>
        </View>
      </View>
      <Animated.View
        pointerEvents="none"
        style={[
          StyleSheet.absoluteFill,
          a.transition,
          {
            backgroundColor: colors.background,
            transform: [{ translateX: transitionX }],
          },
        ]}
      >
        <Image source={require('../../assets/icon.png')} style={a.transitionLogo} />
        <Text style={[a.transitionText, { color: colors.text }]}>ABC Doctors</Text>
      </Animated.View>
    </KeyboardAvoidingView>
  );
}

const a = StyleSheet.create({
  logo: { width: 84, height: 84, borderRadius: 18 },
  brand: { color: '#fff', fontFamily: 'FacebookSansBold', fontSize: 30, letterSpacing: -.7 },
  subtitle: { color: '#8C93A3', fontSize: 13, marginTop: -2 },
  loginFooter: { gap: 4 },
  emailContent: { flexGrow: 1 },
  emailBrand: { alignItems: 'center', justifyContent: 'center', flex: 1, gap: 7, paddingHorizontal: 18, paddingBottom: 20 },
  sheet: { backgroundColor: '#fff', borderTopLeftRadius: 32, borderTopRightRadius: 32, padding: 19, gap: 11, shadowColor: '#000', shadowOpacity: .3, shadowRadius: 28, shadowOffset: { width: 0, height: 15 } },
  divider: { flexDirection: 'row', alignItems: 'center', gap: 10, marginVertical: 2 },
  dividerLine: { flex: 1, height: StyleSheet.hairlineWidth },
  dividerLabel: { fontSize: 11, fontWeight: '600' },
  providerRow: { flexDirection: 'row', gap: 10 },
  providerCell: { flex: 1 },
  providerFooter: { overflow: 'hidden' },
  providerFooterContent: { flexShrink: 0, paddingTop: 11 },
  consentRow: { minHeight: 24, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 8 },
  consentText: { color: '#8C93A3', textAlign: 'center', fontSize: 10, lineHeight: 15 },
  consentLink: { fontWeight: '800' },
  transition: { zIndex: 100, alignItems: 'center', justifyContent: 'center', gap: 10 },
  transitionLogo: { width: 74, height: 74, borderRadius: 17 },
  transitionText: { fontFamily: 'FacebookSansBold', fontSize: 24 },
  suiteText: { color: '#8C93A3', fontSize: 12, marginTop: 1 },
  cognipulseText: { color: '#FF9500', fontFamily: 'FacebookSansBold', fontSize: 12 },
  qlaText: { color: '#FFFFFF', fontFamily: 'FacebookSansBold', fontSize: 12 },
  devText: { color: '#0195F5', fontFamily: 'FacebookSansBold', fontSize: 12 },
  input: { borderRadius: 14, paddingHorizontal: 14, paddingVertical: 13, fontSize: 15 },
});
