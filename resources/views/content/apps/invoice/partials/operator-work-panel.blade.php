{{-- FAZA 3, task 01: evidencija rada operatera na operacijama RN-a. --}}
<div class="wo-operator-panel mb-2" id="wo-operator-panel"
     data-state-url="{{ $operatorWorkUrl }}"
     data-command-url="{{ route('app-invoice-operator-work-command', ['id' => $operatorWorkId]) }}"
     data-focus-tab="{{ $operatorFocusTab ? '1' : '0' }}">
  <div class="wo-operator-head">
    <div>
      <div class="wo-operator-title">Moj rad</div>
      <div class="wo-operator-worker text-muted" data-role="worker">Učitavanje…</div>
    </div>
    <span class="badge rounded-pill wo-operator-status" data-role="status">—</span>
  </div>

  <div class="wo-operator-current" data-role="current" hidden></div>

  <div class="wo-operator-form" data-role="form" hidden>
    <label class="form-label mb-25" for="wo-operator-operation">Operacija</label>
    <select class="form-select mb-1" id="wo-operator-operation" data-role="operation"></select>
    <label class="form-label mb-25" for="wo-operator-machine">Mašina <span class="text-muted">(nije obavezno)</span></label>
    <select class="form-select mb-1" id="wo-operator-machine" data-role="machine"></select>
  </div>

  <div class="wo-operator-actions" data-role="actions">
    <button type="button" class="btn btn-success" data-action="start">Početak</button>
    <button type="button" class="btn btn-warning" data-action="hold">Zastoj</button>
    <button type="button" class="btn btn-info" data-action="resume">Nastavi</button>
    <button type="button" class="btn btn-outline-secondary" data-action="end">Kraj rada</button>
    <button type="button" class="btn btn-danger" data-action="end_close">Kraj rada + zatvori operaciju</button>
  </div>

  <div class="wo-operator-ops mt-1" data-role="ops"></div>
</div>

<style>
  .wo-operator-panel { border: 1px solid rgba(115, 103, 240, .25); border-radius: .5rem; padding: 1rem; background: rgba(115, 103, 240, .03); }
  .wo-operator-head { display: flex; justify-content: space-between; align-items: flex-start; gap: .75rem; margin-bottom: .75rem; }
  .wo-operator-title { font-weight: 600; font-size: 1.05rem; }
  .wo-operator-status { font-size: .9rem; padding: .45em .8em; }
  .wo-operator-current { border-left: 3px solid #7367f0; padding: .5rem .75rem; margin-bottom: .75rem; background: rgba(115, 103, 240, .06); border-radius: .25rem; }
  .wo-operator-actions { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .5rem; }
  .wo-operator-actions .btn { min-height: 3rem; font-weight: 600; }
  .wo-operator-actions [data-action="end_close"] { grid-column: 1 / -1; }
  .wo-operator-actions .btn[hidden] { display: none; }
  .wo-operator-op { display: flex; justify-content: space-between; gap: .5rem; padding: .4rem 0; border-top: 1px solid rgba(34, 41, 47, .08); font-size: .9rem; }
  .wo-operator-op:first-child { border-top: 0; }
  .wo-operator-op small { display: block; }
  .wo-operator-op > .badge { align-self: center; flex-shrink: 0; }
  @media (min-width: 768px) {
    .wo-operator-actions { grid-template-columns: repeat(5, minmax(0, 1fr)); }
    .wo-operator-actions [data-action="end_close"] { grid-column: auto; }
  }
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

      var opSelect = el('operation');
      var selected = opSelect.value;
      var repairs = state.repairs || [];
      // Task 05: dorada se bira kao posebna stavka, i kad je operacija već zatvorena.
      opSelect.innerHTML = (repairs.length
          ? '<optgroup label="Dorada (nalaz kontrole)">' + repairs.map(function (repair) {
              return '<option value="repair:' + esc(repair.id) + '">Dorada · ' + esc(repair.code + ' ' + repair.name)
                + ' · ' + esc(qty(repair.quantity)) + ' kom</option>';
            }).join('') + '</optgroup><optgroup label="Operacije">'
          : '')
        + state.operations.map(function (op) {
          return '<option value="' + op.item_qid + '"' + (op.finished ? ' disabled' : '') + '>'
            + esc((op.position ? op.position + ' · ' : '') + op.code + ' ' + op.name) + (op.finished ? ' (završena)' : '') + '</option>';
        }).join('')
        + (repairs.length ? '</optgroup>' : '');
      if (selected) opSelect.value = selected;
      if (!opSelect.value || (opSelect.selectedOptions[0] && opSelect.selectedOptions[0].disabled)) {
        var firstOpen = state.operations.filter(function (op) { return !op.finished; })[0];
        if (firstOpen) opSelect.value = String(firstOpen.item_qid);
      }

      var machineSelect = el('machine');
      var machineSelected = machineSelect.value;
      machineSelect.innerHTML = '<option value="">— bez mašine —</option>' + state.machines.map(function (m) {
        return '<option value="' + esc(m.id) + '">' + esc(m.name) + '</option>';
      }).join('');
      machineSelect.value = machineSelected;
      machineSelect.closest('.wo-operator-form').querySelector('label[for="wo-operator-machine"]').hidden = state.machines.length === 0;
      machineSelect.hidden = state.machines.length === 0;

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
      closeButton.textContent = mine && mine.kind === 'repair' ? 'Kraj dorade (vrati na kontrolu)' : 'Kraj rada + zatvori operaciju';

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
                icon: 'warning', title: 'Otvoren zastoj', text: res.body.message, showCancelButton: true,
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
      var reasons = (state.holdup_reasons || []);
      if (!window.Swal) {
        var note = window.prompt('Razlog zastoja');
        return note ? send('hold', { note: note }) : null;
      }
      var options = reasons.map(function (r) { return '<option value="' + r.qid + '">' + esc(r.code + ' ' + r.name) + '</option>'; }).join('')
        + '<option value="0">Ostalo</option>';
      return Swal.fire({
        title: 'Zastoj',
        html: '<select id="wo-holdup-reason" class="form-select mb-1">' + options + '</select>'
          + '<textarea id="wo-holdup-note" class="form-control" rows="2" maxlength="500" placeholder="Opis (obavezno za Ostalo)"></textarea>',
        showCancelButton: true, confirmButtonText: 'Započni zastoj', cancelButtonText: 'Odustani',
        preConfirm: function () {
          var qid = parseInt(document.getElementById('wo-holdup-reason').value, 10) || 0;
          var note = document.getElementById('wo-holdup-note').value.trim();
          if (qid === 0 && note === '') { Swal.showValidationMessage('Za Ostalo upišite opis zastoja.'); return false; }
          return { reason_qid: qid, note: note };
        }
      }).then(function (r) { if (r.isConfirmed) return send('hold', r.value); });
    }

    panel.addEventListener('click', function (event) {
      var button = event.target.closest('[data-action]');
      if (!button || busy || !state) return;
      var action = button.getAttribute('data-action');
      if (action === 'start') {
        var choice = el('operation').value || '';
        if (choice.indexOf('repair:') === 0) {
          send('start', { repair_id: choice.slice(7), machine: el('machine').value || null });
        } else {
          send('start', { item_qid: parseInt(choice, 10) || null, machine: el('machine').value || null });
        }
      } else if (action === 'hold') {
        askHoldup();
      } else if (action === 'end_close' && state.my_open && state.my_open.kind === 'repair') {
        var confirmRepair = window.Swal
          ? Swal.fire({ icon: 'question', text: 'Završiti doradu na ' + state.my_open.operation_code + ' i vratiti komade na kontrolu?', showCancelButton: true, confirmButtonText: 'Vrati na kontrolu', cancelButtonText: 'Odustani' })
          : Promise.resolve({ isConfirmed: window.confirm('Završiti doradu i vratiti komade na kontrolu?') });
        confirmRepair.then(function (r) { if (r.isConfirmed) send('end_close', { item_qid: state.my_open.item_qid, repair_id: state.my_open.repair_id }); });
      } else if (action === 'end_close') {
        var confirmClose = window.Swal
          ? Swal.fire({ icon: 'question', text: 'Završiti svoj rad i zatvoriti operaciju ' + state.my_open.operation_code + '? Nakon zatvaranja niko više ne može početi rad na njoj.', showCancelButton: true, confirmButtonText: 'Zatvori operaciju', cancelButtonText: 'Odustani' })
          : Promise.resolve({ isConfirmed: window.confirm('Zatvoriti operaciju?') });
        confirmClose.then(function (r) { if (r.isConfirmed) send('end_close', { item_qid: state.my_open.item_qid }); });
      } else {
        send(action);
      }
    });

    if (panel.getAttribute('data-focus-tab') === '1') {
      // Bootstrap se učitava na dnu stranice, poslije ovog skripta.
      document.addEventListener('DOMContentLoaded', function () {
        var tabButton = document.querySelector('[data-bs-target="#tab-operacija"]');
        if (tabButton && window.bootstrap && bootstrap.Tab) bootstrap.Tab.getOrCreateInstance(tabButton).show();
      });
    }
    load();
    setInterval(function () { if (!busy && document.visibilityState === 'visible') load(); }, 30000);
  })();
</script>
