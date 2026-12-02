# Orderflow.ai

Orderflow.ai za Alkus je zaseban React/Vite projekt. Laravel služi aplikaciju
na `/alkus`, a JSON API je na `/alkus/api`.

Iz korijena repozitorija pokrenite:

```sh
npm --prefix resources/alkus ci
npm --prefix resources/alkus run build
php artisan serve
```

Otvorite `http://127.0.0.1:8000/alkus`. Za razvoj uz Vite pokrenite
`npm --prefix resources/alkus run dev` i otvorite
`http://localhost:3002/alkus/`. Vite prosljeđuje API zahtjeve Laravelu na portu
8000.

Prijava koristi postojeće MySQL korisnike. Pregled faktura koristi
`.envalkus` i izvršava SELECT upite prema Alkus Pantheonu. Migracija i seed
za kompanije pripremljeni su odvojeno od pokretanja aplikacije.

## LaraAI i AI obrada

Laravel učitava ključ i postavke AI modela iz `.envalkus` pri svakom AI
zahtjevu. Chat model treba podržavati pozive alata, a ekstrakcijski model
strukturirani JSON i slike.

AI obrada prihvata PDF, JPG ili PNG do 10 MB. Izvorni dokument i nacrti
iz AI očitanja dostupni su u historiji skeniranja. Izvorni dokument je u
privatnom Laravel spremištu, a stanje skeniranja, izvornog AI nacrta,
broj stranica i tokeni evidentiraju se u aplikacijskom MySQL-u. Ručne
izmjene nacrta ostaju u otvorenoj sesiji. Uz pitanja za LaraAI možete
priložiti kontekst nacrta. LaraAI za Pantheon koristi pretragu, detalje,
zbir po valuti i količine po artiklu i jedinici mjere. Chat i ekstrakcija
šalju sadržaj vanjskom AI servisu kad korisnik pošalje zahtjev.

Historija koristi migraciju
`database/migrations/mysql/2026_12_02_000001_create_alkus_invoice_scans_table.php`.
Skeniranje se evidentira prije AI poziva. PDF se računa po stranicama
datoteke, a slika kao jedna stranica. Uspješna obrada evidentira najmanje
10 tokena ili broj stranica ako je veći. Cijena je 0,35 KM po tokenu.

Imenik korisnika dostupan je administratorima Alkus kompanije i nalogu
`qla.dev`. Prikaz članova zahtijeva primijenjenu migraciju i seed.
