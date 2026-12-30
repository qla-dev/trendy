# eNalog na Google Playu

## Tekstovi

**Naziv (do 30 znakova):** eNalog

**Kratki opis (do 80 znakova):** Narudžbe, radni nalozi i AI asistentica Sara za korisnike eNaloga.

**Puni opis (do 4000 znakova):**

eNalog je poslovna aplikacija za praćenje narudžbi, radnih naloga i obrade dokumenata. Namijenjena je zaposlenima u organizacijama koje već koriste eNalog.

NARUDŽBE
Pronađi narudžbu po broju ili dobavljaču. Pogledaj iznos i broj pozicija.

RADNI NALOZI
Provjeri koji su nalozi u radu, a koji su zaključeni.

AI SKENOVI
Prati obradu skeniranih dokumenata. Ako obrada ne uspije, pogledaj razlog greške.

SARA
Postavi pitanje svojim riječima, na primjer „Koliko je naloga otvoreno?“. Sara odgovara tekstom, tabelom ili grafikonom, a raniji razgovori ostaju u historiji. Sara koristi umjetnu inteligenciju i može pogriješiti, zato važne podatke provjeri u izvornoj evidenciji. Neprimjeren ili netačan odgovor možeš prijaviti u aplikaciji.

PRIJAVA
Za korištenje ti treba račun koji dodjeljuje administrator tvoje organizacije. U aplikaciji nije moguće otvoriti novi račun.

Podrška: info@qla.dev

**Kategorija:** Posao (Business)
**E-mail:** info@qla.dev
**Politika privatnosti:** https://enalog.app/privacy
**Brisanje računa:** https://enalog.app/delete-account

## Slike

| Slika | Zahtjev | Stanje |
| --- | --- | --- |
| Ikona | PNG 512×512, do 1 MB | `ikona-512.png` |
| Naslovna slika | PNG/JPEG 1024×500, bez providnosti | `naslovna-1024x500.png` |
| Snimci telefona | 2 do 8, stranica 320–3840 px; preporuka 4 snimka 1080×1920 | `snimak-1` do `snimak-4` (1350×2400, izmišljeni demo podaci) |

Snimke praviti samo s testnim podacima, bez stvarnih kupaca, dobavljača i iznosa.

## Prijedlog odgovora u Play Consoleu

- **Pristup aplikaciji:** sve funkcije traže prijavu. Upisati račun za recenzente (isti ograničeni račun i testna baza koje koristi Apple recenzija). Lozinku upisati samo u Play Console.
- **Oglasi:** ne.
- **Ciljna publika:** 18+.
- **Ocjena sadržaja:** poslovna aplikacija; navesti da sadrži AI chat.
- **Data safety:**
  - Prikuplja se: ime, e-mail, ID korisnika, poruke Sari (ostali sadržaj u aplikaciji), podaci o uređaju iz historije prijava.
  - Svrha: rad aplikacije, upravljanje računom, sigurnost. Nema oglasa ni praćenja.
  - Poruke Sari obrađuju OpenRouter i pružalac AI modela. Prije slanja obrasca potvrditi jesu li to pružaoci usluga ili dijeljenje s trećom stranom.
  - Šifrovano u prenosu: da (HTTPS). Zahtjev za brisanje: da, na adresi iznad.

## Izrada paketa

```sh
npm ci
npm run android:keystore   # samo prvi put; ključ ide u ~/.enalog
npm run android:release    # dist/enalog-<verzija>-<versionCode>.aab
```

Na Windowsu C++ međufajlovi idu u `C:\en`; folder se poslije builda može obrisati.

Prije slanja prve verzije objavi backend s rutom `POST /api/sara/reports`, inače prijava Sarinog odgovora ne radi.

Prije svakog novog slanja povećaj `android.versionCode` u `app.json`. Sačuvaj sigurnosnu kopiju foldera `~/.enalog`; ne ide u git.

Android verzija ne sadrži nativne module za kameru, zvučne pozive, obavještenja i kupovinu (`expo.autolinking.android.exclude` u `package.json`), jer ih aplikacija ne koristi. Ako ih neka funkcija zatreba, ukloni modul s tog spiska i dozvolu iz `blockedPermissions`, pa objavi novi paket. OTA ažuriranje za to nije dovoljno.
