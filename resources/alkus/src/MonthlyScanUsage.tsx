import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { api } from './api';
import { TokenIcon } from './TokenIcon';

const formatTokens = new Intl.NumberFormat('de-DE');
type MonthlyUsage = { month: string; tokens: number };

export function MonthlyScanUsage({ revision }: { revision: number }) {
  const [usage, setUsage] = useState<MonthlyUsage>();

  useEffect(() => {
    let controller: AbortController;
    async function refresh() {
      controller?.abort();
      controller = new AbortController();
      const { signal } = controller;
      try {
        const value = await api<MonthlyUsage>('scans/monthly-usage', { signal });
        if (!signal.aborted) setUsage(value);
      } catch {
        if (!signal.aborted) setUsage(undefined);
      }
    }

    void refresh();
    window.addEventListener('focus', refresh);
    return () => {
      window.removeEventListener('focus', refresh);
      controller.abort();
    };
  }, [revision]);

  const count = usage ? formatTokens.format(usage.tokens) : '—';
  return <Link className="button secondary topbar-token-usage" to={`/historija-skeniranja?month=${usage?.month ?? 'current'}`}
    title="Potrošnja tokena u tekućem mjesecu" aria-label={usage ? `AI Usage · ${count} tokena u tekućem mjesecu` : 'AI Usage za tekući mjesec'}>
    <span className="topbar-token-label">Tokeni</span>
    <TokenIcon />
    <strong aria-live="polite">{count}</strong>
  </Link>;
}
