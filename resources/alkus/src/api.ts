export type Session = { user: { name: string; canManageUsers: boolean; canEdit: boolean } | null; csrfToken: string };
type Amount = string | number;
export type Invoice = {
  acKey: string; acKeyView?: string | null; acDocType: string; acDoc1: string | null; acIssuer: string | null;
  adDate: string | null; adTimeIns: string | null; acCurrency: string | null; anForPay: Amount; anVATIn: Amount; acVerifyStatus?: string | null;
  adDateDue?: string | null; adDateDoc1?: string | null;
  origin?: 'Orderflow.ai' | 'Pantheon';
};
export const invoiceNumber = (invoice: Invoice) => invoice.acKeyView?.trim() || invoice.acKey.trim();
export type InvoiceDocumentLine = {
  anQId: Amount; anNo: Amount | null; acIdent: string | null; acName: string | null;
  anQty: Amount | null; acUM: string | null; anPrice: Amount | null; anRebate: Amount | null;
  anRebate1?: Amount | null; anRebate2?: Amount | null; anRebate3?: Amount | null;
  acVATCode: string | null; anVAT: Amount | null; anVATIn?: Amount | null;
  anPVOCVATBase?: Amount | null; anPVOCForPay?: Amount | null; acNote?: string | null;
  anQtyConverted?: Amount | null; acUMConverted?: string | null; acVATCodeTR?: string | null;
  anPVOCValue?: Amount | null; anPVOCDiscount?: Amount | null; anPVOCIncVAT?: Amount | null;
};
type OrderLink = { acLnkKey: string; anLnkNo: Amount; anQty: Amount };
export type InvoicePage = { types: Record<string, string>; options: { currencies: string[]; statuses: string[] }; invoices: Invoice[]; page: number; hasMore: boolean };
export type InvoiceDetail = {
  types: Record<string, string>;
  document: {
    invoice: Invoice & { anCurrValue?: Amount | null };
    lines: InvoiceDocumentLine[];
    links: Record<string, OrderLink[]>;
    scanId?: number | null;
    source?: { id: number; sourceName: string; sourceMime: string; hasSource: boolean } | null;
    note?: string | null;
    statusChangeEnabled?: boolean;
  };
};

export class ApiError extends Error {
  constructor(public readonly status: number, message: string, public readonly code?: string) {
    super(message);
  }
}

async function apiResponse(path: string, options?: RequestInit): Promise<Response> {
  const response = await fetch(`/alkus/api/${path}`, {
    ...options,
    headers: { Accept: 'application/json', ...options?.headers },
    credentials: 'same-origin',
  });
  if (!response.ok) {
    const data = await response.json().catch(() => null);
    throw new ApiError(response.status, data?.message || 'Zahtjev nije uspio.', data?.code);
  }
  return response;
}

export async function api<T>(path: string, options?: RequestInit): Promise<T> {
  return (await apiResponse(path, options)).json();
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

export async function postWithProgress<T>(path: string, csrfToken: string, body: object, resultKey: 'catalog' | 'transfer',
  onProgress: (progress: { written: number; total: number }) => void): Promise<T> {
  const missingResult = resultKey === 'catalog' ? 'Upis artikala nije potvrđen.' : 'Prijenos nije potvrđen.';
  const response = await apiResponse(`${path}?progress=1`, {
    method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
    body: JSON.stringify(body),
  });
  return readProgressResponse<T, { written: number; total: number }>(response, resultKey, onProgress, missingResult);
}

export async function readProgressResponse<T, Progress>(response: Response, resultKey: string,
  onProgress: (progress: Progress) => void, missingResult: string): Promise<T> {
  const reader = response.body?.getReader();
  if (!reader) throw new Error(missingResult);
  const decoder = new TextDecoder();
  let buffered = '';
  try {
    for (;;) {
      const { done, value } = await reader.read();
      buffered += decoder.decode(value, { stream: !done });
      const events = buffered.split('\n');
      buffered = events.pop() ?? '';
      for (const event of events) {
        if (!event.trim()) continue;
        const data: ({ type: 'progress' } & Progress) | ({ type: 'result' } & Record<string, T | undefined>)
          | { type: 'error'; status: number; message: string; code?: string } = JSON.parse(event);
        if (data.type === 'progress') onProgress(data);
        else if (data.type === 'result') {
          const result = data[resultKey];
          if (result === undefined) throw new Error(missingResult);
          return result;
        }
        else if (data.type === 'error') throw new ApiError(data.status, data.message, data.code);
      }
      if (done) throw new Error(missingResult);
    }
  } finally {
    reader.releaseLock();
  }
}

export function uploadApi<T>(path: string, csrfToken: string, body: FormData, signal: AbortSignal, {
  onProgress, onUploaded,
}: { onProgress: (percent: number) => void; onUploaded: () => void }) {
  return new Promise<T>((resolve, reject) => {
    const request = new XMLHttpRequest();
    const abort = () => request.abort();
    if (signal.aborted) {
      reject(new DOMException('Zahtjev je prekinut.', 'AbortError'));
      return;
    }
    request.open('POST', `/alkus/api/${path}`);
    request.responseType = 'json';
    request.setRequestHeader('Accept', 'application/json');
    request.setRequestHeader('X-CSRF-TOKEN', csrfToken);
    request.upload.onprogress = (event) => {
      if (event.lengthComputable && event.total > 0) onProgress(Math.round(event.loaded / event.total * 100));
    };
    request.upload.onload = onUploaded;
    request.onload = () => {
      if (request.status >= 200 && request.status < 300 && request.response) {
        resolve(request.response);
      } else {
        reject(new ApiError(request.status || 502, request.response?.message || 'Obrada dokumenta nije završena.', request.response?.code));
      }
    };
    request.onerror = () => reject(new Error('Obrada dokumenta nije završena.'));
    request.onabort = () => reject(new DOMException('Zahtjev je prekinut.', 'AbortError'));
    request.onloadend = () => signal.removeEventListener('abort', abort);
    signal.addEventListener('abort', abort, { once: true });
    request.send(body);
  });
}
