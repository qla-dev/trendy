{{-- FAZA 3, task 04 i 05: proizvodna kontrola (Zadovoljava / Dorada / Škart), dorada i ponovna kontrola. --}}
<div class="wo-quality-panel mb-2" id="wo-quality-panel"
     data-state-url="{{ $qualityUrl }}"
     data-inspect-url="{{ route('app-invoice-quality-inspect', ['id' => $qualityWorkOrderId]) }}">
  <div class="d-flex justify-content-between align-items-start gap-1 mb-1">
    <div>
      <div class="wo-quality-title">Kontrola kvaliteta</div>
      <div class="text-muted small" data-role="checkpoint">Učitavanje…</div>
    </div>
  </div>

  <div class="wo-quality-stats" data-role="stats"></div>

  <form class="wo-quality-form mt-1" data-role="form" hidden novalidate>
    <div class="row g-1">
      <div class="col-6 col-md-3">
        <label class="form-label mb-25" for="wo-quality-inspected">Pregledano (kom)</label>
        <input class="form-control" id="wo-quality-inspected" name="inspected" inputmode="decimal" autocomplete="off">
      </div>
      <div class="col-12 col-md-9">
        <span class="form-label d-block mb-25">Ishod</span>
        <div class="btn-group flex-wrap wo-quality-modes" role="group" aria-label="Ishod pregleda">
          <button type="button" class="btn btn-outline-success" data-mode="accepted">Sve zadovoljava</button>
          <button type="button" class="btn btn-outline-warning" data-mode="repair">Sve dorada</button>
          <button type="button" class="btn btn-outline-danger" data-mode="scrap">Sve škart</button>
          <button type="button" class="btn btn-outline-secondary" data-mode="split">Raspodjela</button>
        </div>
      </div>
    </div>
    <div class="row g-1 mt-25" data-role="split" hidden>
      <div class="col-4">
        <label class="form-label mb-25" for="wo-quality-accepted">Zadovoljava</label>
        <input class="form-control" id="wo-quality-accepted" name="accepted" inputmode="decimal" autocomplete="off">
      </div>
      <div class="col-4">
        <label class="form-label mb-25" for="wo-quality-repair">Dorada</label>
        <input class="form-control" id="wo-quality-repair" name="repair" inputmode="decimal" autocomplete="off">
      </div>
      <div class="col-4">
        <label class="form-label mb-25" for="wo-quality-scrap">Škart</label>
        <input class="form-control" id="wo-quality-scrap" name="scrap" inputmode="decimal" autocomplete="off">
      </div>
    </div>
    <div class="row g-1 mt-25" data-role="repair-wrap" hidden>
      <div class="col-12 col-md-5">
        <label class="form-label mb-25" for="wo-quality-repair-op">Operacija koju treba ponoviti</label>
        <select class="form-select" id="wo-quality-repair-op" name="repair_item_qid"></select>
      </div>
      <div class="col-12 col-md-7">
        <label class="form-label mb-25" for="wo-quality-repair-reason">Razlog dorade</label>
        <input class="form-control" id="wo-quality-repair-reason" name="repair_reason" maxlength="500" autocomplete="off" placeholder="npr. ogrebotina na površini">
      </div>
    </div>
    <div class="row g-1 mt-25" data-role="scrap-wrap" hidden>
      <div class="col-12">
        <label class="form-label mb-25" for="wo-quality-scrap-reason">Razlog škarta</label>
        <input class="form-control" id="wo-quality-scrap-reason" name="scrap_reason" maxlength="500" autocomplete="off" placeholder="npr. pogrešna dimenzija, pukotina">
      </div>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-1 mt-1">
      <button type="submit" class="btn btn-primary">Sačuvaj nalaz</button>
      <span class="small text-muted" data-role="sum"></span>
    </div>
  </form>

  <div class="mt-1" data-role="repairs"></div>
  <div class="mt-1" data-role="materials"></div>
  <div class="mt-1" data-role="findings"></div>
</div>

<style>
  .wo-quality-panel { border: 1px solid rgba(40, 199, 111, .3); border-radius: .5rem; padding: 1rem; background: rgba(40, 199, 111, .03); }
  .wo-quality-title { font-weight: 600; font-size: 1.05rem; }
  .wo-quality-stats { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .5rem; }
  .wo-quality-stat { border: 1px solid rgba(34, 41, 47, .08); border-radius: .375rem; padding: .4rem .6rem; background: #fff; }
  .wo-quality-stat span { display: block; font-size: .75rem; color: #6e6b7b; }
  .wo-quality-stat strong { font-size: 1.1rem; }
  .wo-quality-modes .btn.active { color: #fff; }
  .wo-quality-panel table { font-size: .875rem; }
  @media (min-width: 768px) { .wo-quality-stats { grid-template-columns: repeat(6, minmax(0, 1fr)); } }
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
    var mode = 'accepted';
    var busy = false;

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
      if (window.Swal) return Swal.fire({ icon: icon, text: text });
      window.alert(text);
      return Promise.resolve({});
    }
    function opOptions(selected) {
      return (state.operations || []).map(function (op) {
        return '<option value="' + op.item_qid + '"' + (String(op.item_qid) === String(selected) ? ' selected' : '') + '>'
          + esc((op.position ? op.position + ' · ' : '') + op.code + ' ' + op.name) + '</option>';
      }).join('');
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

      var canFirstPass = state.can_inspect && num(s.remaining) > 0;
      form.hidden = !canFirstPass;
      if (canFirstPass) {
        var inspected = form.elements.inspected;
        if (!inspected.value || num(inspected.value) > num(s.remaining)) inspected.value = qty(s.remaining).replace(/\./g, '');
        form.elements.repair_item_qid.innerHTML = opOptions(form.elements.repair_item_qid.value);
        applyMode();
      }

      el('repairs').innerHTML = renderRepairs();
      el('materials').innerHTML = renderMaterials();
      el('findings').innerHTML = renderFindings();
    }

    function renderRepairs() {
      var repairs = state.repairs || [];
      if (!repairs.length) return '';
      return '<h6 class="mb-50">Dorada</h6><div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr>'
        + '<th>Operacija</th><th class="text-end">Kom</th><th>Razlog</th><th>Status</th><th>Rad i trošak</th><th></th></tr></thead><tbody>'
        + repairs.map(function (repair) {
          var statusKey = repair.status === 'open' && repair.repair_intervals > 0 ? 'in_work' : repair.status;
          var status = REPAIR_STATUS[statusKey] || [statusKey, 'bg-light-secondary'];
          var work = 'Redovno ' + minutes(repair.regular_minutes) + ' (' + money(repair.regular_cost) + ')<br>'
            + '<strong>Dorada ' + minutes(repair.repair_minutes) + ' (' + money(repair.repair_cost) + ')</strong>'
            + (repair.repair_open ? ' <span class="badge bg-light-info">u toku</span>' : '')
            + (repair.price_per_minute != null ? '<br><small class="text-muted">Pantheon cijena minute ' + esc(num(repair.price_per_minute).toLocaleString('bs-BA', { maximumFractionDigits: 4 })) + ' KM</small>' : '');
          var action = state.can_inspect && repair.status === 'awaiting_inspection'
            ? '<button type="button" class="btn btn-sm btn-warning" data-reinspect="' + esc(repair.id) + '">Ponovna kontrola</button>'
            : '';
          return '<tr><td><strong>' + esc(repair.operation_code) + '</strong> ' + esc(repair.operation_name)
            + (repair.position ? ' <span class="text-muted">poz. ' + esc(repair.position) + '</span>' : '') + '</td>'
            + '<td class="text-end">' + esc(qty(repair.quantity)) + '</td>'
            + '<td>' + esc(repair.reason) + '<br><small class="text-muted">' + esc(when(repair.opened_at)) + ', ' + esc(repair.opened_by) + '</small></td>'
            + '<td><span class="badge ' + status[1] + '">' + esc(status[0]) + '</span></td>'
            + '<td>' + work + '</td><td class="text-end">' + action + '</td></tr>';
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

    function applyMode() {
      panel.querySelectorAll('[data-mode]').forEach(function (b) {
        var active = b.getAttribute('data-mode') === mode;
        b.classList.toggle('active', active);
        var color = { accepted: 'success', repair: 'warning', scrap: 'danger', split: 'secondary' }[b.getAttribute('data-mode')];
        b.classList.toggle('btn-' + color, active);
        b.classList.toggle('btn-outline-' + color, !active);
      });
      el('split').hidden = mode !== 'split';
      var values = outcome();
      el('repair-wrap').hidden = num(values.repair) <= 0;
      el('scrap-wrap').hidden = num(values.scrap) <= 0;
      var sum = num(values.accepted) + num(values.repair) + num(values.scrap);
      el('sum').textContent = mode === 'split'
        ? 'Zbir ' + qty(sum) + ' od ' + qty(form.elements.inspected.value) + (Math.abs(sum - num(form.elements.inspected.value)) > 1e-6 ? ' – zbir mora biti jednak pregledanoj količini.' : '')
        : '';
    }

    function outcome() {
      var inspected = form.elements.inspected.value;
      if (mode === 'split') {
        return { accepted: form.elements.accepted.value || '0', repair: form.elements.repair.value || '0', scrap: form.elements.scrap.value || '0' };
      }
      var values = { accepted: '0', repair: '0', scrap: '0' };
      values[mode] = inspected;
      return values;
    }

    function submit(payload) {
      if (busy) return Promise.resolve(false);
      busy = true;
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
        if (!res.ok) { notify('error', res.body.message || 'Nalaz nije sačuvan.'); return false; }
        notify('success', res.body.message);
        return load().then(function () { return true; });
      }).catch(function () {
        busy = false;
        notify('error', 'Veza sa serverom nije uspjela. Pokušajte ponovo.');
        return false;
      });
    }

    panel.addEventListener('click', function (event) {
      var modeButton = event.target.closest('[data-mode]');
      if (modeButton) {
        mode = modeButton.getAttribute('data-mode');
        if (mode === 'split' && !form.elements.accepted.value) form.elements.accepted.value = form.elements.inspected.value;
        applyMode();
        return;
      }
      var reinspect = event.target.closest('[data-reinspect]');
      if (reinspect) openReinspection(reinspect.getAttribute('data-reinspect'));
    });
    form.addEventListener('input', applyMode);
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      var values = outcome();
      var payload = Object.assign({
        inspected: form.elements.inspected.value,
        repair_reason: num(values.repair) > 0 ? form.elements.repair_reason.value : '',
        scrap_reason: num(values.scrap) > 0 ? form.elements.scrap_reason.value : '',
        repair_item_qid: num(values.repair) > 0 ? parseInt(form.elements.repair_item_qid.value, 10) || null : null
      }, values);
      submit(payload).then(function (saved) {
        if (!saved) return;
        form.reset();
        mode = 'accepted';
        render();
      });
    });

    function openReinspection(repairId) {
      var repair = (state.repairs || []).filter(function (r) { return r.id === repairId; })[0];
      if (!repair || !window.Swal) return;
      Swal.fire({
        title: 'Ponovna kontrola dorade',
        html: '<p class="mb-50">' + esc(repair.operation_code + ' ' + repair.operation_name) + ': <strong>' + esc(qty(repair.quantity)) + ' kom</strong></p>'
          + '<div class="row g-50 text-start"><div class="col-4"><label class="form-label">Zadovoljava</label><input id="wo-re-accepted" class="form-control" inputmode="decimal" value="' + esc(qty(repair.quantity)) + '"></div>'
          + '<div class="col-4"><label class="form-label">Dorada</label><input id="wo-re-repair" class="form-control" inputmode="decimal" value="0"></div>'
          + '<div class="col-4"><label class="form-label">Škart</label><input id="wo-re-scrap" class="form-control" inputmode="decimal" value="0"></div>'
          + '<div class="col-12" id="wo-re-repair-wrap" hidden><label class="form-label">Operacija za ponovnu doradu</label><select id="wo-re-op" class="form-select mb-50">' + opOptions(repair.item_qid) + '</select>'
          + '<label class="form-label">Razlog dorade</label><input id="wo-re-repair-reason" class="form-control" maxlength="500"></div>'
          + '<div class="col-12" id="wo-re-scrap-wrap" hidden><label class="form-label">Razlog škarta</label><input id="wo-re-scrap-reason" class="form-control" maxlength="500"></div></div>',
        showCancelButton: true, confirmButtonText: 'Sačuvaj nalaz', cancelButtonText: 'Odustani',
        didOpen: function (popup) {
          var toggle = function () {
            document.getElementById('wo-re-repair-wrap').hidden = num(document.getElementById('wo-re-repair').value) <= 0;
            document.getElementById('wo-re-scrap-wrap').hidden = num(document.getElementById('wo-re-scrap').value) <= 0;
          };
          popup.addEventListener('input', toggle);
          toggle();
        },
        preConfirm: function () {
          var values = {
            accepted: document.getElementById('wo-re-accepted').value || '0',
            repair: document.getElementById('wo-re-repair').value || '0',
            scrap: document.getElementById('wo-re-scrap').value || '0'
          };
          if (Math.abs(num(values.accepted) + num(values.repair) + num(values.scrap) - num(repair.quantity)) > 1e-6) {
            Swal.showValidationMessage('Zbir mora biti ' + qty(repair.quantity) + ' kom.');
            return false;
          }
          return Object.assign(values, {
            repair_id: repair.id,
            inspected: String(num(repair.quantity)),
            repair_reason: num(values.repair) > 0 ? document.getElementById('wo-re-repair-reason').value : '',
            scrap_reason: num(values.scrap) > 0 ? document.getElementById('wo-re-scrap-reason').value : '',
            repair_item_qid: num(values.repair) > 0 ? parseInt(document.getElementById('wo-re-op').value, 10) || null : null
          });
        }
      }).then(function (r) { if (r.isConfirmed) submit(r.value); });
    }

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
