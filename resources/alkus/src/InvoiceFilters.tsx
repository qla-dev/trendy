import { useState, type FormEvent } from 'react';
import { BadgeCheck, CalendarDays, Check, ChevronDown, Coins, FileText, Layers, Link2, Package, Percent, RotateCcw, Search, Warehouse, type LucideIcon } from 'lucide-react';
import type { InvoicePage } from './api';
import { decimalPattern, displayDecimal, formatPantheonKeyInput, invoiceStatusLabel } from './format';
import { DateField } from './LocalizedFields';
import { DropdownSkeleton, FilterBar, FilterPopover } from './records';
import { SupplierPicker, type SupplierSelection } from './SupplierPicker';

type Field = { key: string; title: string; type?: 'date' | 'number'; choices?: Record<string, string> };
type Group = { key: string; title: string; icon: LucideIcon; fields: Field[] };
type ActivityOption = { id: string; label: string; icon: LucideIcon };
type ActivityFilter = { selected: ActivityOption; options: ActivityOption[]; onSelect: (id: string) => void };
const dateTypes = { entry: 'Datum unosa u Pantheon', document: 'Datum dokumenta', invoice: 'Datum fakture', posting: 'Datum knjiženja', vat: 'Datum PDV-a', due: 'Datum dospijeća' };
const quick = { key: 'Pantheon ključ', reference: 'Referenca', supplier: 'Dobavljač' };
const choices = (values: string[] = []) => Object.fromEntries(values.map((value) => [value, value]));
function formatKeyField(field: HTMLInputElement) {
  const { value, selectionStart, selectionEnd } = field;
  const formatPosition = (position: number | null, formatted: string) => {
    if (position === null || position === value.length) return formatted.length;
    let digits = value.slice(0, position).replace(/\D/g, '').length;
    if (digits === 0) return 0;
    for (let index = 0; index < formatted.length; index += 1) {
      if (formatted[index] !== '-' && --digits === 0) return index + 1;
    }
    return formatted.length;
  };
  const formatted = formatPantheonKeyInput(value);
  if (formatted === value) return;
  field.value = formatted;
  field.setSelectionRange(formatPosition(selectionStart, formatted), formatPosition(selectionEnd, formatted));
}

function fieldChoices(field: Field, params: URLSearchParams) {
  const selected = params.get(field.key);
  return Object.entries({ ...(selected ? { [selected]: selected } : {}), ...field.choices });
}

export default function InvoiceFilters({ params, data, historyStatuses, activityFilter, showInvoiceFields = true, loading, apply, reset, onSessionExpired }: {
  params: URLSearchParams; data?: Pick<InvoicePage, 'types'> & Partial<Pick<InvoicePage, 'options'>>;
  historyStatuses?: Record<string, string>; loading: boolean; apply: (patch: Record<string, string>) => void; reset: () => void;
  activityFilter?: ActivityFilter; showInvoiceFields?: boolean;
  onSessionExpired: () => void;
}) {
  const [open, setOpen] = useState<{ key: string; anchor: HTMLButtonElement }>();
  const [dates, setDates] = useState<Record<string, string>>({});
  const [selected, setSelected] = useState<{ key: string; supplier: SupplierSelection }>();
  const fromUrl = { id: params.get('supplierId') ?? '', name: params.get('supplier') ?? '' };
  const supplierKey = JSON.stringify(fromUrl);
  const supplier = selected?.key === supplierKey ? selected.supplier : fromUrl;
  const activitiesOpen = open?.key === 'activities';
  const ActivityIcon = activityFilter?.selected.icon;
  const groups: Group[] = [
    { key: 'type', title: 'Tip dokumenta', icon: FileText, fields: [{ key: historyStatuses ? 'documentType' : 'type', title: 'Tip dokumenta', choices: data?.types ?? { 1000: 'Nabavka robe i materijala', 1200: 'Računi troškova' } }] },
    { key: 'dates', title: 'Datumi', icon: CalendarDays, fields: [{ key: 'from', title: 'Od', type: 'date' },
      { key: 'to', title: 'Do', type: 'date' }, { key: 'dateBy', title: 'Vrsta datuma', choices: dateTypes }] },
    { key: 'amount', title: 'Valuta i iznos', icon: Coins, fields: [{ key: 'amountMin', title: 'Iznos od', type: 'number' },
      { key: 'amountMax', title: 'Iznos do', type: 'number' }, { key: 'currency', title: 'Valuta', choices: historyStatuses ? undefined : choices(data?.options?.currencies) }] },
    { key: 'vat', title: 'PDV', icon: Coins, fields: [{ key: 'vatMin', title: 'Ulazni PDV od', type: 'number' }, { key: 'vatMax', title: 'Ulazni PDV do', type: 'number' }, { key: 'vatRate', title: 'PDV stopa stavke (%)', type: 'number' }] },
    { key: 'status', title: 'Status', icon: BadgeCheck, fields: [{ key: 'status', title: historyStatuses ? 'Status obrade' : 'Pantheon status provjere',
      choices: historyStatuses ?? Object.fromEntries((data?.options?.statuses ?? []).map((status) => [status, invoiceStatusLabel(status)])) }] },
    ...(!historyStatuses ? [{ key: 'origin', title: 'Porijeklo', icon: Layers, fields: [{ key: 'origin', title: 'Porijeklo fakture',
      choices: { orderflow: 'Orderflow.ai', pantheon: 'Pantheon' } }] }] : []),
    { key: 'items', title: 'Artikli', icon: Package, fields: [{ key: 'item', title: 'Šifra ili naziv artikla' }] },
    { key: 'discount', title: 'Rabat', icon: Percent, fields: [{ key: 'discount', title: 'Rabat na stavci', choices: { has: 'Stavka s rabatom', none: 'Stavka bez rabata' } }] },
    { key: 'warehouse', title: 'Primalac', icon: Warehouse, fields: [{ key: 'warehouse', title: 'Primalac / skladište' }] },
    { key: 'links', title: 'Veze', icon: Link2, fields: [{ key: 'linked', title: 'Veza s narudžbom',
      choices: { has: 'Povezano s narudžbom', none: 'Bez veze s narudžbom' } }] },
    { key: 'references', title: 'Reference', icon: FileText, fields: [{ key: 'referenceState', title: 'Referenca dobavljača',
      choices: { has: 'S referencom dobavljača', none: 'Bez reference dobavljača' } }] },
  ];
  const group = groups.find(({ key }) => key === open?.key);
  const loadingChoices = loading && (group?.key === 'type' || group?.key === 'status' || group?.key === 'amount');
  const singleChoice = group?.fields.length === 1 && group.fields[0].choices ? group.fields[0] : null;
  const hasFilters = [...params.keys()].some((key) => !['page', 'sort', 'dir', ...(historyStatuses ? ['type', 'month', 'view'] : [])].includes(key));
  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    apply({
      ...Object.fromEntries([...new FormData(event.currentTarget)].map(([name, value]) => [name, String(value).trim()])),
      supplier: supplier.name, supplierId: supplier.id,
    });
    setSelected(undefined);
  }
  function clear() {
    setOpen(undefined);
    setSelected(undefined);
    reset();
  }
  function closeAndApply(patch: Record<string, string>) {
    setOpen(undefined);
    apply(patch);
    open?.anchor.focus({ preventScroll: true });
  }

  return <div className="filter-region" id="invoice-filters">
    {showInvoiceFields && <form className="quick-filters" onSubmit={submit} key={Object.keys(quick).map((key) => params.get(key)).join('|')}>
      {Object.entries(quick).map(([key, title]) => key === 'supplier'
        ? <SupplierPicker key={key} value={supplier} onSessionExpired={onSessionExpired}
          onChange={(value) => setSelected({ key: supplierKey, supplier: value })} />
        : <input key={key} name={key} aria-label={title} maxLength={key === 'key' ? 15 : 80}
          inputMode={key === 'key' ? 'numeric' : undefined}
          defaultValue={key === 'key' ? formatPantheonKeyInput(params.get(key) ?? '') : params.get(key) ?? ''}
          onChange={key === 'key' ? (event) => formatKeyField(event.currentTarget) : undefined}
          placeholder={title + '…'} />)}
      <button type="submit" className="button primary"><Search size={17} />Pretraga</button>
      <button type="button" className="button secondary" onClick={clear}><RotateCcw size={17} />Resetuj filtere</button>
    </form>}
    <FilterBar label="Grupe filtera">
      <button className={`filter-pill${hasFilters ? '' : ' chosen'}`} type="button" onClick={clear}><Layers size={16} />Sve</button>
      {activityFilter && ActivityIcon && <button type="button"
        className={`filter-pill${params.has('activities[]') || params.get('type') === 'conversations' ? ' chosen' : ''}`}
        aria-expanded={activitiesOpen} aria-haspopup="dialog" aria-controls={activitiesOpen ? 'activity-filter-detail' : undefined}
        onClick={(event) => setOpen(activitiesOpen ? undefined : { key: 'activities', anchor: event.currentTarget })}>
        <ActivityIcon size={16} aria-hidden="true" />{activityFilter.selected.label}<ChevronDown size={14} aria-hidden="true" />
      </button>}
      {showInvoiceFields && groups.map(({ key, title, icon: Icon, fields }) => <button key={key} type="button"
        className={`filter-pill${fields.some((field) => params.has(field.key)) ? ' chosen' : ''}`}
        aria-expanded={open?.key === key} aria-haspopup="dialog" aria-controls={open?.key === key ? 'invoice-filter-detail' : undefined}
        onClick={(event) => {
          setDates({ from: params.get('from') ?? '', to: params.get('to') ?? '' });
          setOpen(open?.key === key ? undefined : { key, anchor: event.currentTarget });
        }}><Icon size={16} />{title}<ChevronDown size={14} /></button>)}
    </FilterBar>
    {activitiesOpen && activityFilter && ActivityIcon && <FilterPopover anchor={open.anchor} id="activity-filter-detail"
      title={activityFilter.selected.label} icon={ActivityIcon} onClose={() => setOpen(undefined)}>
      <div className="filter-options" role="group" aria-label="Vrsta aktivnosti">
        {activityFilter.options.map(({ id, label, icon: Icon }) => {
          const active = id === activityFilter.selected.id;
          return <button key={id} type="button" aria-pressed={active} data-filter-focus={active ? '' : undefined}
            onClick={() => {
              setOpen(undefined);
              activityFilter.onSelect(id);
              open.anchor.focus({ preventScroll: true });
            }}>
            <Icon size={16} aria-hidden="true" /><span>{label}</span>{active && <Check size={16} aria-hidden="true" />}
          </button>;
        })}
      </div>
    </FilterPopover>}
    {showInvoiceFields && open && group && <FilterPopover key={group.key} anchor={open.anchor} id="invoice-filter-detail" title={group.title} icon={group.icon} loading={loadingChoices}
      onClose={() => setOpen(undefined)} onClear={() => closeAndApply(Object.fromEntries(group.fields.map(({ key }) => [key, ''])))}>
      {loadingChoices ? <DropdownSkeleton label="Učitavanje vrijednosti filtera…" count={3} /> : singleChoice ? <div className="filter-options">
        {fieldChoices(singleChoice, params).map(([value, label], index) => {
          const selected = params.get(singleChoice.key) === value;
          return <button key={value} type="button" aria-pressed={selected} data-filter-focus={selected || index === 0 ? '' : undefined}
            onClick={() => closeAndApply({ [singleChoice.key]: value })}>
            <group.icon size={16} aria-hidden="true" /><span>{label}</span>{selected && <Check size={16} aria-hidden="true" />}
          </button>;
        })}
        {!fieldChoices(singleChoice, params).length && <p className="muted">Nema dostupnih vrijednosti.</p>}
      </div> : <form className={`filter-detail${group.key === 'dates' || group.key === 'amount' ? ' filter-detail-range' : ''}`} onSubmit={(event) => {
        event.preventDefault();
        closeAndApply(Object.fromEntries([...new FormData(event.currentTarget)].map(([name, value]) => [
          name, group.fields.find(({ key }) => key === name)?.type === 'number' ? String(value).trim().replace(',', '.') : String(value).trim(),
        ])));
      }}>
        {group.fields.map((field, index) => <label key={field.key}>{field.title}
          {field.choices ? <select name={field.key} defaultValue={params.get(field.key) ?? ''}
            data-filter-focus={index === 0 || field.key === 'dateBy' ? '' : undefined}>
            <option value="">{field.key === 'dateBy' ? 'Datum unosa u Pantheon' : 'Sve vrijednosti'}</option>
            {fieldChoices(field, params).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
          </select> : field.type === 'date' ? <>
            <DateField label={field.title} value={dates[field.key] ?? ''} onChange={(value) => setDates((current) => ({ ...current, [field.key]: value }))} />
            <input type="hidden" name={field.key} value={dates[field.key] ?? ''} />
          </> : <input name={field.key} maxLength={80} inputMode={field.type === 'number' ? 'decimal' : undefined}
            pattern={field.type === 'number' ? decimalPattern : undefined}
            defaultValue={field.type === 'number' ? displayDecimal(params.get(field.key)) : params.get(field.key) ?? ''}
            onInput={field.type === 'number' ? (event) => {
              event.currentTarget.value = displayDecimal(event.currentTarget.value);
            } : undefined}
            data-filter-focus={index === 0 ? '' : undefined} />}
        </label>)}
        <button className="button primary" type="submit">Primijeni</button>
      </form>}
    </FilterPopover>}
  </div>;
}
