import i18n from '@/i18n';
import { catalogTextByValue } from '@/i18n/catalogText';
import { requestAiConsent, requiresAiConsent } from '@/lib/aiConsent';
import { PUBLIC_SITE } from '@/lib/publicSite';
import { fetch as streamFetch } from 'expo/fetch';
import { readSaraStream } from '@/lib/saraStream';

let onUnauthorized: (() => void) | null = null;
export function setUnauthorizedHandler(handler: (() => void) | null) { onUnauthorized = handler; }
let accessToken: string | null = null;
export function setAccessToken(token: string | null) { accessToken = token; }

// A leftover local URL must never override the eNalog production API.
export const API_BACKEND = process.env.EXPO_PUBLIC_API_BACKEND?.trim().toLowerCase() === 'local'
  ? 'local'
  : 'production';
export const API_BASE_URL = API_BACKEND === 'production'
  ? `${PUBLIC_SITE}/api`
  : (process.env.EXPO_PUBLIC_API_URL?.trim() || 'http://127.0.0.1:8001/api').replace(/\/+$/, '');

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

export async function apiRequest<T>(path: string, options: RequestInit = {}, onMj2?: () => void): Promise<T> {
  const token = _authToken ?? accessToken;
  if (requiresAiConsent(path, options.method) && !(await requestAiConsent())) {
    throw new ApiError(i18n.t('legal.aiRequired'), 0);
  }

  const url = `${API_BASE_URL}${path.startsWith('/') ? path : `/${path}`}`;
  if (token !== (_authToken ?? accessToken)) throw new ApiError(i18n.t('legal.sessionChanged'), 0);
  const headers = new Headers(options.headers);
  headers.set('Accept', 'application/json');
  headers.set('Accept-Language', i18n.resolvedLanguage ?? i18n.language ?? 'en');
  if (token) headers.set('Authorization', `Bearer ${token}`);
  if (options.body) headers.set('Content-Type', 'application/json');

  let response: Response;
  try {
    const send = onMj2 ? streamFetch : fetch;
    response = await send(url, { ...options, headers });
  } catch (cause) {
    if (options.signal?.aborted) throw cause;
    throw new ApiError(i18n.t('common.networkError'), 0);
  }

  if (onMj2 && response.ok && response.headers.get('content-type')?.includes('application/x-ndjson')) {
    return readSaraStream<T>(response, onMj2);
  }
  const envelope = (await response.json().catch(() => null)) as ApiEnvelope<T> | null;

  if (response.status === 401 && token && token === (_authToken ?? accessToken)) { accessToken = null; onUnauthorized?.(); }
  if (!response.ok || !envelope) {
    throw new ApiError(
      response.status < 500 && envelope?.message
        ? catalogTextByValue(key => i18n.t(key), 'apiMessages', envelope.message)
        : i18n.t('common.requestFailed', { status: response.status }),
      response.status,
      (envelope?.errors as Record<string, string[]>) ?? {}
    );
  }

  return envelope.data;
}
