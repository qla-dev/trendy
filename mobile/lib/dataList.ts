import type { DataFeed, DataItem } from '../services/enalog';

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
    { id: 'open', name: 'Otvoreni', badge: 'Otvoren', tone: 'blue', statuses: ['o'] },
    { id: 'issued', name: 'Raspisani', badge: 'Raspisan', tone: 'indigo', statuses: ['d', 's'] },
    { id: 'working', name: 'U radu', badge: 'U radu', tone: 'orange', statuses: ['e', 'p'] },
    { id: 'partial', name: 'Djelomično zaključeni', badge: 'Djelomično zaključen', tone: 'orange', statuses: ['r'] },
    { id: 'done', name: 'Zaključeni', badge: 'Zaključen', tone: 'green', statuses: ['z', 'i', 'f'] },
    { id: 'new', name: 'Novi', badge: 'Nov', tone: 'blue', statuses: ['n'] },
    { id: 'cancelled', name: 'Otkazani', badge: 'Otkazan', tone: 'red', statuses: ['c'] },
  ],
};

export const otherCategory: Category = { id: 'other', name: 'Ostalo', badge: '', tone: 'neutral', statuses: [] };

export function categoryFor(kind: ListKind, status?: string) {
  const key = status?.trim().toLowerCase() ?? '';
  return categories[kind].find(category => category.statuses.includes(key)) ?? otherCategory;
}

export function supplierFor(item: DataItem) {
  return item.supplier?.trim() || item.subtitle?.trim() || item.receiver?.trim() || '';
}

export function statusFilters(kind: ListKind, statuses: (string | undefined)[]) {
  const present = new Set(statuses.map(status => categoryFor(kind, status).id));
  return [...categories[kind], otherCategory].filter(category => present.has(category.id));
}

export function feedFilter(kind: ListKind, selected?: string, statuses?: string[]) {
  if (!selected || kind === 'orders') return selected;
  if (selected === 'other') {
    return statuses?.filter(status => categoryFor(kind, status).id === 'other').join(',');
  }
  if (kind === 'workOrders') return workStatusFilter(selected);
  return categories.scans.find(category => category.id === selected)?.statuses.join(',');
}

export function mergeFeedItems(pages: DataFeed[]) {
  const byId = new Map<string, DataItem>();
  for (const page of pages) {
    for (const item of page.items) byId.set(String(item.id), item);
  }
  return [...byId.values()];
}

export function workStatusFilter(id?: string) {
  return categories.workOrders.find(category => category.id === id)?.statuses.join(',').toUpperCase();
}

// Match the API's 1.234,56 format even on browsers that report US separators for bs-BA.
const amounts = new Intl.NumberFormat('de-DE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
export const counts = new Intl.NumberFormat('de-DE');

export function formatAmount(value?: number | null, currency?: string) {
  if (value == null) return '';
  const amount = amounts.format(value);
  return currency ? `${amount} ${currency}` : amount;
}

export function feedSummary(kind: ListKind, pages: DataFeed[], items: DataItem[]) {
  if (!items.length || kind === 'scans' || pages.length <= 1) return pages[0]?.stats ?? [];
  if (kind === 'workOrders') return [{ label: 'Nalozi', value: counts.format(items.length) }];
  return [
    { label: 'Narudžbe', value: counts.format(items.length) },
    { label: 'Pozicije', value: counts.format(items.reduce((total, item) => total + (item.item_count ?? 0), 0)) },
    { label: 'Vrijednost', value: formatAmount(items.reduce((total, item) => total + (item.value ?? 0), 0)) },
  ];
}

export function listDate(value?: string | null) {
  // Keep the document date as recorded in Pantheon, regardless of the phone's timezone.
  return value?.slice(0, 10).replace(/^(\d{4})-(\d{2})-(\d{2})$/, '$3.$2.$1.') ?? '';
}

export function searchFields(item: DataItem, category: Category) {
  return [
    String(item.id), item.title, item.subtitle, item.supplier, item.receiver, item.status, category.name, category.badge,
    item.order_view, item.origin, item.error, item.created_at, listDate(item.created_at),
    item.value?.toString(), formatAmount(item.value, item.currency), item.currency,
  ];
}
