@extends('layouts/contentLayoutMaster')

@section('title', 'Rad operatera')

@section('page-style')
  <link rel="stylesheet" href="{{ asset('vendors/css/extensions/sweetalert2.min.css') }}">
  <link rel="stylesheet" href="{{ asset('vendors/css/pickers/flatpickr/flatpickr.min.css') }}">
  <style>
    .ow-table td, .ow-table th { vertical-align: middle; white-space: nowrap; }
    .ow-table td.ow-wrap { white-space: normal; min-width: 12rem; }
    .ow-muted { color: #6e6b7b; font-size: .85rem; }
    .ow-machines { min-height: 12rem; font-family: inherit; max-width: 40rem; }
    .ow-tabs-card .nav-tabs { margin-bottom: 0 !important; padding: 0 1rem; }
    body:not(.dark-layout):not(.semi-dark-layout) .ow-tabs-card .nav-tabs .nav-link:not(.active) { color: #9aa0b5; }
    body:not(.dark-layout):not(.semi-dark-layout) .ow-tabs-card .nav-tabs .nav-link:hover:not(.active) { color: #8b92aa; }
    /* Sadržaj taba, filter i prva/zadnja kolona tabele počinju na istoj liniji. */
    .ow-tabs-card .card-body { padding-left: 1.5rem; padding-right: 1.5rem; }
    .ow-table > :not(caption) > * > * { padding-left: .75rem; padding-right: .75rem; }
    .ow-table td.ow-wrap { min-width: 10rem; }
    .ow-table th:first-child, .ow-table td:first-child { padding-left: 1.5rem !important; }
    .ow-table th:last-child, .ow-table td:last-child { padding-right: 1.5rem !important; }
    .ow-table .ow-muted { white-space: nowrap; }
    .ow-filter .form-control[readonly] { background-color: transparent; cursor: pointer; }
    .ow-filter .btn { min-height: 2.714rem; }
    /* Zbir zastoja: jednake kartice, poravnate s filterom iznad. */
    .ow-summary { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(15rem, 100%), 1fr)); gap: .75rem; margin: 1.25rem 0; }
    .ow-summary:empty { display: none; }
    .ow-stat { display: flex; align-items: center; gap: .75rem; padding: .8rem 1rem; border-radius: .75rem; background: #f6f7f9; min-width: 0; }
    .ow-stat > div { min-width: 0; }
    .ow-stat > i { display: inline-flex; align-items: center; justify-content: center; flex: 0 0 auto; width: 2.4rem; height: 2.4rem; border-radius: .7rem; background: rgba(255, 159, 67, .18); color: #d9730d; }
    .ow-stat.is-total > i { background: rgba(73, 91, 115, .15); color: #495b73; }
    .dark-layout .ow-stat { background: #1f273a; }
    .dark-layout .ow-stat.is-total > i { color: #b4b7bd; }
    .ow-stat span, .ow-stat small { display: block; color: #6e6b7b; font-size: .9rem; overflow-wrap: anywhere; }
    .ow-stat strong { display: block; font-size: 1.3rem; line-height: 1.4; }
    .dark-layout .ow-stat span, .dark-layout .ow-stat small { color: #b4b7bd; }
  </style>
@endsection

@section('content')
<section class="ow-page"
         data-data-url="{{ route('app-operator-work-data') }}"
         data-correct-url="{{ route('app-operator-work-correct', ['intervalId' => '__ID__']) }}"
         data-workers-url="{{ route('app-operator-work-workers') }}"
         data-machines-url="{{ route('app-operator-work-machines') }}"
         data-holdups-url="{{ route('app-operator-work-holdups') }}"
         data-worker-search-url="{{ route('app-invoice-pantheon-workers', ['id' => '0']) }}">
  <div class="d-flex justify-content-between align-items-center mb-1">
    <h3 class="mb-0">Rad operatera</h3>
    <button type="button" class="btn btn-outline-primary btn-sm" data-ow="refresh">Osvježi</button>
  </div>

  <div class="card ow-tabs-card">
    <div class="nav-align-top">
      <ul class="nav nav-tabs" role="tablist">
        <li class="nav-item"><button type="button" class="nav-link active" id="ow-tab-open-btn" role="tab" data-bs-toggle="tab" data-bs-target="#ow-tab-open" data-ow-tab="open" aria-controls="ow-tab-open" aria-selected="true"><i class="fa fa-play-circle me-50"></i> Otvoreni radovi <span class="badge rounded-pill bg-light-secondary ms-25" data-ow="count-open">0</span></button></li>
        <li class="nav-item"><button type="button" class="nav-link" id="ow-tab-recent-btn" role="tab" data-bs-toggle="tab" data-bs-target="#ow-tab-recent" data-ow-tab="recent" aria-controls="ow-tab-recent" aria-selected="false"><i class="fa fa-check-circle me-50"></i> Završeni radovi</button></li>
        <li class="nav-item"><button type="button" class="nav-link" id="ow-tab-holdups-btn" role="tab" data-bs-toggle="tab" data-bs-target="#ow-tab-holdups" data-ow-tab="holdups" aria-controls="ow-tab-holdups" aria-selected="false"><i class="fa fa-pause-circle me-50"></i> Historija zastoja</button></li>
        {{-- Za sada sakriveno (tab i sadržaj ostaju spremni): ukloni `hidden` da se vrate. --}}
        <li class="nav-item" hidden><button type="button" class="nav-link" id="ow-tab-users-btn" role="tab" data-bs-toggle="tab" data-bs-target="#ow-tab-users" data-ow-tab="users" aria-controls="ow-tab-users" aria-selected="false"><i class="fa fa-users me-50"></i> Operateri <span class="badge rounded-pill bg-light-danger ms-25" data-ow="count-unlinked" title="Operateri bez Pantheon radnika" hidden>0</span></button></li>
        <li class="nav-item" hidden><button type="button" class="nav-link" id="ow-tab-machines-btn" role="tab" data-bs-toggle="tab" data-bs-target="#ow-tab-machines" data-ow-tab="machines" aria-controls="ow-tab-machines" aria-selected="false"><i class="fa fa-cogs me-50"></i> Mašine</button></li>
      </ul>
      <div class="tab-content">
        <div class="tab-pane fade show active" id="ow-tab-open" role="tabpanel" aria-labelledby="ow-tab-open-btn">
            <div class="table-responsive">
              <table class="table ow-table mb-0">
                <thead><tr><th>Radnik</th><th>RN</th><th>Operacija</th><th>Mašina</th><th>Početak</th><th>Status</th><th>Bruto / zastoj (min)</th><th></th></tr></thead>
                <tbody data-ow="open"><tr><td colspan="8" class="text-center text-muted">Učitavanje…</td></tr></tbody>
              </table>
            </div>
        </div>

        <div class="tab-pane fade" id="ow-tab-recent" role="tabpanel" aria-labelledby="ow-tab-recent-btn">
            <div class="table-responsive">
              <table class="table ow-table mb-0">
                <thead><tr><th>Radnik</th><th>RN</th><th>Operacija</th><th>Mašina</th><th>Početak</th><th>Kraj</th><th>Bruto / zastoj (min)</th><th></th></tr></thead>
                <tbody data-ow="recent"><tr><td colspan="8" class="text-center text-muted">Učitavanje…</td></tr></tbody>
              </table>
            </div>
        </div>

        <div class="tab-pane fade" id="ow-tab-holdups" role="tabpanel" aria-labelledby="ow-tab-holdups-btn">
            <div class="card-body py-1">
              <form class="row g-1 align-items-end ow-filter" data-ow="holdup-filter">
                <div class="col-sm-6 col-lg"><label class="form-label" for="ow-h-rn">RN</label><input class="form-control" id="ow-h-rn" name="work_order" placeholder="npr. 5128"></div>
                <div class="col-sm-6 col-lg"><label class="form-label" for="ow-h-reason">Razlog</label><select class="form-select" id="ow-h-reason" name="reason"><option value="">Svi razlozi</option></select></div>
                <div class="col-6 col-lg-2"><label class="form-label" for="ow-h-from">Od</label><input class="form-control" type="text" id="ow-h-from" name="from" placeholder="dd.mm.gggg" autocomplete="off"></div>
                <div class="col-6 col-lg-2"><label class="form-label" for="ow-h-to">Do</label><input class="form-control" type="text" id="ow-h-to" name="to" placeholder="dd.mm.gggg" autocomplete="off"></div>
                <div class="col-12 col-lg-auto d-flex gap-50 text-nowrap"><button type="submit" class="btn btn-primary">Prikaži</button><button type="reset" class="btn btn-outline-secondary">Očisti</button></div>
              </form>
              <div class="ow-summary" data-ow="holdup-summary"></div>
            </div>
            <div class="table-responsive">
              <table class="table ow-table mb-0">
                <thead><tr><th>Razlog</th><th>Napomena</th><th>RN</th><th>Operacija</th><th>Radnik</th><th>Mašina</th><th>Od</th><th>Do</th><th class="text-end">Trajanje</th></tr></thead>
                <tbody data-ow="holdups"><tr><td colspan="9" class="text-center text-muted">Učitavanje…</td></tr></tbody>
              </table>
            </div>
        </div>

        <div class="tab-pane fade" id="ow-tab-users" role="tabpanel" aria-labelledby="ow-tab-users-btn">
            <div class="card-body pb-0"><p class="ow-muted mb-1">Operater može evidentirati rad tek kad je povezan s Pantheon radnikom.</p></div>
            <div class="table-responsive">
              <table class="table ow-table mb-0">
                <thead><tr><th>Korisnik</th><th>Uloga</th><th>Pantheon radnik</th><th></th></tr></thead>
                <tbody data-ow="users"><tr><td colspan="4" class="text-center text-muted">Učitavanje…</td></tr></tbody>
              </table>
            </div>
        </div>

        <div class="tab-pane fade" id="ow-tab-machines" role="tabpanel" aria-labelledby="ow-tab-machines-btn">
            <div class="card-body">
              <p class="ow-muted">Jedna mašina po redu. Mašina nije obavezna pri početku rada. Uklonjena mašina ostaje na starim evidencijama.</p>
              <textarea class="form-control ow-machines mb-1" data-ow="machines"></textarea>
              <button type="button" class="btn btn-primary" data-ow="save-machines">Sačuvaj spisak</button>
            </div>
        </div>
      </div>
    </div>
  </div>
</section>
@endsection

@section('page-script')
<script src="{{ asset('vendors/js/extensions/sweetalert2.all.min.js') }}"></script>
<script src="{{ asset('vendors/js/pickers/flatpickr/flatpickr.min.js') }}"></script>
<script>
  (function () {
    var page = document.querySelector('.ow-page');
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var q = function (name) { return page.querySelector('[data-ow="' + name + '"]'); };
    var state = null;

    function esc(v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[c]; }); }
    // Bez toLocaleString: neki preglednici nemaju bs-BA pa ispišu 2026-12-23.
    function time(iso) {
      if (!iso) return '';
      var d = new Date(iso), pad = function (n) { return String(n).padStart(2, '0'); };
      return pad(d.getDate()) + '.' + pad(d.getMonth() + 1) + '.' + d.getFullYear() + '. ' + pad(d.getHours()) + ':' + pad(d.getMinutes());
    }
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
      var countOpen = q('count-open');
      countOpen.textContent = state.open.length;
      countOpen.className = 'badge rounded-pill ms-25 ' + (state.open.length ? 'bg-light-success' : 'bg-light-secondary');
      var unlinked = state.users.filter(function (u) { return !u.worker; }).length;
      q('count-unlinked').textContent = unlinked;
      q('count-unlinked').hidden = unlinked === 0;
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

    // Historija zastoja (task 03).
    var holdupForm = q('holdup-filter');
    var datePickers = window.flatpickr ? ['from', 'to'].map(function (name) {
      return flatpickr(holdupForm.elements[name], {
        dateFormat: 'Y-m-d', altInput: true, altFormat: 'd.m.Y.', disableMobile: true,
        locale: {
          firstDayOfWeek: 1,
          weekdays: { shorthand: ['Ned', 'Pon', 'Uto', 'Sri', 'Čet', 'Pet', 'Sub'], longhand: ['Nedjelja', 'Ponedjeljak', 'Utorak', 'Srijeda', 'Četvrtak', 'Petak', 'Subota'] },
          months: { shorthand: ['Jan', 'Feb', 'Mar', 'Apr', 'Maj', 'Jun', 'Jul', 'Avg', 'Sep', 'Okt', 'Nov', 'Dec'], longhand: ['Januar', 'Februar', 'Mart', 'April', 'Maj', 'Juni', 'Juli', 'August', 'Septembar', 'Oktobar', 'Novembar', 'Decembar'] }
        }
      });
    }) : [];
    // „46 h 11 min”, a kratko trajanje „1,2 min”. Bez toLocaleString: neki preglednici nemaju bs-BA.
    function duration(value) {
      var minutes = Math.max(0, Number(value) || 0);
      if (minutes < 10) return String(Math.round(minutes * 10) / 10).replace('.', ',') + ' min';
      var whole = Math.round(minutes), hours = Math.floor(whole / 60);
      return (hours ? hours + ' h ' : '') + (whole % 60 || !hours ? (whole % 60) + ' min' : '');
    }
    function stat(title, minutes, count, total) {
      var one = count % 10 === 1 && count % 100 !== 11;
      return '<div class="ow-stat' + (total ? ' is-total' : '') + '"><i class="fa fa-' + (total ? 'clock-o' : 'pause') + '" aria-hidden="true"></i><div><span>' + esc(title) + '</span><strong>' + duration(minutes) + '</strong><small>'
        + count + (one ? ' zastoj' : ' zastoja') + '</small></div></div>';
    }
    function loadHoldups() {
      var params = new URLSearchParams();
      new FormData(holdupForm).forEach(function (value, key) { if (String(value).trim() !== '') params.append(key, String(value).trim()); });
      return fetch(page.getAttribute('data-holdups-url') + '?' + params.toString(), { headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json().then(function (b) { if (!r.ok) throw new Error(b.message || 'Historija nije učitana.'); return b.data; }); })
        .then(function (data) {
          var select = holdupForm.querySelector('[name="reason"]');
          var selected = select.value;
          select.innerHTML = '<option value="">Svi razlozi</option>' + data.reasons.map(function (name) {
            return '<option' + (name === selected ? ' selected' : '') + '>' + esc(name) + '</option>';
          }).join('');
          q('holdup-summary').innerHTML = data.total
            ? stat('Ukupno', data.total_minutes, data.total, true)
              + data.summary.map(function (row) { return stat(row.reason_name, row.minutes, row.count, false); }).join('')
            : '';
          q('holdups').innerHTML = data.rows.length ? data.rows.map(function (h) {
            return '<tr><td>' + esc(h.reason_name) + '</td>'
              + '<td class="ow-wrap">' + esc(h.note || '—') + '</td>'
              + '<td><a href="{{ url('app/invoice/preview') }}/' + encodeURIComponent(h.work_order_id) + '">' + esc(h.work_order_number) + '</a></td>'
              + '<td class="ow-wrap">' + esc(h.operation_code) + ' ' + esc(h.operation_name) + (h.position ? ' <span class="ow-muted">poz. ' + esc(h.position) + '</span>' : '') + '</td>'
              + '<td>' + esc(h.worker) + '</td>'
              + '<td>' + esc(h.machine || '—') + '</td>'
              + '<td>' + esc(time(h.started_at)) + '</td>'
              + '<td>' + (h.open ? '<span class="badge bg-light-warning">u toku</span>' : esc(time(h.ended_at))) + '</td>'
              + '<td class="text-end">' + duration(h.minutes) + '</td></tr>';
          }).join('') + (data.total > data.rows.length ? '<tr><td colspan="9" class="text-center ow-muted">Prikazano ' + data.rows.length + ' od ' + data.total + '. Suzite filter.</td></tr>' : '')
            : '<tr><td colspan="9" class="text-center text-muted">Nema zastoja za odabrani filter.</td></tr>';
        })
        .catch(function (e) { q('holdups').innerHTML = '<tr><td colspan="9" class="text-center text-danger">' + esc(e.message) + '</td></tr>'; });
    }
    holdupForm.addEventListener('submit', function (event) { event.preventDefault(); loadHoldups(); });
    holdupForm.addEventListener('reset', function () { datePickers.forEach(function (picker) { picker.clear(); }); setTimeout(loadHoldups, 0); });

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
      } else if (t.getAttribute('data-ow') === 'refresh') { load(); loadHoldups(); }
    });

    // Odabrani tab se pamti u adresi (#zastoji), pa osvježavanje i link vode na isti tab.
    var tabHashes = { open: 'otvoreni', recent: 'zavrseni', holdups: 'zastoji', users: 'operateri', machines: 'masine' };
    page.querySelectorAll('[data-ow-tab]').forEach(function (button) {
      button.addEventListener('shown.bs.tab', function () {
        history.replaceState(null, '', '#' + tabHashes[button.getAttribute('data-ow-tab')]);
      });
    });
    var initialTab = Object.keys(tabHashes).filter(function (name) { return '#' + tabHashes[name] === window.location.hash; })[0];
    if (initialTab && initialTab !== 'open') {
      var initialButton = page.querySelector('[data-ow-tab="' + initialTab + '"]');
      if (!initialButton.closest('li').hidden && window.bootstrap && bootstrap.Tab) bootstrap.Tab.getOrCreateInstance(initialButton).show();
    }

    load();
    loadHoldups();
  })();
</script>
@endsection
