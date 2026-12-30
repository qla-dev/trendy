import { apiRequest } from '@/lib/api';
import type { SaraChart } from '@/lib/saraCharts';

/**
 * The eNalog token API (see routes/api.php in the Laravel app). Every call goes through
 * `apiRequest`, which attaches the Bearer token, uses API_BASE_URL and unwraps the
 * `{ message, data, meta, errors }` envelope down to `data` — so these return the payload directly.
 */

export type StatTile = { label: string; value: string };

export type DataItem = {
  id: string | number;
  title: string;
  subtitle?: string;
  status?: string;
  receiver?: string;
  supplier?: string;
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

export type DataFeed = { next_cursor?: string | null; items: DataItem[]; stats: StatTile[]; suppliers?: string[]; statuses?: string[] };

export type AuthUser = { id: number; name: string; email: string | null };
export type LoginResult = { user: AuthUser; token: string };

export type SaraSuggestion = { label: string; prompt: string };

export type SaraReply = {
  answer: string;
  charts?: SaraChart[];
  sources?: unknown[];
  suggestions?: SaraSuggestion[];
  conversationId: string;
  revision: number;
};

export type SaraChatMessage = { role: 'user' | 'assistant'; content: string; suggestions?: SaraSuggestion[]; charts?: SaraChart[] };
export type SaraConversationSummary = { id: string; title: string; updatedAt: string | null };
export type SaraConversationDetail = SaraConversationSummary & { messages: SaraChatMessage[] };

/**
 * Dev-only preview data, used ONLY when EXPO_PUBLIC_PREVIEW=1 (screenshots when the hosted DB is
 * unreachable). Never reached in a normal build — the real endpoints are hit otherwise.
 */
const PREVIEW = process.env.EXPO_PUBLIC_PREVIEW === '1';
const preview = <T>(value: T) => new Promise<T>(resolve => setTimeout(() => resolve(value), 120));

const previewOrders: DataFeed = {
  stats: [
    { label: 'Narudžbe', value: '4' },
    { label: 'Pozicije', value: '47' },
    { label: 'Vrijednost', value: '89.650,50' },
  ],
  items: [
    { id: '1', title: '0110-25-00412', subtitle: 'Metalka d.o.o. · Sarajevo', status: 'U obradi', value: 18450.0, currency: 'BAM', item_count: 12, created_at: '2026-12-19' },
    { id: '2', title: '0110-25-00411', subtitle: 'Alu-Sistem · Mostar', status: 'Preneseno', value: 9320.5, currency: 'BAM', item_count: 7, created_at: '2026-12-18' },
    { id: '3', title: '0110-25-00410', subtitle: 'Gradnja Plus · Tuzla', status: 'Završeno', value: 54120.0, currency: 'BAM', item_count: 23, created_at: '2026-12-17' },
    { id: '4', title: '0110-25-00409', subtitle: 'Inox Montaža · Zenica', status: 'U obradi', value: 7760.0, currency: 'BAM', item_count: 5, created_at: '2026-12-16' },
  ],
};

const previewScans: DataFeed = {
  stats: [
    { label: 'Ukupno skenova', value: '137' },
    { label: 'Završeni', value: '121' },
    { label: 'U obradi', value: '9' },
    { label: 'Greške', value: '7' },
    { label: 'Tokeni (ukupno)', value: '1.284.550' },
  ],
  items: [
    { id: '1', title: 'ponuda-metalka-2219.pdf', subtitle: 'openai · ponuda', status: 'completed', pages: 3, tokens: 8420, created_at: '2026-12-20' },
    { id: '2', title: 'narudzba-alu-sistem.pdf', subtitle: 'openai · narudžba', status: 'processing', pages: 2, tokens: 5110, created_at: '2026-12-20' },
    { id: '3', title: 'racun-inox-1180.jpg', subtitle: 'openai · račun', status: 'completed', pages: 1, tokens: 3240, created_at: '2026-12-19' },
    { id: '4', title: 'skener-gradnja.pdf', subtitle: 'openai · ponuda', status: 'failed', pages: 4, tokens: 0, error: 'Nečitljiv dokument', created_at: '2026-12-19' },
  ],
};

const previewWorkOrders: DataFeed = {
  stats: [
    { label: 'Nalozi', value: '4' },
  ],
  items: [
    { id: '1', title: 'RN 6000-25-01184', subtitle: 'Narudžba: 0110-25-00412', status: 'O', created_at: '2026-12-19' },
    { id: '2', title: 'RN 6000-25-01183', subtitle: 'Narudžba: 0110-25-00410', status: 'D', created_at: '2026-12-18' },
    { id: '3', title: 'RN 6001-25-00247', subtitle: 'Narudžba: 0110-25-00409', status: 'E', created_at: '2026-12-17' },
    { id: '4', title: 'RN 6000-25-01181', subtitle: 'Narudžba: 0110-25-00408', status: 'Z', created_at: '2026-12-16' },
  ],
};

const previewConversations: SaraConversationSummary[] = [
  { id: 'a1', title: 'Koliko narudžbi je u obradi danas?', updatedAt: '2026-12-21' },
  { id: 'a2', title: 'Vrijednost otvorenih naloga za Metalku', updatedAt: '2026-12-20' },
  { id: 'a3', title: 'Koji skenovi su pali ovaj mjesec?', updatedAt: '2026-12-19' },
];

function feedLoader(path: string, sample: DataFeed, field: 'supplier' | 'status') {
  return (signal?: AbortSignal, filter?: string, cursor?: string, search?: string) => {
    if (PREVIEW) return preview(sample);
    const params = new URLSearchParams();
    if (filter) params.set(field, filter);
    if (cursor) params.set('cursor', cursor);
    if (search) params.set('q', search);
    const query = params.toString();
    return apiRequest<DataFeed>(path + (query ? '?' + query : ''), { signal });
  };
}

export const Enalog = {
  orders: feedLoader('/mobile/orders', previewOrders, 'supplier'),
  aiScans: feedLoader('/mobile/ai-scans', previewScans, 'status'),
  workOrders: feedLoader('/mobile/work-orders', previewWorkOrders, 'status'),

  conversations: (signal?: AbortSignal) => PREVIEW ? preview(previewConversations) : apiRequest<SaraConversationSummary[]>('/sara/conversations', { signal }),
  conversation: (id: string, signal?: AbortSignal) => PREVIEW
    ? preview<SaraConversationDetail>({ id, title: 'Razgovor', updatedAt: null, messages: [] })
    : apiRequest<SaraConversationDetail>(`/sara/conversations/${id}`, { signal }),

  /** Google Play requires reporting AI answers without leaving the app. */
  reportAnswer: (conversationId: string, answer: string, reason: string) =>
    apiRequest<{ reported: boolean }>('/sara/reports', {
      method: 'POST',
      body: JSON.stringify({ conversationId, answer: answer.slice(0, 5000), reason }),
    }),

  login: (login: string, password: string) =>
    apiRequest<LoginResult>('/auth/login', {
      method: 'POST',
      body: JSON.stringify({ login, password }),
    }),

  saraChat: (
    conversationId: string,
    messages: { role: 'user' | 'assistant'; content: string }[],
    signal?: AbortSignal,
    onMj2?: () => void,
  ) =>
    apiRequest<SaraReply>(onMj2 ? '/sara/chat?progress=1' : '/sara/chat', {
      method: 'POST',
      body: JSON.stringify({ conversationId, messages }),
      signal,
    }, onMj2),
};
