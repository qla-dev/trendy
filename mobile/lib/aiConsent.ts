import { Alert, Platform } from 'react-native';
import i18n from '@/i18n';
import { conversationKey, conversationStorage } from '@/stores/conversationStorage';

const consentKey = () => conversationKey('ai-consent-v1');
let pending: { key: string; result: Promise<boolean> } | undefined;

export function hasAiConsent(): boolean {
  return conversationStorage.getBoolean(consentKey()) === true;
}

export function requiresAiConsent(path: string, method?: string): boolean {
  if (method?.toUpperCase() !== 'POST') return false;
  const route = path.split('?')[0].replace(/^\/?/, '/');
  return ['/conversations', '/messages', '/mark/transcribe', '/practice/start'].includes(route)
    || route.startsWith('/mark/realtime/') || /^\/practice\/\d+\/finish$/.test(route);
}

export function requestAiConsent(): Promise<boolean> {
  if (hasAiConsent()) return Promise.resolve(true);
  const key = consentKey();
  if (pending?.key === key) return pending.result;

  const result = new Promise<boolean>(resolve => {
    const finish = (allowed: boolean) => {
      if (key !== consentKey()) return resolve(false);
      if (allowed) conversationStorage.set(key, true);
      resolve(allowed);
    };

    if (Platform.OS === 'web' && typeof window !== 'undefined') {
      finish(window.confirm(i18n.t('legal.aiBody')));
      return;
    }

    Alert.alert(i18n.t('legal.aiTitle'), i18n.t('legal.aiBody'), [
      { text: i18n.t('legal.aiDecline'), style: 'cancel', onPress: () => finish(false) },
      { text: i18n.t('legal.aiAllow'), onPress: () => finish(true) },
    ], { cancelable: true, onDismiss: () => finish(false) });
  }).finally(() => {
    if (pending?.key === key) pending = undefined;
  });

  pending = { key, result };
  return result;
}

export function revokeAiConsent(): void {
  conversationStorage.remove(consentKey());
}
