{{-- FAZA 3, task 01: evidencija rada operatera na operacijama RN-a. --}}
@include('content.apps.invoice.partials.touch-input')
<div class="wo-operator-panel wo-touch-panel is-loading" id="wo-operator-panel"
     data-state-url="{{ $operatorWorkUrl }}"
     data-command-url="{{ route('app-invoice-operator-work-command', ['id' => $operatorWorkId]) }}"
     data-order-url="{{ route('app-invoice-preview', ['id' => '__ID__']) }}"
     data-auto-open="{{ $operatorAutoOpen ? '1' : '0' }}">
  <div class="wo-operator-head wo-dark-head">
    <div>
      <div class="wo-operator-title wo-dark-title">Moj rad</div>
      <div class="wo-operator-worker wo-dark-sub" data-role="worker"></div>
    </div>
    <div class="d-flex align-items-center gap-1">
      <span class="badge rounded-pill wo-operator-status" data-role="status">—</span>
      <button type="button" class="wo-touch-close" data-bs-dismiss="modal" aria-label="Zatvori">✕</button>
    </div>
  </div>

  <div class="wo-touch-loading" data-role="loading" role="status"><i class="fa fa-circle-o-notch fa-spin" aria-hidden="true"></i><span>Učitavanje…</span></div>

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
  <div class="wo-operator-actions wo-dark-actions" data-role="actions">
    <a class="btn btn-primary wo-big-btn is-wide" data-role="go-order" href="#" hidden><i class="fa fa-arrow-right" aria-hidden="true"></i><span></span></a>
    <button type="button" class="btn btn-success wo-big-btn is-wide" data-action="start"><i class="fa fa-play" aria-hidden="true"></i><span>Početak</span></button>
    <button type="button" class="btn btn-warning wo-big-btn" data-action="hold"><i class="fa fa-pause" aria-hidden="true"></i><span>Zastoj</span></button>
    <button type="button" class="btn btn-info wo-big-btn" data-action="resume"><i class="fa fa-play" aria-hidden="true"></i><span>Nastavi</span></button>
    <button type="button" class="btn btn-outline-secondary wo-big-btn" data-action="end"><i class="fa fa-stop" aria-hidden="true"></i><span>Kraj rada</span></button>
    <button type="button" class="btn btn-danger wo-big-btn is-wide" data-action="end_close"><i class="fa fa-check" aria-hidden="true"></i><span>Kraj rada + zatvori operaciju</span></button>
  </div>
</div>

<style>
  .wo-operator-status { padding: .5em .9em; }
  .wo-dark-modal .wo-operator-status { font-size: 1.4rem; }
  .wo-operator-current { padding: 1.25rem 1.5rem; margin-bottom: 1.25rem; border-left: 4px solid #5ce1c2; border-radius: .6rem; background: rgba(92, 225, 194, .08); font-size: 1.5rem; line-height: 1.45; }
  .wo-operator-op { display: flex; justify-content: space-between; align-items: center; gap: 1rem; min-height: 5rem; padding: 1rem 0; border-top: 1px solid rgba(177, 189, 216, .16); font-size: 1.45rem; line-height: 1.3; }
  .wo-operator-op:first-child { border-top: 0; }
  .wo-operator-op small { display: block; margin-top: .2rem; font-size: 1.15rem; }
  .wo-operator-op > .badge { flex-shrink: 0; padding: .55em .8em; }
  @media (max-width: 767.98px), (max-height: 720px) {
    .wo-dark-modal .wo-operator-status { font-size: 1.1rem; }
    .wo-operator-current { padding: 1rem; font-size: 1.2rem; }
    .wo-operator-op { min-height: 4rem; padding: .8rem 0; font-size: 1.2rem; }
    .wo-operator-op small { font-size: 1rem; }
  }
  #wo-operator-modal [data-role="go-order"] { background: linear-gradient(180deg, #7f74f5, #5146c4) !important; }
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
    var pending = ''; // komanda koja se upravo šalje: njeno dugme dobija spiner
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
      var two = function (n) { return (n < 10 ? '0' : '') + n; };
      return two(d.getDate()) + '.' + two(d.getMonth() + 1) + '. u ' + two(d.getHours()) + ':' + two(d.getMinutes());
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

    // `done`: komanda je završena; dugmad se otključavaju tek kad stigne novo stanje.
    var loadNumber = 0; // zakašnjeli stariji odgovor ne smije pregaziti novije stanje
    function load(done) {
      var number = ++loadNumber;
      return fetch(stateUrl, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { return r.json().then(function (b) { if (!r.ok) throw new Error(b.message || 'Stanje rada nije učitano.'); return b.data; }); })
        .then(function (data) {
          if (number !== loadNumber) return;
          if (done === true) { busy = false; pending = ''; }
          state = data; render(); panel.classList.remove('is-loading');
        })
        .catch(function (e) {
          if (number !== loadNumber) return;
          if (done === true) { busy = false; pending = ''; if (state) render(); }
          if (state) panel.classList.remove('is-loading');
          if (state) el('worker').textContent = e.message;
          else el('loading').textContent = e.message;
        });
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
          + (!onThisOrder ? '<div class="text-danger mt-25">Već imaš započet rad na ovom drugom nalogu. Otvori ga ili završi rad prije novog početka.</div>' : '');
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
        var waiting = busy && b.getAttribute('data-action') === pending;
        var icon = b.querySelector('.fa');
        if (!icon.hasAttribute('data-icon')) icon.setAttribute('data-icon', icon.className);
        icon.className = waiting ? 'fa fa-circle-o-notch fa-spin' : icon.getAttribute('data-icon');
        b.classList.toggle('is-busy', waiting);
        b.setAttribute('aria-busy', waiting ? 'true' : 'false');
        b.hidden = !show[b.getAttribute('data-action')];
        b.disabled = busy;
      });
      // Rad je otvoren na drugom RN-u: ponudi odlazak pravo na taj nalog.
      var goOrder = el('go-order');
      goOrder.hidden = !mine || onThisOrder || !mine.work_order_id;
      if (!goOrder.hidden) {
        goOrder.href = panel.getAttribute('data-order-url').replace('__ID__', encodeURIComponent(mine.work_order_id)) + '#moj-rad';
        goOrder.querySelector('span').textContent = 'Idi na RN ' + mine.work_order_number;
      }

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
      busy = true; pending = action; render();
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
        if (res.ok) {
          document.dispatchEvent(new CustomEvent('wo:work-changed', { detail: 'operator' }));
          return load(true);
        }
        busy = false; pending = ''; render();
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
        busy = false; pending = ''; render();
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

    // Operateru se prozor otvara čim otvori RN (npr. nakon skeniranja), a svima kad dođu dugmetom „Idi na RN”.
    if (panel.getAttribute('data-auto-open') === '1' || window.location.hash === '#moj-rad') {
      // Bootstrap se učitava na dnu stranice, poslije ovog skripta.
      document.addEventListener('DOMContentLoaded', function () {
        var modal = document.getElementById('wo-operator-modal');
        if (modal && window.bootstrap && bootstrap.Modal) bootstrap.Modal.getOrCreateInstance(modal).show();
      });
    }
    // Nalaz kontrole otvara ili rješava doradu: novo stanje se učita odmah, a ne tek za 30 s.
    document.addEventListener('wo:work-changed', function (event) {
      if (event.detail === 'operator' || busy) return;
      panel.classList.add('is-loading');
      load();
    });
    var workModal = document.getElementById('wo-operator-modal');
    if (workModal) workModal.addEventListener('show.bs.modal', function () { if (!busy && state) load(); });
    load();
    setInterval(function () { if (!busy && document.visibilityState === 'visible') load(); }, 30000);
  })();
</script>
