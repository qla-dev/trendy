# FAZA 3 · Task 05: Dorada i ponovna kontrola (nalaz i implementacija)

Odgovorni: aki. Stanje: 8. 12. 2026., grana `faza3-aki`. Nastavlja task 04 (nalaz Dorada), task 01 (intervali rada) i task 02 (obračun u 6600).

## Odluke (8. 12. 2026.)

| # | Pitanje | Odluka |
| --- | --- | --- |
| 13 | Ko otvara doradu | Automatski iz nalaza *Dorada*, bez odobrenja admina. |
| 14 | Dorada u 6600 | Minute dorade ulaze u 6600 pri zatvaranju RN-a, a u e‑Nalogu se prikazuju odvojeno. |

## Pantheon radnja → objekti

| Radnja | Pantheon objekt i polja | Provjereno |
| --- | --- | --- |
| Rad dorade u Pantheonu | 6600, red u `tHF_WOExItemWork` na operaciji koja se ponavlja, isti upis kao task 02 | [kod] `WorkOrderClosingService`, napomena reda počinje sa „Dorada. ” |
| Cijena minute | `tHE_SetItem.anPrStPrice` operacije (identa) | [TESTNA] npr. OP30 = 1,51 KM/min |
| Količina dorade na zaglavlju | `tHF_WOEx.anRepairQty` | [PROD] nikad popunjeno. eNalog je ne piše. |
| Skladište za doradu | „Skladište materijala za doradu” | [PROD] bez dokumenata. Ne koristi se. |
| Operacija koja se ponavlja | ostaje zatvorena (`acIssueFinished = 'Y'`). Dorada je ne otvara ponovo. | [kod] |

**Pretpostavka:** redovi 6600 za doradu na istoj operaciji (više redova rada po stavci) su u Pantheonu ispravni, kao i više radnika na istoj operaciji iz taska 02. Na prvom stvarnom zatvaranju provjeriti trošak u Pantheon analizi rada.

## eNalog implementacija

- **Zapis dorade** (`QualityService`, ledger iz taska 04) otvara se automatski iz nalaza s Dorada > 0. Polja:
  - `id`, `finding_id`;
  - `item_qid`, `position`, `operation_code`, `operation_name`;
  - `quantity`, `reason`;
  - `opened_at` / `opened_by`, `parent_repair_id`;
  - `work_done_at` / `work_done_by`;
  - `resolved_at`, `resolved_finding_id`.
- **Status:** otvorena (`open`), čeka ponovnu kontrolu (`awaiting_inspection`), riješena (`resolved`).
- **Rad operatera** (`OperatorWorkService`, task 01):
  - U panelu operatera dorade se vide u grupi „Dorada”. Start šalje `repair_id`, a interval dobija `kind = repair`, `repair_id` i `finding_id`.
  - Dorada se radi i na već zatvorenoj operaciji.
  - Zastoji i pauze rade isto kao kod redovnog rada.
  - „Kraj dorade (vrati na kontrolu)” (`end_close` s `repair_id`):
    - blokira ga samo drugi radnik koji još radi na istoj doradi;
    - closer zove `QualityService::completeRepairWork()`, a dorada prelazi u „čeka ponovnu kontrolu”;
    - zatvaranje Pantheon operacije se **ne** bilježi.
  - Otvorena dorada ne blokira zatvaranje redovne operacije, i obrnuto.
- **Ponovna kontrola** je novi nalaz (`kind = reinspection`) s `repair_id`.
  - Pregleda se cijela dorađena količina, a ishodi su opet Zadovoljava / Dorada / Škart.
  - Nova Dorada otvara novu doradu (`parent_repair_id`) na istoj operaciji.
  - Kumulativno odobreno raste samo za nove *Zadovoljava*. Primjer: 95 → 97 → 98.
  - Kad nema otvorenih dorada i sve je pregledano, OP60 se zatvara automatski (task 04).
- **Trošak i prikaz:**
  - kartica Kontrola kvaliteta, za svaku doradu: minute dorade, otvoreni intervali, redovne minute operacije, cijena minute, trošak dorade i redovni trošak;
  - modal zatvaranja: značka „dorada” na redovima i `repair_net_minutes` po operaciji.
- **Zatvaranje RN-a (6600):**
  - `WorkIntervalClosingSource` uzima redovne intervale i intervale dorade;
  - RN je „mjeren” samo ako ima redovni interval;
  - provjera „operacija bez rada” gleda samo redovni rad;
  - RN koji nije mjeren, a ima doradu, dobija napomenu da dorada nije obračunata u 6600;
  - nedovršena dorada blokira zatvaranje (`closingBlockers`).

Primjer iz taska: 40 min redovno + 12 min dorade na OP30. U 6600 su dva reda, ukupno 52 min. U e‑Nalogu se vide odvojeno (`repair_net_minutes = 12`).

## Vedine tačke integracije (nisu vezane)

- `WorkOrderCostService::recordWork($locator, ['source_reference' => 'interval:' . id, 'kind' => 'repair', 'finding_id' => …, 'operation_qid' => item_qid, 'net_minutes' => …, 'processed_quantity' => …])`. Svi podaci su već u intervalu (`kind`, `repair_id`, `finding_id`). Vezuje se kad Vedin 07 bude na `main`.

## Testovi

- `QualityServiceTest::test_repair_returns_to_control_and_only_new_satisfactory_releases_quantity`.
- `OperatorWorkServiceTest`:
  - `test_repair_runs_on_a_finished_operation_and_returns_pieces_to_control`;
  - `test_open_repair_does_not_block_closing_the_regular_operation`.
- `WorkIntervalClosingTest`:
  - `test_repair_acceptance_example_40_regular_and_12_repair`;
  - `test_repair_alone_does_not_make_the_work_order_measured_and_open_repair_blocks`;
  - `test_optional_checkpoint_and_repair_rules`.
- TESTNA tok kontrola → dorada → ponovna kontrola: vidi `faza3-04-pantheon.md`.

## Poznato ograničenje

- `completeRepairWork` se upisuje unutar locka operaterskog ledgera, prije njegovog snimanja. Ako snimanje operaterskog ledgera ne uspije, dorada je već označena završenom, a interval ostaje otvoren. To je rijetko, i interval se onda završava običnim „Kraj rada”. Rješenje je zajednički ledger ili outbox, ako se pokaže potrebnim.
