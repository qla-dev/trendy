# FAZA 3 · Task 03: Uzroci i historija zastoja (nalaz i implementacija)

Odgovorni: aki. Stanje: 2. 12. 2026., grana `faza3-aki`. Nastavlja task 01 (komande Zastoj/Nastavi) i task 02 (odbitak zastoja u neto vremenu).

## Pantheon radnja → objekti

| Radnja | Pantheon objekt i polja | Provjereno |
| --- | --- | --- |
| Šifrarnik razloga | `tHF_SetHoldUps` (`anQId`, `acKey`, `acName`, `abActive`) | [TESTNA] `1 RI` (prazna šifra, ne nudi se) i `2 / 01 Kvar mašine`. |
| Zbir zastoja na radu | `tHF_WOExItemWork.anHoldUp` | [kod] piše ga task 02, u minutama, sa svim zastojima uključujući „Ostalo”. |
| Detalj zastoja | `tHF_WOExItemWorkHoldUps`: `anWorkID`, `anNo`, `anHoldUpId`, `anTime`, `adTime*`, `anUser*`, `anQId` (identity) | [TESTNA, `sys.columns`] |
| Veze detalja | FK `anWorkID` → `tHF_WOExItemWork.anQId`; FK `anHoldUpId` → `tHF_SetHoldUps.anQId`; unique (`anWorkID`, `anNo`) | [TESTNA, `sys.foreign_keys`, `sys.indexes`] |
| Nativni upis | `pHF_WOPostWriteItemsCre` puni detalje iz registracije: `anWorkID = tHF_WOExItemWork.anQId`, `anNo = max + ROW_NUMBER`, `anHoldUpId`, `anTime` | [T-SQL, TESTNA] |
| Pantheon prikaz | Analiza rada `pHF_WDAnalCollectData` čita detalje s `JOIN tHF_SetHoldUps` (filter po razlogu) i zbir `anHoldUp` | [T-SQL, TESTNA] |
| Brisanje | `gPA_OnDelete_tHF_WOExItemWork` briše detalje kad se obriše red rada | [T-SQL] |

**Pretpostavka:** `anTime` detalja je u istoj jedinici kao `anHoldUp` i `anTime` reda rada, a to su minute u eNalog upisu. Provjeriti u Pantheon analizi rada na prvom stvarnom zatvaranju.

## eNalog implementacija

- **Bilježenje** (task 01): Zastoj nudi aktivne razloge iz `tHF_SetHoldUps` i „Ostalo” sa slobodnim tekstom. Svaki zastoj ima razlog, napomenu, početak i kraj. Jedan rad može imati više zastoja. Otvoren zastoj pri Kraju rada traži potvrdu.
- **Obračun** (task 02): neto = bruto − (zastoji ∪ pauze), a preklapanje zastoja i pauze se odbija jednom.
- **Historija zastoja** na stranici Rad operatera:
  - lista svakog zastoja: razlog, napomena, RN, operacija, radnik, mašina, od, do i minute; otvoren zastoj je „u toku” i traje do sada;
  - filteri: RN (dio broja), razlog, od–do (datum početka zastoja);
  - zbir: ukupno i po razlogu (broj i minute), poredano po minutama;
  - `GET app/operator-work/holdups` → `OperatorWorkService::holdupHistory()`, najviše 500 redova s ukupnim brojem.
- **Detalji u Pantheonu** pri zatvaranju RN-a iz intervala:
  - za svaki red rada i svaki šifrirani zastoj jedan red u `tHF_WOExItemWorkHoldUps`;
  - `anWorkID` je `anQId` upravo upisanog reda rada (pronađen po `acLnkKey`, `anLnkNo`, `anSubNo`, jer `anQId` daje INSTEAD OF trigger);
  - `anNo` ide redom, `anHoldUpId` je šifra razloga, `anTime` su minute zastoja odsječene na interval;
  - „Ostalo” nema Pantheon šifru: ulazi samo u `anHoldUp` i ostaje u e‑Nalogu s tekstom.
- Sve je u probnom radu i vidi ga samo qla.dev (`User::canSeeFaza3Preview`).

## Testovi

- `OperatorWorkServiceTest::test_holdup_history_filters_and_sums_by_reason`: dva razloga, otvoren zastoj, filteri po RN-u, razlogu i datumu, zbir po razlogu.
- `WorkIntervalClosingTest::test_each_holdup_keeps_its_reason_and_minutes_inside_the_interval`.
- **TESTNA, RN 2660000005128**: zatvaranje u transakciji koja je vraćena, uz privremenu kopiju ledgera.
  - Tri zastoja „Kvar mašine” postala su redovi u `tHF_WOExItemWorkHoldUps` s ispravnim `anWorkID`, `anNo = 1`, `anHoldUpId = 2` i minutama (10, 0,17, 0,02).
  - Zastoji „Ostalo” nemaju detalj.
  - Nakon rollbacka tabela je opet prazna.
- Puni PHPUnit paket ima istih 6 padova i 1 grešku kao i bez ovih izmjena.

## Otvoreno

- **Spisak razloga (pitanje 8).** Šifrarnik ima samo „01 Kvar mašine”. Treba pravi spisak razloga i šifra za „Ostalo”. Unosi ih Pantheon admin u `tHF_SetHoldUps`, a eNalog ih nudi odmah, bez izmjene koda. Kad „Ostalo” dobije šifru, može se mapirati da i ono ide u detalje.
- Pantheon prikaz detalja (analiza rada) provjeriti na prvom stvarnom zatvaranju.
