@if(!empty($workOrderRouteId) && auth()->user()?->getRole() !== 'supplier')
<div class="modal fade" id="wo-cost-modal" tabindex="-1" aria-labelledby="wo-cost-title" aria-hidden="true"
     data-url="{{ route('app-invoice-costs', ['id' => $workOrderRouteId]) }}">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <div><h5 class="modal-title" id="wo-cost-title">Troškovi RN-a</h5><small class="text-muted">{{ $invoiceNumberDisplay ?? $workOrderRouteId }}</small></div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
      </div>
      <div class="modal-body">
        <div id="wo-cost-feedback" role="status" aria-live="polite">Učitavanje…</div>
        <div id="wo-cost-content"></div>
      </div>
      <div class="modal-footer">
        <button type="button" id="wo-cost-refresh" class="btn btn-outline-secondary me-auto">Osvježi</button>
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Zatvori</button>
      </div>
    </div>
  </div>
</div>
<script>
(function () {
  const modal = document.getElementById('wo-cost-modal'), content = document.getElementById('wo-cost-content');
  const feedback = document.getElementById('wo-cost-feedback'), url = modal.dataset.url;
  let busy = false, generation = 0, fieldId = 0;
  const money = value => value == null ? '—' : new Intl.NumberFormat('de-DE', {minimumFractionDigits: 2, maximumFractionDigits: 2}).format(Number(value)) + ' KM';
  const number = value => value == null ? '—' : String(value).replace(/(\.\d*?)0+$/, '$1').replace(/\.$/, '').replace('.', ',');
  const price = value => value == null ? '—' : number(value) + ' KM';
  function node(tag, text, cls) {
    const el = document.createElement(tag); if (text != null) el.textContent = text; if (cls) el.className = cls; return el;
  }
  function message(text, error) { feedback.textContent = text; feedback.className = text ? 'alert ' + (error ? 'alert-danger' : 'alert-info') : ''; }
  function form(parent, action, reference) {
    const f = node('form', null, 'border rounded p-1 mt-1'); f.dataset.action = action; f._reference = reference; parent.append(f); return f;
  }
  function input(f, caption, name, required) {
    const id = 'wo-cost-field-' + (++fieldId), label = node('label', caption, 'form-label'); label.htmlFor = id;
    const el = node('input', null, 'form-control mb-1'); el.id = id; el.name = name; el.required = !!required;
    el.maxLength = name === 'reason' ? 1000 : 30; if (name !== 'reason') el.inputMode = 'decimal';
    f.append(label, el); return el;
  }
  function button(f, text) { const b = node('button', text, 'btn btn-sm btn-primary'); b.type = 'submit'; f.append(b); }
  function table(parent, headers, rows) {
    const wrap = node('div', null, 'table-responsive mb-1'), t = node('table', null, 'table table-sm');
    const head = node('thead'), tr = node('tr'); headers.forEach(h => tr.append(node('th', h))); head.append(tr); t.append(head);
    const body = node('tbody'); rows.forEach(row => { const r = node('tr'); row.forEach(cell => r.append(node('td', cell))); body.append(r); });
    t.append(body); wrap.append(t); parent.append(wrap);
  }
  function render(data) {
    content.replaceChildren();
    const totals = node('div', null, 'row g-1 mb-2');
    const hasMaterial = data.booked_types.includes('6400'), hasLabor = data.booked_types.includes('6600');
    const materialEstimate = data.estimates?.material;
    const laborEstimate = data.estimates?.labor;
    const material = hasMaterial ? data.booked_material : materialEstimate?.total;
    const labor = hasLabor ? data.booked_labor : laborEstimate?.total;
    const estimatedTotal = material != null && labor != null && !(hasMaterial && hasLabor);
    [
      [hasMaterial ? 'Materijal · 6400' : 'Materijal · procjena', material],
      [hasLabor ? 'Rad · 6600' : 'Rad · procjena', labor],
      [estimatedTotal ? 'Procjena troška RN-a' : 'Knjižena potrošnja RN-a',
        estimatedTotal ? Number(material) + Number(labor) : (hasMaterial || hasLabor ? data.booked_consumption : null)],
      ['Prijem škarta · 7100', data.booked_scrap_receipt]
    ].forEach(([title, value]) => {
      const col = node('div', null, 'col-12 col-sm-6 col-lg-3'); const box = node('div', null, 'border rounded p-1 h-100');
      box.append(node('small', title, 'd-block text-muted'), node('strong', money(value))); col.append(box); totals.append(col);
    }); content.append(totals);
    if (data.recorded_unposted_labor != null) {
      const pending = node('p', null, 'mb-2');
      pending.append(node('span', 'Evidentirani rad bez knjiženja · '), node('strong', money(data.recorded_unposted_labor)));
      content.append(pending);
    }
    data.warnings.forEach(warning => content.append(node('p', warning, 'alert alert-warning')));
    content.append(node('h6', 'Redovan rad'));
    if (!data.regular_work.length) content.append(node('p', 'Rad još nije evidentiran.', 'text-muted'));
    else table(content, ['Operacija', 'Neto min', 'KM/min', 'Iznos', 'Izvor'], data.regular_work.map(r => [
      (r.position == null ? '' : r.position + '. ') + r.code + ' · ' + r.name, number(r.minutes), price(r.rate), money(r.value), r.document_number || r.source_label || 'Evidencija rada'
    ]));
    content.append(node('h6', 'Razduženi materijal', 'mt-2'));
    if (!data.material_lines.length) content.append(node('p', 'Nema povezanog razduženja 6400.', 'text-muted'));
    else table(content, ['Materijal', 'Količina', 'JM', 'Cijena/JM', 'Iznos', 'Od toga dodatna izrada', 'Dokument'], data.material_lines.map(line => [
      line.code + ' · ' + line.name, number(line.quantity), line.unit, price(line.unit_price), money(line.value), money(line.allocated_value), line.document_number
    ]));
    for (const [title, estimate] of [['Planirani materijal · procjena', materialEstimate], ['Planirani rad · procjena', laborEstimate]]) {
      if (!estimate?.lines.length) continue;
      content.append(node('h6', title, 'mt-2'));
      table(content, ['Stavka', 'Količina', 'JM', 'Cijena/JM', 'Iznos'], estimate.lines.map(line => [
        line.code + ' · ' + line.name, number(line.quantity), line.unit, price(line.rate), money(line.value)
      ]));
    }
    content.append(node('h6', 'Dorada i zamjenska izrada', 'mt-2'));
    if (!data.additional_work.length) content.append(node('p', 'Nema povezane dorade ili zamjenske izrade.', 'text-muted'));
    data.additional_work.forEach(source => {
      const box = node('article', null, 'border rounded p-1 mb-1'); const op = source.operation || {};
      box.append(node('h6', (source.kind === 'repair' ? 'Dorada' : 'Zamjenska izrada') + ' · ' + (op.code || '') + ' · ' + (op.name || '')));
      box.append(node('p', 'Količina: ' + number(source.processed_quantity) + ' · Neto minute: ' + number(source.minutes) + ' · Obračun rada: ' + money(source.estimate), 'mb-50'));
      source.documents.forEach(d => box.append(node('small', d.type + ' · ' + d.number + ' · ' + number(d.quantity) + ' ' + d.unit + ' · ' + money(d.value), 'd-block')));
      if (source.material_confirmed) box.append(node('small', 'Raspodjela materijala potvrđena: ' + source.material_confirmation.reason + ' · ' + source.material_confirmation.name, 'd-block text-success'));
      if (data.can_allocate) {
        const adjustments = node('details', null, 'mt-1');
        adjustments.append(node('summary', 'Ručno povezivanje i dopune'));
        if (source.minutes == null && source.completed) {
          const f = form(adjustments, 'replacement_time', source.source_reference);
          input(f, 'Dopuni neto minute ranije završene zamjenske operacije', 'net_minutes', true); button(f, 'Sačuvaj vrijeme');
        }
        const available = [...data.material_lines, ...data.labor_lines].filter(line => Number(line.quantity) > Number(line.allocated_quantity)
          && (line.type === '6400' || (source.minutes != null && Number(source.minutes) > Number(source.allocated_minutes) && line.operation_qids.includes(source.operation_qid))));
        if (available.length) {
          const f = form(adjustments, 'allocate', source.source_reference);
          const id = 'wo-cost-field-' + (++fieldId), label = node('label', 'Poveži dio postojećeg razduženja ili rada', 'form-label'); label.htmlFor = id;
          const select = node('select', null, 'form-select mb-1'); select.name = 'item_qid'; select.id = id; select.required = true;
          available.forEach(line => { const option = node('option', line.type + ' · ' + line.document_number + ' · ' + line.code + ' · Preostalo ' + number((Number(line.quantity) - Number(line.allocated_quantity)).toFixed(6)) + (line.type === '6600' ? ' min' : ' ' + line.unit)); option.value = line.item_qid; select.append(option); });
          f.append(label, select); input(f, 'Pripadajuća količina materijala / neto minute iz odabrane stavke', 'quantity', true); button(f, 'Poveži trošak');
        }
        if (!source.material_confirmed && (source.kind !== 'replacement' || source.completed)) {
          const f = form(adjustments, 'confirm_material', source.source_reference);
          input(f, 'Potvrda da je sav dodatni materijal ove operacije raspoređen (ili razlog zašto ga nema)', 'reason', true);
          button(f, 'Potvrdi raspodjelu materijala');
        }
        if (adjustments.querySelector('form')) box.append(adjustments);
      }
      content.append(box);
    });
    content.append(node('h6', 'Analitički trošak škarta', 'mt-2'));
    if (!data.scraps.length) content.append(node('p', 'Nema evidentiranog škarta.', 'text-muted'));
    data.scraps.forEach(scrap => {
      const box = node('article', null, 'border rounded p-1 mb-1');
      box.append(node('h6', 'Škart ' + number(scrap.quantity) + ' · ' + scrap.reason));
      box.append(node('p', 'Granica: ' + (scrap.operation ? scrap.operation.position + '. ' + scrap.operation.code + ' · ' + scrap.operation.name : 'Operacija nije odabrana') + ' · Osnova: ' + number(scrap.basis_quantity) + ' kom'));
      box.append(node('p', 'Materijal: ' + money(scrap.material_value) + ' · Rad do ove operacije: ' + money(scrap.labor_value)));
      box.append(node('strong', 'Procijenjeni trošak škarta: ' + money(scrap.value)));
      if (scrap.issues.length) {
        const details = node('details', null, 'mt-50');
        details.append(node('summary', 'Šta nedostaje za obračun'));
        scrap.issues.forEach(issue => details.append(node('small', issue, 'd-block text-muted')));
        box.append(details);
      }
      content.append(box);
    });
    content.append(node('h6', 'Povezani Pantheon dokumenti', 'mt-2'));
    if (!data.documents.length) content.append(node('p', 'Nema povezanih 6400, 6600 ili 7100 dokumenata.', 'text-muted'));
    else table(content, ['Tip', 'Dokument', 'Vrijednost', 'Valuta'], data.documents.map(d => [d.type, d.number, d.currency === 'KM' || d.currency === 'BAM' ? money(d.value) : number(d.value), d.currency]));
  }
  async function load() {
    const current = ++generation;
    try {
      const response = await fetch(url, {headers: {Accept: 'application/json'}}), result = await response.json();
      if (!response.ok) throw new Error(result.message || 'Troškovi nisu dostupni.');
      if (current === generation) { render(result.data); message(''); }
    } catch (error) { if (current === generation) message(error.message, true); }
  }
  modal.addEventListener('submit', async event => {
    const f = event.target.closest('form[data-action]'); if (!f) return; event.preventDefault(); if (busy) return;
    const payload = {action: f.dataset.action, source_reference: f._reference};
    new FormData(f).forEach((value, key) => payload[key] = value);
    const fingerprint = JSON.stringify(payload);
    if (f._fingerprint !== fingerprint) { f._request = crypto.randomUUID(); f._fingerprint = fingerprint; }
    payload.request_id = f._request; busy = true; modal.querySelectorAll('button[type="submit"]').forEach(b => b.disabled = true);
    try {
      const response = await fetch(url, {method: 'POST', headers: {Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content}, body: JSON.stringify(payload)});
      const result = await response.json(); if (!response.ok) throw new Error(result.message || 'Spremanje nije uspjelo.');
      await load(); message('Sačuvano.');
    } catch (error) { message(error.message, true); }
    finally { busy = false; modal.querySelectorAll('button[type="submit"]').forEach(b => b.disabled = false); }
  });
  modal.addEventListener('shown.bs.modal', load);
  document.getElementById('wo-cost-refresh').addEventListener('click', () => { if (!busy) load(); });
})();
</script>
@endif
