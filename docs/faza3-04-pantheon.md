# FAZA 3 · Task 04: Kontrola kvaliteta na ulazu i prije zaštite (nalaz i implementacija)

Odgovorni: aki. Stanje: 8. 12. 2026., grana `faza3-aki`. Oslanja se na task 01 (rad operatera, kontrolna tačka iz skeniranja) i na Vedine ugovore iz taskova 06 i 08 koji još nisu na `main`.

## Odluke (8. 12. 2026.)

| # | Pitanje | Odluka |
| --- | --- | --- |
| 9 | Reklamacija u Pantheon | Reklamacija iz ulazne kontrole ostaje u e‑Nalogu. 3850/385S se i dalje izdaju ručno u Pantheonu. |
| 10 | Izdvajanje neispravne sirovine | Samo blokada u e‑Nalogu, bez Pantheon prenosa. RN-ovi vide manjak. |
| 11 | Obuhvat ulazne kontrole | Samo QR prijem od dobavljača (nabavka u e‑Nalogu). |
| 12 | Zatvaranje OP60 | Automatski, kad je pregledana cijela količina RN-a i nema otvorene dorade. |

## Pantheon radnja → objekti

| Radnja | Pantheon objekt i polja | Provjereno |
| --- | --- | --- |
| Kontrolna tačka na RN-u | `tHF_WOExItem` s `acIdent = 'OP60'` (Kontrola), dodaje je postojeći `ensureScanCheckpointOperations('kontrola')` | [kod, TESTNA] |
| Zatvaranje OP60 | `tHF_WOExItem.acIssueFinished = 'Y'`, `anIssuePerc = 100`, `adTimeChg`, `anUserChg`; `tHF_WOExItemResources.acIssueFinished`, `anExecutionPerc` | [kod] postojeći `markScannedOperationFinished`, [TESTNA] provjereno na RN 2660000005050 |
| Količina RN-a | `tHF_WOEx.anPlanQty` | [TESTNA] |
| Škart i dorada na zaglavlju | `tHF_WOEx.anScrapQty`, `anRepairQty` | [PROD, analiza 24. 11.] nigdje nisu popunjeni. eNalog ih **ne piše**. |
| Reklamacija dobavljaču | 3850 / 385S | [PROD] ručno, bez prethodnog prijema. eNalog ih ne kreira (odluka 9). |
| Karantena | — | [PROD] ne postoji karantensko skladište. Blokada je samo u e‑Nalogu (odluka 10). |

**Pretpostavka:** zatvaranje OP60 kroz `acIssueFinished` je dovoljno kao signal „kontrola završena” za ostatak toka (zaštita, predaja). Isto radi i današnje ručno „označi završeno” iz skeniranja.

## eNalog implementacija

### B) Proizvodna kontrola na RN-u

- **Ledger:** `storage/app/quality/<hash konekcije>/ledger.json`, `QualityStore` (flock + atomski rename). Sekcije su `findings`, `repairs` i `requests`.
- **Servis:** `App\Services\Quality\QualityService::inspect()`.
  - Ishodi su Zadovoljava, Dorada i Škart. Zbir mora biti jednak pregledanoj količini.
  - Dorada i škart imaju **odvojene razloge** (`repair_reason`, `scrap_reason`, najmanje 3 znaka). Polje postoji i čuva se samo kad je ta količina veća od 0. Nalaz čuva i zbirni `reason` („Dorada: …; Škart: …”) za stare prikaze, a zapis dorade nosi samo razlog dorade. Stari klijent s jednim `reason` i dalje radi. Dorada traži operaciju koju treba ponoviti, a kontrolna tačka se ne može odabrati.
  - Prvi pregled ne može preći preostalu količinu (plan − već pregledano), pa se komadi ne broje dvaput.
  - Idempotentnost: `request_id` po korisniku i otisak sadržaja. Isti zahtjev vraća prvi rezultat, a drugi sadržaj s istim `request_id` daje 409.
  - Svaki nalaz dobija `revision` (redni broj nalaza na RN-u) i kumulativni zbir. To je ulaz za Vedin `publishQuality`.
  - Zatvoren RN (Pantheon) odbija nalaz (409).
- **Automatsko zatvaranje OP60** (odluka 12): kad je preostalo = 0 i nema otvorene ni nepregledane dorade, servis unutar locka zove closer koji pokreće `markScannedOperationFinished`. Ako Pantheon upis ne uspije, nalaz se ne snima.
- **Rute:**
  - `GET app/invoice/preview/{id}/quality` (`qualityState`): stanje, nalazi, dorade s minutama i troškom, ulazni materijal RN-a;
  - `POST app/invoice/preview/{id}/quality` (`qualityInspect`).
- **Prava:**
  - `User::canRecordQuality()`: kontrola ili admin;
  - `User::canViewQuality()`: kontrola, admin ili proizvodnja;
  - oba su iza `canSeeFaza3Preview()` (qla.dev, lokalno `FAZA3_PREVIEW_USERS`).
- **UI:**
  - kartica „Kontrola kvaliteta” na pregledu RN-a (`partials/quality-panel.blade.php`), s načinima Sve zadovoljava / Sve dorada / Sve škart / Raspodjela;
  - historija nalaza i tabela ulaznog materijala;
  - nakon skeniranja kontrolor koji ima pravo ide na „Unesi nalaz kontrole” umjesto ručnog „označi završeno” (koji tada vraća 409).
- **Zatvaranje RN-a:** `WorkOrderClosingService` dobija `QualityService::closingBlockers()`. Otvorena dorada, ili dorada koja čeka ponovnu kontrolu, blokira zatvaranje, i kod mjerenog i kod ručnog RN-a. Nepotpuna kontrola sama po sebi **ne** blokira, jer je spremnost za zatvaranje Vedin 09.

### A) Ulazna kontrola materijala

- `ProcurementService::inspectIncoming()` na nabavci:
  - stavka, količina, razlog (`damage`, `material`, `dimensions`, `other`) i napomena;
  - po izboru otvara reklamaciju (postojeći `complaint`, `rejected = količina`, veza `inspection_id`);
  - količina može biti najviše primljeno − već blokirano − vraćeno;
  - idempotentno po `submission`.
- `resolveIncoming()` rješava blokadu: `released` vraća količinu u raspoloživo, a `returned` je trajno odbija (vraćeno dobavljaču).
- `ProcurementSource` računa `available = received − blocked − returned`. Manjak i stanje potrebe za materijalom na RN-ovima računaju se iz `available`, pa RN vidi manjak (primjer 100 kg = 90 + 10 blokirano).
- `progress()` raspoređuje blokirano i vraćeno po alokacijama kao primljeno.
- UI:
  - kartica „Ulazna kontrola” na nabavci, s formom, tabelom nalaza i dugmadima Oslobodi / Vraćeno dobavljaču;
  - značka „neispravno X” na pregledu materijala;
  - materijal RN-a s nalazima vidi se i u kartici Kontrola kvaliteta.
- **Odbijena sirovina nije proizvodni škart** i ne ide u 7100.

## Vedine tačke integracije (nisu vezane)

Vedin kod nije na `main` (necommitan na `D:\trendy`). Zato je integracija samo interfejs `App\Services\Quality\QualityEvents::findingRecorded($workOrder, $finding, $summary, $actor)`. Servis ga zove poslije svakog novog nalaza, a u kontejneru trenutno nije vezan. Kad Vedo pusha:

- `ProtectionExecutionService::publishQuality($locator, ['request_id' => $finding['id'], 'source_reference' => 'quality:' . $finding['id'], 'revision' => $summary['revision'], 'approved_quantity' => $summary['approved']], $user)`. `revision` strogo raste, a `approved_quantity` je kumulativna.
- `WorkOrderScrapService::act($locator, 'report', ['request_id' => <uuid iz finding id>, 'quantity' => $finding['scrap'], 'reason' => $finding['reason'], 'operation_qid' => checkpoint, 'source_reference' => 'quality:' . $finding['id']])` kad je škart > 0. Tek tada škart iz kontrole ide u 7100 (Vedin 06).

## Zaključivanje RN-a iz nalaza kontrole (10. 12. 2026.)

Dogovor s Vedom: kontrola unosi škart, a zaključivanje ne smije proći prije završene kontrole. Dok Vedin kod ne bude na `main`, veza je privremeno u našem kodu:

- `QualityService::closingQuantities($key, $plan)` vraća `null` kad RN nema nalaz kontrole. Tada sve ostaje kao prije.
- Kad nalaz postoji:
  - odobreno ide u 6100 (`vp`), a škart u 7100 (`scrap`);
  - nepregledani komadi i neriješena dorada blokiraju zaključivanje za svakog korisnika, i ručno i iz intervala.
- `WorkOrderClosingService::close()` zamjenjuje prijeme iz modala količinama iz kontrole. Razlika se loguje.
- Modal Zaključi RN popunjava i zaključava polja prijema i piše odakle su količine.
- Na TESTNA (RN 5050, rollback): 6100 = 8 kom, a 7100 = 1 kom, s istom cijenom po komadu.

**Kad Vedo pusha 06–09:** njegov `WorkOrderScrapService::closingReceipts` i `WorkOrderReadinessService` preuzimaju 7100 i blokadu. Tada treba:

1. vezati `QualityEvents` na njegove servise (gore);
2. ukloniti zamjenu prijema u `close()`;
3. paziti da škart ne uđe dvaput, jednom iz kontrole i jednom iz njegove evidencije.

## Testovi

- `QualityServiceTest`, 6 testova:
  - 100 = 95 + 3 + 2 bez duplog brojanja;
  - validacije;
  - djelimičan pregled i zatvaranje OP60 tek na punoj količini;
  - idempotentnost i konflikt;
  - cijeli tok dorade.
- `ProcurementTest::test_incoming_inspection_blocks_material_shows_shortage_and_opens_complaint`.
- **TESTNA, RN 2660000005050** (plan 9), kroz HTTP kernel kao aki.admin:
  - 9 = 6 + 2 dorada + 1 škart: OP60 ostaje otvoren;
  - rana ponovna kontrola daje 409;
  - kraj dorade, pa ponovna kontrola 2 Zadovoljava: odobreno 8, OP60 `acIssueFinished = Y`.
  - Poslije provjere OP60 i resursi su vraćeni na snimljene vrijednosti, a privremeni ledger je obrisan.
- Puni PHPUnit paket ima istih 6 padova i 1 grešku kao čisti HEAD.

## Otvoreno

- Veza na Vedin `publishQuality` i scrap `report` kad Vedo pusha (gore).
- Ulazna kontrola interne predaje iz skladišta nije u obuhvatu (odluka 11).
- Vizuelna provjera u browseru nije urađena jer prijava traži lozinku. Endpointi i render stranice su provjereni kroz kernel.
