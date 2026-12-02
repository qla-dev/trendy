# FAZA 3 · Task 01: Skeniranje RN-a i rad operatera (nalaz i implementacija)

Odgovorni: aki. Stanje: 24. 11. 2026., grana `faza3-aki`, nije commitano.

## Pantheon radnja → objekti

| Radnja | Pantheon objekt i polja | Provjereno |
| --- | --- | --- |
| RN i stavka operacije sa skena | `tHF_WOEx.acKey`, `tHF_WOExItem.anQId` (stavka), `acIdent` (šifra), `anNo` (pozicija), `acIssueFinished` | [TESTNA] RN 2660000005128 ima OP30 na pozicijama 2 i 5, pa se operacija mora identifikovati po `anQId`, ne po šifri. |
| Zatvaranje operacije | `tHF_WOExItem.acIssueFinished='Y'`, `anIssuePerc=100`, `tHF_WOExItemResources.acIssueFinished/anExecutionPerc` | [kod] postojeća `WorkOrderController::markScannedOperationFinished`. [TESTNA] upis i vraćanje provjereni na stavci 71122. |
| Operater → Pantheon radnik | `tHR_Prsn.anQId` (stabilan), `acWorker` (puno ime, ključ u `tHF_WOExItemWork`) | [BA_TRENDY kopija] 66 aktivnih, `anCardNo` prazan. |
| Mašina | `tHF_SetResurs` ima samo `RI`, `hala 1`, `Hala 2`. Mašina nema. | [BA_TRENDY kopija]. Odluka (Vedo, 24. 11.): mašina je jednostavna oznaka, nije obavezna. |
| Razlozi zastoja | `tHF_SetHoldUps` (`anQId`, `acKey`, `acName`, `abActive`) | [TESTNA] jedan stvarni razlog „01 Kvar mašine”; uz to se nudi „Ostalo” sa slobodnim tekstom. |
| Nativna registracija | `tHF_WOExRegOper` (OB/OP/OC/OE), `pHF_WorkRegCommitWork`, `pHF_WorkRegCmlpWrkSaveOper`, `pHF_WorkTransferDataTransfer` | [T-SQL + produkcija] tabela je prazna, tok se u Trendyju ne koristi. **Ne koristimo je.** |

Činjenice su označene izvorom. Pretpostavka: Pantheon prikaz rada ostaje kroz 6600 i `tHF_WOExItemWork`, koje puni task 02 pri zaključivanju.

## Odluka o spremištu

Pantheon ne čuva pojedinačne intervale ni zastoje s početkom i krajem. Zato živi događaji idu u aplikacijski ledger `storage/app/operator-work/<hash konekcije>/ledger.json`. Ledger ima isti obrazac kao `ProcurementStore`: `flock`, zaseban lock fajl i atomski rename. Svi zahtjevi dijele jedan lock, pa se pravilo „jedan otvoren rad po operateru” provjerava i kod istovremenih zahtjeva s dva uređaja. U Pantheon ovaj task upisuje samo oznaku završetka operacije.

## eNalog implementacija

- `app/Services/OperatorWork/WorkIntervalStore.php`: ledger.
- `app/Services/OperatorWork/OperatorWorkService.php`:
  - komande `start`, `hold`, `resume`, `end`, `end_close`;
  - ispravka voditelja (`correct`), veza korisnik → radnik, spisak mašina;
  - `intervalsForWorkOrder()` je ulaz za task 02.
- `WorkOrderController::operatorWorkState` / `operatorWorkCommand`: `GET|POST app/invoice/preview/{id}/operator-work`. Uloga Proizvodnja i admin.
- `OperatorWorkController`, stranica `app/operator-work` (samo admin): otvoreni radovi, ispravka kraja, povezivanje korisnika s radnikom, mašine.
- Panel „Moj rad” u tabu Operacije na pregledu RN-a. Za ulogu Proizvodnja tab se otvara automatski.

Pravila u servisu:
- Jedan otvoren rad po operateru, i u zastoju.
- Više operatera smije raditi na istoj stavci.
- `end_close` blokira otvoren rad drugog operatera, ali svoj rad operater uvijek može završiti dugmetom *Kraj rada*.
- Otvoren zastoj pri kraju rada traži potvrdu.
- Ponovljen `request_id` vraća prvi rezultat.
- Ako upis u Pantheon ne uspije, rad ostaje otvoren.
- Vrijeme je serversko, s punim datumom, pa rad preko ponoći nije problem.
- Ispravka čuva ko je ispravio, kada, zašto, te stanje prije i poslije.

## Interfejs za ostale taskove (koordinacija 02, 03, 05, 07)

Interval ima sljedeća polja:
- `id` (UUID, stabilan `source_reference` za Vedin 07 `recordWork`);
- `work_order_key`, `item_qid`, `operation_code`, `position`;
- `kind` (`regular`, za 05 `repair`);
- `user_id`, `worker_qid`, `worker`, `machine`;
- `started_at`, `ended_at` (ISO 8601 s datumom);
- `holdups[]` (`reason_qid`, `reason_name`, `note`, `started_at`, `ended_at`);
- `closed_operation`, `audit[]`.

Neto minute (pauze i zastoji, s jednim odbitkom preklapanja) računa task 02.

## Testovi

- `tests/Unit/OperatorWorkServiceTest.php` (9 testova, 54 provjere):
  - svih pet komandi;
  - dva operatera na dvije mašine i blokada zatvaranja;
  - dvije sesije istog operatera;
  - ponovljen zahtjev;
  - novi interval u narednoj smjeni;
  - rad preko ponoći;
  - audit ispravke;
  - neuspješan Pantheon upis;
  - zaštite.
- TESTNA, RN 2660000005128, stavka 71122 (OP10):
  - redoslijed start → zastoj „01 Kvar mašine” → nastavak → kraj + zatvaranje postavio je `acIssueFinished='Y'`;
  - novi početak je odbijen (409);
  - stavka je zatim vraćena na `N`.
- Cijeli PHPUnit paket ima isti skup od 15 padova i 1 greške kao i bez ovih izmjena. To su postojeći problemi okruženja, na primjer nebuildani `public/js`.

## Otvoreno

- Preglednik (30. 11.), TESTNA RN 2660000005128, OP30 poz. 2:
  - prošao je redoslijed početak (mašina Laser 1) → zastoj → kraj uz otvoren zastoj (traži potvrdu) → nastavak → kraj rada;
  - zatim novi početak → kraj + zatvaranje, što je postavilo `acIssueFinished='Y'`;
  - ispravka kraja je upisala audit;
  - stavka je zatim vraćena na `N`.
- Spisak mašina se unosi kad stigne.
- NFC prijava nije dio ovog taska.
