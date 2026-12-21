import { useState } from 'react';
import { ActivityIndicator, Alert, Platform } from 'react-native';
import * as AppleAuthentication from 'expo-apple-authentication';
import * as Google from 'expo-auth-session/providers/google';
import { makeRedirectUri } from 'expo-auth-session';
import * as WebBrowser from 'expo-web-browser';
import Constants from 'expo-constants';
import { useLanguage } from '@/context/LanguageContext';
import { useTheme } from '@/theme/ThemeProvider';
import { AppleIcon, GoogleIcon } from '@/components/auth/SocialIcons';
import { SettingsRow } from '@/components/common/Rows';
import { Auth, type SignInMethod } from '@/services/auth';

WebBrowser.maybeCompleteAuthSession();

const googleExtra = Constants.expoConfig?.extra?.googleAuth ?? {};
const normalizeGoogleClientId = (value?: string) => value?.trim().replace(/\/+$/, '') || '';
const googleConfig = {
  webClientId: normalizeGoogleClientId(googleExtra.webClientId),
  iosClientId: normalizeGoogleClientId(googleExtra.iosClientId),
  androidClientId: normalizeGoogleClientId(googleExtra.androidClientId),
};
export const hasGoogleSignIn = !!Platform.select({
  ios: googleConfig.iosClientId,
  android: googleConfig.androidClientId,
  web: googleConfig.webClientId,
});
const reversedIos = googleConfig.iosClientId
  ? `com.googleusercontent.apps.${googleConfig.iosClientId.replace('.apps.googleusercontent.com', '')}`
  : null;
const reversedAndroid = googleConfig.androidClientId
  ? `com.googleusercontent.apps.${googleConfig.androidClientId.replace('.apps.googleusercontent.com', '')}`
  : null;

type Props = {
  provider: 'google' | 'apple';
  methods: SignInMethod[];
  onUpdated: () => void;
  last?: boolean;
};

export function SignInMethodRow({ provider, methods, onUpdated, last }: Props) {
  const { colors, resolvedMode } = useTheme();
  const { t } = useLanguage();
  const [working, setWorking] = useState(false);
  const linked = methods.find(m => m.provider === provider);
  const connected = !!linked;

  const googleRedirectUri = Platform.OS === 'ios' && reversedIos
    ? `${reversedIos}:/oauthredirect`
    : Platform.OS === 'android' && reversedAndroid
      ? `${reversedAndroid}:/oauthredirect`
      : Platform.OS === 'web'
        ? makeRedirectUri({ path: 'oauthredirect' })
        : undefined;

  const [, , promptGoogle] = Google.useIdTokenAuthRequest({
    webClientId: googleConfig.webClientId || 'unconfigured.apps.googleusercontent.com',
    iosClientId: googleConfig.iosClientId || 'unconfigured.apps.googleusercontent.com',
    androidClientId: googleConfig.androidClientId || 'unconfigured.apps.googleusercontent.com',
    redirectUri: googleRedirectUri,
    selectAccount: true,
  });

  const name = provider === 'apple' ? 'Apple' : 'Google';

  const linkGoogle = async () => {
    setWorking(true);
    try {
      const result = await promptGoogle();
      if (result.type !== 'success') { setWorking(false); return; }
      const idToken = result.params?.id_token || result.authentication?.idToken;
      if (!idToken) throw new Error(t('auth.providerTokenMissing', { provider: 'Google' }));
      await Auth.linkMethod('google', { id_token: idToken });
      onUpdated();
    } catch (e: any) {
      if (e?.code !== 'ERR_REQUEST_CANCELED') Alert.alert(t('common.error'), t('auth.connectionFailed'));
    } finally {
      setWorking(false);
    }
  };

  const linkApple = async () => {
    if (Platform.OS !== 'ios') {
      Alert.alert(name, t('auth.providerNotConfigured', { provider: name }));
      return;
    }
    setWorking(true);
    try {
      const credential = await AppleAuthentication.signInAsync({
        requestedScopes: [
          AppleAuthentication.AppleAuthenticationScope.FULL_NAME,
          AppleAuthentication.AppleAuthenticationScope.EMAIL,
        ],
      });
      if (!credential.identityToken) throw new Error(t('auth.providerTokenMissing', { provider: 'Apple' }));
      await Auth.linkMethod('apple', {
        identity_token: credential.identityToken,
        ...(credential.authorizationCode ? { authorization_code: credential.authorizationCode } : {}),
      });
      onUpdated();
    } catch (e: any) {
      const code = String(e?.code ?? '').toUpperCase();
      if (code !== 'ERR_REQUEST_CANCELED' && code !== 'ERR_CANCELED')
        Alert.alert(t('common.error'), t('auth.connectionFailed'));
    } finally {
      setWorking(false);
    }
  };

  const disconnect = () => {
    if (methods.length <= 1) {
      Alert.alert(name, t('auth.cannotUnlink'));
      return;
    }
    Alert.alert(
      t('auth.unlinkTitle', { provider: name }),
      t('auth.unlinkBody'),
      [
        { text: t('common.cancel'), style: 'cancel' },
        {
          text: t('auth.unlink'),
          style: 'destructive',
          onPress: async () => {
            setWorking(true);
            try {
              await Auth.unlinkMethod(provider);
              onUpdated();
            } catch {
              Alert.alert(t('common.error'), t('auth.connectionFailed'));
            } finally {
              setWorking(false);
            }
          },
        },
      ],
    );
  };

  const handlePress = () => {
    if (connected) {
      disconnect();
    } else if (provider === 'google') {
      void linkGoogle();
    } else {
      void linkApple();
    }
  };

  if (!connected && provider === 'apple' && Platform.OS !== 'ios') return null;

  const tileStyle = connected
    ? provider === 'apple'
      ? { backgroundColor: resolvedMode === 'dark' ? '#FFFFFF' : '#000000' }
      : { backgroundColor: '#FFFFFF', borderWidth: 1, borderColor: '#DADCE0' }
    : undefined;

  const tileIcon = provider === 'apple'
    ? <AppleIcon color={connected ? (resolvedMode === 'dark' ? '#000000' : '#FFFFFF') : colors.muted} size={18} />
    : <GoogleIcon color={connected ? undefined : colors.muted} size={16} />;

  return (
    <SettingsRow
      label={connected ? name : t('auth.linkProvider', { provider: name })}
      description={connected ? linked.email ?? undefined : t('auth.linkProviderDetail', { provider: name })}
      leading={tileIcon}
      tileStyle={tileStyle}
      badge={working ? undefined : connected ? { label: t('auth.linked'), tone: 'green' } : { label: t('auth.link') }}
      trailing={working ? <ActivityIndicator size="small" /> : undefined}
      disabled={working}
      onPress={handlePress}
      last={last}
    />
  );
}
