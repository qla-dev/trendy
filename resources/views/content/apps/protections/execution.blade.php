@if(auth()->user()?->getRole() !== 'supplier')
<section id="protection-execution" data-url="{{ route('app-protection-execution-data') }}"
 data-providers="{{ route('app-protection-execution-providers') }}" data-dispatch="{{ route('app-protection-execution-dispatch') }}" data-return="{{ route('app-protection-execution-return') }}">
  <h2 class="mb-1">Površinske zaštite</h2>
  <div class="card"><div class="card-body">
    <div class="d-flex flex-wrap gap-1 align-items-end mb-1">
      <form id="pe-search-form" class="d-flex flex-wrap gap-50 flex-grow-1 align-items-end">
        <div class="flex-grow-1"><label for="pe-search" class="form-label">RN, narudžba, zaštita ili izvođač</label><input id="pe-search" class="form-control" maxlength="100" type="search"></div>
        <button class="btn btn-outline-primary" type="submit">Pretraži</button>
      </form>
      <button class="btn btn-outline-secondary" id="pe-refresh" type="button">Osvježi</button>
      <button class="btn btn-primary" id="pe-prepare" type="button" disabled>Pripremi predaju</button>
    </div>
    <div id="pe-feedback" role="status" aria-live="polite">Učitavanje…</div>
    <div class="d-flex flex-wrap gap-50 mb-2" aria-label="Pregled zaštita">
      <button type="button" class="btn btn-primary" data-pe-view="ready" aria-pressed="true">Za preuzimanje</button>
      <button type="button" class="btn btn-outline-primary" data-pe-view="outstanding" aria-pressed="false">Kod izvođača</button>
      <button type="button" class="btn btn-outline-primary" data-pe-view="returned" aria-pressed="false">Vraćeno</button>
    </div>
    <div id="pe-content"></div>
  </div></div>
</section>
<div class="modal fade" id="pe-dispatch-modal" tabindex="-1" aria-labelledby="pe-dispatch-title" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title" id="pe-dispatch-title">Lista predaje izvođaču</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button></div>
    <form id="pe-dispatch-form" class="d-flex flex-column overflow-hidden">
      <div class="modal-body">
        <div id="pe-dispatch-feedback" role="status" aria-live="polite"></div>
        <div class="row g-1 mb-2">
          <div class="col-12 col-md-5"><label for="pe-provider-search" class="form-label">Pretraži izvođača</label><input id="pe-provider-search" type="search" class="form-control" maxlength="100" autocomplete="off"></div>
          <div class="col-12 col-md-4"><label for="pe-provider" class="form-label">Izvođač za cijelu listu</label><select id="pe-provider" class="form-select" required><option value="">Odaberite izvođača</option></select></div>
          <div class="col-12 col-md-3"><label for="pe-dispatch-date" class="form-label">Datum fizičke predaje</label><input id="pe-dispatch-date" class="form-control" type="text" required></div>
        </div>
        <div id="pe-draft-lines"></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Otkaži</button><button class="btn btn-primary" type="submit">Potvrdi cijelu predaju</button></div>
    </form>
  </div></div>
</div>
<div class="modal fade" id="pe-return-modal" tabindex="-1" aria-labelledby="pe-return-title" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title" id="pe-return-title">Evidentiraj povrat</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button></div>
    <form id="pe-return-form" class="d-flex flex-column overflow-hidden">
      <div class="modal-body"><div id="pe-return-feedback" role="status" aria-live="polite"></div>
        <p id="pe-return-reference" class="fw-bold"></p>
        <label for="pe-return-date" class="form-label">Datum fizičkog povrata</label><input id="pe-return-date" class="form-control mb-1" type="text" required>
        <p class="text-muted">Unesi samo količine koje su sada vraćene. Ostale stavke ostaju kod izvođača.</p>
        <button type="button" id="pe-return-all" class="btn btn-outline-secondary btn-sm mb-1">Popuni sve preostale količine</button>
        <div id="pe-return-lines"></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Otkaži</button><button type="submit" class="btn btn-primary">Potvrdi povrat</button></div>
    </form>
  </div></div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
  const root = document.getElementById('protection-execution'), content = document.getElementById('pe-content');
  const feedback = document.getElementById('pe-feedback'), prepare = document.getElementById('pe-prepare');
  const dispatchModal = document.getElementById('pe-dispatch-modal'), returnModal = document.getElementById('pe-return-modal');
  function datePicker(input, modal, options = {}) {
    const label = input.labels?.[0];
    return flatpickr(input, {
      appendTo: modal, dateFormat: 'Y-m-d', altInput: true, altFormat: 'd.m.Y', ariaDateFormat: 'd. F Y.',
      allowInput: true, disableMobile: true, clickOpens: false,
      locale: {
        firstDayOfWeek: 1,
        weekdays: {shorthand: ['Ned', 'Pon', 'Uto', 'Sri', 'Čet', 'Pet', 'Sub'], longhand: ['Nedjelja', 'Ponedjeljak', 'Utorak', 'Srijeda', 'Četvrtak', 'Petak', 'Subota']},
        months: {shorthand: ['Jan', 'Feb', 'Mar', 'Apr', 'Maj', 'Jun', 'Jul', 'Avg', 'Sep', 'Okt', 'Nov', 'Dec'], longhand: ['Januar', 'Februar', 'Mart', 'April', 'Maj', 'Juni', 'Juli', 'August', 'Septembar', 'Oktobar', 'Novembar', 'Decembar']},
        monthAriaLabel: 'Mjesec', yearAriaLabel: 'Godina'
      },
      onReady(dates, value, picker) {
        const display = picker.altInput;
        display.placeholder = 'dd.mm.gggg';
        display.addEventListener('click', event => {
          event.stopPropagation();
          picker.open();
        });
        display.addEventListener('keydown', event => {
          if (event.key === 'ArrowDown' && !picker.isOpen) {
            event.preventDefault();
            picker.open();
          }
        });
        if (input.id) {
          display.id = input.id + '-display';
          if (label) label.htmlFor = display.id;
        }
        if (input.hasAttribute('aria-label')) display.setAttribute('aria-label', input.getAttribute('aria-label'));
      },
      ...options
    });
  }
  const dispatchDate = document.getElementById('pe-dispatch-date'), returnDate = document.getElementById('pe-return-date');
  const dispatchPicker = datePicker(dispatchDate, dispatchModal);
  const returnPicker = datePicker(returnDate, returnModal);
  const draftPickers = [];
  dispatchModal.addEventListener('hide.bs.modal', () => {
    dispatchPicker.close();
    draftPickers.forEach(picker => picker.close());
  });
  returnModal.addEventListener('hide.bs.modal', () => returnPicker.close());
  const draft = new Map(), pending = new Map();
  let data = null, view = 'ready', page = 1, search = '', generation = 0, busy = false, providerGeneration = 0, providerTimer;
  let currentReturn = null;
  const qty = value => String(value ?? '0').replace(/(\.\d*?)0+$/, '$1').replace(/\.$/, '').replace('.', ',');
  const dateText = value => value ? value.split('-').reverse().join('.') : '—';
  function el(tag, text, cls) { const n = document.createElement(tag); if (text != null) n.textContent = text; if (cls) n.className = cls; return n; }
  function message(target, text, error) { target.textContent = text; target.className = text ? 'alert ' + (error ? 'alert-danger' : 'alert-info') : ''; }
  function positions(order) { return order.order_positions.length ? order.order_positions.map(p => p.order_key + ' / ' + p.position).join(', ') : 'Bez povezane pozicije narudžbe'; }
  function orderCell(order) { const box = el('div'); const a = el('a', order.number); a.href = '/app/invoice/preview/' + encodeURIComponent(order.key); box.append(a, el('small', positions(order), 'd-block text-muted')); return box; }
  function table(parent, headers) {
    const wrap = el('div', null, 'table-responsive'), t = el('table', null, 'table table-sm align-middle'), thead = el('thead'), tr = el('tr');
    headers.forEach(h => tr.append(el('th', h))); thead.append(tr); const body = el('tbody'); t.append(thead, body); wrap.append(t); parent.append(wrap); return body;
  }
  function row(body, cells) { const tr = el('tr'); cells.forEach(value => { const td = el('td'); if (value instanceof Node) td.append(value); else td.textContent = value; tr.append(td); }); body.append(tr); }
  function amount(value, caption) { const input = el('input', null, 'form-control form-control-sm'); input.type = 'text'; input.inputMode = 'decimal'; input.maxLength = 30; input.value = value; input.setAttribute('aria-label', caption); input.style.minWidth = '6rem'; return input; }
  function plusWeeks(date, weeks) { const d = new Date(date + 'T12:00:00Z'); d.setUTCDate(d.getUTCDate() + weeks * 7); return d.toISOString().slice(0, 10); }
  function updatePrepare() { prepare.hidden = !data?.permissions.dispatch; prepare.disabled = busy || !draft.size; prepare.textContent = 'Pripremi predaju' + (draft.size ? ' (' + draft.size + ')' : ''); }
  async function load() {
    const current = ++generation;
    try {
      const response = await fetch(root.dataset.url + '?' + new URLSearchParams({search, page}), {headers: {Accept: 'application/json'}}), result = await response.json();
      if (!response.ok) throw new Error(result.message || 'Pregled zaštita nije dostupan.');
      if (current !== generation) return;
      data = result.data;
      dispatchPicker.set('maxDate', data.today);
      returnPicker.set('maxDate', data.today);
      updatePrepare(); render(); message(feedback, ''); return true;
    } catch (error) { if (current === generation) message(feedback, error.message, true); return false; }
  }
  async function post(action, payload) {
    const fingerprint = JSON.stringify(payload), hash = Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256', new TextEncoder().encode(fingerprint)))).map(b => b.toString(16).padStart(2, '0')).join('');
    const key = 'pe-request:' + data.request_namespace + ':' + data.actor_id + ':' + action + ':' + hash;
    let id = pending.get(key); try { id = id || sessionStorage.getItem(key); } catch (_) {}
    id = id || crypto.randomUUID(); pending.set(key, id); try { sessionStorage.setItem(key, id); } catch (_) {}
    const response = await fetch(root.dataset[action], {method: 'POST', headers: {Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content}, body: JSON.stringify({...payload, request_id: id})});
    const result = await response.json(); if (!response.ok) throw new Error(result.message || 'Spremanje nije uspjelo.');
    pending.delete(key); try { sessionStorage.removeItem(key); } catch (_) {} return result.data;
  }
  function setBusy(value) { busy = value; document.querySelectorAll('#pe-dispatch-form button[type=submit],#pe-return-form button[type=submit]').forEach(b => b.disabled = value); updatePrepare(); }
  function render() {
    content.replaceChildren(); root.querySelectorAll('[data-pe-view]').forEach(button => { const active = button.dataset.peView === view; button.className = 'btn ' + (active ? 'btn-primary' : 'btn-outline-primary'); button.setAttribute('aria-pressed', String(active)); });
    if (view !== 'ready') {
      const handovers = data.handovers.filter(h => view === 'outstanding' ? Number(h.remaining_quantity) > 0 : Number(h.returned_quantity) > 0);
      if (!handovers.length) content.append(el('p', view === 'outstanding' ? 'Nema evidentiranih komada kod izvođača.' : 'Nema evidentiranih povrata.', 'text-muted'));
      handovers.forEach(renderHandover); return;
    }
    content.append(el('p', 'Za slanje su raspoloživi samo odobreni komadi. Pretragom možeš pronaći i zaključeni RN.', 'text-muted'));
    const body = table(content, ['', 'RN / pozicija narudžbe', 'Zaštita', 'Odobreno', 'Spremno za slanje', 'Poslano', 'Vraćeno', 'Status']);
    data.ready.forEach(item => {
      const order = item.work_order, check = el('input', null, 'form-check-input'); check.type = 'checkbox'; check.checked = draft.has(order.key);
      check.setAttribute('aria-label', 'Odaberi RN ' + order.number); check.disabled = !data.permissions.dispatch || (!check.checked && (item.hold_reason != null || Number(item.ready_quantity) <= 0));
      check.onchange = () => {
        if (check.checked) draft.set(order.key, {order, quantity: qty(item.ready_quantity), expected: '', manualExpected: false}); else draft.delete(order.key);
        updatePrepare();
      };
      row(body, [check, orderCell(order), order.protection ? order.protection.name : order.protection_code.trim(), qty(item.approved_quantity), qty(item.ready_quantity), qty(item.sent_quantity), qty(item.returned_quantity), item.hold_reason || (Number(item.ready_quantity) > 0 ? 'Spremno' : 'Odobrena količina je već poslana')]);
    });
    if (!data.ready.length) content.append(el('p', 'Nema RN-ova za zadanu pretragu.', 'text-muted mt-1'));
    const p = data.pagination, nav = el('div', null, 'd-flex flex-wrap gap-1 align-items-center mt-1');
    const previous = el('button', 'Prethodna', 'btn btn-outline-secondary btn-sm'), next = el('button', 'Sljedeća', 'btn btn-outline-secondary btn-sm');
    previous.type = next.type = 'button'; previous.disabled = page <= 1; next.disabled = page * p.per_page >= p.total;
    previous.onclick = () => { page--; load(); }; next.onclick = () => { page++; load(); };
    nav.append(previous, el('span', 'Stranica ' + p.page + ' · Ukupno RN-ova: ' + p.total), next); content.append(nav);
  }
  function renderHandover(handover) {
    const box = el('article', null, 'border rounded p-1 mb-2');
    box.append(el('h5', handover.number + ' · ' + handover.provider.name));
    box.append(el('p', 'Predaja: ' + dateText(handover.dispatched_at) + ' · Evidentirao: ' + handover.audit.name));
    box.append(el('p', 'Poslano: ' + qty(handover.sent_quantity) + ' · Vraćeno: ' + qty(handover.returned_quantity) + ' · Kod izvođača: ' + qty(handover.remaining_quantity), 'fw-bold'));
    const body = table(box, ['RN / pozicija narudžbe', 'Zaštita', 'Poslano', 'Vraćeno', 'Preostalo', 'Očekivani povrat', 'Zadnji povrat', 'Za pakovanje']);
    handover.lines.forEach(line => {
      const expected = el('span', dateText(line.expected_return_at), line.overdue ? 'text-danger fw-bold' : '');
      if (line.overdue) expected.append(el('small', 'Kasni', 'd-block'));
      const packing = el('span', qty(line.packing_ready_quantity)); if (line.hold_reason) packing.append(el('small', line.hold_reason, 'd-block text-warning'));
      row(body, [orderCell(line.work_order), line.protection.name, qty(line.quantity), qty(line.returned_quantity), qty(line.remaining_quantity), expected, dateText(line.returned_at), packing]);
    });
    if (data.permissions.receive && Number(handover.remaining_quantity) > 0) { const button = el('button', 'Evidentiraj povrat', 'btn btn-outline-primary btn-sm mt-1'); button.type = 'button'; button.onclick = () => openReturn(handover); box.append(button); }
    if (handover.returns.length) {
      const details = el('details', null, 'mt-1'); details.append(el('summary', 'Historija povrata (' + handover.returns.length + ')'));
      handover.returns.forEach(event => {
        const lines = event.items.map(item => { const line = handover.lines.find(l => l.id === item.line_id); return line.work_order.number + ': ' + qty(item.quantity); }).join(' · ');
        details.append(el('p', dateText(event.returned_at) + ' · ' + event.audit.name + ' · ' + lines, 'text-muted mt-50'));
      }); box.append(details);
    }
    content.append(box);
  }
  function renderDraft() {
    draftPickers.splice(0).forEach(picker => picker.destroy());
    const target = document.getElementById('pe-draft-lines'); target.replaceChildren();
    const body = table(target, ['RN / pozicija narudžbe', 'Zaštita', 'Poslana količina', 'Očekivani povrat', '']);
    draft.forEach((item, key) => {
      if (!item.manualExpected) item.expected = plusWeeks(dispatchDate.value || data.today, item.order.protection.weeks);
      const quantity = amount(item.quantity, 'Poslana količina za RN ' + item.order.number); quantity.required = true; quantity.oninput = () => item.quantity = quantity.value;
      const date = el('input', null, 'form-control form-control-sm'); date.type = 'text'; date.required = true; date.value = item.expected;
      date.setAttribute('aria-label', 'Očekivani povrat RN ' + item.order.number);
      const remove = el('button', 'Ukloni', 'btn btn-outline-danger btn-sm'); remove.type = 'button'; remove.onclick = () => { draft.delete(key); renderDraft(); updatePrepare(); render(); };
      row(body, [orderCell(item.order), item.order.protection.name, quantity, date, remove]);
      draftPickers.push(datePicker(date, dispatchModal, {
        onChange(dates, value) { item.expected = value; item.manualExpected = true; }
      }));
    });
  }
  async function providers(term) {
    const current = ++providerGeneration, select = document.getElementById('pe-provider');
    try {
      const response = await fetch(root.dataset.providers + '?' + new URLSearchParams({search: term}), {headers: {Accept: 'application/json'}}), result = await response.json();
      if (!response.ok) throw new Error(result.message || 'Izvođači nisu dostupni.'); if (current !== providerGeneration) return;
      const chosen = select.selectedOptions[0], old = chosen?.value ? {id: chosen.value, name: chosen.textContent} : null;
      select.replaceChildren(); const empty = el('option', 'Odaberite izvođača'); empty.value = ''; select.append(empty);
      const rows = result.data; if (old && !rows.some(row => String(row.id) === old.id)) rows.unshift(old);
      rows.forEach(row => { const option = el('option', row.name + (row.code && row.code !== row.name ? ' · ' + row.code : '')); option.value = row.id; select.append(option); });
      select.value = old?.id || '';
    } catch (error) { message(document.getElementById('pe-dispatch-feedback'), error.message, true); }
  }
  prepare.onclick = () => {
    if (!draft.size || busy) return;
    message(document.getElementById('pe-dispatch-feedback'), '');
    if (!dispatchDate.value) dispatchPicker.setDate(data.today);
    renderDraft(); providers(document.getElementById('pe-provider-search').value);
    bootstrap.Modal.getOrCreateInstance(dispatchModal).show();
  };
  document.getElementById('pe-provider-search').oninput = event => {
    document.getElementById('pe-provider').value = ''; clearTimeout(providerTimer); providerTimer = setTimeout(() => providers(event.target.value.trim()), 250);
  };
  dispatchDate.onchange = renderDraft;
  document.getElementById('pe-dispatch-form').onsubmit = async event => {
    event.preventDefault(); if (busy) return; const target = document.getElementById('pe-dispatch-feedback');
    if (!draft.size) { message(target, 'Odaberite barem jedan RN.', true); return; }
    const payload = {provider_id: Number(document.getElementById('pe-provider').value), dispatched_at: dispatchDate.value,
      lines: Array.from(draft.values()).map(item => ({work_order_key: item.order.key, quantity: item.quantity, expected_return_at: item.expected}))};
    setBusy(true);
    try { const saved = await post('dispatch', payload); draft.clear(); bootstrap.Modal.getInstance(dispatchModal).hide(); view = 'outstanding'; const refreshed = await load(); message(feedback, 'Sačuvana je lista predaje ' + saved.number + '.' + (refreshed ? '' : ' Pregled nije osvježen; klikni Osvježi.'), !refreshed); }
    catch (error) { message(target, error.message, true); } finally { setBusy(false); }
  };
  function openReturn(handover) {
    if (busy) return; currentReturn = handover; message(document.getElementById('pe-return-feedback'), '');
    document.getElementById('pe-return-reference').textContent = handover.number + ' · ' + handover.provider.name;
    returnPicker.set('minDate', handover.dispatched_at);
    returnPicker.setDate(data.today);
    const target = document.getElementById('pe-return-lines'); target.replaceChildren();
    const body = table(target, ['RN / pozicija narudžbe', 'Zaštita', 'Preostalo kod izvođača', 'Sada vraćeno']);
    handover.lines.filter(line => Number(line.remaining_quantity) > 0).forEach(line => {
      const input = amount('', 'Sada vraćena količina RN ' + line.work_order.number); input.placeholder = '0'; input.dataset.returnLine = line.id; input.dataset.remaining = qty(line.remaining_quantity);
      row(body, [orderCell(line.work_order), line.protection.name, qty(line.remaining_quantity), input]);
    }); bootstrap.Modal.getOrCreateInstance(returnModal).show();
  }
  document.getElementById('pe-return-all').onclick = () => returnModal.querySelectorAll('[data-return-line]').forEach(input => input.value = input.dataset.remaining);
  document.getElementById('pe-return-form').onsubmit = async event => {
    event.preventDefault(); if (busy || !currentReturn) return; const target = document.getElementById('pe-return-feedback');
    const lines = Array.from(returnModal.querySelectorAll('[data-return-line]')).filter(input => input.value.trim() !== '' && Number(input.value.replace(',', '.')) !== 0)
      .map(input => ({line_id: input.dataset.returnLine, quantity: input.value.trim()}));
    if (!lines.length) { message(target, 'Unesite barem jednu stvarno vraćenu količinu.', true); return; }
    setBusy(true);
    try { await post('return', {handover_id: currentReturn.id, returned_at: returnDate.value, lines}); bootstrap.Modal.getInstance(returnModal).hide(); const refreshed = await load(); message(feedback, 'Povrat je sačuvan.' + (refreshed ? '' : ' Pregled nije osvježen; klikni Osvježi.'), !refreshed); }
    catch (error) { message(target, error.message, true); } finally { setBusy(false); }
  };
  root.querySelectorAll('[data-pe-view]').forEach(button => button.onclick = () => { view = button.dataset.peView; if (data) render(); });
  document.getElementById('pe-search-form').onsubmit = event => { event.preventDefault(); search = document.getElementById('pe-search').value.trim(); page = 1; load(); };
  document.getElementById('pe-refresh').onclick = () => { if (!busy) load(); };
  load();
});
</script>
@endif
