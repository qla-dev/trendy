import { Platform } from 'react-native';
import * as Application from 'expo-application';
import { exchangeCodeAsync, makeRedirectUri } from 'expo-auth-session';
import * as Google from 'expo-auth-session/providers/google';
import * as WebBrowser from 'expo-web-browser';
import Constants from 'expo-constants';
import { useLanguage } from '@/context/LanguageContext';

WebBrowser.maybeCompleteAuthSession();

const config = Constants.expoConfig?.extra?.googleAuth ?? {};
const clientId: string | undefined = Platform.select({
  ios: config.iosClientId,
  android: config.androidClientId,
  web: config.webClientId,
});
export const hasGoogleSignIn = !!clientId;

// Build 2 already registered the app bundle scheme. An OTA cannot add URL schemes.
function redirectUri() {
  if (Platform.OS === 'web') return makeRedirectUri({ path: 'oauthredirect' });
  if (Platform.OS === 'ios' && Application.nativeBuildVersion === '2') {
    return 'enalog.qla.dev:/oauthredirect';
  }
  return clientId ? 'com.googleusercontent.apps.' + clientId.split('.')[0] + ':/oauthredirect' : undefined;
}

export function useGoogleSignIn() {
  const { t } = useLanguage();
  const redirect = redirectUri();
  const [request, , prompt] = Google.useIdTokenAuthRequest({
    clientId: clientId || 'unconfigured.apps.googleusercontent.com',
    redirectUri: redirect,
    selectAccount: true,
    shouldAutoExchangeCode: false,
  });

  return async () => {
    if (!request || !clientId || !redirect) {
      throw new Error(t('auth.providerNotConfigured', { provider: 'Google' }));
    }
    const result = await prompt();
    if (result.type === 'cancel' || result.type === 'dismiss') return null;
    if (result.type !== 'success') throw new Error(t('auth.connectionFailed'));
    // Native prompts yield an authorization code. Finish the PKCE exchange once,
    // in the caller's error boundary, for both login and account linking.
    let token = result.params.id_token || result.authentication?.idToken;
    if (!token && result.params.code && request.codeVerifier) {
      const credentials = await exchangeCodeAsync({
        clientId, redirectUri: redirect, code: result.params.code,
        extraParams: { code_verifier: request.codeVerifier },
      }, Google.discovery);
      token = credentials.idToken;
    }
    if (!token) throw new Error(t('auth.providerTokenMissing', { provider: 'Google' }));
    return token;
  };
}
