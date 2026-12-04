import { CheckCircle2, CircleAlert, MinusCircle } from 'lucide-react';
import { formatNumber } from './format';

type Amount = number | null | undefined;
type AmountLine = { lineNet?: Amount; lineGross?: Amount; quantity: Amount; unitPrice: Amount; discountPct: Amount; vatPct: Amount };

const available = (value: Amount): value is number => value != null && Number.isFinite(Number(value));
const cents = (value: number) => Math.sign(value) * Math.round((Math.abs(value) + Number.EPSILON) * 100);

export function compareInvoiceAmounts(scanned: Amount, calculated: Amount) {
  const difference = available(scanned) && available(calculated) ? cents(scanned) - cents(calculated) : null;
  return { scanned, calculated, difference, state: difference === null ? 'missing' : Math.abs(difference) <= 1 ? 'match' : 'mismatch' } as const;
}

export const parseInvoiceAmount = (value: string | number | null | undefined) =>
  value == null || (typeof value === 'string' && value.trim() === '') || !Number.isFinite(Number(value)) ? null : Number(value);

export function checkLine(line: AmountLine) {
  const { quantity, unitPrice, discountPct, lineNet } = line;
  const calculated = available(quantity) && available(unitPrice) && available(discountPct)
    ? quantity * unitPrice * (1 - discountPct / 100) : null;
  return compareInvoiceAmounts(lineNet, calculated);
}

export function checkGross(line: AmountLine) {
  const { lineNet, lineGross, vatPct } = line;
  return compareInvoiceAmounts(lineGross, available(lineNet) && available(vatPct) ? lineNet * (1 + vatPct / 100) : null);
}

export function canCalculateAmounts({ lineNet, lineGross, quantity, unitPrice, discountPct, vatPct }: AmountLine) {
  const hasRate = available(vatPct) && vatPct >= 0;
  return !available(lineNet)
    ? (available(quantity) && available(unitPrice) && available(discountPct)) || (available(lineGross) && hasRate)
    : !available(lineGross) && hasRate;
}

export function checkInvoice(lines: AmountLine[], net: Amount, vat: Amount, total: Amount, discount?: { pct: Amount; amount: Amount }) {
  const lineSum = lines.length && lines.every(({ lineNet }) => available(lineNet))
    ? lines.reduce((sum, { lineNet }) => sum + Number(lineNet), 0) : null;
  const additionalDiscount = available(discount?.amount) ? cents(discount.amount) / 100
    : available(lineSum) && available(discount?.pct) ? cents(lineSum * discount.pct / 100) / 100 : null;
  const discountedNet = available(lineSum) ? lineSum - (additionalDiscount ?? 0) : null;
  return {
    lineSum, additionalDiscount,
    net: compareInvoiceAmounts(net, discountedNet),
    total: compareInvoiceAmounts(total, available(net) && available(vat) ? Number(net) + Number(vat) : null),
  };
}

const amount = (value: Amount) => available(value) ? formatNumber(value) : '—';
const status = {
  match: { icon: CheckCircle2, label: 'Podudara se' },
  mismatch: { icon: CircleAlert, label: 'Odstupanje' },
  missing: { icon: MinusCircle, label: 'Nedostaju podaci' },
};
export const invoiceCheckLabel = (state: keyof typeof status) => status[state].label;

export function InvoiceCheck({ check, calculation, derived = false, recordedLabel = 'Očitano', heading, splitAmounts = false }: {
  check: ReturnType<typeof compareInvoiceAmounts>; calculation: string; derived?: boolean; recordedLabel?: string;
  heading?: string; splitAmounts?: boolean;
}) {
  const { icon: Icon, label } = status[check.state];
  const difference = check.difference !== null && check.state === 'mismatch' ? ` · Razlika ${amount(Math.abs(check.difference) / 100)}` : '';
  const recorded = (derived ? 'Dopunjeno' : recordedLabel) + ' ' + amount(check.scanned);
  const calculated = calculation + ' ' + amount(check.calculated) + difference;
  return <div className={`invoice-check is-${check.state}${heading ? ' invoice-check-with-heading' : ''}`}>
    {heading && <h3>{heading}</h3>}
    <span><Icon size={16} aria-hidden="true" />{label}</span>
    {heading ? <div className={`invoice-check-amounts${splitAmounts ? ' split-amounts' : ''}`}>
      <small>{recorded}</small><small>{calculated}</small>
    </div> : <small>{recorded} · {calculated}</small>}
  </div>;
}

export function InvoiceTotalChecks({ totals, loading = false, recordedLabel }: {
  totals?: ReturnType<typeof checkInvoice>; loading?: boolean; recordedLabel?: string;
}) {
  if (!loading && !totals) return null;

  return <div className="invoice-check-totals" aria-label="Provjera iznosa" aria-busy={loading || undefined}>
    {loading ? ['Zbir stavki i osnovica', 'Ukupno za plaćanje'].map((title) =>
      <section className="panel invoice-check-placeholder" key={title}>
        <h3>{title}</h3><span className="skeleton-cell" aria-hidden="true" /><span className="skeleton-cell" aria-hidden="true" />
      </section>) : totals && <>
      <section className="panel"><InvoiceCheck heading="Zbir stavki i osnovica" check={totals.net}
        calculation={totals.additionalDiscount && available(totals.lineSum)
          ? `Zbir stavki ${amount(totals.lineSum)} − rabat ${amount(totals.additionalDiscount)} =`
          : 'Zbir stavki'}
        recordedLabel={recordedLabel} splitAmounts /></section>
      <section className="panel"><InvoiceCheck heading="Ukupno za plaćanje" check={totals.total} calculation="Osnovica + PDV"
        recordedLabel={recordedLabel} splitAmounts /></section>
    </>}
  </div>;
}
