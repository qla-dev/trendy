export type Session = { user: { name: string; canManageUsers: boolean } | null; csrfToken: string };
type Amount = string | number;
export type Invoice = {
  acKey: string; acKeyView?: string | null; acDocType: string; acDoc1: string | null; acIssuer: string | null;
  adDate: string | null; acCurrency: string | null; anForPay: Amount; anVATIn: Amount; acVerifyStatus?: string | null;
};
export const invoiceNumber = (invoice: Invoice) => invoice.acKeyView?.trim() || invoice.acKey.trim();
type Line = {
  anQId: Amount; anNo: Amount; acIdent: string | null; acName: string | null;
  anQty: Amount; acUM: string | null; anPrice: Amount; anRebate: Amount;
  acVATCode: string | null; anVAT: Amount;
};
type OrderLink = { acLnkKey: string; anLnkNo: Amount; anQty: Amount };
export type InvoicePage = { types: Record<string, string>; options: { currencies: string[]; statuses: string[] }; invoices: Invoice[]; page: number; hasMore: boolean };
export type InvoiceDetail = {
  types: Record<string, string>;
  document: { invoice: Invoice; lines: Line[]; links: Record<string, OrderLink[]> };
};

export class ApiError extends Error {
  constructor(public readonly status: number, message: string) {
    super(message);
  }
}

export async function api<T>(path: string, options?: RequestInit): Promise<T> {
  const response = await fetch(`/alkus/api/${path}`, {
    ...options,
    headers: { Accept: 'application/json', ...options?.headers },
    credentials: 'same-origin',
  });
  if (!response.ok) {
    const data = await response.json().catch(() => null);
    throw new ApiError(response.status, data?.message || 'Zahtjev nije uspio.');
  }
  return response.json();
}

export function postApi<T>(path: string, csrfToken: string, body: object, signal?: AbortSignal) {
  const upload = body instanceof FormData;
  return api<T>(path, {
    method: 'POST',
    headers: { 'X-CSRF-TOKEN': csrfToken, ...(!upload && { 'Content-Type': 'application/json' }) },
    body: upload ? body : JSON.stringify(body),
    signal,
  });
}
