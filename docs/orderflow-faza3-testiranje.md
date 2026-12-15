# Orderflow.ai — testiranje novih funkcija (7 zahtjeva)

Ovaj dokument opisuje kako testirati sedam izmjena na Orderflow.ai (Alkus) obradi
ulaznih faktura. Sve izmjene koje pišu u Pantheon rade **isključivo na testnoj
bazi** `BA_ALKUSKRESEVO_TEST_CLONE` (konekcija iz `.envalkus`). Na produkcijskoj
bazi su dugmad/izmjene sakriveni ili vraćaju 403.

## 1. Priprema okruženja

```sh
# 1) Frontend build (Orderflow React/Vite app)
npm --prefix resources/alkus ci
npm --prefix resources/alkus run build

# 2) Migracija (dodaje kolonu `note` u MySQL tabelu alkus_invoice_scans)
#    Pokreće se SAMO na mysql konekciji aplikacije.
php artisan migrate --database=mysql \
  --path=database/migrations/mysql/2026_12_15_000001_add_note_to_alkus_invoice_scans.php

# 3) Pokretanje aplikacije
php artisan serve   # ili npm --prefix resources/alkus run dev za Vite dev
```

Otvori `http://127.0.0.1:8000/alkus`, prijavi se i idi na **AI obrada faktura**
(`/alkus/obrada`). Prijenos u Pantheon i upis/izmjena artikala i dobavljača su
aktivni samo kad je `.envalkus` spojen na `BA_ALKUSKRESEVO_TEST_CLONE`.

> Provjera da je konekcija na testnoj bazi:
> `php artisan tinker --execute="echo app(App\\Services\\Alkus\\PantheonInvoices::class)->db()->getDatabaseName();"`
> treba ispisati `BA_ALKUSKRESEVO_TEST_CLONE`.

---

## 2. Testovi po funkciji

### Zahtjev 1 — Izmjena šifre dobavljača i naziva artikla + pregled detalja

**Artikal (naziv + detalji):**
1. Skeniraj fakturu i otvori korak *Provjeri uz original* pa *Upis novih artikala*.
2. Na stavci klikni ikonu paketa (**Odaberi artikal**). U listi se sada uz svaki
   artikal vide **šifra · JM · klasifikacija · PDV%**.
3. Ako si na testnoj bazi, uz svaki artikal se vidi i olovka (**Izmijeni naziv
   artikla**). Klikni je, promijeni naziv, *Sačuvaj*.
4. **Očekivano:** naziv se odmah ažurira u listi. Promjena je zapisana u Pantheon
   (`tHE_SetItem.acName`).

**Dobavljač (šifra):**
1. U zaglavlju nacrta klikni ikonu kamiona (**Odaberi dobavljača**).
2. Uz dobavljača klikni olovku (**Izmijeni šifru dobavljača**), upiši novu šifru,
   *Sačuvaj*. Zapisuje se u `tHE_SetSubj.acCode`.

Provjera u bazi:
```sql
SELECT acIdent, acName FROM dbo.tHE_SetItem WHERE acIdent = '<šifra>';
SELECT anQId, acSubject, acCode FROM dbo.tHE_SetSubj WHERE anQId = <id>;
```

### Zahtjev 2 — Napomena uz skeniranu fakturu (ne ide u Pantheon)

1. U nacrtu fakture nalazi se polje **Napomena (interno)**. Upiši npr.
   `Materijal od Favorita za projekat MAD SOLUTIONS Istra`. Nema zasebnog dugmeta
   za snimanje — napomena se **sprema kada klikneš „Potvrdi provjeru“** (a kao
   sigurnosna mjera i pri prijenosu). Žuti okvir *Napomene iz očitanja* je uklonjen.
2. Prenesi fakturu u Pantheon (ili otvori već prenesenu) pa otvori njene detalje
   na `/alkus/fakture/{ključ}`.
3. **Očekivano:** napomena se prikazuje u bloku **Napomena** iznad stavki. Nije
   zapisana u Pantheon — čuva se u `alkus_invoice_scans.note` (MySQL).

Provjera: napomena ostaje i nakon ponovnog učitavanja, a u Pantheonu
(`tHE_Move.acInternalNote`) nema teksta napomene (samo `ALKUS-SCAN:` marker).

### Zahtjev 3 — Rabat / PDV / greška pri prijenosu

Pokriva dva slučaja iz prijavljenih screenshotova:

**(a) „Sve podudarno, a prijenos javlja grešku“ (Europrofil):** uzrok je dodatni
rabat koji je AI prepisao iako je već uključen u iznose stavki.
1. Otvori takvu fakturu. Ako se *Zbir stavki i osnovica* ne slaže, iznad tabele
   se pojavi poruka **„Osnovica se ne slaže dok je postavljen dodatni rabat …“**
   s dugmetom **Ukloni dodatni rabat**.
2. Klikni ga — osnovica se poravna i prijenos prolazi.
   (AI prompt je dodatno pooštren da „Rabat“ red iz zbira ne upisuje kao dodatni
   rabat; provjeri na novom skeniranju da se dodatni rabat ne pojavljuje bez
   razloga.)

**(b) Nije prepoznata stopa PDV-a (Deceuninck):** kad stavke nemaju PDV %,
u koraku *Provjeri uz original* pojavi se poruka **„Neke stavke nemaju prepoznatu
stopu PDV-a“** s dugmadima **PDV 17% na sve** / **PDV 0% na sve**. Klikom se
popuni stopa na svim stavkama, pa prijenos može proći.

### Zahtjev 4 — Dospijeće valute (datum plaćanja)

1. U zaglavlju nacrta postoji novo polje **Dospijeće valute** (kalendar). Postavi
   datum.
2. Provedi prijenos u Pantheon.
3. **Očekivano:** datum je upisan u `tHE_Move.adDateDue` i vidljiv na detaljima
   fakture (`/alkus/fakture/{ključ}`) kao **Dospijeće valute**.

Ako AI pročita dospijeće s fakture (`dueDate`), polje je unaprijed popunjeno.
Provjera:
```sql
SELECT acKey, adDateDue FROM dbo.tHE_Move WHERE acKey = '<ključ>';
```

### Zahtjev 5 — Redni broj / redoslijed stavki (višestranične fakture)

1. Skeniraj dvostraničnu fakturu (npr. Favorit) gdje je 2. stranica poslana prva.
2. **Očekivano:** stavke su poredane po **štampanom rednom broju** (kolona
   *R.br.*), a ne po redoslijedu stranica. Prva stavka ima R.br. 1, itd.
3. Ako neka stavka nema prepoznat redni broj, zadržava se AI redoslijed (bez
   preuređivanja). Provjera pokrivena i unit testom:
   `php artisan test --filter=AlkusInvoiceExtractionTest`.

### Zahtjev 6 — Zaokruživanje kolone „Iznos s PDV-om“ (i ostalih novčanih)

1. U tabeli nacrta, novčane kolone (**Jed. cijena**, **Iznos bez PDV-a**,
   **Iznos s PDV-om**) prikazuju **najmanje dvije decimale**, a zadržavaju onoliko
   decimala koliko ih je na fakturi (do 6).
2. **Očekivano:** cijeli iznos poput `1553` prikazuje se `1.553,00`; iznos
   `44,904` ostaje `44,904`.

### Zahtjev 7 — Promjena statusa (P/N) direktno iz Orderflowa

1. Otvori detalje fakture `/alkus/fakture/{ključ}`. U zaglavlju je dugme
   **Označi kao potvrđen** / **Označi kao nepotvrđen** (vidljivo samo na testnoj
   bazi).
2. Klikni ga — status se mijenja i u redu **Status** sažetka (Potvrđen/Nepotvrđen).
3. **Očekivano:** `tHE_Move.acVerifyStatus` je `P` ili `N`. Operacija je
   idempotentna (ponovni isti status ne mijenja ništa).

Provjera:
```sql
SELECT acKey, acVerifyStatus FROM dbo.tHE_Move WHERE acKey = '<ključ>';
```

---

## 3. Dodatne izmjene (nakon prvih 7)

### 3.1 Redoslijed liste *Ulazne fakture* (po datumu)

Zadani redoslijed liste je sada **po datumu dokumenta silazno** (`adDate`, pa
`acKey`), isto kao ostale Pantheon liste. Ranije je bilo samo po `acKey`, zbog
čega su dokumenti tipa `1200` (120…) uvijek bili iznad tipa `1000` (100…) pa se
noviji `1000` nisu vidjeli. **Očekivano:** na vrhu su najnovije fakture bez obzira
na tip; klikom na zaglavlje kolone i dalje se može sortirati drugačije.

### 3.2 Dodavanje dobavljača (ekran *Dobavljači*)

1. Otvori `/alkus/dobavljaci`. U zaglavlju, pored **Izvoz**, je dugme **Dodaj
   dobavljača** (vidljivo samo na testnoj bazi, odmah pri učitavanju).
2. Upiši **Naziv** (obavezno, do 30 znakova), po želji **Šifra/Adresa/Pošta/
   Država/JIB**, pa *Sačuvaj*.
3. **Očekivano:** dobavljač se odmah pojavi na vrhu liste i upiše u
   `tHE_SetSubj` (`acSupplier='T'`, `acActive='T'`). Isti naziv dva puta se odbija
   (naziv je jedinstven). Nepostojeći poštanski broj se odbija uz poruku (polje
   `acPost` je FK na Pantheon šifrarnik pošta) — ostavi prazno ili unesi postojeći.

### 3.3 Dodavanje artikla (ekran *Skladište*)

1. Otvori `/alkus/skladiste`, odaberi skladište. Pored **Izvoz** je dugme **Dodaj
   artikal** (testna baza; onemogućeno dok skladište nije odabrano).
2. Unesi **Naziv**, **JM** (iz Pantheon šifrarnika, npr. `KOM`, `M`, `M2`), **PDV**
   (17%/0%) i po želji **Šifra** (prazno = automatski `MAT…`). *Sačuvaj*.
3. **Očekivano:** artikal se upiše u `tHE_SetItem` i dobije stanje **0** u
   odabranom skladištu (`tHE_Stock`), pa se odmah vidi u listi.

### 3.4 Auto-upis artikla sa skeniranja → *Skladište sirovina*

Kad se artikal **automatski kreira pri skeniranju** (korak *Upis novih artikala*,
jer nije postojao u bazi), sada se automatski evidentira i u skladištu
**„Skladište sirovina“** sa stanjem 0 (`tHE_Stock`). **Očekivano:** novi `MAT…`
artikal se odmah vidi na `/alkus/skladiste` za *Skladište sirovina*.

```sql
SELECT s.acWarehouse, s.acIdent, s.anStock
FROM dbo.tHE_Stock s WHERE s.acIdent = '<MATšifra>';
```

### 3.5 Animacije modala

Svi modali (dodavanje/izmjena dobavljača i artikla, korekcija zalihe, odabir
dobavljača/artikla, prijenos) sada imaju **fade + blagi pomak** pri otvaranju i
zatvaranju (uključujući zatvaranje preko *Zatvori*, X, pozadine i *Esc*). Uz
`prefers-reduced-motion` animacije se isključuju.

## 4. Automatski testovi

```sh
# PHP (unit)
php artisan test --filter="Alkus|ProcurementCalculator"

# Frontend tip-provjera i build
npm --prefix resources/alkus run build
```

Servisni sloj za Pantheon upise (status, dospijeće, šifra dobavljača, naziv
artikla, **kreiranje dobavljača i artikla, auto-upis u Skladište sirovina**)
provjeren je direktno na `BA_ALKUSKRESEVO_TEST_CLONE` uz vraćanje svake izmjene u
prvobitno stanje.

## 5. Napomene o testnoj bazi

- Svi Pantheon upisi koriste `sp_getapplock` i rade u transakciji; idempotentni su.
- Status, šifra dobavljača i naziv artikla mijenjaju postojeće zapise — nakon
  testiranja vrati ih na prethodne vrijednosti ako je potrebno.
- Kreiranje dobavljača/artikla i auto-upis u *Skladište sirovina* dodaju nove
  zapise (`tHE_SetSubj`, `tHE_SetItem`, `tHE_Stock`); obriši ih ako čistiš testne
  podatke.
- Napomene (`note`) su u aplikacijskoj MySQL bazi i **nikad** se ne prenose u
  Pantheon.
