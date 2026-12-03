# FAZA 3 · Task 02: Automatski obračun i Pantheon 6600 (nalaz i implementacija)

Odgovorni: aki. Stanje: 2. 12. 2026., grana `faza3-aki`, nije commitano. Zavisi od taska 01 (ledger intervala).

## Pantheon radnja → objekti

| Radnja | Pantheon objekt i polja | Provjereno |
| --- | --- | --- |
| Dokument operacija | `tHE_Move`/`tHE_MoveItem` tip 6600, veze `tHF_LinkMoveWOEx`, kroz postojeći `PantheonOperationDocumentService` | [kod] isti tok kao ručni unos, bez izmjena numeracije i veza. |
| Rad radnika | `tHF_WOExItemWork`: `acWorker`, `anWOExItemQid`, `adDate`, `adBeginTime`, `adEndTime` (`datetime`), `anTime`, `anTn`, `anHoldUp`, `acNote` (`varchar(2000)`) | [TESTNA, `sys.columns`] |
| Mašina | `tHF_WOExItemWork.acResursID` ima FK na `tHF_SetResurs`, koji nema mašina (samo `RI`, `hala 1`, `Hala 2`) | [TESTNA, `sys.foreign_keys`]. Zato mašina ide u `acNote`, a `acResursID` ostaje prazan kao i do sada. |
| Detalji zastoja | `tHF_WOExItemWorkHoldUps` | Prazna u TESTNA i produkciji. **Ne puni se** dok ne provjerimo kako ga Pantheon prikazuje (task 03). Zbir zastoja ide u `anHoldUp`. |
| Idempotentnost | `existingClosingDocuments` (6600 + 6100/7100 već postoje → vraća postojeće) | [kod] nepromijenjeno. |

Triggeri na `tHF_WOExItemWork` (`gHF_WOExItemWork_insert_instead_QId` i ostali) su isti kao za ručni tok, jer se red piše istim insertom.

## Pravila obračuna

- **Mjeren RN** je RN koji ima bar jedan redovni interval na operaciji koja ulazi u 6600. Takav RN se zaključuje **samo iz intervala**, a ručni redovi u modalu se ne koriste. RN bez intervala ostaje na starom ručnom unosu (legacy).
- **Neto minute intervala** = bruto − |(zastoji ∪ pauze) ∩ interval|. Vrijeme u kojem se zastoj i pauza preklapaju odbija se jednom.
- Smjenske pauze su iste kao u ručnom unosu (`WorkIntervalTiming::SHIFT_BREAKS`) i važe za svaki kalendarski dan koji interval dotiče, pa obračun radi i preko ponoći.
- Zastoj ostao otvoren na završenom intervalu traje do kraja rada.
- **6600 linija** = zbir neto minuta svih operatera na operaciji, i kad se intervali preklapaju.
- **Red radnika** u `tHF_WOExItemWork` je jedan red po intervalu:
  - `anTime` = neto minute intervala;
  - `anTn` = neto ÷ (ispravno + škart iz prijema), ili ÷ planirana količina kad nema škarta;
  - `anHoldUp` = minute zastoja;
  - `adBeginTime`/`adEndTime` = stvarni datum i vrijeme;
  - `adDate` = dan početka rada;
  - `acNote` = „Mašina: … . eNalog interval <id>”.
- **Blokada kompletnosti** (samo za mjeren RN): zaključivanje se odbija ako
  - bilo koja operacija za 6600 ima otvoren rad (i u zastoju), ili
  - obavezna operacija nema nijedan završen interval.

  OP30 je opcionalna, kao i u ručnom toku. OP50, OP60 i kontrolne tačke se ne traže i ne ulaze u 6600.
- Dorada (`kind=repair`, task 05) ne ulazi u redovni 6600.
- Poslije potvrđenog 6600 intervali u ledgeru dobijaju oznaku `settled` (broj 6600 i vrijeme). Obračunat interval se više ne može ispraviti.

## eNalog implementacija

- `app/Services/OperatorWork/WorkIntervalTiming.php`: neto, bruto, zastoj i pauza jednog intervala.
- `app/Services/OperatorWork/WorkIntervalClosingSource.php`: intervali → operacije RN-a, blokada kompletnosti i napomene.
- `WorkOrderClosingService`:
  - `close()` za mjeren RN koristi `prepareMeasuredOperations()`, a za ostale postojeći `prepareOperations()`;
  - `closingWorkSummary()` daje pregled za modal;
  - `markSettled` se poziva nakon commita transakcije.
- `PantheonOperationDocumentService`: kad stavka nosi `total_minutes`, `begin_at` i `end_at`, piše njih. Ručni tok je nepromijenjen.
- `OperatorWorkService`: `rawIntervalsForWorkOrder()`, `markSettled()`, a `correct()` odbija obračunat interval.
- `GET app/invoice/preview/{id}/measured-work` (`WorkOrderClosingController::measuredWork`).
- Modal Zaključi RN:
  - za mjeren RN prikazuje pregled samo za čitanje (po operaciji i radniku: mašina, početak, kraj, bruto, zastoj, pauza, neto);
  - prikazuje razloge blokade, a dugme ostaje onemogućeno dok je RN blokiran;
  - ručna tabela se sakriva.

## Testovi

- `tests/Unit/WorkIntervalClosingTest.php` (8 testova):
  - primjer prihvata 25 + 30 = 55;
  - preklapanje zastoja i pauze se odbija jednom;
  - rad preko ponoći;
  - otvoren zastoj;
  - blokada otvorenog rada i operacije bez rada;
  - OP30, kontrolna tačka, dorada, stavka koje više nema;
  - RN bez intervala ostaje ručni.
- `OperatorWorkServiceTest` proširen: obračunat interval se ne može ispraviti.
- **TESTNA, RN 2660000005128**: puno zaključivanje u transakciji koja je vraćena (rollback), uz privremenu kopiju ledgera, pa ništa nije ostalo u bazi:
  - OP10 A: 12:10–12:50, zastoj 10, pauza 5 → `anTime` 25, `anTn` 25/6;
  - OP10 B: 23:30–00:00 preko ponoći → `adEndTime` 25. 11. 00:00, `anTime` 30;
  - 6600 linija OP10 = 55 min; kreirani 6400, 6600, 6100 i 7100 (5 ispravno + 1 škart); RN je u transakciji dobio status `Z`;
  - nakon rollbacka broj redova i status RN-a su isti kao prije.
- Stvarni RN 2660000005128 je danas blokiran porukom „OP10 (poz. 1): nema evidentiranog rada”, jer OP10 nema interval.
- Cijeli PHPUnit paket za zaključivanje: isti 2 postojeća pada kao i bez izmjena.

## Unos propuštenog rada (odluka 2. 12.: opcija A)

Kad operater rad uopšte nije zabilježio, voditelj (admin) ga dodaje kao interval, a ne kao ručni red u modalu. Tako i ovaj rad prolazi kroz isti obračun.

- U modalu Zatvori nalog:
  - uz blokadu „nema evidentiranog rada” je dugme **Dodaj propušteni rad**;
  - uz svaku operaciju je link „+ propušteni rad”, kad je jednom radniku fali dio rada.
- Obrazac traži radnika (Pantheon), početak i kraj s datumom, mašinu (nije obavezna) i obavezan razlog.
- `POST app/invoice/preview/{id}/operator-work/manual` (samo admin) → `OperatorWorkService::addManual()`.
- Interval dobija `source=manual` i audit `manual_add`: ko, kada, razlog.
  - U modalu i na stranici Rad operatera ima oznaku „dodano ručno”.
  - `user_id` je 0, pa ne zauzima operaterov „jedan otvoren rad”.
- Odbija se:
  - unos bez razloga;
  - kraj prije početka ili u budućnosti;
  - unos duži od 24 h;
  - preklapanje s drugim radom istog radnika;
  - unos na RN koji je već obračunat.
- Zastoji se ne unose. Pauze se odbijaju automatski.

## Otvoreno

- **Odgovorna osoba.** `resolveMaker` traži Pantheon subjekt s imenom korisnika. Lokalni `aki.admin` ga nema, pa u pregledniku ne može zaključiti RN. To je postojeće ponašanje.
- Pantheon prikaz `anTn` kad je ispravno + škart veće od plana provjeriti u samom Pantheonu na prvom stvarnom zaključivanju.
- Detalji zastoja u `tHF_WOExItemWorkHoldUps` ostaju za task 03.
- Blokada kompletnosti se kasnije uklapa u Vedin `WorkOrderReadinessService`.
