import { useState, type FormEvent } from 'react';
import { BadgeCheck, CalendarDays, Check, ChevronDown, Coins, FileText, Layers, Link2, Package, RotateCcw, Search, Warehouse, type LucideIcon } from 'lucide-react';
import type { InvoicePage } from './api';
import { decimalPattern, displayDecimal } from './format';
import { DateField } from './LocalizedFields';
import { FilterPopover } from './records';

type Field = { key: string; title: string; type?: 'date' | 'number'; choices?: Record<string, string> };
type Group = { key: string; title: string; icon: LucideIcon; fields: Field[] };
const yesNo = { has: 'Da', none: 'Ne' };
const dateTypes = { invoice: 'Datum fakture', posting: 'Datum knjiženja', vat: 'Datum PDV-a', due: 'Datum dospijeća' };
const quick = { key: 'Pantheon ključ', supplier: 'Dobavljač', reference: 'Referenca' };
const choices = (values: string[] = []) => Object.fromEntries(values.map((value) => [value, value]));
function fieldChoices(field: Field, params: URLSearchParams) {
  const selected = params.get(field.key);
  return Object.entries({ ...(selected ? { [selected]: selected } : {}), ...field.choices });
}

export default function InvoiceFilters({ params, data, apply, reset }: {
  params: URLSearchParams; data?: InvoicePage; apply: (patch: Record<string, string>) => void; reset: () => void;
}) {
  const [open, setOpen] = useState<{ key: string; anchor: HTMLButtonElement }>();
  const [dates, setDates] = useState<Record<string, string>>({});
  const groups: Group[] = [
    { key: 'type', title: 'Tip dokumenta', icon: FileText, fields: [{ key: 'type', title: 'Tip dokumenta', choices: data?.types ?? { 1000: 'Nabavka robe i materijala', 1200: 'Računi troškova' } }] },
    { key: 'dates', title: 'Datumi', icon: CalendarDays, fields: [{ key: 'dateBy', title: 'Vrsta datuma', choices: dateTypes }, { key: 'from', title: 'Od', type: 'date' }, { key: 'to', title: 'Do', type: 'date' }] },
    { key: 'amount', title: 'Valuta i iznos', icon: Coins, fields: [{ key: 'currency', title: 'Valuta', choices: choices(data?.options?.currencies) }, { key: 'amountMin', title: 'Iznos od', type: 'number' }, { key: 'amountMax', title: 'Iznos do', type: 'number' }] },
    { key: 'vat', title: 'PDV', icon: Coins, fields: [{ key: 'vatMin', title: 'Ulazni PDV od', type: 'number' }, { key: 'vatMax', title: 'Ulazni PDV do', type: 'number' }, { key: 'vatRate', title: 'PDV stopa stavke (%)', type: 'number' }] },
    { key: 'status', title: 'Status', icon: BadgeCheck, fields: [{ key: 'status', title: 'Pantheon status provjere', choices: choices(data?.options?.statuses) }] },
    { key: 'items', title: 'Artikli i rabat', icon: Package, fields: [{ key: 'item', title: 'Šifra ili naziv artikla' }, { key: 'discount', title: 'Rabat na stavci', choices: { has: 'Stavka s rabatom', none: 'Stavka bez rabata' } }] },
    { key: 'warehouse', title: 'Primalac', icon: Warehouse, fields: [{ key: 'warehouse', title: 'Primalac / skladište' }] },
    { key: 'links', title: 'Veze i reference', icon: Link2, fields: [{ key: 'linked', title: 'Povezano s narudžbom', choices: yesNo }, { key: 'referenceState', title: 'Ima referencu dobavljača', choices: yesNo }] },
  ];
  const group = groups.find(({ key }) => key === open?.key);
  const singleChoice = group?.fields.length === 1 && group.fields[0].choices ? group.fields[0] : null;
  const hasFilters = [...params.keys()].some((key) => !['page', 'sort', 'dir'].includes(key));
  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    apply(Object.fromEntries([...new FormData(event.currentTarget)].map(([name, value]) => [name, String(value).trim()])));
  }
  function clear() {
    setOpen(undefined);
    reset();
  }
  function closeAndApply(patch: Record<string, string>) {
    setOpen(undefined);
    apply(patch);
    open?.anchor.focus({ preventScroll: true });
  }

  return <div className="filter-region" id="invoice-filters">
    <form className="quick-filters" onSubmit={submit} key={Object.keys(quick).map((key) => params.get(key)).join('|')}>
      {Object.entries(quick).map(([key, title]) => <input key={key} name={key} aria-label={title}
        maxLength={80} defaultValue={params.get(key) ?? ''} placeholder={title + '…'} />)}
      <button type="submit" className="button primary"><Search size={17} />Pretraga</button>
      <button type="button" className="button secondary" onClick={clear}><RotateCcw size={17} />Resetuj filtere</button>
    </form>
    <div className="filter-pills" role="group" aria-label="Grupe filtera">
      <button className={`filter-pill${hasFilters ? '' : ' chosen'}`} type="button" onClick={clear}><Layers size={16} />Sve</button>
      {groups.map(({ key, title, icon: Icon, fields }) => <button key={key} type="button"
        className={`filter-pill${fields.some((field) => params.has(field.key)) ? ' chosen' : ''}`}
        aria-expanded={open?.key === key} aria-haspopup="dialog" aria-controls={open?.key === key ? 'invoice-filter-detail' : undefined}
        onClick={(event) => {
          setDates({ from: params.get('from') ?? '', to: params.get('to') ?? '' });
          setOpen(open?.key === key ? undefined : { key, anchor: event.currentTarget });
        }}><Icon size={16} />{title}<ChevronDown size={14} /></button>)}
    </div>
    {open && group && <FilterPopover key={group.key} anchor={open.anchor} id="invoice-filter-detail" title={group.title} icon={group.icon}
      onClose={() => setOpen(undefined)} onClear={() => closeAndApply(Object.fromEntries(group.fields.map(({ key }) => [key, ''])))}>
      {singleChoice ? <div className="filter-options">
        {fieldChoices(singleChoice, params).map(([value, label], index) => {
          const selected = params.get(singleChoice.key) === value;
          return <button key={value} type="button" aria-pressed={selected} data-filter-focus={selected || index === 0 ? '' : undefined}
            onClick={() => closeAndApply({ [singleChoice.key]: value })}>
            <group.icon size={16} aria-hidden="true" /><span>{label}</span>{selected && <Check size={16} aria-hidden="true" />}
          </button>;
        })}
        {!fieldChoices(singleChoice, params).length && <p className="muted">Nema dostupnih vrijednosti.</p>}
      </div> : <form className="filter-detail" onSubmit={(event) => {
        event.preventDefault();
        closeAndApply(Object.fromEntries([...new FormData(event.currentTarget)].map(([name, value]) => [
          name, group.fields.find(({ key }) => key === name)?.type === 'number' ? String(value).trim().replace(',', '.') : String(value).trim(),
        ])));
      }}>
        {group.fields.map((field, index) => <label key={field.key}>{field.title}
          {field.choices ? <select name={field.key} defaultValue={params.get(field.key) ?? ''} data-filter-focus={index === 0 ? '' : undefined}>
            <option value="">{field.key === 'dateBy' ? 'Datum dokumenta' : 'Sve vrijednosti'}</option>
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
