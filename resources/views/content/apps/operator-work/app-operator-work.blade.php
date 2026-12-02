@extends('layouts/contentLayoutMaster')

@section('title', 'Rad operatera')

@section('page-style')
  <link rel="stylesheet" href="{{ asset('vendors/css/extensions/sweetalert2.min.css') }}">
  <style>
    .ow-table td, .ow-table th { vertical-align: middle; white-space: nowrap; }
    .ow-table td.ow-wrap { white-space: normal; min-width: 12rem; }
    .ow-muted { color: #6e6b7b; font-size: .85rem; }
    .ow-machines { min-height: 9rem; font-family: inherit; }
  </style>
@endsection

@section('content')
<section class="ow-page"
         data-data-url="{{ route('app-operator-work-data') }}"
         data-correct-url="{{ route('app-operator-work-correct', ['intervalId' => '__ID__']) }}"
         data-workers-url="{{ route('app-operator-work-workers') }}"
         data-machines-url="{{ route('app-operator-work-machines') }}"
         data-worker-search-url="{{ route('app-invoice-pantheon-workers', ['id' => '0']) }}">
  <div class="d-flex justify-content-between align-items-center mb-1">
    <h3 class="mb-0">Rad operatera</h3>
    <button type="button" class="btn btn-outline-primary btn-sm" data-ow="refresh">Osvježi</button>
  </div>

  <div class="card">
    <div class="card-header"><h4 class="card-title mb-0">Otvoreni radovi</h4></div>
    <div class="table-responsive">
      <table class="table ow-table mb-0">
        <thead><tr><th>Radnik</th><th>RN</th><th>Operacija</th><th>Mašina</th><th>Početak</th><th>Status</th><th>Bruto / zastoj (min)</th><th></th></tr></thead>
        <tbody data-ow="open"><tr><td colspan="8" class="text-center text-muted">Učitavanje…</td></tr></tbody>
      </table>
    </div>
  </div>

  <div class="card">
    <div class="card-header"><h4 class="card-title mb-0">Posljednji završeni radovi</h4></div>
    <div class="table-responsive">
      <table class="table ow-table mb-0">
        <thead><tr><th>Radnik</th><th>RN</th><th>Operacija</th><th>Mašina</th><th>Početak</th><th>Kraj</th><th>Bruto / zastoj (min)</th><th></th></tr></thead>
        <tbody data-ow="recent"></tbody>
      </table>
    </div>
  </div>

  <div class="row">
    <div class="col-lg-7">
      <div class="card">
        <div class="card-header"><h4 class="card-title mb-0">Operateri i Pantheon radnici</h4></div>
        <div class="table-responsive">
          <table class="table ow-table mb-0">
            <thead><tr><th>Korisnik</th><th>Uloga</th><th>Pantheon radnik</th><th></th></tr></thead>
            <tbody data-ow="users"></tbody>
          </table>
        </div>
      </div>
    </div>
    <div class="col-lg-5">
      <div class="card">
        <div class="card-header"><h4 class="card-title mb-0">Mašine</h4></div>
        <div class="card-body">
          <p class="ow-muted">Jedna mašina po redu. Mašina nije obavezna pri početku rada. Uklonjena mašina ostaje na starim evidencijama.</p>
          <textarea class="form-control ow-machines mb-1" data-ow="machines"></textarea>
          <button type="button" class="btn btn-primary" data-ow="save-machines">Sačuvaj spisak</button>
        </div>
      </div>
    </div>
  </div>
</section>
@endsection

@section('page-script')
<script src="{{ asset('vendors/js/extensions/sweetalert2.all.min.js') }}"></script>
<script>
  (function () {
    var page = document.querySelector('.ow-page');
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var q = function (name) { return page.querySelector('[data-ow="' + name + '"]'); };
    var state = null;

    function esc(v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[c]; }); }
    function time(iso) { return iso ? new Date(iso).toLocaleString('bs-BA', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : ''; }
    function localInput(date) {
      var pad = function (n) { return String(n).padStart(2, '0'); };
      return date.getFullYear() + '-' + pad(date.getMonth() + 1) + '-' + pad(date.getDate()) + 'T' + pad(date.getHours()) + ':' + pad(date.getMinutes());
    }
    function post(url, payload) {
      return fetch(url, {
        method: 'POST',
        headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify(payload)
      }).then(function (r) {
        return r.json().catch(function () { return {}; }).then(function (b) {
          if (!r.ok) {
            var first = b.errors ? Object.values(b.errors)[0] : null;
            throw new Error((first && first[0]) || b.message || 'Greška.');
          }
          return b;
        });
      });
    }
    function notify(icon, text) { return window.Swal ? Swal.fire({ icon: icon, text: text }) : Promise.resolve(window.alert(text)); }

    function row(interval, open) {
      var minutes = interval.gross_minutes.toFixed(0) + ' / ' + interval.holdup_minutes.toFixed(0);
      var status = interval.status === 'held' ? '<span class="badge bg-light-warning">Zastoj</span>' : interval.status === 'running' ? '<span class="badge bg-light-success">U toku</span>' : '<span class="badge bg-light-primary">Završen</span>';
      return '<tr><td>' + esc(interval.worker) + '<div class="ow-muted">' + esc(interval.user_name) + '</div></td>'
        + '<td><a href="{{ url('app/invoice/preview') }}/' + encodeURIComponent(interval.work_order_id) + '">' + esc(interval.work_order_number) + '</a></td>'
        + '<td class="ow-wrap">' + esc(interval.operation_code) + ' ' + esc(interval.operation_name) + (interval.position ? ' <span class="ow-muted">poz. ' + esc(interval.position) + '</span>' : '') + '</td>'
        + '<td>' + esc(interval.machine ? interval.machine.name : '—') + '</td>'
        + '<td>' + esc(time(interval.started_at)) + '</td>'
        + (open ? '<td>' + status + '</td>' : '<td>' + esc(time(interval.ended_at)) + (interval.manual ? ' <span class="badge bg-light-secondary" title="' + esc((interval.audit[0] || {}).user_name + ': ' + (interval.audit[0] || {}).reason) + '">dodano ručno</span>' : '') + (interval.corrected ? ' <span class="badge bg-light-danger" title="Ispravljeno">ispravka</span>' : '') + (interval.settled ? ' <span class="badge bg-light-success" title="Obračunato">' + esc(interval.settled.document) + '</span>' : '') + (interval.closed_operation ? ' <span class="badge bg-light-info">zatvorio op.</span>' : '') + '</td>')
        + '<td>' + minutes + '</td>'
        + '<td><button type="button" class="btn btn-sm ' + (open ? 'btn-outline-danger' : 'btn-flat-secondary') + '" data-correct="' + esc(interval.id) + '">' + (open ? 'Upiši kraj' : 'Ispravi kraj') + '</button></td></tr>';
    }

    function render() {
      q('open').innerHTML = state.open.length ? state.open.map(function (i) { return row(i, true); }).join('') : '<tr><td colspan="8" class="text-center text-muted">Nema otvorenih radova.</td></tr>';
      q('recent').innerHTML = state.recent.length ? state.recent.map(function (i) { return row(i, false); }).join('') : '<tr><td colspan="8" class="text-center text-muted">Nema završenih radova.</td></tr>';
      q('users').innerHTML = state.users.length ? state.users.map(function (u) {
        return '<tr><td>' + esc(u.name) + '<div class="ow-muted">' + esc(u.username) + '</div></td><td>' + esc(u.role) + '</td>'
          + '<td>' + (u.worker ? esc(u.worker.text) + '<div class="ow-muted">' + esc(u.worker.worker) + '</div>' : '<span class="text-danger">nije povezan</span>') + '</td>'
          + '<td><button type="button" class="btn btn-sm btn-outline-primary" data-link="' + u.id + '">Poveži</button>'
          + (u.worker ? ' <button type="button" class="btn btn-sm btn-flat-danger" data-unlink="' + u.id + '">Ukloni</button>' : '') + '</td></tr>';
      }).join('') : '<tr><td colspan="4" class="text-center text-muted">Nema korisnika s ulogom Proizvodnja.</td></tr>';
      q('machines').value = state.machines.filter(function (m) { return m.active; }).map(function (m) { return m.name; }).join('\n');
    }

    function load() {
      return fetch(page.getAttribute('data-data-url'), { headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (b) { state = b.data; render(); });
    }

    function findInterval(id) { return state.open.concat(state.recent).filter(function (i) { return i.id === id; })[0]; }

    function correct(id) {
      var interval = findInterval(id);
      if (!interval || !window.Swal) return;
      Swal.fire({
        title: 'Kraj rada: ' + interval.worker,
        html: '<div class="text-start mb-1 ow-muted">Početak: ' + esc(time(interval.started_at)) + '</div>'
          + '<input type="datetime-local" id="ow-end" class="form-control mb-1" value="' + localInput(interval.ended_at ? new Date(interval.ended_at) : new Date()) + '">'
          + '<textarea id="ow-reason" class="form-control" rows="2" maxlength="500" placeholder="Razlog ispravke (obavezno)"></textarea>',
        showCancelButton: true, confirmButtonText: 'Sačuvaj', cancelButtonText: 'Odustani',
        preConfirm: function () {
          var end = document.getElementById('ow-end').value;
          var reason = document.getElementById('ow-reason').value.trim();
          if (!end || reason.length < 3) { Swal.showValidationMessage('Unesite vrijeme i razlog ispravke.'); return false; }
          return post(page.getAttribute('data-correct-url').replace('__ID__', encodeURIComponent(id)), { ended_at: end, reason: reason })
            .catch(function (e) { Swal.showValidationMessage(e.message); return false; });
        }
      }).then(function (r) { if (r.isConfirmed) return load(); });
    }

    function link(userId) {
      if (!window.Swal) return;
      Swal.fire({
        title: 'Pantheon radnik',
        html: '<input id="ow-worker-q" class="form-control mb-1" placeholder="Pretraži ime"><select id="ow-worker" class="form-select" size="8"></select>',
        showCancelButton: true, confirmButtonText: 'Poveži', cancelButtonText: 'Odustani',
        didOpen: function () {
          var input = document.getElementById('ow-worker-q');
          var timer = null;
          input.addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(function () {
              fetch(page.getAttribute('data-worker-search-url') + '?q=' + encodeURIComponent(input.value), { headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.json(); })
                .then(function (b) {
                  document.getElementById('ow-worker').innerHTML = (b.data || []).map(function (w) { return '<option value="' + w.id + '">' + esc(w.text) + ' (' + esc(w.worker) + ')</option>'; }).join('');
                });
            }, 250);
          });
          input.focus();
        },
        preConfirm: function () {
          var workerId = parseInt(document.getElementById('ow-worker').value, 10);
          if (!workerId) { Swal.showValidationMessage('Odaberite radnika.'); return false; }
          return post(page.getAttribute('data-workers-url'), { user_id: userId, worker_id: workerId })
            .catch(function (e) { Swal.showValidationMessage(e.message); return false; });
        }
      }).then(function (r) { if (r.isConfirmed) return load(); });
    }

    page.addEventListener('click', function (event) {
      var t = event.target.closest('button');
      if (!t) return;
      if (t.hasAttribute('data-correct')) correct(t.getAttribute('data-correct'));
      else if (t.hasAttribute('data-link')) link(parseInt(t.getAttribute('data-link'), 10));
      else if (t.hasAttribute('data-unlink')) {
        post(page.getAttribute('data-workers-url'), { user_id: parseInt(t.getAttribute('data-unlink'), 10), worker_id: null })
          .then(load).catch(function (e) { notify('error', e.message); });
      } else if (t.getAttribute('data-ow') === 'save-machines') {
        post(page.getAttribute('data-machines-url'), { machines: q('machines').value.split('\n') })
          .then(function (b) { notify('success', b.message); return load(); })
          .catch(function (e) { notify('error', e.message); });
      } else if (t.getAttribute('data-ow') === 'refresh') load();
    });

    load();
  })();
</script>
@endsection
