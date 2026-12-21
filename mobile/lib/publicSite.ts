import { Linking } from 'react-native';

export const PUBLIC_SITE = 'https://enalog.app';

export type LegalPage = 'privacy' | 'terms' | 'support' | 'delete-account';

export async function openLegalPage(page: LegalPage, language: string): Promise<void> {
  await Linking.openURL(`${PUBLIC_SITE}/${page}?lang=${encodeURIComponent(language)}`);
}
