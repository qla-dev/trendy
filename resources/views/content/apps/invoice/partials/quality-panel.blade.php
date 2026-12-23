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

  <div data-role="repairs"></div>
  <div data-role="materials"></div>
  <div data-role="findings"></div>
</div>

<style>
  .wo-quality-panel { scroll-margin-top: 7rem; border: 0; background: #f6f7f9; }
  .wo-quality-title { font-weight: 700; font-size: 1.35rem; }
  /* Uvijek jedan red: širina kućice prati dužinu natpisa. */
  .wo-quality-stats { display: flex; gap: .4rem; overflow-x: auto; }
  .wo-quality-stat { flex: 1 1 auto; padding: .6rem .4rem; border-radius: .6rem; background: #fff; text-align: center; white-space: nowrap; }
  .wo-quality-stat span { display: block; font-size: .9rem; color: #6e6b7b; }
  .wo-quality-stat strong { font-size: 1.5rem; }
  .wo-quality-stat.is-accepted strong { color: #1f9d57; } .wo-quality-stat.is-repair strong { color: #d9730d; } .wo-quality-stat.is-scrap strong { color: #d93a3b; }
  .wo-quality-modes .btn.active { color: #fff; }
  /* Dorada, materijal i historija: naslov cjeline, pa kartica po stavci s natpisom uz svaki podatak. */
  .wo-quality-section { margin: 1.75rem 0 .6rem; font-size: 1.15rem; font-weight: 700; }
  .wo-quality-section small { margin-left: .35rem; font-weight: 400; color: #6e6b7b; }
  .wo-quality-card { padding: 1rem 1.1rem; margin-bottom: .75rem; border-radius: .75rem; background: #fff; box-shadow: 0 2px 10px rgba(34, 41, 47, .06); }
  /* Status pokazuje ikonica u boji, bez obojenih rubova. */
  .wo-quality-card-title { display: flex; align-items: center; gap: .75rem; min-width: 0; }
  .wo-quality-icon { display: inline-flex; align-items: center; justify-content: center; flex: 0 0 auto; width: 2.6rem; height: 2.6rem; border-radius: .7rem; font-size: 1.15rem; background: rgba(130, 134, 139, .14); color: #6e6b7b; }
  .is-accepted .wo-quality-icon { background: rgba(40, 199, 111, .15); color: #1f9d57; } .is-repair .wo-quality-icon { background: rgba(255, 159, 67, .18); color: #d9730d; }
  .is-scrap .wo-quality-icon { background: rgba(234, 84, 85, .14); color: #d93a3b; } .is-work .wo-quality-icon { background: rgba(0, 207, 232, .15); color: #0a91a3; }
  .wo-quality-card-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: .4rem 1rem; font-size: 1.1rem; }
  .wo-quality-card-head .badge { font-size: .95rem; }
  .wo-quality-facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(9.5rem, 45%), 1fr)); gap: .85rem 1.25rem; margin: .85rem 0 0; }
  .wo-quality-facts dt { font-size: .85rem; font-weight: 400; color: #6e6b7b; }
  .wo-quality-facts dd { margin: 0; font-size: 1.05rem; font-weight: 600; overflow-wrap: anywhere; }
  .wo-quality-facts dd small { display: block; font-size: .85rem; font-weight: 400; color: #6e6b7b; }
  .wo-quality-facts .is-accepted dd { color: #1f9d57; } .wo-quality-facts .is-repair dd { color: #d9730d; } .wo-quality-facts .is-scrap dd { color: #d93a3b; }
  .wo-quality-reasons { margin-top: .85rem; padding: .6rem .8rem; border-radius: .5rem; background: #f6f7f9; }
  .wo-quality-card .wo-big-btn { width: 100%; margin-top: 1rem; }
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
  @media (max-width: 1199.98px) { .wo-quality-stat span { font-size: .8rem; } }
  @media (max-width: 829.98px) { .wo-quality-stats { gap: .25rem; } .wo-quality-stat { padding: .6rem .2rem; } .wo-quality-stat span { font-size: .7rem; } }
  @media (max-width: 767.98px) { .wo-quality-stats { gap: .2rem; } .wo-quality-stat { padding: .5rem .15rem; } .wo-quality-stat span { font-size: .62rem; } .wo-quality-stat strong { font-size: 1.2rem; } }
  @media (max-width: 991.98px) { .wo-quality-split .wo-quality-num { padding: .6rem .5rem; } .wo-quality-split .wo-quality-num span { font-size: .85rem; } .wo-quality-split .wo-quality-num small { font-size: .75rem; } }
  .dark-layout .wo-quality-panel { background: #1f273a; }
  .dark-layout .wo-quality-panel, .dark-layout .wo-quality-card, .dark-layout .wo-quality-facts dd, .dark-layout .wo-quality-panel strong { color: #e4e6eb; }
  .dark-layout .wo-quality-stat, .dark-layout .wo-quality-card { background: #283046; }
  .dark-layout .wo-quality-stat span, .dark-layout .wo-quality-section small, .dark-layout .wo-quality-facts dt, .dark-layout .wo-quality-facts dd small { color: #b4b7bd; }
  .dark-layout .wo-quality-reasons { background: #1f273a; }
  .dark-layout .wo-quality-panel .is-accepted > strong, .dark-layout .wo-quality-facts .is-accepted dd { color: #48da89; }
  .dark-layout .wo-quality-panel .is-repair > strong, .dark-layout .wo-quality-facts .is-repair dd { color: #ffb976; }
  .dark-layout .wo-quality-panel .is-scrap > strong, .dark-layout .wo-quality-facts .is-scrap dd { color: #f08182; }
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
    // Bez toLocaleString: neki preglednici nemaju bs-BA pa ispišu „0.00” i „2026-12-23”.
    function decimal(value, min, max) {
      var parts = num(value).toFixed(max).split('.');
      var fraction = (parts[1] || '').replace(/0+$/, '');
      while (fraction.length < min) fraction += '0';
      return parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, '.') + (fraction ? ',' + fraction : '');
    }
    function qty(value) { return decimal(value, 0, 3); }
    function money(value) { return value == null ? '—' : decimal(value, 2, 2) + ' KM'; }
    function minutes(value) { return decimal(value, 0, 1) + ' min'; }
    function when(iso) {
      if (!iso) return '';
      var d = new Date(iso);
      var two = function (n) { return (n < 10 ? '0' : '') + n; };
      return two(d.getDate()) + '.' + two(d.getMonth() + 1) + '.' + d.getFullYear() + '. u ' + two(d.getHours()) + ':' + two(d.getMinutes());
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
        ['Zadovoljava', s.approved, 'accepted'], ['Na doradi', s.in_repair, 'repair'], ['Škart', s.scrap, 'scrap']
      ];
      el('stats').innerHTML = stats.map(function (row) {
        return '<div class="wo-quality-stat' + (row[2] && num(row[1]) > 0 ? ' is-' + row[2] : '') + '"><span>' + esc(row[0]) + '</span><strong>' + esc(qty(row[1])) + '</strong></div>';
      }).join('');

      renderForm();

      el('repairs').innerHTML = renderRepairs();
      el('materials').innerHTML = renderMaterials();
      el('findings').innerHTML = renderFindings();
    }

    function section(title, count) { return '<div class="wo-quality-section">' + title + '<small>(' + count + ')</small></div>'; }
    function fact(label, value, hint, tone) {
      return '<div' + (tone ? ' class="is-' + tone + '"' : '') + '><dt>' + label + '</dt><dd>' + value + (hint ? '<small>' + hint + '</small>' : '') + '</dd></div>';
    }
    function card(tone, head, badge, body) {
      var icon = { accepted: 'check', repair: 'wrench', work: 'cog', scrap: 'times', returned: 'truck' }[tone] || 'circle';
      return '<div class="wo-quality-card is-' + tone + '"><div class="wo-quality-card-head"><div class="wo-quality-card-title"><span class="wo-quality-icon" aria-hidden="true"><i class="fa fa-' + icon + '"></i></span><div>' + head + '</div></div>' + badge + '</div>' + body + '</div>';
    }

    function renderRepairs() {
      var repairs = state.repairs || [];
      if (!repairs.length) return '';
      return section('Dorada', repairs.length) + repairs.map(function (repair) {
        var statusKey = repair.status === 'open' && repair.repair_intervals > 0 ? 'in_work' : repair.status;
        var status = REPAIR_STATUS[statusKey] || [statusKey, 'bg-light-secondary'];
        var tone = statusKey === 'resolved' ? 'accepted' : statusKey === 'in_work' ? 'work' : 'repair';
        return card(tone,
          '<strong>' + esc(repair.operation_code) + '</strong> ' + esc(repair.operation_name) + (repair.position ? ' <span class="text-muted">· poz. ' + esc(repair.position) + '</span>' : ''),
          '<span class="badge ' + status[1] + '">' + esc(status[0]) + '</span>',
          '<dl class="wo-quality-facts">'
            + fact('Količina', esc(qty(repair.quantity)) + ' kom')
            + fact('Razlog dorade', esc(repair.reason))
            + fact('Na doradu poslao', esc(repair.opened_by), esc(when(repair.opened_at)))
            + fact('Rad u doradi', minutes(repair.repair_minutes), 'Trošak ' + money(repair.repair_cost) + (repair.repair_open ? ' · rad u toku' : ''))
            + fact('Redovan rad na operaciji', minutes(repair.regular_minutes), 'Trošak ' + money(repair.regular_cost))
            + (repair.price_per_minute != null ? fact('Cijena minute', decimal(repair.price_per_minute, 2, 4) + ' KM', 'iz Pantheona') : '')
          + '</dl>'
          + (state.can_inspect && repair.status === 'awaiting_inspection'
            ? '<button type="button" class="btn btn-warning wo-big-btn" data-reinspect="' + esc(repair.id) + '"><i class="fa fa-search" aria-hidden="true"></i>Ponovna kontrola · ' + esc(qty(repair.quantity)) + ' kom</button>' : ''));
      }).join('');
    }

    function renderMaterials() {
      var rows = state.materials || [];
      if (!rows.length) return '';
      return section('Ulazna kontrola materijala', rows.length) + rows.map(function (row) {
        var label = row.status === 'blocked' ? ['Izdvojeno iz proizvodnje', 'bg-light-danger', 'scrap'] : row.status === 'returned' ? ['Vraćeno dobavljaču', 'bg-light-secondary', 'returned'] : ['Pušteno u proizvodnju', 'bg-light-success', 'accepted'];
        return card(label[2], '<strong>' + esc(row.material) + '</strong>', '<span class="badge ' + label[1] + '">' + label[0] + '</span>',
          '<dl class="wo-quality-facts">'
            + fact('Količina', esc(qty(row.quantity)) + ' ' + esc(row.unit))
            + fact('Razlog', esc(row.reason_label), esc(row.note || ''))
            + fact('Nabavka', '<a href="' + esc(row.url) + '">' + esc(row.purchase_number) + '</a>')
          + '</dl>');
      }).join('');
    }

    function renderFindings() {
      var findings = state.findings || [];
      if (!findings.length) return '<p class="text-muted mt-2 mb-0">Još nema nalaza kontrole za ovaj RN.</p>';
      return section('Historija kontrole', findings.length) + findings.map(function (f) {
        var tone = num(f.scrap) > 0 ? 'scrap' : num(f.repair) > 0 ? 'repair' : 'accepted';
        var colored = function (value, name) { return num(value) > 0 ? name : ''; };
        return card(tone,
          '<strong>' + (f.kind === 'reinspection' ? 'Ponovna kontrola dorade' : 'Pregled') + '</strong>',
          '<span class="text-muted">' + esc(when(f.at)) + ' · ' + esc(f.user_name) + '</span>',
          '<dl class="wo-quality-facts">'
            + fact('Pregledano', esc(qty(f.inspected)) + ' kom')
            + fact('Zadovoljava', esc(qty(f.accepted)) + ' kom', '', colored(f.accepted, 'accepted'))
            + fact('Dorada', esc(qty(f.repair)) + ' kom', '', colored(f.repair, 'repair'))
            + fact('Škart', esc(qty(f.scrap)) + ' kom', '', colored(f.scrap, 'scrap'))
          + '</dl>' + findingReason(f));
      }).join('');
    }

    // Stari nalazi imaju samo zajednički `reason`.
    function findingReason(f) {
      var lines = !f.repair_reason && !f.scrap_reason
        ? [f.reason ? 'Razlog: <strong>' + esc(f.reason) + '</strong>' : '']
        : [f.repair_reason ? 'Razlog dorade: <strong>' + esc(f.repair_reason) + '</strong>' : '', f.scrap_reason ? 'Razlog škarta: <strong>' + esc(f.scrap_reason) + '</strong>' : ''];
      lines = lines.filter(Boolean);
      return lines.length ? '<div class="wo-quality-reasons"><div>' + lines.join('</div><div>') + '</div></div>' : '';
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
