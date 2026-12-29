<section id="export-plan" data-url="{{ route('app-export-plan-data') }}" data-packing-url="{{ route('app-export-plan-packing') }}" data-preview-url="{{ url('/app/invoice/preview') }}">
  <x-tables.page-heading title="Plan izvoza" class="production-plan-heading">
    @if($filterPreview)
      <x-slot:actions><div class="production-plan-heading-actions d-flex gap-50">
        <button type="button" class="btn btn-outline-secondary" id="ep-fullscreen" aria-label="Prikaz preko cijelog ekrana" aria-controls="ep-list" aria-expanded="false"><i data-feather="maximize"></i><span>Prikaz preko cijelog ekrana</span></button>
        <button type="button" class="btn btn-outline-secondary" id="ep-excel" data-bs-toggle="modal" data-bs-target="#ep-excel-modal" aria-label="Izvoz u Excel"><i data-feather="download"></i><span>Izvoz u Excel</span></button>
      </div></x-slot:actions>
    @endif
  </x-tables.page-heading>
  <form id="export-plan-filters" class="card app-list-filter">
    <div class="card-header app-list-filter-header">
      <h4 class="mb-0">Filter plana izvoza</h4>
      <div class="app-list-filter-actions">
        @unless($filterPreview)
          <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="collapse" data-bs-target="#ep-filter-fields" aria-controls="ep-filter-fields" aria-expanded="false"><i data-feather="filter" class="me-50"></i>Prikaži filtere</button>
          <button type="reset" class="btn btn-outline-danger btn-sm"><i data-feather="trash-2" class="me-50"></i>Obriši filter</button>
        @endunless
      </div>
    </div>
    @if($filterPreview)
      <x-filters.slider id="export-filter-popup" apply="#ep-apply" columns-toggle="ep-column-toggle" columns-panel="ep-columns" :columns-collapse="true" :groups="[
        ['Naručitelj', 'users', '#ep-customer'],
        ['Narudžba', 'shopping-cart', '#ep-order, #ep-document'],
        ['Radni nalog', 'clipboard', '#ep-rn'],
        ['Proizvod', 'package', '#ep-product'],
        ['Datumi', 'calendar', '#ep-from, #ep-to'],
        ['Status', 'check-square', '#ep-status, [name=late_only], [name=include_shipped]'],
        ['Izvođač zaštite', 'shield', '#ep-provider'],
        ['Grupisanje', 'layers', '#ep-group'],
      ]" />
    @endif
    <div class="collapse" id="ep-filter-fields"><div class="card-body"><div class="row g-2">
    <div class="col-md-3"><label for="ep-customer" class="form-label">Naručitelj</label><input id="ep-customer" name="customer" class="form-control" list="ep-customers"><datalist id="ep-customers">@foreach(($planConfig['otherCustomerOptions'] ?? []) as $option)<option value="{{ $option['code'] }}">{{ $option['label'] }}</option>@endforeach</datalist></div>
    <div class="col-md-3"><label for="ep-order" class="form-label">Narudžba</label><input id="ep-order" name="order" class="form-control"></div>
    <div class="col-md-3"><label for="ep-rn" class="form-label">Radni nalog</label><input id="ep-rn" name="rn" class="form-control"></div>
    <div class="col-md-3"><label for="ep-document" class="form-label">Dokument / broj narudžbe kupca</label><input id="ep-document" name="document" class="form-control"></div>
    <div class="col-md-3"><label for="ep-product" class="form-label">Proizvod</label><input id="ep-product" name="product" class="form-control"></div>
    @php($firstDeadline = \App\Services\Production\PantheonExportSource::FIRST_DELIVERY_DEADLINE)
    <div class="col-md-3"><x-filters.date label="Rok isporuke od" id="ep-from" name="date_from" aria-label="Rok isporuke od" :value="$firstDeadline" :data-min-date="$firstDeadline" /></div>
    <div class="col-md-3"><x-filters.date label="Rok isporuke do" id="ep-to" name="date_to" aria-label="Rok isporuke do" :data-min-date="$firstDeadline" /></div>
    <div class="col-md-3"><label for="ep-status" class="form-label">Status spremnosti</label><select id="ep-status" name="status" class="form-select"><option value="">Svi statusi</option><option value="waiting">Čeka spremnu količinu</option><option value="ready">Spremno za pakovanje</option><option value="packing">Pakovanje u toku</option><option value="ready_to_close">Spremno za zatvaranje</option><option value="closed">Pakovanje zatvoreno</option><option value="review">Potrebna provjera</option><option value="shipped">Otpremljeno</option></select></div>
    <div class="col-md-3"><label for="ep-provider" class="form-label">Izvođač zaštite</label><select id="ep-provider" name="provider" class="form-select"><option value="">Svi izvođači</option></select></div>
    <div class="col-md-3"><label for="ep-group" class="form-label">Grupiši</label><select id="ep-group" name="group" class="form-select"><option value="none">Bez grupisanja</option><option value="customer">Po kupcu</option><option value="deadline">Po roku isporuke</option><option value="order">Po narudžbi</option></select></div>
    <div class="col-md-3 d-flex flex-column justify-content-end"><label class="form-check"><input name="late_only" type="checkbox" class="form-check-input" value="1"> Samo pozicije koje kasne</label><label class="form-check"><input name="include_shipped" type="checkbox" class="form-check-input" value="1"> Uključi potpuno otpremljene</label></div>
    <div class="col-md-3 d-flex align-items-end"><button id="ep-apply" class="btn btn-primary w-100" type="submit"><i data-feather="filter" class="me-50"></i>Primijeni filtere</button></div>
    </div></div></div>
    @if($filterPreview)<div class="collapse plan-columns-popup" id="ep-columns">
      <div>
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-1 mb-1"><h5 class="mb-0">Prikazane kolone</h5><button type="button" class="btn btn-outline-secondary btn-sm" id="ep-show-columns">Prikaži sve</button></div>
        <div id="ep-column-options" class="production-plan-column-options"></div>
      </div>
    </div>@endif
  </form>
  <div id="ep-feedback" role="status" aria-live="polite"></div>
  <div id="ep-pending"></div>
  @include('content.apps.production.plan-refresh-status', ['timestampId' => 'ep-refreshed-at'])
  <div class="card invoice-list-wrapper" id="ep-list">
    <div class="production-plan-fullscreen-toolbar"><button type="button" class="btn btn-outline-secondary btn-sm" id="ep-exit-fullscreen"><i data-feather="minimize" class="me-50"></i>Vrati prikaz</button></div>
    <div class="app-list-controls d-flex flex-wrap justify-content-between align-items-center gap-1">
      <div class="dataTables_wrapper">
        <div class="dataTables_length">
          <label for="ep-per-page" class="my-0">
            Prikaži
            <select id="ep-per-page" class="form-select" aria-label="Broj redova po stranici">
              <option value="10">10</option>
              <option value="25">25</option>
              <option value="50">50</option>
            </select>
            redova
          </label>
        </div>
      </div>
      <label for="ep-search" class="d-flex flex-wrap flex-sm-nowrap align-items-center gap-50 mb-0">
        <span>Brza pretraga po proizvodu, šifri, kupcu ili narudžbi</span>
        <input id="ep-search" class="form-control w-auto" type="search" maxlength="100" placeholder="Pretraži...">
      </label>
    </div>
    <div class="ep-table-region production-plan-table-overlay-host">
      <div id="ep-results" aria-busy="true"></div>
      <div id="ep-loading" class="production-plan-table-loading-overlay is-visible" role="status">
        <div class="production-plan-table-loading-overlay-content">
          <span class="spinner-border production-plan-table-loading-spinner" aria-hidden="true"></span>
          <span class="production-plan-table-loading-message">Učitavanje plana izvoza...</span>
        </div>
      </div>
    </div>
    <div class="app-list-pagination">
      <span id="ep-page" role="status"></span>
      <nav aria-label="Stranice plana izvoza">
        <ul class="pagination" id="ep-pagination"></ul>
      </nav>
    </div>
  </div>
</section>
@if($filterPreview)
<div class="modal fade" id="ep-excel-modal" tabindex="-1" aria-labelledby="ep-excel-title" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <div class="modal-header bg-transparent"><h5 class="modal-title" id="ep-excel-title"><i data-feather="download" class="me-50"></i>Izvoz plana izvoza</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button></div>
    <div class="modal-body pt-0">
      <label class="form-label d-block mb-50">Obuhvat izvoza</label>
      <div class="form-check mb-75"><input class="form-check-input" type="radio" name="ep-export-scope" id="ep-export-filtered" value="filtered" checked><label class="form-check-label" for="ep-export-filtered">Izvezi s trenutnim filterima</label></div>
      <div class="form-check mb-2"><input class="form-check-input" type="radio" name="ep-export-scope" id="ep-export-all" value="all"><label class="form-check-label" for="ep-export-all">Izvezi kompletan plan</label></div>
      <hr><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="ep-export-summary" checked><label class="form-check-label" for="ep-export-summary">Uključi sažetak filtera u dokument</label></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Odustani</button><button type="button" class="btn btn-primary" id="ep-download" data-url="{{ route('app-export-plan-excel') }}"><i data-feather="download" class="me-50"></i>Preuzmi Excel</button></div>
  </div></div>
</div>
@endif
<div class="modal fade" id="ep-packing-modal" tabindex="-1" aria-labelledby="ep-packing-title" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><h5 id="ep-packing-title" class="modal-title">Pakovanje pozicije</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button></div><div class="modal-body"><div id="ep-packing-feedback" role="status" aria-live="polite"></div><form id="ep-packing-form"></form></div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Odustani</button><button type="submit" form="ep-packing-form" class="btn btn-primary" id="ep-packing-save">Sačuvaj</button></div></div></div></div>
<style>
  #ep-list.is-fullscreen { position: fixed; inset: 0; z-index: 1040; margin: 0; border-radius: 0; overflow: auto; }
  #ep-list.is-fullscreen .production-plan-fullscreen-toolbar { display: block; padding: 1rem; }
  #ep-list.is-fullscreen > .app-list-controls { display: none !important; }
  #export-plan, #ep-results { min-width: 0; max-width: 100%; }
  .ep-table-region:has(#ep-loading.is-visible) { min-height: 220px; }
  #ep-per-page {
    cursor: pointer;
    width: 5rem;
    margin: 0 .5rem;
    font-size: 1rem;
    line-height: 1.45;
    padding: .571rem 1.8rem .571rem 1rem;
  }
  #ep-results .table-responsive { width: 100%; }
  #ep-results .invoice-list-table { width: 100%; min-width: 1500px; table-layout: fixed; }
  #ep-results .invoice-list-table.has-hidden-columns { min-width: min(100%, 900px); table-layout: auto; }
  #ep-results .invoice-list-table thead th {
    white-space: normal;
    overflow-wrap: normal;
    word-break: normal;
  }
  #ep-results th:nth-child(1) { width: 14%; }
  #ep-results th:nth-child(9) { width: 11%; }
  #ep-results th:nth-child(3) { width: 7%; }
  #ep-results th:nth-child(4), #ep-results th:nth-child(7) { width: 8%; }
  #ep-results th:nth-child(5), #ep-results th:nth-child(6) { width: 9%; }
  #ep-results th:nth-child(8) { width: 10%; }
  #ep-results .invoice-list-table tbody tr:hover > * { background-color: #f8f8fc; }
  #ep-results .ep-cell-lines :is(span, small) {
    display: block;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
  #ep-results .wo-invoice-list-action-col {
    position: sticky;
    right: 0;
    z-index: 2;
    width: 154px;
    border-left: 1px solid #ebe9f1;
    background-color: #fff;
    text-align: center;
    white-space: nowrap;
  }
  #ep-results .ep-action-buttons { display: flex; justify-content: center; gap: .5rem; }
  #ep-results thead .wo-invoice-list-action-col { z-index: 3; background-color: #f3f2f7; }
  :is(.dark-layout, .semi-dark-layout) #ep-results .wo-invoice-list-action-col { background-color: #283046; border-left-color: rgba(184, 190, 220, .22); }
  :is(.dark-layout, .semi-dark-layout) #ep-results thead .wo-invoice-list-action-col { background-color: #2f3854; }
  :is(.dark-layout, .semi-dark-layout) #ep-results .invoice-list-table tbody tr:hover > * { background-color: #36405a; }
  #ep-results .ep-action-tooltip > :disabled { pointer-events: none; }
  #ep-results .ep-status-button {
    padding: 0;
    border: 0;
    background: transparent;
    color: inherit;
    font: inherit;
    line-height: 16px;
    text-align: left;
    text-decoration: underline dotted;
    text-underline-offset: .2em;
  }
  .ep-status-tooltip .tooltip-inner {
    max-width: min(24rem, calc(100vw - 2rem));
    text-align: left;
    white-space: pre-line;
  }
  .ep-history-popover { max-width: min(24rem, calc(100vw - 2rem)); }
  .ep-history-popover .popover-body { max-height: min(20rem, 50vh); overflow: auto; }
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
  const root = document.getElementById('export-plan'), filters = document.getElementById('export-plan-filters'), results = document.getElementById('ep-results');
  const loading = document.getElementById('ep-loading');
  const search = document.getElementById('ep-search'), pageSize = document.getElementById('ep-per-page');
  const fullscreen = document.getElementById('ep-fullscreen');
  if (fullscreen) {
    const list = document.getElementById('ep-list');
    const exit = document.getElementById('ep-exit-fullscreen');
    let placeholder, ownsFullscreen = false;
    function restore() {
      if (!placeholder) return;
      placeholder.replaceWith(list);
      placeholder = null;
      list.classList.remove('is-fullscreen');
      document.body.classList.remove('production-plan-fullscreen');
      fullscreen.setAttribute('aria-expanded', 'false');
      if (ownsFullscreen && document.fullscreenElement) document.exitFullscreen().catch(() => {});
      ownsFullscreen = false;
      fullscreen.focus();
    }
    fullscreen.addEventListener('click', () => {
      placeholder = document.createComment('export-plan-list');
      list.before(placeholder);
      document.body.append(list);
      list.classList.add('is-fullscreen');
      document.body.classList.add('production-plan-fullscreen');
      fullscreen.setAttribute('aria-expanded', 'true');
      if (!document.fullscreenElement && document.documentElement.requestFullscreen) {
        document.documentElement.requestFullscreen().then(() => { ownsFullscreen = true; }).catch(() => {});
      }
      exit.focus();
    });
    exit.addEventListener('click', restore);
    document.addEventListener('fullscreenchange', () => { if (ownsFullscreen && !document.fullscreenElement) restore(); });
    document.addEventListener('keydown', event => { if (event.key === 'Escape') restore(); });
    document.getElementById('ep-download').addEventListener('click', event => {
      const scope = document.querySelector('[name="ep-export-scope"]:checked').value;
      const params = scope === 'filtered' ? new URLSearchParams(new FormData(filters)) : new URLSearchParams();
      if (scope === 'filtered' && search.value.trim()) params.set('search', search.value.trim());
      params.set('scope', scope);
      params.set('include_filter_summary', document.getElementById('ep-export-summary').checked ? '1' : '0');
      const link = document.createElement('a');
      link.href = event.currentTarget.dataset.url + '?' + params;
      link.download = '';
      link.click();
      bootstrap.Modal.getInstance(document.getElementById('ep-excel-modal'))?.hide();
    });
  }
  const modalElement = document.getElementById('ep-packing-modal'), form = document.getElementById('ep-packing-form'), save = document.getElementById('ep-packing-save');
  let data = null, selected = null, action = '', page = 1, busy = false, generation = 0;
  let searchTimer, lastSearch = '';
  let activeStatus = null;
  let activeHistory = null;
  const labels = {waiting:'Čeka spremnu količinu', ready:'Spremno za pakovanje', packing:'Pakovanje u toku', ready_to_close:'Spremno za zatvaranje', closed:'Pakovanje zatvoreno', shipped:'Otpremljeno', review:'Potrebna provjera'};
  const columns = ['Narudžba / pozicija', 'Naručitelj / proizvod', 'Traženo', 'Spremno ukupno', 'Zapakovano', 'Otpremljeno', 'Broj paketa', 'Rok isporuke', 'Status / razlog', 'Akcije'];
  const columnOptions = document.getElementById('ep-column-options');
  const columnPreferencesKey = 'export-plan-hidden-columns:{{ auth()->id() }}';
  let hiddenColumns = new Set();
  if (columnOptions) {
    try {
      hiddenColumns = new Set(JSON.parse(localStorage.getItem(columnPreferencesKey) || '[]').filter(index => Number.isInteger(index) && index > 0 && index < columns.length - 1));
    } catch (_) {}
  }
  const q = v => String(v ?? '').replace(/(\.\d*?)0+$/, '$1').replace(/\.$/, '').replace('.', ',');
  const date = v => v ? v.split('-').reverse().join('.') : 'Rok nije potvrđen';
  const audit = v => v.name + ' · ' + new Date(v.at).toLocaleString('hr-HR', {timeZone:'Europe/Sarajevo'});
  const el = (tag, text, cls) => {const n = document.createElement(tag); if (text != null) n.textContent = text; if (cls) n.className = cls; return n;};
  function applyColumns() {
    const table = results.querySelector('table');
    if (!table) return;
    table.classList.toggle('has-hidden-columns', hiddenColumns.size > 0);
    for (const row of table.rows) {
      if (row.classList.contains('ep-group')) {
        row.cells[0].colSpan = columns.length - hiddenColumns.size;
      } else {
        Array.from(row.cells).forEach((cell, index) => { cell.hidden = hiddenColumns.has(index); });
      }
    }
  }
  function saveColumns() {
    try { localStorage.setItem(columnPreferencesKey, JSON.stringify([...hiddenColumns])); } catch (_) {}
    applyColumns();
  }
  if (columnOptions) columns.slice(1, -1).forEach((column, offset) => {
    const index = offset + 1;
    const label = el('label', null, 'form-check');
    const input = el('input', null, 'form-check-input');
    input.type = 'checkbox';
    input.checked = !hiddenColumns.has(index);
    input.addEventListener('change', () => {
      if (input.checked) hiddenColumns.delete(index);
      else hiddenColumns.add(index);
      saveColumns();
    });
    label.append(input, el('span', column, 'form-check-label'));
    columnOptions.append(label);
  });
  document.getElementById('ep-show-columns')?.addEventListener('click', () => {
    hiddenColumns.clear();
    columnOptions.querySelectorAll('input').forEach(input => { input.checked = true; });
    saveColumns();
  });
  function message(id, text, error) { const box = document.getElementById(id); box.textContent = text; box.className = text ? 'border rounded p-1 mb-1 ' + (error ? 'text-danger' : 'text-info') : ''; }
  function pendingPrefix() { return 'ep-packing:' + data.request_namespace + ':' + data.actor_id + ':'; }
  function pendingButtons() {
    const box = document.getElementById('ep-pending'); box.replaceChildren(); if (!data?.can_pack) return;
    try { for (let i=0;i<sessionStorage.length;i++) { const key = sessionStorage.key(i); if (!key.startsWith(pendingPrefix())) continue; const saved = JSON.parse(sessionStorage.getItem(key)); if (!saved?.payload) continue;
      const button = el('button', 'Ponovi nepotvrđeni zahtjev: ' + saved.payload.order_key + ' / ' + saved.payload.position, 'btn btn-outline-warning mb-1'); button.type = 'button'; button.onclick = () => send(saved.payload, key); box.append(button);
    }} catch (_) {}
  }
  async function load() {
    clearTimeout(searchTimer);
    const term = search.value.trim();
    if (term !== lastSearch) page = 1;
    lastSearch = term;
    const current = ++generation;
    const params = new URLSearchParams(new FormData(filters));
    params.set('page', page);
    params.set('per_page', pageSize.value);
    if (term) params.set('search', term);
    message('ep-feedback', '');
    results.setAttribute('aria-busy', 'true');
    loading.classList.add('is-visible');
    try { const r = await fetch(root.dataset.url + '?' + params, {headers:{Accept:'application/json'}}), body = await r.json(); if (!r.ok) throw new Error(body.message || 'Pregled nije dostupan.'); if (generation !== current) return;
      data = body.data; page = data.page; const picker = document.getElementById('ep-provider'), chosen = picker.value; picker.replaceChildren(el('option','Svi izvođači')); picker.firstChild.value = '';
      data.providers.forEach(p => {const o=el('option', p.name || p.code); o.value=p.id; picker.append(o);}); picker.value=chosen;
      render();
      const refreshedAt = document.getElementById('ep-refreshed-at');
      const now = new Date();
      refreshedAt.dateTime = now.toISOString();
      refreshedAt.textContent = now.toLocaleString('bs-BA', {timeZone:'Europe/Sarajevo'});
      pendingButtons(); message('ep-feedback', ''); return true;
    } catch (e) { if (current === generation) message('ep-feedback', e.message, true); return false; }
    finally {
      if (current === generation) {
        results.setAttribute('aria-busy', 'false');
        loading.classList.remove('is-visible');
      }
    }
  }
  function iconButton(label, icon) {
    const tone = { package: 'primary', 'check-circle': 'success', clock: 'info' };
    const trigger = el('button', null, 'btn btn-sm app-table-action-btn app-table-action-btn--' + tone[icon]);
    trigger.type = 'button';
    trigger.setAttribute('aria-label', label);
    trigger.innerHTML = feather.icons[icon].toSvg({ 'aria-hidden': 'true' });
    return trigger;
  }
  function actionTooltip(button, label = button.getAttribute('aria-label')) {
    const wrapper = el('span', null, 'd-inline-flex ep-action-tooltip');
    wrapper.title = label;
    if (button.disabled) wrapper.tabIndex = 0;
    wrapper.append(button);
    return wrapper;
  }
  function closeStatus() {
    if (!activeStatus) return;
    activeStatus.tooltip.hide();
    activeStatus.tooltip.dispose();
    activeStatus = null;
  }
  function closeHistory(restoreFocus = false) {
    if (!activeHistory) return;
    const { trigger, popover } = activeHistory;
    activeHistory = null;
    popover.hide();
    popover.dispose();
    trigger.setAttribute('aria-expanded', 'false');
    trigger.removeAttribute('aria-controls');
    if (restoreFocus) trigger.focus();
  }
  function historyButton(row) {
    const detail = el('div');
    row.work_orders.forEach(w => {
      const block = el('div', null, 'mb-50');
      const link = el('a', w.number);
      link.href = root.dataset.previewUrl + '/' + encodeURIComponent(w.key);
      block.append(link, el('small', ' · RN status ' + w.status + ' · Spremno ' + q(w.ready_quantity) + ' · Slobodno ' + q(w.available_quantity), 'd-block'));
      if (w.hold_reason) block.append(el('small', w.hold_reason, 'd-block text-warning'));
      detail.append(block);
    });
    row.events.forEach(e => detail.append(el('small', 'Zapakovano ' + q(e.quantity) + ' · ' + audit(e) + (e.note ? ' · ' + e.note : ''), 'd-block')));
    row.closures.forEach(e => detail.append(el('small', 'Potvrda zatvaranja ' + q(e.required_quantity) + ' · ' + audit(e), 'd-block')));
    if (row.providers.length) detail.append(el('small', 'Zaštita: ' + row.providers.map(p => p.name || p.code).join(', '), 'd-block'));
    if (!detail.childElementCount) detail.textContent = 'Nema povezanih RN-ova ni historije pakovanja.';
    const trigger = iconButton('RN-ovi i historija', 'clock');
    trigger.setAttribute('aria-expanded', 'false');
    trigger.setAttribute('aria-haspopup', 'dialog');
    trigger.addEventListener('click', event => {
      if (activeHistory?.trigger === trigger) {
        closeHistory();
        return;
      }
      closeHistory();
      closeStatus();
      bootstrap.Tooltip.getInstance(trigger.parentElement)?.hide();
      const popover = new bootstrap.Popover(trigger, {
        content: detail, html: true, trigger: 'manual', container: 'body',
        placement: 'left', customClass: 'ep-history-popover', animation: false
      });
      popover.show();
      const tip = document.getElementById(trigger.getAttribute('aria-describedby'));
      if (!tip) { popover.dispose(); return; }
      tip.setAttribute('role', 'dialog');
      tip.setAttribute('aria-label', trigger.getAttribute('aria-label'));
      trigger.removeAttribute('aria-describedby');
      trigger.setAttribute('aria-controls', tip.id);
      trigger.setAttribute('aria-expanded', 'true');
      activeHistory = { trigger, popover, tip };
      if (event.detail === 0) tip.querySelector('a')?.focus();
    });
    return trigger;
  }
  function statusButton(row) {
    const label = labels[row.status];
    const reason = [row.waiting_reason, row.closed_by ? 'Potvrdio: ' + audit(row.closed_by) : ''].filter(Boolean).join('\n');
    if (!reason) return el('strong', label);
    const trigger = el('button', label, 'ep-status-button');
    trigger.type = 'button';
    trigger.onclick = () => {
      const wasOpen = activeStatus?.trigger === trigger;
      closeStatus();
      if (wasOpen) return;
      closeHistory();
      const tooltip = new bootstrap.Tooltip(trigger, {
        title: reason, trigger: 'manual', container: 'body', placement: 'top',
        customClass: 'ep-status-tooltip', animation: false
      });
      activeStatus = { trigger, tooltip };
      tooltip.show();
    };
    return trigger;
  }
  document.addEventListener('click', event => {
    if (activeStatus && !activeStatus.trigger.contains(event.target)) closeStatus();
    if (activeHistory && !activeHistory.trigger.contains(event.target) && !activeHistory.tip.contains(event.target)) closeHistory();
  });
  document.addEventListener('keydown', event => {
    if (event.key !== 'Escape') return;
    closeStatus();
    closeHistory(activeHistory?.tip.contains(document.activeElement));
  });
  function render() {
    closeStatus();
    closeHistory();
    results.replaceChildren(); const wrap=el('div',null,'table-responsive'), table=el('table',null,'invoice-list-table table app-list-table mb-0'), head=el('thead'), hr=el('tr');
    columns.forEach(v=>hr.append(el('th',v))); hr.lastElementChild.classList.add('wo-invoice-list-action-col'); head.append(hr); const body=el('tbody'); let previous=null;
    for (const row of data.rows) {
      const group = data.group === 'customer' ? row.customer : data.group === 'deadline' ? date(row.deadline) : data.group === 'order' ? row.order_number : null;
      if (group !== null && group !== previous) {const tr=el('tr',null,'ep-group'), th=el('th',group); th.colSpan=10; th.scope='colgroup'; tr.append(th); body.append(tr); previous=group;}
      const tr=el('tr'); tr.dataset.position=row.reference;
      const identity=el('td',null,'ep-cell-lines');
      const orderPosition=el('span',row.order_number+' / '+row.position,'app-table-order-number text-nowrap');
      orderPosition.title=orderPosition.textContent;
      identity.append(orderPosition);
      const documentNumber=el('small',row.customer_document,'text-muted'); documentNumber.title=row.customer_document; identity.append(documentNumber);
      const product=el('td',null,'ep-cell-lines');
      const customerName=el('span',row.customer); customerName.title=row.customer;
      const productName=el('small',row.code+' · '+row.name); productName.title=productName.textContent; product.append(customerName,productName);
      tr.append(identity,product,el('td',q(row.required_quantity)+' '+row.unit),el('td',q(row.ready_quantity)),el('td',q(row.packed_quantity)),el('td',q(row.dispatched_quantity)),el('td',q(row.native_package_quantity)));
      const deadline=el('td',date(row.deadline),'ep-cell-lines'); if(row.late) deadline.append(el('small','Kasni '+row.late_days+' dana','text-danger fw-bold')); tr.append(deadline);
      const status=el('td'); status.append(statusButton(row));
      tr.append(status);
      const actions = el('td', null, 'wo-invoice-list-action-col');
      const controls = el('div', null, 'ep-action-buttons');
      if (data.can_pack && !row.packing_closed && !row.holds.length && Number(row.available_quantity) > 0 && Number(row.remaining_quantity) > 0) {
        const pack = iconButton('Evidentiraj pakovanje', 'package');
        pack.onclick = () => open(row, 'pack');
        pack.title = pack.getAttribute('aria-label');
        controls.append(pack);
      }
      if (data.can_pack) {
        const close = iconButton('Zatvori poziciju', 'check-circle');
        close.disabled = !row.can_close;
        close.onclick = () => open(row, 'close');
        if (close.disabled) {
          controls.append(actionTooltip(close, 'Zatvori poziciju · Potrebna je cijela zapakovana količina i potvrđeni izvori.'));
        } else {
          close.title = close.getAttribute('aria-label');
          controls.append(close);
        }
      }
      controls.append(actionTooltip(historyButton(row)));
      actions.append(controls);
      tr.append(actions);
      body.append(tr);
    }
    table.append(head,body); wrap.append(table); results.append(wrap); if(!data.rows.length) results.append(el('p','Nema pozicija za odabrane filtere.','p-1 mb-0'));
    applyColumns();
    renderPagination();
  }
  function renderPagination() {
    const lastPage = Math.max(1, Math.ceil(data.total / data.per_page));
    const firstItem = data.rows.length ? (data.page - 1) * data.per_page + 1 : 0;
    const lastItem = firstItem ? firstItem + data.rows.length - 1 : 0;
    document.getElementById('ep-page').textContent = 'Prikaz ' + firstItem + ' do ' + lastItem + ' od ' + data.total + ' pozicija';
    const pagination = document.getElementById('ep-pagination');
    const focusedPage = pagination.contains(document.activeElement);
    pagination.replaceChildren();
    function addPage(label, target, disabled = false, current = false) {
      const item = el('li', null, 'page-item' + (disabled ? ' disabled' : '') + (current ? ' active' : ''));
      const button = el('button', label, 'page-link');
      button.type = 'button';
      button.disabled = disabled;
      if (current) button.setAttribute('aria-current', 'page');
      button.addEventListener('click', () => {
        if (current) return;
        page = target;
        load();
      });
      item.append(button);
      pagination.append(item);
    }
    addPage('Prethodna', data.page - 1, data.page <= 1);
    const start = Math.max(1, Math.min(data.page - 2, lastPage - 4));
    for (let number = start; number <= Math.min(lastPage, start + 4); number++) {
      addPage(number, number, false, data.page === number);
    }
    addPage('Sljedeća', data.page + 1, data.page >= lastPage);
    if (focusedPage) pagination.querySelector('[aria-current="page"]')?.focus();
  }
  function open(row, kind) {
    if(busy)return; selected=row; action=kind; form.replaceChildren(); message('ep-packing-feedback',''); document.getElementById('ep-packing-title').textContent=(kind==='pack'?'Evidentiraj pakovanje':'Zatvori poziciju')+' · '+row.order_number+' / '+row.position;
    form.append(el('p','Traženo '+q(row.required_quantity)+' '+row.unit+' · Zapakovano '+q(row.packed_quantity)+' · Preostalo '+q(row.remaining_quantity)));
    if(kind==='pack') {
      row.work_orders.filter(w=>!w.hold_reason&&Number(w.available_quantity)>0).forEach((w,i)=>{const label=el('label',w.number+' · raspoloživo '+q(w.available_quantity)+' '+row.unit,'form-label'); label.htmlFor='ep-qty-'+i; const input=el('input',null,'form-control mb-1'); input.id=label.htmlFor; input.type='text'; input.inputMode='decimal'; input.value=''; input.maxLength=30; input.dataset.rn=w.key; input.placeholder='Količina koju sada pakujete'; form.append(label,input);});
      const label=el('label','Napomena','form-label'); label.htmlFor='ep-note'; const note=el('textarea',null,'form-control'); note.id='ep-note'; note.name='note'; note.maxLength=1000; form.append(label,note);
    } else form.append(el('p','Potvrđuješ da je cijela tražena količina zapakovana. Ova potvrda ne knjiži stvarnu otpremu.'));
    save.textContent=kind==='pack'?'Sačuvaj napredak':'Potvrdi zatvaranje'; bootstrap.Modal.getOrCreateInstance(modalElement).show();
  }
  function showActionResult(icon, title, text) {
    return Swal.fire({
      icon,
      title,
      text,
      target: modalElement.classList.contains('show') ? modalElement : document.body,
      showCloseButton: true,
      closeButtonAriaLabel: 'Zatvori',
      showConfirmButton: false,
      allowOutsideClick: false,
      allowEscapeKey: true,
      keydownListenerCapture: true
    });
  }
  async function send(payload, storageKey) {
    if(busy)return; busy=true; save.disabled=true;
    try {const r=await fetch(root.dataset.packingUrl,{method:'POST',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content},body:JSON.stringify(payload)}), body=await r.json();
      if(r.ok || (r.status>=400&&r.status<500)) try{sessionStorage.removeItem(storageKey);}catch(_){}
      if (!r.ok) throw new Error(body.message || 'Spremanje nije uspjelo.');
      bootstrap.Modal.getInstance(modalElement)?.hide();
      const refreshed = await load();
      showActionResult(
        refreshed ? 'success' : 'warning',
        payload.action === 'close' ? 'Pozicija je zatvorena' : 'Pakovanje je sačuvano',
        refreshed ? 'Pantheon otprema ostaje zaseban podatak.' : 'Pregled nije osvježen. Ponovo primijeni filtere.'
      );
    } catch (e) {
      showActionResult('error', 'Spremanje nije uspjelo', e.message);
    } finally {
      busy = false;
      save.disabled = false;
      pendingButtons();
    }
  }
  form.onsubmit=async event=>{event.preventDefault();if(busy||!selected)return;
    const payload={action,order_key:selected.order_key,position:selected.position,item_id:selected.id,snapshot_token:selected.snapshot_token};
    if(action==='pack'){payload.allocations=Array.from(form.querySelectorAll('[data-rn]')).filter(i=>i.value.trim()!==''&&Number(i.value.replace(',','.'))!==0).map(i=>({work_order_key:i.dataset.rn,quantity:i.value.trim()})); payload.note=form.querySelector('[name=note]').value;}
    const digest=Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256',new TextEncoder().encode(JSON.stringify(payload))))).map(v=>v.toString(16).padStart(2,'0')).join('');
    const key=pendingPrefix()+digest; let saved; try{saved=JSON.parse(sessionStorage.getItem(key));}catch(_){} saved||={payload:{...payload,request_id:crypto.randomUUID()}}; try{sessionStorage.setItem(key,JSON.stringify(saved));}catch(_){} await send(saved.payload,key);
  };
  filters.onsubmit=e=>{e.preventDefault();page=1;load();};
  search.addEventListener('input', () => {
    clearTimeout(searchTimer);
    generation++;
    searchTimer = setTimeout(load, 300);
  });
  pageSize.addEventListener('change', () => {
    page = 1;
    load();
  });
  filters.onreset = () => setTimeout(() => {
    search.value = '';
    filters.querySelectorAll('.shared-filter-date').forEach(input => {
      input._flatpickr?.setDate(input.id === 'ep-from' ? input.dataset.minDate : '');
    });
    page = 1;
    load();
  }, 0);
  const initial = new URLSearchParams(location.search); if(initial.get('export_order')) filters.elements.order.value=initial.get('export_order');
  load();
});
</script>
