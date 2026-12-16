# Faza 3: Armin (aki), analiza zadataka 01–05 i plan

Pripremljeno 24.11.2026 za čitanje i odluke. **Ništa nije implementirano, instalirano niti promijenjeno na boardu.**

Izvori:
- opisi i upute taskova `faza3-01` do `faza3-05` na Agent boardu,
- poruke s Vedinih taskova 06–10,
- čitanje koda na `main` (`40e74e6`).

Bez pristupa bazi i Akropoli ništa nije provjereno u Pantheonu. U tekstu su odvojeni **[kod]** (provjereno u repozitoriju), **[board]** (piše na boardu) i **[pretpostavka]**.

---

## 0. Ukratko

- Pet taskova čine jedan tok: **operater radi → mjeri se rad i zastoji → kontrola daje ishod → dorada se ponovo kontroliše → obračun ide u 6600 pri zaključivanju RN-a.**
- **Temelj je task 01:** model radnog intervala po operateru, mašini i stavci RN-a. Task 03 (zastoji) je dio istog modela. Task 02 iz njega puni Zaključi RN. Task 05 je isti interval s oznakom *Dorada*. Task 04 je uglavnom nezavisan, a 05 i Vedini 06/08/10 zavise od njega.
- Vedini taskovi 06–10 su na `faza3-vedo` (samo na Vedinom računaru) i **čekaju moj 04**. U porukama dvaput piše „QC04 još nije povezan”. Njegovi ugovori su u poglavlju 3, a moj kod ih treba poštovati da spajanje bude jednostavno.
- **Za početak rada fale tri stvari:**
  1. pristup `BA_TRENDY_TESTNA`,
  2. Akropola (T-SQL dump Pantheona) na ovom računaru,
  3. lokalno okruženje (Composer, sqlsrv drajveri, MySQL).
- Odluke koje trebam od tebe su u poglavlju 7. Najvažnije su: veza korisnik → Pantheon radnik, uloga *Operater*, ide li vrijeme dorade u 6600 i obuhvat ulazne kontrole.

---

## 1. Pravila rada (iz taskova)

- Sve se radi u eNalog.app. **Ništa se ne dodaje u Pantheon aplikaciju.**
- `BA_TRENDY` se samo čita. Upisi i testni RN-ovi idu samo u `BA_TRENDY_TESTNA`. Nema migracija ni izmjena Pantheon šeme.
- **Prije kodiranja svakog taska** uz task ide nalaz u obliku *Pantheon radnja → tačne tabele/kolone/ključevi/procedure → postojeći eNalog servis → plan integracije*. Nalaz razdvaja činjenice od pretpostavki i ima testni primjer.
- Podaci koje Pantheon ne može vjerno čuvati idu u trajno aplikacijsko spremište: JSON ledger s `flock` zaključavanjem i atomskim upisom, kao `ProcurementStore`. Svako knjiženje mora biti idempotentno (`request_id` UUID), tako da ponovljen zahtjev ne pravi drugi dokument.
- Prije izmjena treba claimati konkretne fajlove na boardu. Zajedničke interfejse dogovaram s Vedom kroz poruke na boardu.
- Grana je **`faza3-aki` iz `main`** (tvoja odluka). Lokalno je kreirana i nema commitova.

---

## 2. Trenutno stanje koda (relevantno za 01–05)

| Oblast | Šta postoji danas | Izvor |
| --- | --- | --- |
| Skeniranje RN-a | QR otvara pregled RN-a (`scan=1`). Kontrolne tačke Kontrole i Bravarije su u tabu Operacije. | [kod] `WorkOrderController::scanLookup` |
| Kontrolne operacije | Pri skeniranju se u `tHF_WOExItem` dodaje `OP50 Bravarija` / `OP60 Kontrola` ako ne postoji. Potvrda postavlja `acIssueFinished='Y'` i prioritet RN-a (150/160). | [kod] `ensureScanCheckpointOperations`, `markScannedOperationFinished`, `SCAN_PRIORITY_DEFINITIONS` |
| Prepoznavanje uloge na operaciji | Po tekstu naziva (`kontrol`, `bravar`), ne po šifri | [kod] `operationMatchesScanRole` |
| Zaključi RN | Ručni unos: radnik iz Pantheona, trajanje ili `HH:MM` početak/kraj, zastoj (min). Više redova iste operacije se sabira. | [kod] `WorkOrderClosingService::prepareOperations` |
| Vrijeme | Samo `HH:MM` bez datuma. Kraj prije početka se odbija, pa **rad preko ponoći nije moguć**. | [kod] `operationTiming`, `clockMinutes` |
| Pauze | Fiksni prozori 10:00–10:30, 12:00–12:15, 14:45–15:15, 18:00–18:30, 20:00–20:15 i 22:45–23:00 odbijaju se automatski. | [kod] `breakOverlapMinutes` |
| Dvostruki odbitak | Zastoj se odbija u cijelosti **i** preklapanje s pauzom se odbija. Ako je zastoj bio u pauzi, minute se odbiju dvaput. | [kod] `operationTiming` |
| Provjera kompletnosti | `complete` se računa, ali je blokada **zakomentarisana**. OP30 je opcionalna. OP50 i OP60 se preskaču i ne ulaze u 6600. | [kod] `WorkOrderClosingService::close` |
| Upis u Pantheon | 6600 s cijenom `tHE_SetItem.anPrStPrice`. Po radniku ide red u `tHF_WOExItemWork`: `anTn` po komadu, `anTime` ukupno, `anHoldUp` zbir, `acHoldUpType='0'`. `adBeginTime`/`adEndTime` su **datum zaključivanja + HH:MM**, a `acResursID=''` (**mašina se ne bilježi**). | [kod] `PantheonOperationDocumentService::create` |
| Detalji zastoja | Ništa se ne piše u `tHF_WOExItemWorkHoldUps` | [kod] |
| Radnici | `tHR_Prsn` (aktivni, `acWorker`) | [kod] `PantheonWorkerSearchService` |
| Korisnik → radnik | **Ne postoji veza.** Postoji samo `pantheon_maker_map` (`simbad` → Simbad Hrnjičić) za „Odgovornu osobu”. Korisnik ima `nfc_card_uid`. | [kod] `config/work_order_closing.php`, `User` |
| Uloge | admin, user, kontrola, bravarija, proizvodnja, supplier i custom uloge u JSON-u. **Nema uloge Operater.** | [kod] `CustomRoles` |
| QR prijem nabavke | Po stavci prihvaćeno/odbijeno. Reklamacija ima statuse open/sent/processing/resolved/rejected. Sve je u ledgeru (`ProcurementStore`), bez Pantheon reklamacije. | [kod] `ProcurementService::receiveEvent`, `complaint` |
| Dorada i škart na RN-u | Prikazuju se `anRepairQty`, `anScrapQty` i `anPlanScrapQty` (samo čitanje) | [kod] `WorkOrderController` ~9700 |
| Plan proizvodnje | Čita `tHF_WOExItemWork`. Nove evidencije trebaju ostati konzistentne s njim. | [kod] `ProductionPlanController` ~78 |

Tvrdnje iz plana Faze 3, potvrđene samo na boardu:
- `tHF_WOExRegOper` je prazna i u produkciji.
- `tHF_WOExItemWorkHoldUps` je prazna i nema početak i kraj pojedinačnog zastoja.
- `tHF_WOExItemWorkScraps` je prazna.
- Na produkciji nema pozitivnih `anRepairQty`/`anScrapQty`.

---

## 3. Vedini ugovori koje moji taskovi moraju poštovati

Sve je s boarda. Kod je na `faza3-vedo` i **nije na GitHubu**.

| Vedin task | Ugovor | Šta moj task treba raditi |
| --- | --- | --- |
| 06 Škart | `WorkOrderScrapService`: proizvodni škart po RN ključu, jedinstven nalaz ili zahtjev, količina, `reason_id` (`tHF_SetScraps.anQId`), opcionalni `item_qid` i `operation_qids`, `auto_replace` samo za admina. Škart dobavljačke sirovine ne ulazi. Skladište potvrđuje fizički prijem, a 7100 nastaje tek pri zaključivanju RN-a. | **04:** ishod *Škart* šalje u ovaj servis. **01:** intervali zamjenske serije vežu se na zaseban replacement ili operation ID. |
| 07 Troškovi | `WorkOrderCostService::recordWork(locator, data, user)` prima neto ukupne minute, `source_reference` (stabilan ID intervala), `kind` regular/repair, `operation_qid`, `net_minutes`, `processed_quantity`, `finding_id` (obavezan za repair) i `request_id`. Cijena je snapshot `anPrStPrice`. Postojeći 6600 je autoritet i ne zbraja se ponovo s intervalima. | **01/02:** nakon *Kraj rada* poziva `recordWork`. **05:** dorada ide kao `kind=repair` s `finding_id`. |
| 08 Zaštite | `ProtectionExecutionService::publishQuality(key, data, user)` prima `request_id`, `source_reference` (nalaz/verzija), strogo rastući `revision` i **kumulativni** `approved_quantity` (jedinstveni fizički komadi, ne zbir pregleda). Smiju samo Kontrola i admin, preko internog servisa. Zajednički je `ProductionExecutionStore` s jednim lockom. Bez nalaza je raspoloživo 0. **Odobrenje se ne izvodi iz plana ni iz OP60.** | **04:** objavljuje autoritativni snapshot odobrene količine. |
| 09 Količine | `WorkOrderPlanService` mijenja neto `anPlanQty`. `WorkOrderReadinessService` provjerava spremnost za zaključivanje: izvršen rad i materijal, QC, povrat zaštite i ostatke. | **02:** moja provjera obaveznih radnih evidencija treba se uklopiti u Readiness. |
| 10 Izvoz | `ExportPackingService` troši `packingReadiness` iz 08 | Indirektno, preko odobrenja iz 04 |

**Posljedica odluke „faza3-aki iz main-a”:** ovih servisa na mojoj grani nema. Plan je napisati svoje servise s istim potpisima i poljima. Gdje treba poziv prema Vedi, ide tanak adapter. Stvarno povezivanje radim kad Vedo pusha `faza3-vedo`. Bez toga neće raditi kraj-do-kraja testovi 04→08→10 i 05→07.

---

## 4. Zadaci: kako sam ih razumio i plan

### Task 01: Skeniranje RN-a i rad operatera

**Kako sam razumio.** Svaki operater evidentira svoj rad na **svakoj operaciji RN-a**, ne samo Kontrola i Bravarija. Nakon skeniranja vidi:
- svoj status,
- trenutnu mašinu,
- komande *Početak*, *Zastoj*, *Nastavi*, *Kraj rada* i *Kraj rada + zatvori operaciju*.

Podaci dolaze ovako:
- RN i stavka dolaze sa skena,
- operater je prijavljeni korisnik povezan s Pantheon radnikom,
- mašina se bira iz potvrđenog spiska resursa,
- vrijeme je uvijek serversko.

Pravila:
- Rad operatera ima statuse Nije započet → U toku ↔ Zastoj → Završen.
- Operacija ima statuse Nije započeta → U toku → Završena. Operacija može ostati „u toku” i kad niko trenutno ne radi na njoj.
- **Jedan operater ima najviše jedan otvoren rad, bilo gdje.** Zastoj se računa kao otvoren rad. Server to provjerava i kad stignu dva istovremena zahtjeva s dva uređaja.
- Više operatera smije raditi istu stavku na različitim mašinama.
- Zatvaranje operacije blokira otvoren rad bilo kog drugog operatera, i u zastoju. Svoj rad operater uvijek može završiti.
- Ponovljen klik daje isti rezultat.
- Novi interval na istoj operaciji može početi u narednoj smjeni.
- Voditelj vidi sve otvorene evidencije. Ispravka propuštenog kraja bilježi ko je ispravio, kada i zašto.
- Operacija se identifikuje po **stavci RN-a** (`tHF_WOExItem.anQId`), ne po šifri, jer se ista šifra može ponavljati.

**Istraživanje prije koda (Akropola + TESTNA):**
- `tHF_WOExItemWork`: tačne kolone i ključevi (`anWOExItemQid`, `anWorkID`, `acResursID`, `adBeginTime`, `adEndTime`, `anHoldUp`). Kako ga Pantheon puni i prikazuje.
- `tHF_SetResurs`: koji resursi su stvarne mašine, postoji li aktivnost i veza s operacijom (`tHF_WOExItemResources`).
- `tHF_WOExRegOper`: dozvoljeni tipovi događaja, procedure i trigeri koji je čitaju, prikaz u Pantheonu. Od toga zavisi da li je e‑Nalog koristi.
- `tHR_Prsn`: koje polje je stabilno za vezu s korisnikom (`anQId` ili `acWorker`).

**Prijedlog rješenja [pretpostavka do nalaza]:**
- **Spremište:** živi događaji (početak, zastoj, nastavak, kraj, ispravka) idu u novi aplikacijski ledger `WorkIntervalStore`, po obrascu `ProcurementStore`. Gdje se dogovorimo s Vedom, ide u zajednički `ProductionExecutionStore` namespace.
  - Razlog: Pantheon nema pojedinačne zastoje s vremenima, a `tHF_WOExRegOper` je neprovjerena.
  - U Pantheon se piše tek pri zaključivanju RN-a (task 02), kroz postojeći 6600 tok. Ako nalaz pokaže da je `tHF_WOExRegOper` bezbjedna i vidljiva u Pantheonu, mogu je dodatno puniti.
- **Model:** svaki interval ima:
  - `interval_id` (UUID), RN `acKey`, `item_qid`, šifru operacije,
  - korisnika i Pantheon radnika, mašinu (`acResursID`),
  - `kind` (`regular` ili `repair`, `finding_id` za doradu),
  - početak i kraj s punim datumom,
  - listu zastoja (task 03),
  - status, `request_id` i audit (ko, kada, šta, razlog).
- **Servis `OperatorWorkService`:**
  - Komande `start`, `holdUp`, `resume`, `end` i `endAndClose` rade pod jednim lockom i provjeravaju pravila iznad.
  - Ponovljen `request_id` vraća prethodni rezultat.
  - `endAndClose` provjerava da niko drugi nema otvoren rad, pa postavlja `acIssueFinished='Y'` postojećom metodom.
- **API:** stanje operatera za stavku, komande (POST s `request_id`), lista otvorenih evidencija za voditelja i ispravka s obaveznim razlogom.
- **UI:** u tabu Operacije pregleda RN-a (i nakon skeniranja) operater dobija panel sa statusom, izborom mašine i komandama. Prvi je mobilni prikaz. Voditelj dobija listu otvorenih radova.
- **Plan proizvodnje:** provjeriti da prikaz „u toku” ne zavisi samo od `tHF_WOExItemWork`.

**Prihvat (iz taska):** svih pet komandi, dva operatera na dvije mašine, dvije istovremene sesije istog operatera (jedna mora biti odbijena), novi interval u narednoj smjeni i audit ispravke.

### Task 02: Automatski obračun i Pantheon 6600

**Kako sam razumio.** *Kraj rada* odmah trajno sačuva interval. Pri *Zaključi RN* pregled operacija se automatski popunjava iz intervala i 6600 nastaje kroz **postojeći** servis. Pregled prikazuje:
- radnika i mašinu,
- stvarne datume,
- bruto vrijeme, zastoje i neto minute.

Pravila obračuna:
- **Osnova je zbir neto minuta svih operatera**, i kada se intervali preklapaju.
- OP50 i OP60 ostaju izvan 6600, ali su vidljivi na RN-u.
- RN-ovi otvoreni prije uvođenja mjerenja zadržavaju ručni pregled i ovlaštenu ispravku.
- Obračun koristi pune datume i radi preko ponoći.
- Smjenske pauze se i dalje odbijaju automatski. Preklapanje zastoja i pauze odbija se **jednom**.
- Treba provjeriti Pantheon preračun minuta po jedinici naspram ukupnih minuta, posebno kad RN ima i ispravnu količinu i škart.
- Transakcija i provjera povezanih dokumenata ostaju. Ponovni pokušaj nakon izgubljene potvrde vraća postojeći 6600 (to `existingClosingDocuments` već radi) i prikazuje broj 6600 i prijeme.
- Uvodi se **stvarna blokada** zaključivanja bez obaveznih radnih evidencija. Opcionalne operacije i kontrolne tačke se ne traže.

**Primjer prihvata:** operater A ima 40 bruto − 10 zastoj − 5 pauza = 25. Operater B ima 30. Ukupno je **55 neto minuta**.

**Plan:**
- `operationTiming` i `breakOverlapMinutes` prelaze na `Carbon` intervale s datumom. Pauze se računaju po kalendarskom danu, i preko ponoći. Odbitak je **unija** (zastoji ∪ pauze) ∩ interval, pa nema dvostrukog odbijanja.
- Novi `WorkIntervalClosingSource` pretvara završene intervale (`kind=regular`) po `item_qid` u postojeći ulazni format `prepareOperations` (`worker_entries`).
- U `tHF_WOExItemWork` idu stvarni `adBeginTime`/`adEndTime`, `acResursID` (mašina), `anHoldUp` (zbir) i `anTn = neto/količina`.
- Modal Zaključi RN dobija automatski popunjen pregled samo za čitanje i ovlaštenu ispravku. Stari ručni unos ostaje za RN-ove bez intervala (legacy).
- Blokada kompletnosti: operacije koje nisu opcionalne i nisu kontrolne tačke moraju imati bar jedan završen interval i ne smiju imati otvoren rad. Kasnije se uklapa u Vedin `WorkOrderReadinessService`.
- Za OP50/OP60 vrijeme ostaje samo operativno i ne ide u 6600.

**Istraživanje:**
- Native tok 6600 (`pHF_WOPostWriteItemsCre`, `pHF_WOCalcOwnPriceSE` / `MassWOCalcOwnPrice`, koje Vedo spominje).
- Šta Pantheon očekuje u `anTn` i `anTime` kad je količina ispravno + škart.
- Kako se prikazuje `acResursID`.

### Task 03: Uzroci i historija zastoja

**Kako sam razumio.**
- *Zastoj* nudi aktivne razloge iz šifrarnika (`tHF_SetHoldUps`) i **Ostalo** sa slobodnim tekstom.
- *Nastavi* zatvara zastoj i računa trajanje. Jedan interval može imati više zastoja, svaki s razlogom, početkom i krajem.
- Ako je zastoj otvoren pri *Kraj rada*, prikazuje se potvrda da se zastoj završava u istom trenutku.
- Za operacije koje ulaze u 6600, pri zaključivanju se šalje zbir. Nakon provjere Pantheon prikaza šalju se i šifrirani detalji u `tHF_WOExItemWorkHoldUps` (šifra + trajanje). Puni intervali i slobodni tekst ostaju u operativnoj evidenciji.
- Zastoj je za neplanirane prekide. Pauze se odbijaju automatski, a preklapanje se odbija jednom (zajedno s 02).

**Plan:**
- Zastoji su dio modela intervala iz 01: lista `{reason_id, reason_code, reason_name, free_text, start, end}`.
- Razlozi dolaze iz `tHF_SetHoldUps` (samo aktivni). „Ostalo” se mapira na šifru koju potvrdimo u Pantheonu.
- Upis detalja u `tHF_WOExItemWorkHoldUps` ide tek nakon nalaza: FK na rad, jedinica trajanja i kako ga Pantheon prikazuje.
- **Prijedlog:** implementirati zajedno s 01, jer su komande Zastoj/Nastavi dio istog toka.

**Prihvat:** dva zastoja na jednom intervalu, Ostalo sa slobodnim tekstom, početak i kraj, zatvaranje otvorenog zastoja s radom uz potvrdu, i nema dvostrukog odbitka pauze.

### Task 04: Kontrola kvaliteta na ulazu i prije zaštite

**Kako sam razumio.** Dva odvojena dijela.

**A) Ulazna kontrola materijala**
- Kontrolor na stavci materijala odmah evidentira neispravnost (oštećenje, pogrešan materijal, dimenzije), zahvaćenu količinu i razlog.
- Ta količina se **izdvaja iz raspoloživog materijala za proizvodnju** dok se nalaz ne riješi.
- Kod prijema od dobavljača koriste se postojeća polja prihvaćeno/odbijeno i, po potrebi, otvara se reklamacija.
- Nalaz se veže za prijem i za potrebu za materijalom na povezanim RN-ovima.
- Primjer: 100 kg = 90 prihvaćeno + 10 odbijeno, uz vidljiv manjak na RN-ovima.
- **Odbijena sirovina nije proizvodni škart.**

**B) Proizvodna kontrola na RN-u**
- Samo uloga Kontrola (provjera i na serveru), iz pregleda RN-a i nakon skeniranja.
- Na postojećoj kontrolnoj tački bira se **Zadovoljava / Dorada / Škart**: jedan ishod za sve pregledane komade ili raspodjela čiji zbir mora biti jednak pregledanoj količini.
- RN prikazuje pregledanu i preostalu količinu, ishode s količinama, kontrolora, datum i razlog.
- Kod djelimičnog pregleda samo odobreni komadi idu na zaštitu. RN bez zaštite kontroliše se prije predaje u naredni korak.
- Škart proizvedenih komada ide kroz RN i 7100 (Vedin 06).
- Primjer: 100 komada = 95 Zadovoljava + 3 Dorada + 2 Škart, bez duplog brojanja.

**Plan:**
- **Nalazi (B)** idu u ledger kao `QualityFindingService`: nalaz s `finding_id`, RN, operacija/kontrolna tačka, pregledana količina, raspodjela, kontrolor, vrijeme, razlog i `request_id`.
- **Kumulativno odobrenje:** kumulativna odobrena količina se objavljuje Vedinom `publishQuality` (`revision` +1). Škart ide u `WorkOrderScrapService`. Dorada otvara zapis iz taska 05.
- **Postojeća kontrolna tačka (OP60):** proširuje se. Potvrda ishoda zamjenjuje današnji „označi završeno” za Kontrolu. Operacija se zatvara tek kad je pregledana cijela količina [pretpostavka, potvrditi].
- **Ulazna kontrola (A):** proširuje se `ProcurementService::receiveEvent` / `complaint` (vrsta nalaza, razlog, veza na potrebu za materijalom). Za „izdvajanje iz raspoloživog” treba tvoja odluka, pitanje 7.6.

**Istraživanje:**
- Tipovi 1005, 3850 i 385S i njihove procedure.
- `anRepairQty`/`anScrapQty` i ko ih puni u Pantheonu.
- `tHF_WOExItemWorkScraps`.
- Postoji li native karantenski status ili skladište za neispravnu sirovinu.

### Task 05: Dorada i ponovna kontrola

**Kako sam razumio.**
- Iz nalaza **Dorada** otvara se zapis dorade na istom RN-u: količina, razlog i operacija koju treba ponoviti.
- Operater evidentira vrijeme i zastoje na intervalu označenom kao *Dorada* (isti mehanizam kao 01, `kind=repair`).
- Cijena minute je `anPrStPrice` te operacije iz Pantheona.
- Redovna operacija zadržava svoje vrijeme. Primjer: 40 min redovno i 12 min dorade vide se zasebno, a dorada ima **zaseban trošak**.
- Kraj dorade vraća komade na kontrolu. Tek novi ishod *Zadovoljava* oslobađa dorađenu količinu za zaštitu ili pakovanje.

**Plan:**
- Zapis dorade je `RepairOrder` u ledgeru: `repair_id`, `finding_id`, RN, `item_qid` operacije, količina, razlog i status (otvorena → u radu → čeka kontrolu → riješena).
- Intervali dorade idu kroz `OperatorWorkService` s `kind=repair`. Trošak ide u Vedin `recordWork` (`kind=repair`, `finding_id`).
- Na RN-u je sekcija „Dorada” s redovnim i dodatnim minutama i troškom.
- Ponovna kontrola je novi nalaz iz taska 04 vezan na `repair_id`. Kumulativno odobrenje raste samo za nove *Zadovoljava*.

---

## 5. Redoslijed i veličina

Redoslijed **01 → 02 → 03 → 04 → 05**, uz jednu izmjenu: **03 radim zajedno s 01**, jer su zastoji dio istog modela intervala i istih komandi.

| Korak | Sadržaj | Veličina |
| --- | --- | --- |
| 0 | Okruženje, nalaz iz Akropole i TESTNA za 01–03, dogovor modela intervala s Vedom | srednje |
| 1 | 01 + 03: model intervala, komande, zastoji, voditelj i ispravke, UI operatera | veliko |
| 2 | 02: datumi i ponoć, unija pauza i zastoja, automatski Zaključi RN, blokada kompletnosti | srednje–veliko |
| 3 | 04: proizvodni nalazi i kumulativno odobrenje, zatim ulazna kontrola | veliko |
| 4 | 05: dorada, intervali dorade, ponovna kontrola | srednje |
| 5 | Integracija s `faza3-vedo` (06/07/08/09) i zajednički test kraj-do-kraja na TESTNA | srednje |

Uz svaki task: nalaz na boardu prije koda, PHPUnit testovi (unit + feature uz SQL rollback na TESTNA), browser provjera na desktopu i mobilnom, i dokaz na istom RN-u u Pantheonu.

---

## 6. Preduslovi prije početka

1. **Pristup `BA_TRENDY_TESTNA`.** Lokalni `.env` je napravljen (Git ga ignoriše) s `WORK_ORDER_TARGET_DB_DATABASE=BA_TRENDY_TESTNA`. Host, korisnik i lozinka su prazni, a ti ih upisuješ. Mail ide u log, AI inbox i auto-transfer su isključeni.
2. **Akropola.** Po boardu je to `D:\akropola-new` (Laravel + React) i T-SQL dump `D:/akropola/ba_trendy_tsql/{procedures,functions,views}` na računaru na kojem radi board. Treba mi kopija ili pristup na ovom računaru.
3. **Alati na ovom računaru** (ništa nije instalirano):
   - Composer,
   - Microsoft ODBC Driver 18 (traži admin),
   - PHP 8.3 `sqlsrv`/`pdo_sqlsrv` DLL-ovi,
   - lokalni MySQL za korisnike i uloge (Docker Desktop postoji, ali nije pokrenut),
   - zatim `composer install` i `npm ci`.

   Napomena: na ovom računaru je PHP 8.3, a projekat je Laravel 9.52. Vjerovatno radi, ali je Laravel 9 zvanično do PHP 8.2.
4. **Vedini ugovori.** Barem `docs/faza3-06…10-pantheon.md` i potpisi servisa. Najbolje je da Vedo pusha `faza3-vedo`.

---

## 7. Pitanja za tebe (ažurirano 24. 11. 2026. nakon nalaza iz Akropole)

Činjenice iza pitanja su u poglavlju 9.

**Odgovori (24. 11. 2026.)**

| # | Odgovor | Šta to znači za implementaciju |
| --- | --- | --- |
| 1 | Spisak mašina dolazi kasnije. Vedo (24. 11.): „ne treba mašina kao mašina” (naziv i karakteristike nisu bitni). Bitan je tok: na operaciji može raditi više radnika na više mašina. Radnik 1 na glodalici 1 završi svoj dio i klikne *Kraj rada*. Radnik 2 na glodalici 2 nastavi isti komad. Kad više nema posla, posljednji klikne *Kraj rada + zatvori operaciju*. | Mašina je jednostavna oznaka na intervalu, iz spiska koji se može naknadno urediti, i nije obavezna. Fokus je na više paralelnih i uzastopnih intervala na istoj stavci RN-a, i na zatvaranju operacije koje blokira samo tuđi otvoren rad. |
| 2 | Operater se prijavljuje svojom NFC karticom, koja ga prepoznaje kao radnika. NFC skener nije dio ovog taska. | Moj dio počinje od prijavljenog korisnika. Treba veza korisnik → Pantheon radnik (`tHR_Prsn.anQId`). Za NFC postoji `users.nfc_card_uid`. |
| 3 | Operateri su uloga **Proizvodnja**. | Panel operatera vidi uloga `proizvodnja`; admin vidi sve. |
| 4 | Vlastita evidencija intervala, a u Pantheon samo kroz 6600. | Prihvaćeno. |
| 5 | Ako nije navedeno, sve je isto. | Isti prozori pauza važe svaki dan, i vikendom. Poslije 23:00 nema pauza, ali rad preko ponoći se računa. |
| 6 | **A**: rad se raspoređuje na sve napravljene komade, ispravne i škart, kao danas. | Minute po komadu = neto ÷ (ispravno + škart). U 6600 idu sve neto minute. Škart u 7100 nosi svoj dio rada. Postojeća logika zaključivanja se ne mijenja. |
| 7 | Da. | RN bez ijednog mjerenog intervala ide starim ručnim pregledom. |

Pitanja 8–15 su za kasnije: prvo se rade taskovi 01 i 02.

**Odgovori (8. 12. 2026.), taskovi 04 i 05**

| # | Odgovor | Šta to znači za implementaciju |
| --- | --- | --- |
| 9 | Reklamacija ostaje u e‑Nalogu. | 3850/385S i dalje ručno u Pantheonu. |
| 10 | Blokada u e‑Nalogu. | Blokirana količina se oduzima od raspoloživog, pa RN-ovi vide manjak. Nema Pantheon prenosa. |
| 11 | Samo QR prijem od dobavljača. | Interna predaja iz skladišta nije u obuhvatu. |
| 12 | Automatski. | OP60 se zatvara kad je pregledana cijela količina RN-a i nema otvorene dorade. |
| 13 | Automatski. | Nalaz *Dorada* odmah otvara zapis dorade. |
| 14 | Da, u 6600. | Minute dorade idu u 6600 pri zatvaranju RN-a, a u e‑Nalogu se prikazuju odvojeno. |

Detalji su u `docs/faza3-04-pantheon.md` i `docs/faza3-05-pantheon.md`.

**01: Rad operatera**
1. **Mašine.** Pantheon nema mašine. `tHF_SetResurs` ima samo „hala 1” i „Hala 2”. Odakle dolazi spisak mašina?
   - (a) Mašine se unesu u Pantheon šifrarnik resursa kroz Pantheon. To su podaci, ne promjena šeme, i tada `acResursID` u 6600 ima smisla. **Moj prijedlog.**
   - (b) Spisak mašina vodi e‑Nalog, s vezom na halu.
   - (c) Za sada se bira samo hala.

   Treba mi i spisak mašina, i odgovor je li mašina obavezna za svaku operaciju.
2. **Operater i Pantheon radnik.** Ima 66 aktivnih radnika. Ključ je ime (`acWorker`), kartice nisu unesene. Dobija li svaki radnik svoj e‑Nalog nalog povezan s `tHR_Prsn.anQId`, ili radnici dijele uređaj i biraju sebe (uz PIN)?
3. **Uloga Operater.** Nova ugrađena uloga *Operater*, ili postojeća *Proizvodnja* ili custom uloga?
4. **Native registracija rada (potvrda).** Pantheon ima tok `tHF_WOExRegOper` (OB/OP/OC/OE), ali se u Trendyju ne koristi: tabela je prazna. Predlažem vlastitu evidenciju intervala u e‑Nalogu i upis u Pantheon samo kroz 6600, kao danas. Slažeš li se?

**02: Obračun i 6600**

5. **Noćni rad.** Pantheon ima dvije smjene, 07–15 i 15–23. Postoji 98 zapisa rada poslije 23:00 ili prije 06:00. Ima li treće smjene i njenih pauza? Jesu li pauze iste vikendom?
6. **Minute po komadu uz škart.** Dijeli li se neto vrijeme na ispravne komade ili na ispravne + škart? Prijedlog: ukupne minute u 6600 se ne mijenjaju, a `anTn` = neto ÷ (ispravno + škart).
7. **Stari RN-ovi.** Prijedlog: RN bez ijednog mjerenog intervala ide starim ručnim pregledom.

**03: Zastoji**

8. **Razlozi zastoja.** Šifrarnik `tHF_SetHoldUps` ima samo „01 Kvar mašine”. Daj spisak razloga. Predlažem da ih ti ili Pantheon admin unesete u Pantheon šifrarnik, uključujući i šifru za „Ostalo”.

**04: Kontrola kvaliteta**

9. **Reklamacija u Pantheon.** Danas se 3850 ručno izdaje iz „Reklamacije dobavljaču” bez prethodnog prijema, pa je stanje tog skladišta negativno. 385S (sirovine) je korišten samo dvaput. Predlažem da reklamacija iz QR prijema ostane u e‑Nalogu, a 3850/385S i dalje ručno u Pantheonu. Ili da e‑Nalog kreira 385S?
10. **Izdvajanje neispravne sirovine.** Nema karantenskog skladišta. Predlažem samo blokadu u e‑Nalogu. Ili Pantheon prenos na neko skladište?
11. **Obuhvat ulazne kontrole.** Samo prijem od dobavljača, ili i interna predaja iz skladišta?
12. **Zatvaranje OP60.** Automatski kad je pregledana cijela količina, ili kontrolor odlučuje?

**05: Dorada**

13. **Ko otvara doradu.** Automatski iz nalaza *Dorada*, ili je prvo odobrava admin, kao zamjensku izradu u Vedinom 06?
14. **Dorada u 6600.** Ulaze li minute dorade u 6600, ili ostaju operativni trošak (Vedin 07 ih prikazuje kao „neknjižen”)?

**Okruženje**

15. **Gdje razvijam.** TESTNA je na `DESKTOP-E0ESEA6\SQLEXPRESS`. Server prima samo Windows prijavu i nema TCP port, pa joj se odavde ne može pristupiti kroz tunel.
    - (a) Moja posebna kopija repoa na tom računaru (npr. `D:\trendy-aki`), preko SSH-a, s istom TESTNA i posebnom MySQL bazom. **Moj prijedlog**, jer ovdje ne treba ništa instalirati.
    - (b) Na SQLEXPRESS se uključe SQL prijava i TCP, pa radim odavde kroz tunel.
    - (c) Kopija TESTNA ovdje, uz instalaciju SQL Servera.

---

## 9. Nalaz iz Akropole (24. 11. 2026.)

Izvori:
- `DESKTOP-E0ESEA6` preko SSH-a (vidi `docs/pristup-akropola-racunaru.md`),
- lokalna kopija `BA_TRENDY` (dump od 14. 10. 2026.) i `BA_TRENDY_TESTNA` na `SQLEXPRESS`; čitano samo SELECT-om,
- T-SQL u `D:\akropola\ba_trendy_tsql`,
- Vedina radna kopija `D:\trendy` (grana `faza3-vedo`, necommitane izmjene).

Ništa nije mijenjano.

### Rad i registracija (01, 02)

- **Native registracija rada postoji, ali se ne koristi.**
  - `pHF_WorkRegCommitWork` upisuje događaj u `tHF_WOExRegOper`: `OB` početak, `OP` prekid, `OC` nastavak, `OE` kraj. Ključ je ime radnika + RN + pozicija + resurs.
  - `pHF_WorkRegCmlpWrkSaveOper` sabira segmente OB/OC→OP/OE (u **satima**). Upisuje ih u `tHF_WOExRegOperExp`, uz zastoje u `…ExpHoldUps` i škart u `…ExpScraps`, i zatvara događaje (`acFinished='T'`).
  - `pHF_WorkTransferDataTransfer` prenosi ih u `tHF_WOExItemWork`.
  - Native `OP` pauzira sve aktivne operacije radnika, pa jedan radnik može imati više aktivnih operacija.
  - `tHF_WOExRegOper` je prazna i u produkciji.
- **`tHF_WOExItemWork`:**
  - 36.203 reda i 59 radnika; svi redovi su iz e‑Naloga (`acWorkTimeType='3'`).
  - `acResursID` nikad nije popunjen.
  - Stvarno vrijeme početka i kraja postoji samo od 2026. (2.520 redova); 98 tih redova je noćni rad.
  - Zastoj je unesen u 5 redova. `anRepairQty` je uvijek 0.
- **Radnici (`tHR_Prsn`):** 88 ukupno, 66 aktivnih. Rad se veže po `acWorker`, a to je puno ime. `anQId` je stabilan. `anCardNo` i odjeli su prazni.
- **Resursi (`tHF_SetResurs`):** samo `RI` (prazno), `hala 1` (12 radnika) i `Hala 2` (19 radnika), kroz `tHF_SetResursEmployes`. Mašina nema. `tHF_SetPrStResources` ima 9.425 redova, svi bez resursa.
- **Smjene (`tHR_SetWorkShifts`):** Prva 07:00–15:00, Druga 15:00–23:00. Treće smjene nema.
- **Operacije na RN-ovima:**

  | Šifra | Naziv | Cijena |
  | --- | --- | --- |
  | OP10 | Priprema | 1,35 KM/min |
  | OP20 | Zavarivanje | 0,60 KM/min |
  | OP30 | Glodanje | 1,51 KM/min |
  | OP30K | Kooperant | 1,35 KM/min |
  | OP50 | Bravarija | 1,35 KM/min |
  | OP60 | Kontrola | 1,35 KM/min |

  OP50 i OP60 nemaju nijedan zapis rada.

### Zastoji (03)

- `tHF_SetHoldUps` ima `acKey`, `acName`, `anQId` i `abActive`. Postoji samo jedan stvarni razlog, „01 Kvar mašine”.
- `tHF_WOExItemWorkHoldUps` ima `anWorkID` → rad, `anHoldUpId` → šifrarnik i `anTime`, bez početka i kraja. Tabela je prazna.
- Pantheon puni zastoje iz `#lHF_WOExOperWorkHoldUp` u `pHF_WOPostWriteItemsCre`, a na tabeli su triggeri `gHF_WOExItemWorkHoldUps*`.

### Kontrola, reklamacije i škart (04, 05)

- **1005 Nabavka sirovina:** 2.463 dokumenta.
- **3850 Izdata reklamacija dobavljaču:** 173 dokumenta, do 6. 10. 2026. Uglavnom su to gotovi dijelovi kooperanata (CNC). Izdaje se sa skladišta „Reklamacije dobavljaču” bez prethodnog prijema, pa je stanje tamo **−1016**.
- **385S Izdata reklamacija dobavljaču sirovina:** samo 2 dokumenta.
- **1400 Prijem reklamacije dobavljač:** 3 dokumenta.
- Karantenskog skladišta nema. „Skladište materijala za doradu” postoji, ali nema nijedan dokument.
- `tHF_WOEx.anScrapQty`, `anRepairQty` i `anPlanScrapQty` nisu nigdje popunjeni.
- `tHF_WOExItemWorkScraps` je prazna. `tHF_SetScraps` nema stvarnih razloga.
- Tip RN-a 600R „Reklamacija” postoji, ali se ne koristi.

### Vedino stanje na `D:\trendy` (`faza3-vedo`, necommitano)

- Dokumenti `docs/faza3-06…10-pantheon.md` i servisi u `app/Services/Production/` postoje lokalno.
- **06:** Kontrola već evidentira proizvodni škart kroz `WorkOrderScrapService`. Samo admin odobrava zamjensku izradu. 7100 nastaje pri zaključivanju.
- **07:** `WorkOrderCostService::recordWork` sa `source_reference`, `kind`, `operation_qid`, `net_minutes`, `processed_quantity` i `finding_id`. Dodatni rad bez veze na 6600 je „neknjižen”.
- **08:** `publishQuality` je kumulativno odobrena količina, sa strogo rastućim `revision`. Na 08, 09 i 10 piše: „04 još nije povezan”.
- **TESTNA** je Vedina COPY_ONLY kopija lokalne `BA_TRENDY`. Ima QA RN-ove `26-6000-999xxx`. `SQLEXPRESS` prima samo Windows prijavu i nema TCP.

---

## 8. Šta je urađeno u ovoj sesiji

- `CLAUDE.md` u korijenu repoa: opis projekta, baza, pravila i Faza 3 konteksta za buduće sesije. Nije commitano.
- Lokalna grana `faza3-aki` iz `main`. Nema commitova i nije pushana.
- Lokalni `.env` bez tajni (Git ga ignoriše).
- Ovaj dokument. Nije commitan.
- Dva zadatka u backlogu nisu tvoja i nisam ih dirao: „Trendy: ponuda – RFID, operativni tok i admin dashboard” (admin) i „Trendy: prikaz dostupnosti artikala” (demo zadatak, koji po uputi čeka izričit nalog).
