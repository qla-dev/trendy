{{-- FAZA 3, task 01: evidencija rada operatera na operacijama RN-a. --}}
@include('content.apps.invoice.partials.touch-input')
<div class="wo-operator-panel wo-touch-panel" id="wo-operator-panel"
     data-state-url="{{ $operatorWorkUrl }}"
     data-command-url="{{ route('app-invoice-operator-work-command', ['id' => $operatorWorkId]) }}"
     data-auto-open="{{ $operatorAutoOpen ? '1' : '0' }}">
  <div class="wo-operator-head">
    <div>
      <div class="wo-operator-title">Moj rad</div>
      <div class="wo-operator-worker text-muted" data-role="worker">Učitavanje…</div>
    </div>
    <div class="d-flex align-items-center gap-1">
      <span class="badge rounded-pill wo-operator-status" data-role="status">—</span>
      <button type="button" class="wo-touch-close" data-bs-dismiss="modal" aria-label="Zatvori">✕</button>
    </div>
  </div>

  <div class="wo-operator-current" data-role="current" hidden></div>

  <div class="wo-operator-form" data-role="form" hidden>
    <span class="wo-touch-label mt-0">Izaberi operaciju</span>
    <div class="wo-pick-grid" data-role="operation"></div>
    <div data-role="machine-wrap">
      <span class="wo-touch-label">Mašina <span class="text-muted fw-normal">(nije obavezno)</span></span>
      <div class="wo-pick-grid" data-role="machine"></div>
    </div>
  </div>

  <div class="wo-operator-ops mt-1" data-role="ops"></div>

  {{-- Uvijek na dnu ekrana, blizu prsta na tabletu; sadržaj iznad se pomjera. --}}
  <div class="wo-operator-actions" data-role="actions">
    <button type="button" class="btn btn-success wo-big-btn" data-action="start"><i class="fa fa-play" aria-hidden="true"></i><span>Početak</span></button>
    <button type="button" class="btn btn-warning wo-big-btn" data-action="hold"><i class="fa fa-pause" aria-hidden="true"></i><span>Zastoj</span></button>
    <button type="button" class="btn btn-info wo-big-btn" data-action="resume"><i class="fa fa-play" aria-hidden="true"></i><span>Nastavi</span></button>
    <button type="button" class="btn btn-outline-secondary wo-big-btn" data-action="end"><i class="fa fa-stop" aria-hidden="true"></i><span>Kraj rada</span></button>
    <button type="button" class="btn btn-danger wo-big-btn" data-action="end_close"><i class="fa fa-check" aria-hidden="true"></i><span>Kraj rada + zatvori operaciju</span></button>
  </div>
</div>

<style>
  #wo-operator-modal .modal-body { display: flex; flex-direction: column; }
  .wo-operator-panel { display: flex; flex-direction: column; flex: 1 0 auto; width: 100%; margin: 0; padding-bottom: 0; }
  @media (min-width: 768px) { .wo-operator-panel { max-width: 1100px; margin: 0 auto; padding: 2rem 2rem 0; } }
  .wo-operator-head { display: flex; justify-content: space-between; align-items: flex-start; gap: .75rem; margin-bottom: .75rem; }
  .wo-operator-title { font-weight: 700; font-size: 1.35rem; }
  .wo-operator-worker { font-size: 1.05rem; }
  .wo-operator-status { font-size: 1.1rem; padding: .45em .8em; }
  .wo-operator-current { border-left: 3px solid #7367f0; padding: .9rem 1.1rem; margin-bottom: 1rem; background: rgba(115, 103, 240, .06); border-radius: .35rem; font-size: 1.1rem; }
  .wo-operator-actions { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .75rem; position: sticky; bottom: 0; z-index: 1; margin-top: auto; padding: 1rem 0 calc(1rem + env(safe-area-inset-bottom)); background: #0b1220; box-shadow: 0 -1px 0 rgba(177, 189, 216, .16); }
  .wo-operator-actions .wo-big-btn { min-height: 7.5rem; font-size: 1.6rem; line-height: 1.2; }
  .wo-operator-actions .wo-big-btn .fa { font-size: 2.1rem; }
  /* Telefon i nizak ekran: manje, da ostane mjesta za izbor operacije. */
  @media (max-width: 767.98px), (max-height: 720px) {
    .wo-operator-actions .wo-big-btn { min-height: 6rem; font-size: 1.3rem; }
    .wo-operator-actions .wo-big-btn .fa { font-size: 1.7rem; }
  }
  .wo-operator-actions [data-action="start"], .wo-operator-actions [data-action="end_close"] { grid-column: 1 / -1; }
  .wo-operator-op { display: flex; justify-content: space-between; gap: .5rem; padding: .75rem 0; border-top: 1px solid rgba(34, 41, 47, .08); font-size: 1.05rem; }
  .wo-operator-op:first-child { border-top: 0; }
  .wo-operator-op small { display: block; }
  .wo-operator-op > .badge { align-self: center; flex-shrink: 0; }

  /* Uvijek tamno, kao prozor vage, bez obzira na temu aplikacije. */
  #wo-operator-modal .modal-content, #wo-operator-modal .modal-body { background: #0b1220; color: #d7e2fa; }
  #wo-operator-modal .wo-operator-title { color: #9ef7df; }
  #wo-operator-modal .text-muted { color: #9fb2d4 !important; }
  #wo-operator-modal .text-warning { color: #ffc47d !important; }
  #wo-operator-modal .text-danger { color: #ff8f8f !important; }
  #wo-operator-modal strong { color: #f3f7ff; }
  #wo-operator-modal .wo-touch-label { color: #d7e2fa; }
  #wo-operator-modal .wo-operator-current { border-left-color: #5ce1c2; background: rgba(92, 225, 194, .08); }
  #wo-operator-modal .wo-operator-op { border-top-color: rgba(177, 189, 216, .16); }
  #wo-operator-modal .wo-operator-op:first-child { border-top: 0; }
  #wo-operator-modal .wo-pick { border-color: rgba(177, 189, 216, .28); background: linear-gradient(180deg, #162136, #0d1524); color: #d7e2fa; }
  #wo-operator-modal .wo-pick.is-repair { border-color: #ff9f43; }
  #wo-operator-modal .wo-pick.is-selected { border-color: #5ce1c2; background: rgba(92, 225, 194, .2); }
  #wo-operator-modal .badge.bg-light-secondary { background: rgba(177, 189, 216, .18) !important; color: #d7e2fa !important; }
  #wo-operator-modal .badge.bg-light-success { background: rgba(47, 192, 146, .24) !important; color: #8cf2d7 !important; }
  #wo-operator-modal .badge.bg-light-warning { background: rgba(255, 159, 67, .22) !important; color: #ffc47d !important; }
  #wo-operator-modal .badge.bg-light-info { background: rgba(64, 175, 232, .24) !important; color: #9bdcff !important; }
  #wo-operator-modal .wo-operator-actions .btn { border: 0 !important; color: #fff !important; }
  #wo-operator-modal [data-action="start"] { background: linear-gradient(180deg, #2fc092, #0e7f68) !important; }
  #wo-operator-modal [data-action="hold"] { background: linear-gradient(180deg, #e08a2e, #a85c10) !important; }
  #wo-operator-modal [data-action="resume"] { background: linear-gradient(180deg, #2f9fd0, #176a94) !important; }
  #wo-operator-modal [data-action="end"] { background: linear-gradient(180deg, #33435f, #1f2b42) !important; }
  #wo-operator-modal [data-action="end_close"] { background: linear-gradient(180deg, #e45842, #b32c1d) !important; }
</style>

<script>
  (function () {
    var panel = document.getElementById('wo-operator-panel');
    if (!panel) return;
    var stateUrl = panel.getAttribute('data-state-url');
    var commandUrl = panel.getAttribute('data-command-url');
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var el = function (role) { return panel.querySelector('[data-role="' + role + '"]'); };
    var state = null;
    var busy = false;
    var HOLDUP_NOTES = @json(config('faza3.holdup_notes')) || [];
    // Izbor na dodir: `item_qid` ili `repair:<id>`, i id mašine ('' = bez mašine).
    var chosen = { operation: '', machine: '' };

    var STATUS = {
      not_started: ['Nije započet', 'bg-light-secondary'],
      running: ['U toku', 'bg-light-success'],
      held: ['Zastoj', 'bg-light-warning'],
      ended: ['Završen', 'bg-light-primary']
    };
    var OP_STATUS = { not_started: 'Nije započeta', in_progress: 'U toku', finished: 'Završena' };

    function esc(value) {
      return String(value == null ? '' : value).replace(/[&<>"']/g, function (c) {
        return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[c];
      });
    }
    function time(iso) {
      if (!iso) return '';
      var d = new Date(iso);
      return d.toLocaleString('bs-BA', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });
    }
    function qty(value) {
      var number = parseFloat(value);
      return isNaN(number) ? String(value) : number.toLocaleString('bs-BA', { maximumFractionDigits: 3 });
    }
    function uuid() {
      if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
      return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
        var r = Math.random() * 16 | 0; return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16);
      });
    }
    function alertBox(icon, text, title) {
      if (window.Swal) return Swal.fire({ icon: icon, title: title || '', text: text });
      window.alert(text);
      return Promise.resolve({});
    }

    function load() {
      return fetch(stateUrl, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { return r.json().then(function (b) { if (!r.ok) throw new Error(b.message || 'Stanje rada nije učitano.'); return b.data; }); })
        .then(function (data) { state = data; render(); })
        .catch(function (e) { el('worker').textContent = e.message; });
    }

    function radi(open) {
      return (open || []).map(function (row) {
        return row.worker + (row.machine ? ' (' + row.machine.name + ')' : '') + (row.status === 'held' ? ' – zastoj' : '');
      }).join(', ');
    }
    function pick(kind, value, title, hint, extra) {
      var selected = chosen[kind] === String(value);
      return '<button type="button" class="wo-pick' + (selected ? ' is-selected' : '') + (extra && extra.repair ? ' is-repair' : '') + '" data-pick="' + kind + '" data-value="' + esc(value) + '"'
        + ' aria-pressed="' + selected + '"' + (extra && extra.disabled ? ' disabled' : '') + '><strong>' + esc(title) + '</strong>'
        + (hint ? '<small>' + esc(hint) + '</small>' : '') + '</button>';
    }
    function renderPickers(repairs) {
      // Task 05: dorada se bira kao posebna stavka, i kad je operacija već zatvorena.
      var open = state.operations.filter(function (op) { return !op.finished; });
      var valid = repairs.map(function (repair) { return 'repair:' + repair.id; }).concat(open.map(function (op) { return String(op.item_qid); }));
      if (valid.indexOf(chosen.operation) < 0) chosen.operation = open.length ? String(open[0].item_qid) : (valid[0] || '');
      el('operation').innerHTML = repairs.map(function (repair) {
        return pick('operation', 'repair:' + repair.id, 'Dorada · ' + repair.code + ' · ' + qty(repair.quantity) + ' kom',
          repair.reason + (radi(repair.open) ? ' · Radi: ' + radi(repair.open) : ''), { repair: true });
      }).join('') + state.operations.map(function (op) {
        return pick('operation', op.item_qid, op.code + ' ' + op.name,
          (op.position ? 'Poz. ' + op.position + ' · ' : '') + (OP_STATUS[op.status] || op.status) + (radi(op.open) ? ' · Radi: ' + radi(op.open) : ''), { disabled: op.finished });
      }).join('');

      if (!state.machines.some(function (m) { return String(m.id) === chosen.machine; })) chosen.machine = '';
      el('machine-wrap').hidden = state.machines.length === 0;
      el('machine').innerHTML = pick('machine', '', 'Bez mašine', '') + state.machines.map(function (m) { return pick('machine', m.id, m.name, ''); }).join('');
    }

    // Dugme u desnom meniju: „Moj rad” kad niko ne radi na RN-u, inače status aktivnih operacija.
    function renderMenuButton(mine, onThisOrder) {
      var button = document.getElementById('wo-my-work-btn');
      var label = document.getElementById('wo-my-work-status');
      if (!button || !label) return;
      var active = [];
      state.operations.forEach(function (op) { (op.open || []).forEach(function (row) { active.push({ name: op.code, held: row.status === 'held' }); }); });
      (state.repairs || []).forEach(function (repair) { (repair.open || []).forEach(function (row) { active.push({ name: 'Dorada ' + repair.code, held: row.status === 'held' }); }); });
      var held = active.filter(function (row) { return row.held; }).length;
      var tone = 'primary';
      if (active.length) {
        tone = held ? 'warning' : 'success';
        label.textContent = active.length === 1
          ? active[0].name + ': ' + (active[0].held ? 'Zastoj' : 'U toku')
          : [active.length - held ? 'U toku: ' + (active.length - held) : '', held ? 'Zastoj: ' + held : ''].filter(Boolean).join(' · ');
      } else if (mine && !onThisOrder) {
        tone = 'warning';
        label.textContent = 'Moj rad: na drugom RN-u';
      } else {
        label.textContent = 'Moj rad';
      }
      button.classList.remove('wo-side-meta-btn-primary', 'wo-side-meta-btn-success', 'wo-side-meta-btn-warning');
      button.classList.add('wo-side-meta-btn-' + tone);
    }

    function render() {
      var mine = state.my_open;
      var onThisOrder = mine && mine.work_order_key === state.work_order.key;
      el('worker').textContent = state.worker
        ? 'Radnik: ' + state.worker.text
        : 'Korisnik nije povezan s Pantheon radnikom. Javite se voditelju.';

      var statusKey = mine ? mine.status : 'not_started';
      var status = STATUS[statusKey] || STATUS.not_started;
      var badge = el('status');
      badge.textContent = status[0];
      badge.className = 'badge rounded-pill wo-operator-status ' + status[1];

      renderMenuButton(mine, onThisOrder);

      var current = el('current');
      if (mine) {
        var holdup = (mine.holdups || []).filter(function (h) { return !h.ended_at; })[0];
        current.innerHTML = '<div>' + (mine.kind === 'repair' ? '<span class="badge bg-warning me-50">Dorada</span>' : '')
          + '<strong>RN ' + esc(mine.work_order_number) + '</strong> · ' + esc(mine.operation_code) + ' ' + esc(mine.operation_name)
          + (mine.position ? ' (poz. ' + esc(mine.position) + ')' : '') + '</div>'
          + '<div class="text-muted">Mašina: ' + esc(mine.machine ? mine.machine.name : '—') + ' · od ' + esc(time(mine.started_at)) + '</div>'
          + (holdup ? '<div class="text-warning">Zastoj od ' + esc(time(holdup.started_at)) + ': ' + esc(holdup.reason_name) + (holdup.note ? ' – ' + esc(holdup.note) : '') + '</div>' : '')
          + (!onThisOrder ? '<div class="text-danger mt-25">Otvoren rad je na drugom RN-u. Završite ga prije novog početka.</div>' : '');
        current.hidden = false;
      } else {
        current.hidden = true;
      }

      var repairs = state.repairs || [];
      renderPickers(repairs);

      el('form').hidden = !!mine || !state.worker;
      var show = {
        start: !mine && !!state.worker,
        hold: !!mine && mine.status === 'running',
        resume: !!mine && mine.status === 'held',
        end: !!mine,
        end_close: !!mine && onThisOrder
      };
      panel.querySelectorAll('[data-action]').forEach(function (b) {
        b.hidden = !show[b.getAttribute('data-action')];
        b.disabled = busy;
      });
      var closeButton = panel.querySelector('[data-action="end_close"]');
      closeButton.querySelector('span').textContent = mine && mine.kind === 'repair' ? 'Kraj dorade (vrati na kontrolu)' : 'Kraj rada + zatvori operaciju';

      // Dok se bira, stanje operacija je već na pločicama.
      el('ops').hidden = !el('form').hidden;
      el('ops').innerHTML = repairs.map(function (repair) {
        var others = (repair.open || []).map(function (row) {
          return esc(row.worker) + (row.status === 'held' ? ' – zastoj' : '');
        });
        return '<div class="wo-operator-op"><div><span class="badge bg-light-warning me-50">Dorada</span><strong>' + esc(repair.code) + '</strong> '
          + esc(qty(repair.quantity)) + ' kom' + (repair.position ? ' <span class="text-muted">poz. ' + esc(repair.position) + '</span>' : '')
          + '<small class="text-muted">Razlog: ' + esc(repair.reason) + '</small>'
          + (others.length ? '<small class="text-muted">Radi: ' + others.join(', ') + '</small>' : '')
          + '</div><span class="badge ' + (repair.status === 'in_progress' ? 'bg-light-info' : 'bg-light-secondary') + '">'
          + (repair.status === 'in_progress' ? 'U toku' : 'Čeka doradu') + '</span></div>';
      }).join('') + state.operations.map(function (op) {
        var others = (op.open || []).map(function (row) {
          return esc(row.worker) + (row.machine ? ' (' + esc(row.machine.name) + ')' : '') + (row.status === 'held' ? ' – zastoj' : '');
        });
        return '<div class="wo-operator-op"><div><strong>' + esc(op.code) + '</strong> ' + esc(op.name)
          + (op.position ? ' <span class="text-muted">poz. ' + esc(op.position) + '</span>' : '')
          + (others.length ? '<small class="text-muted">Radi: ' + others.join(', ') + '</small>' : '')
          + '</div><span class="badge ' + (op.status === 'finished' ? 'bg-light-success' : op.status === 'in_progress' ? 'bg-light-info' : 'bg-light-secondary') + '">'
          + esc(OP_STATUS[op.status] || op.status) + '</span></div>';
      }).join('');
    }

    function send(action, extra) {
      if (busy) return Promise.resolve();
      busy = true; render();
      var payload = Object.assign({ action: action, request_id: uuid() }, extra || {});
      var attempt = function (retry) {
        return fetch(commandUrl, {
          method: 'POST',
          headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
          body: JSON.stringify(payload)
        }).then(function (r) {
          return r.json().catch(function () { return {}; }).then(function (b) { return { ok: r.ok, status: r.status, body: b }; });
        }).catch(function (error) {
          // Izgubljen odgovor: isti request_id vraća prvi rezultat bez dupliranja.
          if (retry > 0) return attempt(retry - 1);
          throw error;
        });
      };
      return attempt(1).then(function (res) {
        busy = false;
        if (res.ok) return load();
        if (res.body.reason === 'holdup_open') {
          var confirmed = window.Swal
            ? Swal.fire({
                customClass: { container: 'wo-touch-swal' }, icon: 'warning', title: 'Otvoren zastoj', text: res.body.message, showCancelButton: true,
                confirmButtonText: 'Da, završi', cancelButtonText: 'Odustani'
              }).then(function (r) { return r.isConfirmed; })
            : Promise.resolve(window.confirm(res.body.message));
          return confirmed.then(function (yes) {
            return yes ? send(action, Object.assign({}, extra, { confirm_holdup: true })) : load();
          });
        }
        return alertBox('error', res.body.message || 'Komanda nije izvršena.').then(load);
      }).catch(function () {
        busy = false;
        return alertBox('error', 'Veza sa serverom nije uspjela. Pokušajte ponovo.').then(load);
      });
    }

    function askHoldup() {
      var options = (state.holdup_reasons || []).map(function (r) { return { value: { reason_qid: r.qid, note: '' }, label: r.name }; })
        .concat(HOLDUP_NOTES.map(function (note) { return { value: { reason_qid: 0, note: note }, label: note }; }));
      return WoTouch.choose({ title: 'Zastoj', help: 'Dodirni razlog. Zastoj počinje odmah.', options: options, otherTitle: 'Opis zastoja', otherMin: 3 })
        .then(function (choice) {
          if (choice) return send('hold', choice.value || { reason_qid: 0, note: choice.text });
        });
    }

    panel.addEventListener('click', function (event) {
      var tile = event.target.closest('[data-pick]');
      if (tile && !busy && state) {
        chosen[tile.getAttribute('data-pick')] = tile.getAttribute('data-value');
        renderPickers(state.repairs || []);
        return;
      }
      var button = event.target.closest('[data-action]');
      if (!button || busy || !state) return;
      var action = button.getAttribute('data-action');
      if (action === 'start') {
        var choice = chosen.operation;
        if (choice.indexOf('repair:') === 0) {
          send('start', { repair_id: choice.slice(7), machine: chosen.machine || null });
        } else {
          send('start', { item_qid: parseInt(choice, 10) || null, machine: chosen.machine || null });
        }
      } else if (action === 'hold') {
        askHoldup();
      } else if (action === 'end_close' && state.my_open && state.my_open.kind === 'repair') {
        var confirmRepair = window.Swal
          ? Swal.fire({ customClass: { container: 'wo-touch-swal' }, icon: 'question', text: 'Završiti doradu na ' + state.my_open.operation_code + ' i vratiti komade na kontrolu?', showCancelButton: true, confirmButtonText: 'Vrati na kontrolu', cancelButtonText: 'Odustani' })
          : Promise.resolve({ isConfirmed: window.confirm('Završiti doradu i vratiti komade na kontrolu?') });
        confirmRepair.then(function (r) { if (r.isConfirmed) send('end_close', { item_qid: state.my_open.item_qid, repair_id: state.my_open.repair_id }); });
      } else if (action === 'end_close') {
        var confirmClose = window.Swal
          ? Swal.fire({ customClass: { container: 'wo-touch-swal' }, icon: 'question', text: 'Završiti svoj rad i zatvoriti operaciju ' + state.my_open.operation_code + '? Nakon zatvaranja niko više ne može početi rad na njoj.', showCancelButton: true, confirmButtonText: 'Zatvori operaciju', cancelButtonText: 'Odustani' })
          : Promise.resolve({ isConfirmed: window.confirm('Zatvoriti operaciju?') });
        confirmClose.then(function (r) { if (r.isConfirmed) send('end_close', { item_qid: state.my_open.item_qid }); });
      } else {
        send(action);
      }
    });

    // Operateru se prozor otvara čim otvori RN (npr. nakon skeniranja).
    if (panel.getAttribute('data-auto-open') === '1') {
      // Bootstrap se učitava na dnu stranice, poslije ovog skripta.
      document.addEventListener('DOMContentLoaded', function () {
        var modal = document.getElementById('wo-operator-modal');
        if (modal && window.bootstrap && bootstrap.Modal) bootstrap.Modal.getOrCreateInstance(modal).show();
      });
    }
    load();
    setInterval(function () { if (!busy && document.visibilityState === 'visible') load(); }, 30000);
  })();
</script>
