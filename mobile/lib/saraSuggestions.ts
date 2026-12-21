import type { SaraSuggestion } from '../services/enalog';

const starters: SaraSuggestion[] = [
  { label: 'Radni nalozi', prompt: 'Koliko radnih naloga imamo po statusu ovog mjeseca?' },
  { label: 'Rokovi isporuke', prompt: 'Koliko pozicija narudžbi trenutno kasni s isporukom?' },
  { label: 'Najaktivniji kupci', prompt: 'Kojih pet kupaca ima najviše narudžbi ovog mjeseca?' },
  { label: 'Proizvodnja', prompt: 'Prikaži broj radnih naloga po mjesecima od početka ove godine.' },
  { label: 'Vrijednost narudžbi', prompt: 'Kolika je ukupna vrijednost narudžbi ovog mjeseca po kupcima?' },
];

export function saraSuggestions(suggestions?: SaraSuggestion[]) {
  const valid = suggestions?.filter(item => item?.label?.trim() && item.prompt?.trim());
  return valid?.length ? valid : starters;
}
