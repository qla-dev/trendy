@if(!empty($workOrderRouteId) && auth()->user()?->getRole() !== 'supplier')
<div class="modal fade" id="wo-plan-modal" tabindex="-1" aria-labelledby="wo-plan-title" aria-hidden="true"
 data-url="{{ route('app-invoice-plan', ['id' => $workOrderRouteId]) }}" data-return-url="{{ route('app-invoice-remainders-update', ['id' => $workOrderRouteId]) }}"
 data-readiness-url="{{ route('app-invoice-readiness', ['id' => $workOrderRouteId]) }}">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header"><div><h5 class="modal-title" id="wo-plan-title">Plan i povrat materijala</h5><small>{{ $invoiceNumberDisplay ?? $workOrderRouteId }}</small></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button></div>
    <div class="modal-body">
      <div id="wo-plan-feedback" role="status" aria-live="polite">Učitavanje…</div>
      <div class="d-flex flex-wrap gap-50 mb-2">
        <button type="button" class="btn btn-primary" data-plan-view="plan">Planirana količina</button>
        <button type="button" class="btn btn-outline-primary" data-plan-view="returns">Povrat ostatka</button>
        <button type="button" class="btn btn-outline-primary" data-plan-view="readiness">Spremnost zaključivanja</button>
      </div>
      <div id="wo-plan-content"></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-outline-secondary me-auto" id="wo-plan-refresh">Osvježi</button><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Zatvori</button></div>
  </div></div>
</div>
<script>
(function () {
  const modal = document.getElementById('wo-plan-modal'), content = document.getElementById('wo-plan-content'), feedback = document.getElementById('wo-plan-feedback');
  let data = null, view = 'plan', busy = false, generation = 0, fieldId = 0, reason = '', targetQuantity = '', previewReady = false;
  const pending = new Map();
  const qty = value => value == null ? 'Provjeriti ručno' : String(value).replace(/(\.\d*?)0+$/, '$1').replace(/\.$/, '').replace('.', ',');
  const stamp = audit => audit ? audit.name + ' · ' + new Date(audit.at).toLocaleString('hr-HR', {timeZone: 'Europe/Sarajevo'}) : '';
  function el(tag, text, cls) { const n = document.createElement(tag); if (text != null) n.textContent = text; if (cls) n.className = cls; return n; }
  // The shared layout removes every .alert after five seconds. These are
  // persistent form/status messages and must remain attached for later updates.
  function message(text, error) { feedback.textContent = text; feedback.className = text ? 'border rounded p-1 mb-1 ' + (error ? 'text-danger bg-light-danger' : 'text-info bg-light-info') : ''; }
  function field(form, label, name, value, required, multiline) {
    const id = 'wo-plan-field-' + (++fieldId), box = el('div', null, 'mb-1'), caption = el('label', label, 'form-label'); caption.htmlFor = id;
    const input = el(multiline ? 'textarea' : 'input', null, 'form-control'); input.id = id; input.name = name; input.value = value ?? ''; input.required = !!required;
    if (multiline) { input.rows = 2; input.maxLength = name === 'dimensions' ? 200 : 1000; } else { input.type = name === 'date' ? 'date' : 'text'; input.maxLength = 30; }
    if (name === 'quantity') input.inputMode = 'decimal'; box.append(caption, input); form.append(box); return input;
  }
  function form(parent, action, title, fixed) { const f = el('form', null, 'border rounded p-1 mb-1'); f.dataset.action = action; f._fixed = fixed || {}; if (title) f.append(el('h6', title)); parent.append(f); return f; }
  function submit(f, text) { const button = el('button', text, 'btn btn-primary btn-sm'); button.type = 'submit'; f.append(button); return button; }
  function table(parent, headers, rows) {
    const wrap = el('div', null, 'table-responsive mb-1'), t = el('table', null, 'table table-sm'), head = el('thead'), tr = el('tr'); headers.forEach(h => tr.append(el('th', h))); head.append(tr);
    const body = el('tbody'); rows.forEach(values => { const row = el('tr'); values.forEach(value => row.append(el('td', value))); body.append(row); }); t.append(head, body); wrap.append(t); parent.append(wrap);
  }
  function prefix() { return 'wo-plan:' + data.request_namespace + ':' + data.actor_id + ':' + data.plan.work_order_key + ':'; }
  async function post(action, payload) {
    const hash = Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256', new TextEncoder().encode(JSON.stringify(payload))))).map(b => b.toString(16).padStart(2, '0')).join('');
    const key = prefix() + action + ':' + hash; let saved = pending.get(key);
    try { saved ||= JSON.parse(sessionStorage.getItem(key)); } catch (_) {}
    saved ||= {id: crypto.randomUUID(), payload, action}; pending.set(key, saved); try { sessionStorage.setItem(key, JSON.stringify(saved)); } catch (_) {}
    const response = await fetch(action === 'plan' ? modal.dataset.url : modal.dataset.returnUrl, {method: 'POST', headers: {Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content}, body: JSON.stringify({...payload, request_id: saved.id})});
    const result = await response.json();
    if (response.ok || (response.status >= 400 && response.status < 500)) { pending.delete(key); try { sessionStorage.removeItem(key); } catch (_) {} }
    if (!response.ok) throw new Error(result.message || 'Spremanje nije uspjelo.'); return result.data;
  }
  async function load(quantity) {
    const current = ++generation;
    try {
      const response = await fetch(modal.dataset.url + (quantity != null ? '?' + new URLSearchParams({quantity}) : ''), {headers: {Accept: 'application/json'}}), result = await response.json();
      if (!response.ok) throw new Error(result.message || 'Podaci nisu dostupni.'); if (current !== generation) return false;
      data = result.data; if (quantity == null) { targetQuantity = qty(data.plan.current_quantity); previewReady = false; } else previewReady = true;
      render(); message(''); return true;
    } catch (error) { if (current === generation) message(error.message, true); return false; }
  }
  function render() {
    content.replaceChildren(); modal.querySelectorAll('[data-plan-view]').forEach(button => { const active = button.dataset.planView === view; button.className = 'btn ' + (active ? 'btn-primary' : 'btn-outline-primary'); button.setAttribute('aria-pressed', String(active)); });
    if (view === 'plan') renderPlan(); else if (view === 'returns') renderReturns(); else renderReadiness(content, data.readiness);
  }
  function renderReadiness(parent, status) {
    parent.append(el('h6', 'Spremnost zaključivanja'));
    parent.append(el('p', 'Cilj ispravnih: ' + qty(status.good_target_quantity) + ' · Kontrola odobrila: ' + qty(status.approved_quantity) + ' · Nakon zaštite / bez zaštite: ' + qty(status.packing_ready_quantity)));
    if (status.blockers.length) { const list = el('ul', null, 'text-warning'); status.blockers.forEach(text => list.append(el('li', text))); parent.append(list); }
    else parent.append(el('p', status.enforced ? 'Nema otvorenih operativnih blokada. Potrošnja i podaci rada provjeravaju se pri zaključivanju.' : 'Provjera ovog RN-a obavlja se kroz postojeći unos zaključivanja.', 'text-muted'));
    status.review.forEach(text => parent.append(el('small', text, 'd-block text-muted')));
  }
  function renderPlan() {
    const p = data.plan;
    content.append(el('p', 'Cilj ispravnih komada: ' + qty(p.current_quantity) + ' · Ukupno za izradu: ' + qty(p.gross_before), 'fw-bold'));
    content.append(el('p', 'Količina kupčeve narudžbe, normativi i historija izvršenog rada ostaju sačuvani.', 'text-muted'));
    if (data.permissions.change_plan) {
      const f = form(content, 'plan', 'Izmijeni planiranu količinu');
      const input = field(f, 'Nova neto količina ispravnih komada', 'quantity', targetQuantity, true); input.oninput = () => { targetQuantity = input.value; previewReady = false; save.disabled = true; };
      const note = field(f, 'Razlog izmjene', 'reason', reason, true, true); note.oninput = () => reason = note.value;
      const preview = el('button', 'Pregledaj uticaj', 'btn btn-outline-primary btn-sm me-50'); preview.type = 'button'; preview.onclick = () => { if (!busy) load(targetQuantity); }; f.append(preview);
      const save = submit(f, 'Sačuvaj izmjenu plana'); save.disabled = !previewReady || p.blockers.length > 0 || Number(p.quantity) === Number(p.current_quantity);
      try {
        for (let i = 0; i < sessionStorage.length; i++) {
          const key = sessionStorage.key(i); if (!key.startsWith(prefix() + 'plan:')) continue;
          const saved = JSON.parse(sessionStorage.getItem(key)); if (!saved?.payload) continue;
          const retry = el('button', 'Ponovi nepotvrđeni zahtjev za izmjenu plana', 'btn btn-outline-warning btn-sm mt-1'); retry.type = 'button'; retry.onclick = () => savePlan(saved.payload); content.append(retry); break;
        }
      } catch (_) {}
    }
    p.blockers.forEach(text => content.append(el('p', text, 'border rounded p-1 text-warning')));
    p.warnings.forEach(text => content.append(el('p', text, 'border rounded p-1 text-info')));
    if (previewReady) content.append(el('p', 'Novi cilj: ' + qty(p.quantity) + ' · Ukupno za izradu: ' + qty(p.gross_after), 'fw-bold'));
    content.append(el('h6', 'Uticaj na planirani materijal i operacije'));
    table(content, ['Stavka', 'Vrsta', 'Normativ', 'Prije', 'Nakon', 'Pripremljeno', 'Razduženo', 'JM'], p.items.map(item => [item.code + ' · ' + item.name, item.operation ? 'Operacija' : 'Materijal', qty(item.norm), qty(item.before_total), qty(item.after_total), item.operation ? '—' : qty(item.prepared_quantity), item.operation ? '—' : qty(item.issued_quantity), item.unit]));
    content.append(el('small', 'Procjena koristi normativ i bruto količinu. Stavke s posebnom osnovicom treba provjeriti ručno; stvarni rad se ne resetuje.', 'text-muted d-block mb-1'));
    content.append(el('h6', 'Narudžba kupca'));
    if (!p.deliveries.length) content.append(el('p', 'RN nema potvrđenu vezu s pozicijom narudžbe.', 'text-muted'));
    else table(content, ['Narudžba / pozicija', 'Traženo', 'Već isporučeno', 'Ukupan plan povezanih RN-ova', 'Planirani manjak'], p.deliveries.map(row => [row.order_key + ' / ' + row.position, qty(row.required_quantity), qty(row.dispatched_quantity), qty(row.planned_coverage), qty(row.planned_gap)]));
    p.deliveries.filter(row => row.coverage_note).forEach(row => content.append(el('small', row.coverage_note, 'd-block text-warning')));
    if (p.history.length) { content.append(el('h6', 'Historija izmjena')); table(content, ['Količina prije', 'Količina nakon', 'Razlog', 'Evidentirao'], p.history.map(row => [qty(row.before_quantity), qty(row.after_quantity), row.reason, stamp(row)])); }
  }
  async function savePlan(payload) {
    if (busy) return; busy = true; modal.querySelectorAll('button[type=submit]').forEach(b => b.disabled = true);
    try {
      const saved = await post('plan', payload); reason = ''; previewReady = false;
      window.dispatchEvent(new CustomEvent('work-order-plan-updated', {detail: saved}));
      const header = document.getElementById('wo-production-quantity'); if (header) header.textContent = qty(saved.gross_quantity);
      const breakdown = document.getElementById('wo-production-quantity-breakdown'); if (breakdown) { breakdown.hidden = false; breakdown.textContent = 'Cilj ispravnih: ' + qty(saved.quantity) + ' · Ukupno za izradu: ' + qty(saved.gross_quantity); }
      const refreshed = await load(); message('Plan je sačuvan.' + (refreshed ? '' : ' Pregled nije osvježen; klikni Osvježi.'), !refreshed);
    } catch (error) { message(error.message, true); } finally { busy = false; render(); }
  }
  function renderReturns() {
    const returns = data.returns, p = data.permissions;
    content.append(el('p', 'Upotrebljivi ostaci vraćaju se na ' + returns.destination + '. Izvorna jedinica se ne pretvara automatski.', 'text-muted'));
    if (p.report) {
      const f = form(content, 'report', 'Evidentiraj ostatak za povrat');
      const id = 'wo-plan-source-' + (++fieldId), label = el('label', 'Izvorni dokument i stavka materijala', 'form-label'); label.htmlFor = id;
      const select = el('select', null, 'form-select mb-1'); select.id = id; select.name = 'source_item_id'; select.required = true;
      const placeholder = el('option', 'Odaberite izvor'); placeholder.value = ''; select.append(placeholder);
      returns.sources.forEach(source => { const option = el('option', source.document_type + ' · ' + source.document_number + ' / ' + source.position + ' · ' + source.code + ' · Dostupno ' + qty(source.available_quantity) + ' ' + source.unit + (source.blocker ? ' · ' + source.blocker : '')); option.value = source.id; option.disabled = !!source.blocker || Number(source.available_quantity) <= 0; select.append(option); });
      f.append(label, select); const sourceNote = el('p', '', 'text-muted'); f.append(sourceNote);
      const amount = field(f, 'Količina u jedinici izvornog dokumenta', 'quantity', '', true);
      select.onchange = () => { const source = returns.sources.find(s => s.id === Number(select.value)); amount.placeholder = source ? 'Količina u ' + source.unit : ''; sourceNote.textContent = source?.document_type === '6400' ? 'Već razduženi ostatak: nakon fizičke potvrde čeka potvrđenu korekciju. 1U00 se ne knjiži automatski.' : 'Nerazduženi ostatak: nakon fizičke potvrde administrator može proknjižiti usklađen izlaz i prijem 1U00.'; };
      field(f, 'Dimenzije ostatka s jedinicom (npr. 500 × 100 × 20 mm)', 'dimensions', '', true, true);
      field(f, 'Razlog povrata', 'reason', '', true, true); submit(f, 'Sačuvaj zahtjev za fizički povrat');
      if (!returns.sources.length) f.append(el('small', 'Nema povezanih izvornih stavki 2005 ili 6400. Izvor i materijal moraju prvo biti potvrđeni.', 'd-block text-muted mt-50'));
    }
    if (!returns.remainders.length) content.append(el('p', 'Nema evidentiranih ostataka.', 'text-muted'));
    const statuses = {requested: 'Čeka fizički povrat', received: 'Fizički potvrđeno — čeka knjiženje 1U00', awaiting_correction: 'Čeka potvrđenu korekciju', posted: 'Proknjiženo', cancelled: 'Zahtjev otkazan', posting_unconfirmed: 'Knjiženje nije potvrđeno — ponoviti zahtjev'};
    returns.remainders.forEach(entry => {
      const box = el('article', null, 'border rounded p-1 mb-1'); box.dataset.remainderId = entry.id;
      box.append(el('h6', entry.reference + ' · ' + entry.source.code + ' · ' + qty(entry.quantity) + ' ' + entry.unit));
      box.append(el('p', statuses[entry.display_status], entry.display_status === 'posted' ? 'text-success fw-bold' : 'text-warning fw-bold'));
      box.append(el('p', 'Dimenzije: ' + entry.dimensions + ' · Razlog: ' + entry.reason));
      box.append(el('small', 'Izvor: ' + entry.source.document_number + ' / ' + entry.source.position + ' · Stavka RN-a: ' + entry.material_item_id, 'd-block text-muted'));
      box.append(el('small', 'Zahtjev: ' + stamp(entry.reported), 'd-block text-muted'));
      if (entry.received) box.append(el('small', 'Fizički prijem ' + entry.received.date.split('-').reverse().join('.') + ' · ' + stamp(entry.received), 'd-block'));
      if (entry.posting_blocker) box.append(el('p', entry.posting_blocker, 'text-warning'));
      if (entry.display_status === 'posted') box.append(el('p', '1U00: ' + entry.document.number + ' · Vrijednost dokumenta ' + new Intl.NumberFormat('de-DE', {minimumFractionDigits: 2, maximumFractionDigits: 2}).format(Number(entry.document.value)) + ' KM'));
      if (entry.status === 'requested' && p.confirm) {
        const f = form(box, 'confirm', 'Potvrdi fizički prijem navedene količine i dimenzija', {remainder_id: entry.id});
        const date = field(f, 'Datum fizičkog povrata', 'date', returns.today, true); date.max = returns.today; date.min = entry.source.document_date || '1900-01-01'; submit(f, 'Potvrdi fizički povrat');
      }
      if (p.post && ['received', 'posting_unconfirmed'].includes(entry.display_status)) { const f = form(box, 'post', 'Fizički prijem je sačuvan. Knjiženje će provjeriti preostalu količinu i vrijednost.', {remainder_id: entry.id}); submit(f, 'Proknjiži 1U00'); }
      if (entry.status === 'awaiting_correction') box.append(el('p', 'Bez potvrđenog korektivnog postupka ne stvara se novi prijem ili dodatna raspoloživa zaliha.', 'text-muted'));
      if (entry.status === 'requested' && (p.change_plan || Number(entry.reported.by) === data.actor_id)) {
        const f = form(box, 'cancel', 'Otkaži nepotvrđeni zahtjev', {remainder_id: entry.id}); field(f, 'Razlog otkazivanja', 'reason', '', true, true); submit(f, 'Otkaži zahtjev');
      }
      if (entry.cancelled) box.append(el('small', stamp(entry.cancelled) + ' · ' + entry.cancelled.reason, 'd-block text-muted'));
      content.append(box);
    });
  }
  modal.addEventListener('submit', async event => {
    const f = event.target.closest('form[data-action]'); if (!f) return; event.preventDefault(); if (busy || !data) return;
    if (f.dataset.action === 'plan') {
      if (!previewReady) { message('Prvo pregledaj uticaj izmjene.', true); return; }
      await savePlan({quantity: data.plan.quantity, reason, preview_token: data.plan.preview_token}); return;
    }
    const payload = {...f._fixed, action: f.dataset.action}; new FormData(f).forEach((value, key) => { if (value !== '') payload[key] = value; });
    busy = true; modal.querySelectorAll('button[type=submit]').forEach(button => button.disabled = true);
    try { await post(f.dataset.action, payload); const refreshed = await load(); message('Sačuvano.' + (refreshed ? '' : ' Pregled nije osvježen; klikni Osvježi.'), !refreshed); }
    catch (error) { message(error.message, true); } finally { busy = false; modal.querySelectorAll('button[type=submit]').forEach(button => button.disabled = false); }
  });
  modal.querySelectorAll('[data-plan-view]').forEach(button => button.onclick = () => { if (!busy) { view = button.dataset.planView; if (data) render(); } });
  modal.addEventListener('shown.bs.modal', () => { if (!busy) load(); });
  document.getElementById('wo-plan-refresh').onclick = () => { if (!busy) load(); };
  document.addEventListener('DOMContentLoaded', () => {
    const closing = document.getElementById('close-work-order-modal'); if (!closing) return;
    const box = el('div', null, 'border rounded p-1 mb-2 text-info'); box.id = 'wo-operational-readiness'; box.setAttribute('role', 'status');
    closing.querySelector('.modal-body')?.prepend(box);
    async function readiness() {
      box.replaceChildren(el('span', 'Provjera operativne spremnosti…'));
      try { const response = await fetch(modal.dataset.readinessUrl, {headers: {Accept: 'application/json'}}), result = await response.json(); if (!response.ok) throw new Error(result.message || 'Provjera nije dostupna.'); box.replaceChildren(); renderReadiness(box, result.data); box.className = 'border rounded p-1 mb-2 ' + (result.data.blockers.length ? 'text-warning bg-light-warning' : 'text-info bg-light-info'); }
      catch (error) { box.textContent = error.message; box.className = 'border rounded p-1 mb-2 text-warning'; }
    }
    closing.addEventListener('shown.bs.modal', readiness);
  });
})();
</script>
@endif
