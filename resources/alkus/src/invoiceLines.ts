export const invoiceLineFields = {
  code: 'Šifra', name: 'Naziv artikla', quantity: 'Količina', unit: 'JM',
  unitPrice: 'Jed. cijena', discountPct: 'Rabat %', vatPct: 'PDV %',
  lineNet: 'Iznos bez PDV-a', lineGross: 'Iznos s PDV-om',
} as const;

export const invoiceLineHeadings = [
  'R.br.', ...Object.values(invoiceLineFields), 'Str.', 'Provjera bez PDV-a', 'Provjera s PDV-om',
];
