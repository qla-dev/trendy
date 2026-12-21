import type { DataItem } from '../services/enalog';

export type ListKind = 'orders' | 'workOrders' | 'scans';
export type Category = {
  id: string;
  name: string;
  badge: string;
  tone: 'neutral' | 'green' | 'orange' | 'red' | 'blue' | 'indigo';
  statuses: string[];
};

export const categories: Record<ListKind, Category[]> = {
  orders: [
    { id: 'open', name: 'Otvorene', badge: 'Otvorena', tone: 'orange', statuses: ['1', '2', 'e', 'u obradi', 'otvorena'] },
    { id: 'transferred', name: 'Prenesene', badge: 'Prenesena', tone: 'blue', statuses: ['preneseno', 'transferred'] },
    { id: 'done', name: 'Završene', badge: 'Završena', tone: 'green', statuses: ['z', 'završeno', 'completed'] },
  ],
  scans: [
    { id: 'processing', name: 'U obradi', badge: 'U obradi', tone: 'orange', statuses: ['uploaded', 'pending', 'queued', 'processing', 'extracting', 'transferring'] },
    { id: 'done', name: 'Završeni', badge: 'Završen', tone: 'green', statuses: ['completed', 'done', 'success'] },
    { id: 'transferred', name: 'Preneseni', badge: 'Prenesen', tone: 'blue', statuses: ['transferred'] },
    { id: 'failed', name: 'Greške', badge: 'Greška', tone: 'red', statuses: ['failed', 'error'] },
  ],
  workOrders: [
    { id: '6000', name: 'Tip 6000', badge: '6000', tone: 'blue', statuses: ['6000'] },
    { id: '6001', name: 'Tip 6001', badge: '6001', tone: 'indigo', statuses: ['6001'] },
  ],
};

export const otherCategory: Category = { id: 'other', name: 'Ostalo', badge: '', tone: 'neutral', statuses: [] };

export function categoryFor(kind: ListKind, status?: string) {
  const key = status?.trim().toLowerCase() ?? '';
  return categories[kind].find(category => category.statuses.includes(key)) ?? otherCategory;
}

// Match the API's 1.234,56 format even on browsers that report US separators for bs-BA.
const amounts = new Intl.NumberFormat('de-DE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
export const counts = new Intl.NumberFormat('de-DE');

export function formatAmount(value?: number | null, currency?: string) {
  if (value == null) return '';
  const amount = amounts.format(value);
  return currency ? `${amount} ${currency}` : amount;
}

export function listDate(value?: string | null) {
  // Keep the document date as recorded in Pantheon, regardless of the phone's timezone.
  return value?.slice(0, 10).replace(/^(\d{4})-(\d{2})-(\d{2})$/, '$3.$2.$1.') ?? '';
}

export function searchFields(item: DataItem, category: Category) {
  return [
    String(item.id), item.title, item.subtitle, item.receiver, item.status, category.name, category.badge,
    item.order_view, item.origin, item.error, item.created_at, listDate(item.created_at),
    item.value?.toString(), formatAmount(item.value, item.currency), item.currency,
  ];
}
