{{-- FAZA 3, task 04 i 05: proizvodna kontrola (Zadovoljava / Dorada / Škart), dorada i ponovna kontrola. --}}
@include('content.apps.invoice.partials.touch-input')
<div class="wo-quality-panel wo-touch-panel is-loading" id="wo-quality-panel"
     data-state-url="{{ $qualityUrl }}"
     data-inspect-url="{{ route('app-invoice-quality-inspect', ['id' => $qualityWorkOrderId]) }}">
  <div class="wo-dark-head">
    <div>
      <div class="wo-dark-title">Kontrola kvaliteta</div>
      <div class="wo-dark-sub" data-role="checkpoint"></div>
    </div>
    <button type="button" class="wo-touch-close" data-bs-dismiss="modal" aria-label="Zatvori">✕</button>
  </div>

  <div class="wo-touch-loading" data-role="loading" role="status"><i class="fa fa-circle-o-notch fa-spin" aria-hidden="true"></i><span>Učitavanje…</span></div>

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
  </div>

  <div data-role="repairs"></div>
  <div data-role="materials"></div>
  <div class="wo-quality-end" data-role="findings"></div>

  {{-- Uvijek na dnu ekrana, blizu prsta, kao u „Moj rad”. --}}
  <div class="wo-dark-actions" data-role="actions" hidden>
    <button type="button" class="btn btn-primary wo-big-btn is-wide" data-save><i class="fa fa-save" aria-hidden="true"></i>Sačuvaj nalaz</button>
  </div>
</div>

<style>
  .wo-quality-end { margin-bottom: 1.5rem; }
  .wo-quality-panel [data-save] { background: linear-gradient(180deg, #2fc092, #0e7f68) !important; }
  .wo-dark-actions[hidden], .wo-quality-reinspect[hidden], .wo-quality-split[hidden] { display: none; }
  /* Uvijek jedan red: širina kućice prati dužinu natpisa. */
  .wo-quality-stats { display: flex; gap: .6rem; overflow-x: auto; flex-shrink: 0; margin-top: 1rem; }
  .wo-quality-stat { flex: 1 1 auto; padding: .9rem .6rem; border-radius: .75rem; background: #141e31; text-align: center; white-space: nowrap; }
  .wo-quality-stat span { display: block; font-size: 1.15rem; color: #9fb2d4; }
  .wo-quality-stat strong { font-size: 2.1rem; line-height: 1.2; }
  .wo-dark-modal .is-accepted > strong, .wo-quality-facts .is-accepted dd { color: #6be8a5; }
  .wo-dark-modal .is-repair > strong, .wo-quality-facts .is-repair dd { color: #ffb976; }
  .wo-dark-modal .is-scrap > strong, .wo-quality-facts .is-scrap dd { color: #ff8f8f; }
  .wo-quality-modes { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .9rem; }
  @media (min-width: 1200px) { .wo-quality-modes { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
  .wo-quality-modes .wo-big-btn { min-height: 7rem; font-size: 1.5rem; border-width: 2px !important; border-radius: .95rem; }
  .wo-quality-modes .wo-big-btn .fa { font-size: 1.9rem; }
  .wo-quality-modes .btn.active { color: #fff; }
  .wo-quality-modes .btn-outline-secondary { color: #d7e2fa !important; border-color: #6d7d9c !important; }
  .wo-quality-split { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .9rem; margin-top: 1rem; }
  .wo-quality-num {
    display: flex; flex-direction: column; justify-content: center; width: 100%; min-height: 8rem; padding: 1rem 1.25rem; text-align: left;
    border: 2px solid rgba(92, 225, 194, .42); border-radius: .95rem; background: #07101d; color: #d7e2fa; touch-action: manipulation;
  }
  .wo-quality-num span { font-size: 1.25rem; }
  .wo-quality-num strong { font-size: 3.2rem; line-height: 1.1; }
  .wo-quality-num small { font-size: 1.1rem; color: #9fb2d4; }
  .wo-quality-num.is-accepted { border-color: #28c76f; } .wo-quality-num.is-repair { border-color: #ff9f43; } .wo-quality-num.is-scrap { border-color: #ea5455; }
  .wo-quality-reason { width: 100%; }
  .wo-dark-modal .wo-quality-reason.is-more { border-style: dashed; }
  .wo-dark-modal .wo-quality-reason.is-empty { border-style: dashed; border-color: #ff9f43; }
  .wo-quality-reinspect { display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: 1.1rem 1.25rem; border-radius: .75rem; background: rgba(255, 159, 67, .16); font-size: 1.4rem; }
  .wo-quality-reinspect .btn { min-height: 5rem; padding: 0 1.5rem; font-size: 1.3rem; font-weight: 700; color: #d7e2fa !important; border-color: #6d7d9c !important; }
  /* Dorada, materijal i historija: naslov cjeline, pa kartica po stavci s natpisom uz svaki podatak. */
  .wo-quality-section { margin: 2rem 0 .8rem; font-size: 1.5rem; font-weight: 700; color: #f3f7ff; }
  .wo-quality-section small { margin-left: .4rem; font-weight: 400; color: #9fb2d4; }
  .wo-quality-card { padding: 1.25rem 1.4rem; margin-bottom: .9rem; border-radius: .95rem; background: #141e31; }
  /* Status pokazuje ikonica u boji, bez obojenih rubova. */
  .wo-quality-card-title { display: flex; align-items: center; gap: 1rem; min-width: 0; }
  .wo-quality-icon { display: inline-flex; align-items: center; justify-content: center; flex: 0 0 auto; width: 3.4rem; height: 3.4rem; border-radius: .9rem; font-size: 1.6rem; background: rgba(177, 189, 216, .16); color: #d7e2fa; }
  .is-accepted .wo-quality-icon { background: rgba(40, 199, 111, .2); color: #6be8a5; } .is-repair .wo-quality-icon { background: rgba(255, 159, 67, .2); color: #ffb976; }
  .is-scrap .wo-quality-icon { background: rgba(234, 84, 85, .2); color: #ff8f8f; } .is-work .wo-quality-icon { background: rgba(0, 207, 232, .18); color: #7fe6f3; }
  .wo-quality-card-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: .5rem 1rem; font-size: 1.4rem; }
  .wo-quality-facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(12rem, 45%), 1fr)); gap: 1.1rem 1.5rem; margin: 1.1rem 0 0; }
  .wo-quality-facts dt { font-size: 1.1rem; font-weight: 400; color: #9fb2d4; }
  .wo-quality-facts dd { margin: 0; font-size: 1.4rem; font-weight: 600; color: #f3f7ff; overflow-wrap: anywhere; }
  .wo-quality-facts dd small { display: block; font-size: 1.1rem; font-weight: 400; color: #9fb2d4; }
  .wo-quality-facts dd a { color: #9bdcff; }
  .wo-quality-reasons { margin-top: 1rem; padding: .8rem 1rem; border-radius: .6rem; background: #0b1220; font-size: 1.25rem; }
  .wo-quality-card .wo-big-btn { width: 100%; min-height: 6.5rem; margin-top: 1.1rem; font-size: 1.6rem; border-radius: .95rem; }
  @media (max-width: 991.98px) { .wo-quality-stat span { font-size: 1rem; } }
  @media (max-width: 767.98px) {
    .wo-quality-stats { gap: .2rem; } .wo-quality-stat { padding: .55rem .15rem; } .wo-quality-stat span { font-size: .62rem; } .wo-quality-stat strong { font-size: 1.3rem; }
    .wo-quality-modes .wo-big-btn { min-height: 5.5rem; font-size: 1.15rem; }
    .wo-quality-num { min-height: 6rem; padding: .75rem .9rem; } .wo-quality-num strong { font-size: 2.2rem; }
    .wo-quality-split .wo-quality-num { padding: .6rem .5rem; } .wo-quality-split .wo-quality-num span { font-size: .85rem; } .wo-quality-split .wo-quality-num small { font-size: .75rem; }
    .wo-quality-reinspect, .wo-quality-card-head, .wo-quality-facts dd { font-size: 1.15rem; }
    .wo-quality-facts dt, .wo-quality-facts dd small { font-size: .95rem; }
    .wo-quality-section { font-size: 1.25rem; } .wo-quality-card { padding: 1rem; } .wo-quality-card .wo-big-btn { font-size: 1.25rem; } .wo-quality-reasons { font-size: 1.05rem; }
  }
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
        op: repair ? String(repair.item_qid) : '', reasons: { repair: [], scrap: [] }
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
    var loadNumber = 0; // zakašnjeli stariji odgovor ne smije pregaziti novije stanje
    function load() {
      var number = ++loadNumber;
      return fetch(stateUrl, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { return r.json().then(function (b) { if (!r.ok) throw new Error(b.message || 'Kontrola nije učitana.'); return b.data; }); })
        .then(function (data) { if (number !== loadNumber) return; state = data; render(); panel.classList.remove('is-loading'); })
        .catch(function (e) {
          if (state) el('checkpoint').textContent = e.message;
          else el('loading').textContent = e.message;
        });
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

      renderMenuButton();
      renderForm();

      el('repairs').innerHTML = renderRepairs();
      el('materials').innerHTML = renderMaterials();
      el('findings').innerHTML = renderFindings();
    }

    // Dugme u desnom meniju pokazuje stanje kontrole, kao i „Moj rad”.
    function renderMenuButton() {
      var button = document.getElementById('wo-quality-btn');
      var label = document.getElementById('wo-quality-status');
      if (!button || !label) return;
      var s = state.summary;
      var waiting = (state.repairs || []).filter(function (repair) { return repair.status === 'awaiting_inspection'; }).length;
      var tone = 'primary';
      label.textContent = 'Kontrola kvaliteta';
      if (waiting) { tone = 'warning'; label.textContent = 'Ponovna kontrola'; }
      else if (num(s.in_repair) > 0) { tone = 'warning'; label.textContent = 'Kontrola: ' + qty(s.in_repair) + ' kom na doradi'; }
      else if (num(s.inspected) > 0 && num(s.remaining) <= 0) { tone = 'success'; label.textContent = 'Kontrola: pregledano'; }
      else if (num(s.inspected) > 0) { label.textContent = 'Kontrola: ' + qty(s.inspected) + ' od ' + qty(s.plan); }
      button.classList.remove('wo-side-meta-btn-primary', 'wo-side-meta-btn-success', 'wo-side-meta-btn-warning');
      button.classList.add('wo-side-meta-btn-' + tone);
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
      var reasons = draft.reasons[kind];
      return '<div class="wo-pick-grid">' + reasons.map(function (reason, index) {
        return '<button type="button" class="wo-pick wo-quality-reason is-selected" data-reason-remove="' + kind + '" data-index="' + index + '" aria-label="Ukloni razlog: ' + esc(reason) + '"><strong>' + esc(reason) + '</strong>'
          + '<small><i class="fa fa-times" aria-hidden="true"></i> Dodirni da ukloniš</small></button>';
      }).join('') + '<button type="button" class="wo-pick wo-quality-reason' + (reasons.length ? ' is-more' : ' is-empty') + '" data-reason="' + kind + '"><strong><i class="fa fa-plus" aria-hidden="true"></i> '
        + (reasons.length ? 'Dodaj razlog' : 'Izaberi razlog') + '</strong></button></div>';
    }

    function renderForm() {
      var remaining = num(state.summary.remaining);
      if (draft && draft.repairId && !reinspected()) draft = null;
      if (!draft) draft = newDraft();
      var repair = reinspected();
      form.hidden = !(state.can_inspect && (repair || remaining > 0));
      el('entry').hidden = form.hidden;
      el('actions').hidden = form.hidden;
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
      var saveButton = panel.querySelector('[data-save]');
      saveButton.disabled = busy;
      saveButton.classList.toggle('is-busy', busy);
      saveButton.querySelector('.fa').className = busy ? 'fa fa-circle-o-notch fa-spin' : 'fa fa-save';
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
      var taken = draft.reasons[kind].map(function (reason) { return reason.toLowerCase(); });
      return WoTouch.choose({
        title: kind === 'repair' ? 'Razlog dorade' : 'Razlog škarta',
        options: REASONS[kind].filter(function (reason) { return taken.indexOf(reason.toLowerCase()) < 0; }).map(function (reason) { return { value: reason, label: reason }; }),
        otherTitle: kind === 'repair' ? 'Upiši razlog dorade' : 'Upiši razlog škarta', otherMin: 3
      }).then(function (choice) {
        if (!choice || current !== draft) return;
        if (taken.indexOf(choice.label.toLowerCase()) >= 0) return;
        // Server čuva razloge kao jedan tekst do 500 znakova.
        if (draft.reasons[kind].concat(choice.label).join(', ').length > 500) { notify('warning', 'Razlozi zajedno mogu imati najviše 500 znakova.'); return; }
        draft.reasons[kind].push(choice.label);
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
        if (!res.ok) { busy = false; notify('error', res.body.message || 'Nalaz nije sačuvan.'); renderForm(); return false; }
        draft = null;
        document.dispatchEvent(new CustomEvent('wo:work-changed', { detail: 'quality' }));
        return load().then(function () { busy = false; renderForm(); notify('success', res.body.message); return true; });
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
      if (values.repair > 0 && !draft.reasons.repair.length) { askReason('repair'); return; }
      if (values.scrap > 0 && !draft.reasons.scrap.length) { askReason('scrap'); return; }
      var payload = {
        inspected: plain(draft.inspected), accepted: plain(values.accepted), repair: plain(values.repair), scrap: plain(values.scrap),
        repair_reason: values.repair > 0 ? draft.reasons.repair.join(', ') : '',
        scrap_reason: values.scrap > 0 ? draft.reasons.scrap.join(', ') : '',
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
      else if (button.hasAttribute('data-reason-remove')) {
        draft.reasons[button.getAttribute('data-reason-remove')].splice(parseInt(button.getAttribute('data-index'), 10), 1);
        renderForm();
      }
      else if (button.hasAttribute('data-reason')) askReason(button.getAttribute('data-reason'));
      else if (button.hasAttribute('data-save')) save();
      else if (button.hasAttribute('data-reinspect-cancel')) { draft = null; renderForm(); }
      else if (button.hasAttribute('data-reinspect')) {
        var repair = (state.repairs || []).filter(function (r) { return r.id === button.getAttribute('data-reinspect'); })[0];
        if (!repair) return;
        draft = newDraft(repair);
        renderForm();
        panel.closest('.modal-body').scrollTo({ top: 0, behavior: 'smooth' });
      }
    });

    // Kraj dorade u „Moj rad” vraća komade na kontrolu: osvježi i ovaj prozor.
    document.addEventListener('wo:work-changed', function (event) { if (event.detail !== 'quality' && !busy) load(); });

    // Link iz ulazne kontrole vodi pravo u ovaj prozor.
    if (window.location.hash === '#wo-quality-panel') {
      document.addEventListener('DOMContentLoaded', function () {
        var modal = document.getElementById('wo-quality-modal');
        if (modal && window.bootstrap && bootstrap.Modal) bootstrap.Modal.getOrCreateInstance(modal).show();
      });
    }
    load();
  })();
</script>
