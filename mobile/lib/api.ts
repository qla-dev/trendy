import i18n from '@/i18n';
import { catalogTextByValue } from '@/i18n/catalogText';
import { requestAiConsent, requiresAiConsent } from '@/lib/aiConsent';
import { PUBLIC_SITE, resolvePublicSite } from '@/lib/publicSite';

let onUnauthorized: (() => void) | null = null;
export function setUnauthorizedHandler(handler: (() => void) | null) { onUnauthorized = handler; }
let accessToken: string | null = null;
export function setAccessToken(token: string | null) { accessToken = token; }

/**
 * Which backend the app talks to, and how.
 *
 * The switch is freightbook's: a map of named backends plus one env var that picks between them,
 * rather than a URL pasted wherever it is needed. Set `EXPO_PUBLIC_API_BACKEND` to a key below.
 *
 * `EXPO_PUBLIC_API_URL` overrides the map outright. Native needs that escape hatch in a way the
 * web client does not: `127.0.0.1` is the host machine on the iOS simulator but the PHONE on a
 * real device, so testing on hardware means pointing at the machine's LAN address.
 */
const API_BACKENDS = {
  local: 'http://127.0.0.1:8000/api',
  production: `${PUBLIC_SITE}/api`,
} as const;

type BackendName = keyof typeof API_BACKENDS;

const configured = String(process.env.EXPO_PUBLIC_API_BACKEND ?? 'production').toLowerCase();

export const API_BACKEND: BackendName =
  configured in API_BACKENDS ? (configured as BackendName) : 'local';

const apiOverride = process.env.EXPO_PUBLIC_API_URL;
export const API_BASE_URL = (apiOverride || API_BACKENDS[API_BACKEND])
  .replace(/\/+$/, '');

/** Every response the API gives carries these four keys. */
export type ApiEnvelope<T> = {
  message: string;
  data: T;
  meta: Record<string, unknown> | unknown[];
  errors: Record<string, string[]> | unknown[];
};

export class ApiError extends Error {
  constructor(
    message: string,
    public readonly status: number,
    public readonly errors: Record<string, string[]> = {}
  ) {
    super(message);
    this.name = 'ApiError';
  }
}

let _authToken: string | null = null;

export function setApiAuthToken(token: string | null) {
  _authToken = token;
}

export async function apiRequest<T>(path: string, options: RequestInit = {}): Promise<T> {
  const token = _authToken ?? accessToken;
  if (requiresAiConsent(path, options.method) && !(await requestAiConsent())) {
    throw new ApiError(i18n.t('legal.aiRequired'), 0);
  }

  const base = API_BACKEND === 'production' && !apiOverride ? `${await resolvePublicSite()}/api` : API_BASE_URL;
  const url = `${base}${path.startsWith('/') ? path : `/${path}`}`;
  if (token !== (_authToken ?? accessToken)) throw new ApiError(i18n.t('legal.sessionChanged'), 0);
  const headers = new Headers(options.headers);
  headers.set('Accept', 'application/json');
  headers.set('Accept-Language', i18n.resolvedLanguage ?? i18n.language ?? 'en');
  if (token) headers.set('Authorization', `Bearer ${token}`);
  if (options.body) headers.set('Content-Type', 'application/json');

  let response: Response;
  try {
    response = await fetch(url, { ...options, headers });
  } catch (cause) {
    if (options.signal?.aborted) throw cause;
    throw new ApiError(i18n.t('common.networkError'), 0);
  }

  const envelope = (await response.json().catch(() => null)) as ApiEnvelope<T> | null;

  if (response.status === 401 && token && token === (_authToken ?? accessToken)) { accessToken = null; onUnauthorized?.(); }
  if (!response.ok || !envelope) {
    throw new ApiError(
      envelope?.message
        ? catalogTextByValue(key => i18n.t(key), 'apiMessages', envelope.message)
        : i18n.t('common.requestFailed', { status: response.status }),
      response.status,
      (envelope?.errors as Record<string, string[]>) ?? {}
    );
  }

  return envelope.data;
}
