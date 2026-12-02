import { useEffect, useLayoutEffect, useRef, useState, type ComponentProps } from 'react';
import { CalendarDays } from 'lucide-react';
import flatpickr from 'flatpickr';
import type { Instance } from 'flatpickr/dist/types/instance';
import type { CustomLocale } from 'flatpickr/dist/types/locale';
import { decimalPattern, displayDecimal } from './format';
import 'flatpickr/dist/flatpickr.min.css';
import './localized-fields.css';

const bosnian: CustomLocale = {
  weekdays: {
    shorthand: ['Ned', 'Pon', 'Uto', 'Sri', 'Čet', 'Pet', 'Sub'],
    longhand: ['Nedjelja', 'Ponedjeljak', 'Utorak', 'Srijeda', 'Četvrtak', 'Petak', 'Subota'],
  },
  months: {
    shorthand: ['Jan', 'Feb', 'Mar', 'Apr', 'Maj', 'Jun', 'Jul', 'Avg', 'Sep', 'Okt', 'Nov', 'Dec'],
    longhand: ['Januar', 'Februar', 'Mart', 'April', 'Maj', 'Juni', 'Juli', 'Avgust', 'Septembar', 'Oktobar', 'Novembar', 'Decembar'],
  },
  firstDayOfWeek: 1,
  monthAriaLabel: 'Mjesec',
  yearAriaLabel: 'Godina',
  rangeSeparator: ' do ',
};

export function DateField({ value, onChange, label, disabled }: { value: string; onChange: (value: string) => void; label: string; disabled?: boolean }) {
  const input = useRef<HTMLInputElement>(null);
  const picker = useRef<Instance>(null);
  const change = useRef(onChange);
  useLayoutEffect(() => { change.current = onChange; }, [onChange]);

  useEffect(() => {
    if (!input.current) return;
    const instance = flatpickr(input.current, {
      locale: bosnian, dateFormat: 'd.m.Y', ariaDateFormat: 'l, d.m.Y', disableMobile: true,
      onReady: (_, __, calendar) => calendar.calendarContainer.classList.add('alkus-calendar'),
      onChange: ([date]) => change.current(date ? instance.formatDate(date, 'Y-m-d') : ''),
    });
    picker.current = instance;
    return () => { instance.destroy(); picker.current = null; };
  }, []);

  useEffect(() => { picker.current?.setDate(value, false, 'Y-m-d'); }, [value]);

  return <span className="localized-date">
    <input ref={input} type="text" aria-label={label} aria-haspopup="dialog" placeholder="dd.mm.yyyy" autoComplete="off" disabled={disabled}
      onKeyDown={(event) => {
        if (event.key === 'Delete' || event.key === 'Backspace') {
          event.preventDefault();
          onChange('');
        }
      }} />
    <CalendarDays size={16} className="localized-date-icon" aria-hidden="true" />
  </span>;
}

export function DecimalField({ value, onChange, ...props }: Omit<ComponentProps<'input'>, 'type' | 'value' | 'onChange'> & {
  value: number | null | undefined; onChange: (value: string) => void;
}) {
  const [editing, setEditing] = useState<string>();
  const valid = new RegExp(`^${decimalPattern}$`);
  useEffect(() => {
    if (props.disabled) setEditing(undefined);
  }, [props.disabled]);

  return <input {...props} type="text" inputMode="decimal" value={editing ?? displayDecimal(value)}
    onChange={(event) => {
      const text = event.target.value.replace('.', ',');
      if (!/^[+-]?[0-9]*(?:,[0-9]*)?$/.test(text)) return;
      setEditing(text);
      if (text === '' || valid.test(text)) onChange(text.replace(',', '.'));
    }}
    onBlur={() => setEditing(undefined)} />;
}
