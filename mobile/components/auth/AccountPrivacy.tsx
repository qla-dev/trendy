import { useRef, useState } from 'react';
import { Alert, Linking, Platform } from 'react-native';
import { useAuth } from '@/context/AuthContext';
import { useLanguage } from '@/context/LanguageContext';
import { hasAiConsent, requestAiConsent, revokeAiConsent } from '@/lib/aiConsent';
import { AppButton } from '@/components/common/AppButton';
import { LegalLinks } from '@/components/common/LegalLinks';
import { SectionHeader } from '@/components/common/SectionHeader';

export function AccountPrivacy({ onReset }: { onReset: () => void }) {
  const { t } = useLanguage();
  const { deleteAccount, signOut } = useAuth();
  const [busy, setBusy] = useState(false);
  const [allowed, setAllowed] = useState(hasAiConsent);
  const deleting = useRef(false);

  const performDeletion = async () => {
    if (deleting.current) return;
    deleting.current = true;
    setBusy(true);
    try {
      const result = await deleteAccount();
      if (Platform.OS === 'web' && typeof window !== 'undefined') {
        window.alert(result.apple_revoke_manually ? t('legal.appleManual') : t('legal.deleted'));
      } else if (result.apple_revoke_manually) {
        Alert.alert(t('legal.deleted'), t('legal.appleManual'), [
          { text: t('common.close'), style: 'cancel' },
          { text: t('legal.appleAccount'), onPress: () => { void Linking.openURL('https://account.apple.com/').catch(() => Alert.alert(t('legal.openFailed'))); } },
        ]);
      } else {
        Alert.alert(t('legal.deleted'));
      }
    } catch (error) {
      Alert.alert(t('legal.deleteFailed'), error instanceof Error ? error.message : undefined);
    } finally {
      deleting.current = false;
      setBusy(false);
    }
  };

  const confirmDeletion = () => {
    if (Platform.OS === 'web' && typeof window !== 'undefined') {
      if (window.confirm(t('legal.deleteBody'))) void performDeletion();
      return;
    }
    Alert.alert(t('legal.deleteTitle'), t('legal.deleteBody'), [
      { text: t('common.cancel'), style: 'cancel' },
      { text: t('legal.deleteTitle'), style: 'destructive', onPress: () => { void performDeletion(); } },
    ]);
  };

  const changeAiConsent = () => {
    if (hasAiConsent()) {
      revokeAiConsent();
      setAllowed(false);
    } else {
      void requestAiConsent().then(setAllowed);
    }
  };

  return (
    <>
      <SectionHeader title={t('settings.data')} />
      <AppButton
        label={t(allowed ? 'legal.aiWithdraw' : 'legal.aiPermission')}
        tone={allowed ? 'danger' : 'secondary'}
        onPress={changeAiConsent}
        disabled={busy}
        full
      />
      <AppButton label={t('settings.reset')} tone="danger" onPress={onReset} disabled={busy} full />
      <AppButton label={t('legal.deleteTitle')} tone="danger" disabled={busy} loading={busy} onPress={confirmDeletion} full />
      <AppButton label={t('settings.signOut')} disabled={busy} onPress={() => { void signOut().catch(error => Alert.alert(t('settings.signOutFailed'), error instanceof Error ? error.message : undefined)); }} full />
      <SectionHeader title={t('legal.settings')} />
      <LegalLinks pages={['privacy', 'terms', 'support', 'delete-account']} />
    </>
  );
}
