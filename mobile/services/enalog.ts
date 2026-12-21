import { apiRequest } from '@/lib/api';

/**
 * The eNalog token API (see routes/api.php in the Laravel app). Every call goes through
 * `apiRequest`, which attaches the Bearer token, talks to EXPO_PUBLIC_API_URL and unwraps the
 * `{ message, data, meta, errors }` envelope down to `data` — so these return the payload directly.
 */

export type StatTile = { label: string; value: string };

export type DataItem = {
  id: string | number;
  title: string;
  subtitle?: string;
  status?: string;
  value?: number | null;
  for_pay?: number | null;
  currency?: string;
  item_count?: number;
  pages?: number;
  tokens?: number;
  confidence?: number | null;
  origin?: string;
  order_view?: string | null;
  error?: string | null;
  created_at?: string | null;
  completed_at?: string | null;
};

export type DataFeed = { items: DataItem[]; stats: StatTile[] };

export type AuthUser = { id: number; name: string; email: string | null };
export type LoginResult = { user: AuthUser; token: string };

export type SaraReply = {
  answer: string;
  charts?: unknown[];
  sources?: unknown[];
  suggestions?: string[];
  conversationId: string;
  revision: number;
};

export const Enalog = {
  orders: (signal?: AbortSignal) => apiRequest<DataFeed>('/mobile/orders', { signal }),
  aiScans: (signal?: AbortSignal) => apiRequest<DataFeed>('/mobile/ai-scans', { signal }),
  workOrders: (signal?: AbortSignal) => apiRequest<DataFeed>('/mobile/work-orders', { signal }),

  login: (email: string, password: string) =>
    apiRequest<LoginResult>('/auth/login', {
      method: 'POST',
      body: JSON.stringify({ email, password }),
    }),

  saraChat: (
    conversationId: string,
    messages: { role: 'user' | 'assistant'; content: string }[],
    signal?: AbortSignal,
  ) =>
    apiRequest<SaraReply>('/sara/chat', {
      method: 'POST',
      body: JSON.stringify({ conversationId, messages }),
      signal,
    }),
};
