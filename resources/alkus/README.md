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
ostaju u memoriji aplikacije dok je ona otvorena. Uz pitanja za LaraAI možete
priložiti kontekst nacrta. LaraAI za Pantheon koristi pretragu, detalje,
zbir po valuti i količine po artiklu i jedinici mjere. Chat i ekstrakcija
šalju sadržaj vanjskom AI servisu kad korisnik pošalje zahtjev.

Imenik korisnika dostupan je administratorima Alkus kompanije i nalogu
`qla.dev`. Prikaz članova zahtijeva primijenjenu migraciju i seed.
