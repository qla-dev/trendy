import i18n from 'i18next';
import { initReactI18next } from 'react-i18next';
import { getLocales } from 'expo-localization';
import registry from './localeRegistry.json';
import en from './locales/en.json';
import bs from './locales/bs.json';
import de from './locales/de.json';

export type Language = 'en' | 'bs' | 'de';

/** Only registered languages ship. A catalog on disk is a candidate, not a product language. */
export const LANGUAGES: { code: Language; label: string; flag: string }[] =
  Object.entries(registry.locales).map(([code, meta]) => ({
    code: code as Language,
    label: meta.label,
    flag: meta.flag,
  }));

const SUPPORTED = LANGUAGES.map(l => l.code);

/** The device locale, but only when we actually ship it; otherwise English. */
export function deviceLanguage(): Language {
  const tag = getLocales()[0]?.languageCode ?? 'en';
  // Serbian and Croatian speakers read Bosnian without friction; they are not shipped separately yet.
  // Aliases come from the registry, so adding one is a data change rather than a code change.
  const aliasOwner = Object.entries(registry.locales).find(([, meta]) => (meta as { aliases?: string[] }).aliases?.includes(tag));
  const aliased = aliasOwner ? aliasOwner[0] : tag;
  return (SUPPORTED as string[]).includes(aliased) ? (aliased as Language) : 'en';
}

void i18n.use(initReactI18next).init({
  resources: { en: { translation: en }, bs: { translation: bs }, de: { translation: de } },
  // eNalog is a Bosnian-first app (see CLAUDE.md): default to bs regardless of device locale.
  lng: 'bs',
  fallbackLng: 'bs',
  // A missing Bosnian string falls back to English rather than rendering a raw key at a student.
  returnEmptyString: false,
  interpolation: { escapeValue: false },
});

export default i18n;
