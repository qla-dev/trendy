import { Linking } from 'react-native';

export const PUBLIC_SITE = 'https://app.abc-doctors.com';
const CURRENT_SITE = 'https://qla.dev/abc/backend';

let resolved: { base: string; expires: number } | undefined;
let checking: Promise<string> | undefined;

async function preferredSite(): Promise<string> {
  const abort = new AbortController();
  const timeout = setTimeout(() => abort.abort(), 2500);

  try {
    const response = await fetch(`${PUBLIC_SITE}/api/health`, { signal: abort.signal, headers: { Accept: 'application/json' } });
    if (response.ok && (await response.json()).message === 'ABC Doctor API is healthy.') return PUBLIC_SITE;
  } catch {
    // DNS, TLS or a temporarily unavailable custom host can use the existing deployment.
  } finally {
    clearTimeout(timeout);
  }

  return CURRENT_SITE;
}

export function resolvePublicSite(): Promise<string> {
  if (resolved && resolved.expires > Date.now()) return Promise.resolve(resolved.base);
  checking ??= preferredSite().then(base => {
    resolved = { base, expires: Date.now() + (base === PUBLIC_SITE ? 300_000 : 30_000) };
    return base;
  }).finally(() => { checking = undefined; });
  return checking;
}

export type LegalPage = 'privacy' | 'terms' | 'support' | 'delete-account';

export async function openLegalPage(page: LegalPage, language: string): Promise<void> {
  const base = await resolvePublicSite();
  await Linking.openURL(`${base}/${page}?lang=${encodeURIComponent(language)}`);
}
