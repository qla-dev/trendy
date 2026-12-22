{{-- FAZA 3, task 04 i 05: proizvodna kontrola (Zadovoljava / Dorada / Škart), dorada i ponovna kontrola. --}}
@include('content.apps.invoice.partials.touch-input')
<div class="wo-quality-panel wo-touch-panel" id="wo-quality-panel"
     data-state-url="{{ $qualityUrl }}"
     data-inspect-url="{{ route('app-invoice-quality-inspect', ['id' => $qualityWorkOrderId]) }}">
  <div class="d-flex justify-content-between align-items-start gap-1 mb-1">
    <div>
      <div class="wo-quality-title">Kontrola kvaliteta</div>
      <div class="text-muted" data-role="checkpoint">Učitavanje…</div>
    </div>
  </div>

  {{-- Prvo unos pregledane količine, pa stanje RN-a, pa ishod. --}}
  <div data-role="entry" hidden>
    <div class="wo-quality-reinspect" data-role="reinspect" hidden>
      <div data-role="reinspect-text"></div>
      <button type="button" class="btn btn-outline-secondary" data-reinspect-cancel>Odustani</button>
    </div>
    <span class="wo-touch-label">Pregledano</span>
    <div data-role="inspected"></div>
  </div>

  <div class="wo-quality-stats mt-1" data-role="stats"></div>

  {{-- Sve se unosi dodirom: količine preko WoTouch.keypad, razlozi preko WoTouch.choose. --}}
  <div class="wo-quality-form" data-role="form" hidden>
    <span class="wo-touch-label">Ishod</span>
    <div class="wo-quality-modes" role="group" aria-label="Ishod pregleda">
      <button type="button" class="btn btn-outline-success wo-big-btn" data-mode="accepted"><i class="fa fa-check" aria-hidden="true"></i>Sve zadovoljava</button>
      <button type="button" class="btn btn-outline-warning wo-big-btn" data-mode="repair"><i class="fa fa-wrench" aria-hidden="true"></i>Sve dorada</button>
      <button type="button" class="btn btn-outline-danger wo-big-btn" data-mode="scrap"><i class="fa fa-times" aria-hidden="true"></i>Sve škart</button>
      <button type="button" class="btn btn-outline-secondary wo-big-btn" data-mode="split"><i class="fa fa-th-large" aria-hidden="true"></i>Raspodjela</button>
    </div>
    <div class="wo-quality-split" data-role="split" hidden></div>
    <div data-role="repair-wrap" hidden>
      <span class="wo-touch-label">Operacija koju treba ponoviti</span>
      <div class="wo-pick-grid" data-role="repair-op"></div>
      <span class="wo-touch-label">Razlog dorade</span>
      <div data-role="repair-reason"></div>
    </div>
    <div data-role="scrap-wrap" hidden>
      <span class="wo-touch-label">Razlog škarta</span>
      <div data-role="scrap-reason"></div>
    </div>
    <button type="button" class="btn btn-primary wo-big-btn w-100 mt-2" data-save><i class="fa fa-save" aria-hidden="true"></i>Sačuvaj nalaz</button>
  </div>

  <div class="mt-1" data-role="repairs"></div>
  <div class="mt-1" data-role="materials"></div>
  <div class="mt-1" data-role="findings"></div>
</div>

<style>
  .wo-quality-panel { scroll-margin-top: 7rem; border: 1px solid rgba(40, 199, 111, .3); background: rgba(40, 199, 111, .03); }
  .wo-quality-title { font-weight: 700; font-size: 1.35rem; }
  /* Uvijek jedan red: širina kućice prati dužinu natpisa. */
  .wo-quality-stats { display: flex; gap: .4rem; overflow-x: auto; }
  .wo-quality-stat { flex: 1 1 auto; padding: .6rem .4rem; border: 1px solid rgba(34, 41, 47, .08); border-radius: .375rem; background: #fff; text-align: center; white-space: nowrap; }
  .wo-quality-stat span { display: block; font-size: .9rem; color: #6e6b7b; }
  .wo-quality-stat strong { font-size: 1.5rem; }
  .wo-quality-modes .btn.active { color: #fff; }
  .wo-quality-panel table { font-size: 1rem; }
  .wo-quality-modes { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .75rem; }
  @media (min-width: 1200px) { .wo-quality-modes { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
  .wo-quality-split { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .75rem; margin-top: 1rem; }
  .wo-quality-num {
    display: flex; flex-direction: column; justify-content: center; width: 100%; min-height: 6rem; padding: .75rem 1rem; text-align: left;
    border: 2px solid rgba(110, 107, 123, .3); border-radius: .75rem; background: transparent; color: inherit; touch-action: manipulation;
  }
  .wo-quality-num span { font-size: 1rem; }
  .wo-quality-num strong { font-size: 2.2rem; line-height: 1.1; }
  .wo-quality-num small { font-size: .9rem; opacity: .75; }
  .wo-quality-num.is-accepted { border-color: #28c76f; } .wo-quality-num.is-repair { border-color: #ff9f43; } .wo-quality-num.is-scrap { border-color: #ea5455; }
  .wo-quality-reason { width: 100%; font-size: 1.15rem; }
  .wo-quality-reason.is-empty { border-style: dashed; border-color: #ff9f43; }
  .wo-quality-reinspect { display: flex; align-items: center; justify-content: space-between; gap: 1rem; margin-top: 1rem; padding: .9rem 1.1rem; border-radius: .5rem; background: rgba(255, 159, 67, .14); font-size: 1.1rem; }
  .wo-quality-reinspect[hidden], .wo-quality-split[hidden] { display: none; }
  .wo-quality-reinspect .btn { min-height: 3.5rem; font-size: 1.05rem; font-weight: 700; }
  .wo-quality-reinspect-list { display: grid; gap: .75rem; margin: .5rem 0 1rem; }
  @media (max-width: 1199.98px) { .wo-quality-stat span { font-size: .8rem; } }
  @media (max-width: 829.98px) { .wo-quality-stats { gap: .25rem; } .wo-quality-stat { padding: .6rem .2rem; } .wo-quality-stat span { font-size: .7rem; } }
  @media (max-width: 767.98px) { .wo-quality-stats { gap: .2rem; } .wo-quality-stat { padding: .5rem .15rem; } .wo-quality-stat span { font-size: .62rem; } .wo-quality-stat strong { font-size: 1.2rem; } }
  @media (max-width: 991.98px) { .wo-quality-split .wo-quality-num { padding: .6rem .5rem; } .wo-quality-split .wo-quality-num span { font-size: .85rem; } .wo-quality-split .wo-quality-num small { font-size: .75rem; } }
  @media (prefers-color-scheme: dark) { .dark-layout .wo-quality-stat { background: transparent; } }
</style>

<script>
  (function () {
    var panel = document.getElementById('wo-quality-panel');
    if (!panel) return;
    var stateUrl = panel.getAttribute('data-state-url');
    var inspectUrl = panel.getAttribute('data-inspect-url');
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var el = function (role) { return panel.querySelector('[data-role="' + role + '"]'); };
    var form = el('form');
    var state = null;
    var busy = false;
    var REASONS = { repair: @json(config('faza3.repair_reasons')) || [], scrap: @json(config('faza3.scrap_reasons')) || [] };
    var draft = null; // unos u toku; preživi periodično osvježavanje i zatvoren prozor tastature
    function newDraft(repair) {
      return {
        repairId: repair ? repair.id : null, inspected: repair ? num(repair.quantity) : null, mode: 'accepted', repair: 0, scrap: 0,
        op: repair ? String(repair.item_qid) : '', reasons: { repair: '', scrap: '' }
      };
    }

    var REPAIR_STATUS = {
      open: ['Čeka doradu', 'bg-light-secondary'],
      in_work: ['U doradi', 'bg-light-info'],
      awaiting_inspection: ['Čeka ponovnu kontrolu', 'bg-light-warning'],
      resolved: ['Riješeno', 'bg-light-success']
    };

    function esc(value) {
      return String(value == null ? '' : value).replace(/[&<>"']/g, function (c) {
        return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[c];
      });
    }
    function num(value) {
      var n = parseFloat(String(value == null ? '' : value).replace(',', '.'));
      return isNaN(n) ? 0 : n;
    }
    function qty(value) { return num(value).toLocaleString('bs-BA', { maximumFractionDigits: 3 }); }
    function money(value) { return value == null ? '—' : num(value).toLocaleString('bs-BA', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' KM'; }
    function minutes(value) { return num(value).toLocaleString('bs-BA', { maximumFractionDigits: 1 }) + ' min'; }
    function when(iso) {
      if (!iso) return '';
      return new Date(iso).toLocaleString('bs-BA', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });
    }
    function uuid() {
      if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
      return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
        var r = Math.random() * 16 | 0; return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16);
      });
    }
    function notify(icon, text) {
      if (window.Swal) return Swal.fire({ customClass: { container: 'wo-touch-swal' }, icon: icon, text: text });
      window.alert(text);
      return Promise.resolve({});
    }
    function load() {
      return fetch(stateUrl, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { return r.json().then(function (b) { if (!r.ok) throw new Error(b.message || 'Kontrola nije učitana.'); return b.data; }); })
        .then(function (data) { state = data; render(); })
        .catch(function (e) { el('checkpoint').textContent = e.message; });
    }

    function render() {
      var s = state.summary;
      var checkpoint = state.checkpoint;
      el('checkpoint').textContent = (checkpoint
          ? 'Kontrolna tačka ' + checkpoint.code + (checkpoint.finished ? ' je zatvorena.' : ' je otvorena. Zatvara se sama kad je pregledana cijela količina i nema otvorene dorade.')
          : 'Kontrolna tačka OP60 se dodaje na RN pri prvom nalazu.')
        + (state.work_order.closed ? ' RN je zaključen.' : '');

      var stats = [
        ['Plan', s.plan], ['Pregledano', s.inspected], ['Preostalo', s.remaining],
        ['Zadovoljava', s.approved], ['Na doradi', s.in_repair], ['Škart', s.scrap]
      ];
      el('stats').innerHTML = stats.map(function (row) {
        return '<div class="wo-quality-stat"><span>' + esc(row[0]) + '</span><strong>' + esc(qty(row[1])) + '</strong></div>';
      }).join('');

      renderForm();

      el('repairs').innerHTML = renderRepairs();
      el('materials').innerHTML = renderMaterials();
      el('findings').innerHTML = renderFindings();
    }

    function renderRepairs() {
      var repairs = state.repairs || [];
      if (!repairs.length) return '';
      // Dugmad su iznad tabele, da na tabletu ne traže pomjeranje u stranu.
      var waiting = state.can_inspect ? repairs.filter(function (repair) { return repair.status === 'awaiting_inspection'; }) : [];
      return '<h6 class="mb-50">Dorada</h6>'
        + (waiting.length ? '<div class="wo-quality-reinspect-list">' + waiting.map(function (repair) {
          return '<button type="button" class="btn btn-warning wo-big-btn" data-reinspect="' + esc(repair.id) + '"><i class="fa fa-search" aria-hidden="true"></i>Ponovna kontrola · ' + esc(repair.operation_code) + ' · ' + esc(qty(repair.quantity)) + ' kom</button>';
        }).join('') + '</div>' : '')
        + '<div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr>'
        + '<th>Operacija</th><th class="text-end">Kom</th><th>Razlog</th><th>Status</th><th>Rad i trošak</th></tr></thead><tbody>'
        + repairs.map(function (repair) {
          var statusKey = repair.status === 'open' && repair.repair_intervals > 0 ? 'in_work' : repair.status;
          var status = REPAIR_STATUS[statusKey] || [statusKey, 'bg-light-secondary'];
          var work = 'Redovno ' + minutes(repair.regular_minutes) + ' (' + money(repair.regular_cost) + ')<br>'
            + '<strong>Dorada ' + minutes(repair.repair_minutes) + ' (' + money(repair.repair_cost) + ')</strong>'
            + (repair.repair_open ? ' <span class="badge bg-light-info">u toku</span>' : '')
            + (repair.price_per_minute != null ? '<br><small class="text-muted">Pantheon cijena minute ' + esc(num(repair.price_per_minute).toLocaleString('bs-BA', { maximumFractionDigits: 4 })) + ' KM</small>' : '');
          return '<tr><td><strong>' + esc(repair.operation_code) + '</strong> ' + esc(repair.operation_name)
            + (repair.position ? ' <span class="text-muted">poz. ' + esc(repair.position) + '</span>' : '') + '</td>'
            + '<td class="text-end">' + esc(qty(repair.quantity)) + '</td>'
            + '<td>' + esc(repair.reason) + '<br><small class="text-muted">' + esc(when(repair.opened_at)) + ', ' + esc(repair.opened_by) + '</small></td>'
            + '<td><span class="badge ' + status[1] + '">' + esc(status[0]) + '</span></td>'
            + '<td>' + work + '</td></tr>';
        }).join('') + '</tbody></table></div>';
    }

    function renderMaterials() {
      var rows = state.materials || [];
      if (!rows.length) return '';
      return '<h6 class="mb-50">Ulazna kontrola materijala za ovaj RN</h6><div class="table-responsive"><table class="table table-sm mb-0"><thead><tr>'
        + '<th>Materijal</th><th class="text-end">Količina</th><th>Razlog</th><th>Status</th><th>Nabavka</th></tr></thead><tbody>'
        + rows.map(function (row) {
          var label = row.status === 'blocked' ? ['Izdvojeno iz proizvodnje', 'bg-light-danger'] : row.status === 'returned' ? ['Vraćeno dobavljaču', 'bg-light-secondary'] : ['Pušteno u proizvodnju', 'bg-light-success'];
          return '<tr><td>' + esc(row.material) + '</td><td class="text-end">' + esc(qty(row.quantity)) + ' ' + esc(row.unit) + '</td>'
            + '<td>' + esc(row.reason_label) + (row.note ? ': ' + esc(row.note) : '') + '</td>'
            + '<td><span class="badge ' + label[1] + '">' + label[0] + '</span></td>'
            + '<td><a href="' + esc(row.url) + '">' + esc(row.purchase_number) + '</a></td></tr>';
        }).join('') + '</tbody></table></div>';
    }

    function renderFindings() {
      var findings = state.findings || [];
      if (!findings.length) return '<p class="text-muted small mb-0">Još nema nalaza kontrole za ovaj RN.</p>';
      return '<h6 class="mb-50">Nalazi kontrole</h6><div class="table-responsive"><table class="table table-sm mb-0"><thead><tr>'
        + '<th>Datum</th><th>Kontrolor</th><th>Vrsta</th><th class="text-end">Pregledano</th><th class="text-end">Zadovoljava</th>'
        + '<th class="text-end">Dorada</th><th class="text-end">Škart</th><th>Razlog</th></tr></thead><tbody>'
        + findings.map(function (f) {
          return '<tr><td>' + esc(when(f.at)) + '</td><td>' + esc(f.user_name) + '</td>'
            + '<td>' + (f.kind === 'reinspection' ? 'Ponovna kontrola dorade' : 'Pregled') + '</td>'
            + '<td class="text-end">' + esc(qty(f.inspected)) + '</td><td class="text-end">' + esc(qty(f.accepted)) + '</td>'
            + '<td class="text-end">' + esc(qty(f.repair)) + '</td><td class="text-end">' + esc(qty(f.scrap)) + '</td>'
            + '<td>' + findingReason(f) + '</td></tr>';
        }).join('') + '</tbody></table></div>';
    }

    // Stari nalazi imaju samo zajednički `reason`.
    function findingReason(f) {
      if (!f.repair_reason && !f.scrap_reason) return esc(f.reason || '');
      return [
        f.repair_reason ? '<div><span class="text-warning">Dorada:</span> ' + esc(f.repair_reason) + '</div>' : '',
        f.scrap_reason ? '<div><span class="text-danger">Škart:</span> ' + esc(f.scrap_reason) + '</div>' : ''
      ].join('');
    }

    function reinspected() {
      return draft && draft.repairId
        ? (state.repairs || []).filter(function (r) { return r.id === draft.repairId && r.status === 'awaiting_inspection'; })[0]
        : null;
    }
    // Zadovoljava se računa sama: pregledano − dorada − škart, pa zbir uvijek odgovara.
    function outcome() {
      var inspected = draft.inspected;
      if (draft.mode === 'repair') return { accepted: 0, repair: inspected, scrap: 0 };
      if (draft.mode === 'scrap') return { accepted: 0, repair: 0, scrap: inspected };
      if (draft.mode === 'split') return { accepted: round(inspected - draft.repair - draft.scrap), repair: draft.repair, scrap: draft.scrap };
      return { accepted: inspected, repair: 0, scrap: 0 };
    }
    function round(value) { return Math.round(value * 1000) / 1000; }
    // Za server i tastaturu: „2,5”, bez razdjelnika hiljada.
    function plain(value) { return String(round(num(value))).replace('.', ','); }

    function numberTile(field, label, value, editable) {
      var css = 'wo-quality-num' + (field === 'inspected' ? '' : ' is-' + field);
      var body = '<span>' + label + '</span><strong>' + esc(qty(value)) + '</strong><small>' + (editable ? 'Dodirni za unos' : field === 'accepted' ? 'Računa se samo' : 'Cijela dorada') + '</small>';
      return editable ? '<button type="button" class="' + css + '" data-number="' + field + '">' + body + '</button>' : '<div class="' + css + '">' + body + '</div>';
    }
    function reasonButton(kind) {
      var reason = draft.reasons[kind];
      return '<button type="button" class="wo-pick wo-quality-reason' + (reason ? ' is-selected' : ' is-empty') + '" data-reason="' + kind + '"><strong>' + esc(reason || 'Izaberi razlog') + '</strong>'
        + (reason ? '<small>Dodirni za izmjenu</small>' : '') + '</button>';
    }

    function renderForm() {
      var remaining = num(state.summary.remaining);
      if (draft && draft.repairId && !reinspected()) draft = null;
      if (!draft) draft = newDraft();
      var repair = reinspected();
      form.hidden = !(state.can_inspect && (repair || remaining > 0));
      el('entry').hidden = form.hidden;
      if (form.hidden) return;
      if (!repair && (draft.inspected == null || draft.inspected > remaining)) draft.inspected = remaining;
      if (draft.repair + draft.scrap > draft.inspected + 1e-6) { draft.repair = 0; draft.scrap = 0; }

      el('reinspect').hidden = !repair;
      if (repair) el('reinspect-text').innerHTML = '<strong>Ponovna kontrola dorade</strong><br>' + esc(repair.operation_code + ' ' + repair.operation_name) + ' · ' + esc(qty(repair.quantity)) + ' kom';
      el('inspected').innerHTML = numberTile('inspected', 'Komada', draft.inspected, !repair);

      panel.querySelectorAll('[data-mode]').forEach(function (b) {
        var key = b.getAttribute('data-mode');
        var active = key === draft.mode;
        var color = { accepted: 'success', repair: 'warning', scrap: 'danger', split: 'secondary' }[key];
        b.classList.toggle('active', active);
        b.setAttribute('aria-pressed', String(active));
        b.classList.toggle('btn-' + color, active);
        b.classList.toggle('btn-outline-' + color, !active);
      });
      var values = outcome();
      el('split').hidden = draft.mode !== 'split';
      el('split').innerHTML = numberTile('accepted', 'Zadovoljava', values.accepted, false) + numberTile('repair', 'Dorada', values.repair, true) + numberTile('scrap', 'Škart', values.scrap, true);

      el('repair-wrap').hidden = values.repair <= 0;
      el('scrap-wrap').hidden = values.scrap <= 0;
      var operations = state.operations || [];
      if (!operations.some(function (op) { return String(op.item_qid) === draft.op; })) draft.op = operations.length === 1 ? String(operations[0].item_qid) : '';
      el('repair-op').innerHTML = operations.map(function (op) {
        var selected = String(op.item_qid) === draft.op;
        return '<button type="button" class="wo-pick' + (selected ? ' is-selected' : '') + '" data-op="' + esc(op.item_qid) + '" aria-pressed="' + selected + '"><strong>' + esc(op.code + ' ' + op.name) + '</strong>'
          + (op.position ? '<small>Poz. ' + esc(op.position) + '</small>' : '') + '</button>';
      }).join('');
      el('repair-reason').innerHTML = reasonButton('repair');
      el('scrap-reason').innerHTML = reasonButton('scrap');
      panel.querySelector('[data-save]').disabled = busy;
    }

    function askNumber(field) {
      var max = field === 'inspected' ? num(state.summary.remaining) : round(draft.inspected - (field === 'repair' ? draft.scrap : draft.repair));
      var current = draft;
      return WoTouch.keypad({
        title: { inspected: 'Pregledano komada', repair: 'Dorada', scrap: 'Škart' }[field],
        help: (field === 'inspected' ? 'Preostalo za pregled: ' : 'Najviše: ') + qty(max) + ' kom',
        value: plain(draft[field]), max: max, maxText: 'Najviše ' + qty(max) + ' kom.'
      }).then(function (value) {
        if (value === null || current !== draft) return;
        draft[field] = num(value);
        renderForm();
      });
    }
    function askReason(kind) {
      var current = draft;
      return WoTouch.choose({
        title: kind === 'repair' ? 'Razlog dorade' : 'Razlog škarta',
        options: REASONS[kind].map(function (reason) { return { value: reason, label: reason }; }),
        otherTitle: kind === 'repair' ? 'Upiši razlog dorade' : 'Upiši razlog škarta', otherMin: 3
      }).then(function (choice) {
        if (!choice || current !== draft) return;
        draft.reasons[kind] = choice.label;
        renderForm();
      });
    }

    function submit(payload) {
      if (busy) return Promise.resolve(false);
      busy = true;
      renderForm();
      payload.request_id = payload.request_id || uuid();
      var attempt = function (retry) {
        return fetch(inspectUrl, {
          method: 'POST',
          headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
          body: JSON.stringify(payload)
        }).then(function (r) {
          return r.json().catch(function () { return {}; }).then(function (b) { return { ok: r.ok, body: b }; });
        }).catch(function (error) {
          // Izgubljen odgovor: isti request_id vraća prvi rezultat bez duplog nalaza.
          if (retry > 0) return attempt(retry - 1);
          throw error;
        });
      };
      return attempt(1).then(function (res) {
        busy = false;
        if (!res.ok) { notify('error', res.body.message || 'Nalaz nije sačuvan.'); renderForm(); return false; }
        draft = null;
        notify('success', res.body.message);
        return load().then(function () { return true; });
      }).catch(function () {
        busy = false;
        renderForm();
        notify('error', 'Veza sa serverom nije uspjela. Pokušajte ponovo.');
        return false;
      });
    }

    function save() {
      var values = outcome();
      if (draft.inspected <= 0) { askNumber('inspected'); return; }
      if (draft.mode === 'split' && values.repair <= 0 && values.scrap <= 0) draft.mode = 'accepted';
      if (values.repair > 0 && !draft.op) { notify('warning', 'Izaberite operaciju koju treba ponoviti.'); return; }
      if (values.repair > 0 && !draft.reasons.repair) { askReason('repair'); return; }
      if (values.scrap > 0 && !draft.reasons.scrap) { askReason('scrap'); return; }
      var payload = {
        inspected: plain(draft.inspected), accepted: plain(values.accepted), repair: plain(values.repair), scrap: plain(values.scrap),
        repair_reason: values.repair > 0 ? draft.reasons.repair : '',
        scrap_reason: values.scrap > 0 ? draft.reasons.scrap : '',
        repair_item_qid: values.repair > 0 ? parseInt(draft.op, 10) : null
      };
      if (draft.repairId) payload.repair_id = draft.repairId;
      submit(payload);
    }

    panel.addEventListener('click', function (event) {
      var button = event.target.closest('button');
      if (!button || busy || !state) return;
      if (button.hasAttribute('data-mode')) { draft.mode = button.getAttribute('data-mode'); renderForm(); }
      else if (button.hasAttribute('data-number')) askNumber(button.getAttribute('data-number'));
      else if (button.hasAttribute('data-op')) { draft.op = button.getAttribute('data-op'); renderForm(); }
      else if (button.hasAttribute('data-reason')) askReason(button.getAttribute('data-reason'));
      else if (button.hasAttribute('data-save')) save();
      else if (button.hasAttribute('data-reinspect-cancel')) { draft = null; renderForm(); }
      else if (button.hasAttribute('data-reinspect')) {
        var repair = (state.repairs || []).filter(function (r) { return r.id === button.getAttribute('data-reinspect'); })[0];
        if (!repair) return;
        draft = newDraft(repair);
        renderForm();
        panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
    });

    if (window.location.hash === '#wo-quality-panel') {
      document.addEventListener('DOMContentLoaded', function () {
        var tabButton = document.querySelector('[data-bs-target="#tab-operacija"]');
        if (tabButton && window.bootstrap && bootstrap.Tab) bootstrap.Tab.getOrCreateInstance(tabButton).show();
        setTimeout(function () { panel.scrollIntoView({ behavior: 'smooth', block: 'start' }); }, 300);
      });
    }
    load();
  })();
</script>
