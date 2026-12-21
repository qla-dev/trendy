@if(!empty($workOrderRouteId) && auth()->user()?->getRole() !== 'supplier')
<style>
  /* Bootstrap restores focus to the trigger after closing the modal. */
  #wo-scrap-trigger {
    outline: none !important;
    box-shadow: none !important;
  }
  #wo-scrap-trigger:not(:hover):not(.is-modal-open) {
    background-color: transparent !important;
    box-shadow: none !important;
  }
  body:not(.dark-layout):not(.semi-dark-layout) #wo-scrap-trigger:not(:hover):not(.is-modal-open) {
    color: #5e5873 !important;
  }
  #wo-scrap-trigger.is-modal-open,
  #wo-scrap-trigger:hover:not(:disabled) {
    background-color: rgba(130, 134, 139, .2) !important;
  }
</style>
<div class="modal fade" id="wo-scrap-modal" tabindex="-1" aria-labelledby="wo-scrap-modal-title" aria-hidden="true"
     data-url="{{ route('app-invoice-scrap', ['id' => $workOrderRouteId]) }}">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <div>
          <h5 class="modal-title" id="wo-scrap-modal-title">Evidentiraj škart</h5>
          <small class="text-muted">Radni nalog {{ $invoiceNumberDisplay ?? $workOrderRouteId }}</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
      </div>
      <div class="modal-body">
        <div id="wo-scrap-feedback" role="status" aria-live="polite" tabindex="-1">Učitavanje…</div>
        <div id="wo-scrap-content" hidden></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary me-auto" id="wo-scrap-refresh">Osvježi</button>
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Zatvori</button>
      </div>
    </div>
  </div>
</div>
<script>
(function () {
  const modal = document.getElementById('wo-scrap-modal');
  const content = document.getElementById('wo-scrap-content');
  const feedback = document.getElementById('wo-scrap-feedback');
  const url = modal.dataset.url;
  let busy = false, loading = 0, fieldId = 0;
  // Keep decimal arithmetic on the server; presentation only trims trailing zeros.
  function quantity(value) {
    return String(value == null ? '0' : value).replace(',', '.')
      .replace(/(\.\d*?)0+$/, '$1').replace(/\.$/, '').replace('.', ',');
  }
  function element(tag, text, cls) {
    const node = document.createElement(tag);
    if (text !== undefined) node.textContent = text;
    if (cls) node.className = cls;
    return node;
  }
  function message(text, error) {
    feedback.textContent = text;
    feedback.className = text ? 'alert ' + (error ? 'alert-danger' : 'alert-success') : '';
  }
  function field(form, label, name, value, required, multiline) {
    const wrap = element('div', undefined, 'mb-1');
    const id = 'wo-scrap-field-' + (++fieldId);
    const caption = element('label', label, 'form-label'); caption.htmlFor = id;
    const input = element(multiline ? 'textarea' : 'input');
    input.id = id; input.name = name; input.className = 'form-control';
    if (multiline) input.rows = 2; else input.type = 'text';
    input.value = name.includes('quantity') ? quantity(value || '') : (value || '');
    input.required = !!required; input.maxLength = name === 'reason' ? 1000 : 30;
    if (name.includes('quantity')) input.inputMode = 'decimal';
    wrap.append(caption, input); form.append(wrap); return input;
  }
  function form(parent, action, title, fixed) {
    const f = element('form', undefined, action === 'report' ? '' : 'border rounded p-1 mb-1');
    f.dataset.action = action; f._fixed = fixed || {};
    if (title) f.append(element('h6', title));
    parent.append(f); return f;
  }
  function submitButton(f, label) {
    const button = element('button', label, 'btn btn-primary');
    button.type = 'submit'; f.append(button);
  }
  function operationsField(f, operations, multiple) {
    if (multiple) {
      const group = element('fieldset', undefined, 'border rounded p-1 mb-1');
      group.append(element('legend', 'Operacije za ponavljanje', 'float-none w-auto fs-6 px-50'));
      operations.forEach(op => {
        const wrap = element('div', undefined, 'form-check mb-50');
        const input = element('input'); input.type = 'checkbox'; input.name = 'operation_qids';
        input.value = op.item_qid; input.checked = true; input.className = 'form-check-input';
        input.id = 'wo-scrap-op-' + (++fieldId);
        const label = element('label', op.position + '. ' + op.code.trim() + ' — ' + op.name.trim(), 'form-check-label');
        label.htmlFor = input.id; wrap.append(input, label); group.append(wrap);
      });
      f.append(group); return group;
    }
    const wrap = element('div', undefined, 'mb-1');
    const select = element('select'); select.name = 'operation_qid'; select.className = 'form-select';
    select.id = 'wo-scrap-op-' + (++fieldId);
    const label = element('label', 'Operacija nakon koje je uočen škart (ako je poznata)', 'form-label'); label.htmlFor = select.id;
    const unknown = element('option', 'Nije poznata'); unknown.value = ''; select.append(unknown);
    operations.forEach(op => {
      const option = element('option', op.position + '. ' + op.code.trim() + ' — ' + op.name.trim());
      option.value = op.item_qid; select.append(option);
    });
    wrap.append(label, select); f.append(wrap); return select;
  }
  function reasonField(f, reasons) {
    const wrap = element('div', undefined, 'mb-1');
    const select = element('select'); select.name = 'reason_id'; select.className = 'form-select';
    select.required = true; select.id = 'wo-scrap-reason-' + (++fieldId);
    const label = element('label', 'Razlog škarta', 'form-label'); label.htmlFor = select.id;
    const prompt = element('option', 'Odaberi razlog'); prompt.value = ''; prompt.disabled = true; select.append(prompt);
    reasons.forEach(reason => {
      const option = element('option', reason.name ? reason.name + ' (' + reason.code + ')' : reason.code + ' — naziv nije unesen');
      option.value = reason.id; select.append(option);
    });
    const other = element('option', 'Ostalo / ručni unos'); other.value = 'other'; select.append(other);
    select.value = reasons.some(r => r.name) ? '' : 'other';
    wrap.append(label, select); f.append(wrap);
    if (!reasons.some(r => r.name)) {
      f.append(element('p', reasons.length
        ? 'Razlozi u šifrarniku nemaju unesene nazive. Unesite opis škarta.'
        : 'Nema dostupnih razloga u šifrarniku. Unesite opis škarta.', 'text-muted small'));
    }
    const description = field(f, 'Opis škarta', 'reason', '', false, true);
    function validateDescription() {
      const selected = reasons.find(r => String(r.id) === select.value);
      description.required = !selected || !selected.name;
      description.placeholder = description.required ? 'Unesite razlog, npr. odstupanje ili oštećenje komada' : 'Dodatno pojašnjenje (nije obavezno)';
    }
    select.addEventListener('change', validateDescription); validateDescription();
  }
  function audit(value) {
    if (!value) return '';
    const date = new Date(value.at);
    return (value.name || 'Korisnik ' + value.by) + ' · ' +
      (isNaN(date.getTime()) ? value.at : date.toLocaleString('bs-BA'));
  }
  function render(data) {
    const historyWasOpen = content.querySelector('details')?.open || false;
    content.replaceChildren(); content.hidden = false;
    const p = data.permissions;
    if (data.gross_production_quantity) {
      content.append(element('p', 'Za isporuku: ' + quantity(data.good_target_quantity) +
        ' · Odobreno zamjenskih: ' + quantity(data.approved_replacement_quantity) +
        ' · Ukupno za izradu: ' + quantity(data.gross_production_quantity), 'fw-bold'));
      if (data.plan_sync_required && !data.closed && p.sync_plan) {
        const f = form(content, 'sync_plan', 'Usklađivanje ranije odobrenih zamjena');
        submitButton(f, 'Uskladi dodatnu količinu RN-a');
      }
      const total = document.getElementById('wo-production-quantity');
      const label = document.getElementById('wo-production-quantity-label');
      const breakdown = document.getElementById('wo-production-quantity-breakdown');
      if (total && label && breakdown) {
        total.textContent = quantity(data.gross_production_quantity);
        label.textContent = 'Za izradu';
        breakdown.textContent = 'Za isporuku ' + quantity(data.good_target_quantity) +
          ' · Plan škarta ' + quantity(data.planned_scrap_quantity) +
          (Number(data.planned_waste_quantity) > 0 ? ' · Kalo ' + quantity(data.planned_waste_quantity) : '');
        breakdown.hidden = false;
      }
    }
    if (data.closed) content.append(element('p', 'RN je zaključen ili ima završne dokumente. Korekcije se rade odobrenim Pantheon postupkom.', 'alert alert-info'));
    if (!data.closed && p.report) {
      const f = form(content, 'report');
      field(f, 'Količina škarta', 'quantity', '', true);
      reasonField(f, data.reasons || []);
      operationsField(f, data.operations, false);
      if (p.replace) {
        const wrap = element('div', undefined, 'form-check mb-1');
        const checkbox = element('input'); checkbox.type = 'checkbox'; checkbox.name = 'auto_replace';
        checkbox.id = 'wo-scrap-auto-replace'; checkbox.className = 'form-check-input';
        checkbox.disabled = data.operations.length === 0;
        const label = element('label', 'Automatski odobri zamjensku izradu', 'form-check-label'); label.htmlFor = checkbox.id;
        wrap.append(checkbox, label); f.append(wrap);
        const selected = operationsField(f, data.operations, true); selected.hidden = true;
        checkbox.addEventListener('change', () => selected.hidden = !checkbox.checked);
        f.append(element('p', data.operations.length
          ? 'Za isti RN odobrit će se zamjena u količini novog škarta. Zamjenski komadi prolaze operacije i ponovnu kontrolu.'
          : 'Za odobrenje zamjene RN mora imati operacije za ponavljanje.', 'text-muted small'));
      }
      submitButton(f, 'Sačuvaj škart');
    } else if (!data.closed) {
      content.append(element('p', 'Pregledajte nalaze, prijeme i zamjenske operacije u evidenciji ispod.', 'text-muted'));
    }
    const details = element('details', undefined, 'mt-2');
    details.open = historyWasOpen || !p.report || data.closed;
    details.append(element('summary', 'Evidencija škarta i zamjenske izrade · škart ' + quantity(data.scrap_quantity), 'fw-bold'));
    const history = element('div', undefined, 'pt-1'); details.append(history); content.append(details);
    history.append(element('p', 'Zaprimljeno: ' + quantity(data.received_quantity) + ' · Za preuzimanje: ' + quantity(data.unreceived_quantity)));
    history.append(element('p', 'Nedostaje za zamjenu: ' + quantity(data.missing_replacement_quantity) + ' · U izradi / čeka kontrolu: ' + quantity(data.pending_replacement_quantity), 'fw-bold'));
    if (!data.scraps.length) history.append(element('p', 'Nema evidentiranog škarta.', 'text-muted'));
    data.documents.forEach(d => history.append(element('div', d.acDocType + ' · ' + (d.acKeyView || d.acKey))));
    data.scraps.forEach(scrap => {
      const box = element('article', undefined, 'border rounded p-1 mb-1');
      box.append(element('h6', 'Škart ' + quantity(scrap.quantity) + (scrap.replacement_id ? ' · iz zamjenske izrade' : '')));
      if (scrap.reason_code) box.append(element('small', scrap.reason_code + (scrap.reason_name ? ' — ' + scrap.reason_name : ''), 'text-muted d-block'));
      box.append(element('div', scrap.reason));
      box.append(element('div', 'Preostalo za preuzimanje: ' + quantity(scrap.remaining_quantity)));
      const op = data.operations.find(op => Number(op.item_qid) === Number(scrap.operation_qid));
      box.append(element('small', 'Nalaz: ' + audit(scrap.reported) + (op ? ' · ' + op.position + '. ' + op.code.trim() : ''), 'text-muted d-block'));
      scrap.receipts.forEach(r => box.append(element('small', 'Prijem ' + quantity(r.quantity) + ' · ' + audit(r), 'd-block')));
      if (!data.closed && p.receive && Number(scrap.remaining_quantity) > 0) {
        const f = form(box, 'receive', 'Fizički prijem u skladište škarta', {scrap_id: scrap.id});
        field(f, 'Stvarno preuzeta količina', 'quantity', scrap.remaining_quantity, true); submitButton(f, 'Potvrdi fizički prijem');
      }
      history.append(box);
    });
    if (!data.closed && p.replace && Number(data.unassigned_replacement_quantity) > 0) {
      const f = form(history, 'replace', 'Odobri zamjensku izradu', {});
      field(f, 'Količina za zamjenu', 'quantity', data.unassigned_replacement_quantity, true);
      field(f, 'Razlog / nalog za ponavljanje', 'reason', '', true, true);
      operationsField(f, data.operations, true); submitButton(f, 'Odobri zamjenu');
    }
    data.replacements.forEach(batch => {
      const box = element('article', undefined, 'border rounded p-1 mb-1');
      box.append(element('h6', 'Zamjenska izrada: ' + quantity(batch.quantity)));
      box.append(element('div', batch.reason));
      box.append(element('small', 'Odobrio: ' + audit(batch.approved), 'text-muted d-block'));
      if (batch.source_scrap_id) box.append(element('small', 'Odobrena uz evidentiranje škarta.', 'text-muted d-block'));
      batch.operations.forEach(op => {
        box.append(element('div', op.position + '. ' + op.code.trim() + ' — ' + op.name.trim()));
        if (op.completed) box.append(element('small', 'Završeno: ' + audit(op.completed)
          + (op.completed.net_minutes != null ? ' · Neto rad: ' + quantity(op.completed.net_minutes) + ' min' : ' · Vrijeme nije evidentirano'), 'd-block'));
        else if (!data.closed && p.complete) {
          const f = form(box, 'complete', 'Ponovljena operacija', {replacement_id: batch.id, operation_id: op.id});
          field(f, 'Ukupno neto minuta rada na ovoj zamjenskoj seriji (nakon odbitka pauza i zastoja)', 'net_minutes', '', true);
          submitButton(f, 'Potvrdi završetak operacije');
        }
      });
      if (batch.inspection) box.append(element('p', 'Ponovna kontrola: odobreno ' + quantity(batch.inspection.accepted) + ' · ' + audit(batch.inspection) + ' · ' + batch.inspection.reason));
      else if (!data.closed && p.inspect && batch.operations.every(op => op.completed)) {
        const f = form(box, 'inspect', 'Kontrola zamjenskih komada', {replacement_id: batch.id});
        field(f, 'Ispravna količina (ostatak je škart)', 'accepted_quantity', '', true);
        field(f, 'Uzrok za odbačenu količinu', 'reason', '', false, true); submitButton(f, 'Potvrdi ponovnu kontrolu');
        operationsField(f, batch.operations, false);
      } else if (!batch.inspection) box.append(element('p', 'Čeka završetak operacija i ponovnu kontrolu.'));
      history.append(box);
    });
    syncClosingReceipts(data);
  }
  function syncClosingReceipts(data) {
    if (!data.scraps.length) return;
    const table = document.getElementById('close-work-order-receipts-table');
    const vp = table?.querySelector('tr[data-receipt-target="vp"]');
    if (!vp) return;
    vp.querySelector('.wo-close-receipt-quantity').value = quantity(data.plan_quantity);
    vp.querySelector('.wo-close-receipt-quantity').readOnly = true;
    let scrap = table.querySelector('tr[data-receipt-target="scrap"]');
    if (!scrap) {
      scrap = vp.cloneNode(true); scrap.dataset.receiptTarget = 'scrap';
      scrap.children[0].textContent = 'Skladište škarta'; table.querySelector('tbody').append(scrap);
    }
    scrap.querySelector('.wo-close-receipt-quantity').value = quantity(data.received_quantity);
    scrap.querySelector('.wo-close-receipt-quantity').readOnly = true;
    scrap.lastElementChild.replaceChildren();
    const add = document.getElementById('wo-close-add-scrap-receipt-btn'); if (add) add.hidden = true;
    const text = document.querySelector('#close-work-order-receipts p');
    if (text) text.textContent = 'Prijem škarta preuzima potvrđenu količinu skladišta. Otvoreni prijemi ili manjak zamjenskih komada blokiraju zaključivanje.';
  }
  async function load() {
    const current = ++loading;
    try {
      const response = await fetch(url, {headers: {Accept: 'application/json'}});
      const data = await response.json();
      if (!response.ok) throw new Error(data.message || 'Evidencija nije dostupna.');
      if (current !== loading) return false;
      render(data.data); message(''); return true;
    } catch (error) {
      if (current === loading) message(error.message, true);
      return false;
    }
  }
  modal.addEventListener('submit', async function (event) {
    const f = event.target.closest('form[data-action]'); if (!f) return;
    event.preventDefault(); if (busy) return;
    const payload = Object.assign({}, f._fixed, {action: f.dataset.action});
    new FormData(f).forEach((value, key) => {
      if (!['operation_qids', 'auto_replace'].includes(key) && value !== '' && !(key === 'reason_id' && value === 'other')) payload[key] = value;
    });
    const auto = f.elements.auto_replace;
    if (auto) payload.auto_replace = auto.checked;
    if (f.dataset.action === 'replace' || auto?.checked) {
      payload.operation_qids = Array.from(f.querySelectorAll('[name="operation_qids"]:checked')).map(o => Number(o.value));
      if (!payload.operation_qids.length) { message('Odaberite najmanje jednu operaciju za ponavljanje.', true); return; }
    }
    const signature = JSON.stringify(payload);
    if (f._submission && f._submission.signature !== signature) {
      message('Prethodni zahtjev nema potvrdu. Ponovite isti unos ili prvo osvježite evidenciju.', true); return;
    }
    if (!f._submission) f._submission = {signature, request: crypto.randomUUID()};
    payload.request_id = f._submission.request;
    busy = true; modal.querySelectorAll('button').forEach(b => b.disabled = true);
    feedback.textContent = 'Čuvanje…'; feedback.className = 'alert alert-info';
    try {
      const response = await fetch(url, {method: 'POST', headers: {
        Accept: 'application/json', 'Content-Type': 'application/json',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
      }, body: JSON.stringify(payload)});
      const data = await response.json();
      if (!response.ok) {
        if (response.status >= 400 && response.status < 500) f._submission = null;
        throw new Error(data.message || 'Promjena nije sačuvana.');
      }
      const refreshed = await load();
      if (refreshed) message(data.data.replacement_id
        ? 'Evidentiran škart ' + quantity(payload.quantity) + ' i odobrena zamjenska izrada za istu količinu.'
        : 'Promjena je sačuvana.');
      feedback.focus();
    } catch (error) { message(error.message, true); }
    finally { busy = false; modal.querySelectorAll('button').forEach(b => b.disabled = false); }
  });
  document.getElementById('wo-scrap-refresh').addEventListener('click', () => { if (!busy) load(); });
  const trigger = document.getElementById('wo-scrap-trigger');
  modal.addEventListener('shown.bs.modal', () => {
    trigger?.classList.add('is-modal-open');
    if (!busy) load();
  });
  modal.addEventListener('show.bs.modal', () => trigger?.classList.add('is-modal-open'));
  modal.addEventListener('hidden.bs.modal', () => trigger?.classList.remove('is-modal-open'));
  // Also refresh the closing receipt tab when the page opens.
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', load, {once: true});
  else load();
})();
</script>
@endif
