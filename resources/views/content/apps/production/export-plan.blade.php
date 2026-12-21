<section id="export-plan" data-url="{{ route('app-export-plan-data') }}" data-packing-url="{{ route('app-export-plan-packing') }}" data-preview-url="{{ url('/app/invoice/preview') }}">
  <div class="content-header row">
    <div class="col-12 mb-2"><h2 class="mb-0">Plan izvoza</h2></div>
  </div>
  <form id="export-plan-filters" class="card mb-2">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-1">
      <h4 class="mb-0">Filter plana izvoza</h4>
      <div class="d-flex align-items-center flex-wrap gap-2">
        <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="collapse" data-bs-target="#ep-filter-fields" aria-controls="ep-filter-fields" aria-expanded="false"><i data-feather="filter" class="me-50"></i>Prikaži filtere</button>
        <button type="reset" class="btn btn-outline-danger btn-sm"><i data-feather="trash-2" class="me-50"></i>Obriši filter</button>
      </div>
    </div>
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
    <div class="col-md-3 d-flex align-items-end"><button class="btn btn-primary w-100" type="submit"><i data-feather="filter" class="me-50"></i>Primijeni filtere</button></div>
    </div></div></div>
  </form>
  <div id="ep-feedback" role="status" aria-live="polite"></div>
  <div id="ep-pending"></div>
  <div class="card invoice-list-wrapper">
    <div id="ep-results"></div>
    <div class="card-footer d-flex justify-content-between align-items-center gap-50">
      <button type="button" class="btn btn-outline-secondary btn-sm" id="ep-prev">Prethodna</button>
      <span id="ep-page" role="status" class="small text-center"></span>
      <button type="button" class="btn btn-outline-secondary btn-sm" id="ep-next">Sljedeća</button>
    </div>
  </div>
</section>
<div class="modal fade" id="ep-packing-modal" tabindex="-1" aria-labelledby="ep-packing-title" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><h5 id="ep-packing-title" class="modal-title">Pakovanje pozicije</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button></div><div class="modal-body"><div id="ep-packing-feedback" role="status" aria-live="polite"></div><form id="ep-packing-form"></form></div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Odustani</button><button type="submit" form="ep-packing-form" class="btn btn-primary" id="ep-packing-save">Sačuvaj</button></div></div></div></div>
<style>
  @include('content.apps.invoice.partials.order-list-action-style')
  #export-plan, #ep-results { min-width: 0; max-width: 100%; }
  #ep-results .table-responsive { width: 100%; }
  #ep-results .invoice-list-table { width: 100%; min-width: 1180px; table-layout: fixed; }
  #ep-results .invoice-list-table > :not(caption) > * > * { padding: .72rem 1.5rem; }
  #ep-results .invoice-list-table tbody tr[data-position] { height: 3.94rem; }
  #ep-results .invoice-list-table thead th { white-space: normal; }
  #ep-results th:nth-child(1), #ep-results th:nth-child(9) { width: 12%; }
  #ep-results th:nth-child(3) { width: 7%; }
  #ep-results th:nth-child(4), #ep-results th:nth-child(5), #ep-results th:nth-child(6), #ep-results th:nth-child(7) { width: 8%; }
  #ep-results th:nth-child(8) { width: 10%; }
  #ep-results .invoice-list-table tbody tr:hover > * { background-color: #f8f8fc; }
  #ep-results .ep-cell-lines { line-height: 16px; }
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
  #ep-results .wo-eye-action:disabled { opacity: .45; cursor: default; }
  #ep-results .wo-eye-action:not(:disabled) { cursor: pointer; }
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
  const modalElement = document.getElementById('ep-packing-modal'), form = document.getElementById('ep-packing-form'), save = document.getElementById('ep-packing-save');
  let data = null, selected = null, action = '', page = 1, busy = false, generation = 0;
  let activeStatus = null;
  let activeHistory = null;
  const labels = {waiting:'Čeka spremnu količinu', ready:'Spremno za pakovanje', packing:'Pakovanje u toku', ready_to_close:'Spremno za zatvaranje', closed:'Pakovanje zatvoreno', shipped:'Otpremljeno', review:'Potrebna provjera'};
  const q = v => String(v ?? '').replace(/(\.\d*?)0+$/, '$1').replace(/\.$/, '').replace('.', ',');
  const date = v => v ? v.split('-').reverse().join('.') : 'Rok nije potvrđen';
  const audit = v => v.name + ' · ' + new Date(v.at).toLocaleString('hr-HR', {timeZone:'Europe/Sarajevo'});
  const el = (tag, text, cls) => {const n = document.createElement(tag); if (text != null) n.textContent = text; if (cls) n.className = cls; return n;};
  function message(id, text, error) { const box = document.getElementById(id); box.textContent = text; box.className = text ? 'border rounded p-1 mb-1 ' + (error ? 'text-danger' : 'text-info') : ''; }
  function pendingPrefix() { return 'ep-packing:' + data.request_namespace + ':' + data.actor_id + ':'; }
  function pendingButtons() {
    const box = document.getElementById('ep-pending'); box.replaceChildren(); if (!data?.can_pack) return;
    try { for (let i=0;i<sessionStorage.length;i++) { const key = sessionStorage.key(i); if (!key.startsWith(pendingPrefix())) continue; const saved = JSON.parse(sessionStorage.getItem(key)); if (!saved?.payload) continue;
      const button = el('button', 'Ponovi nepotvrđeni zahtjev: ' + saved.payload.order_key + ' / ' + saved.payload.position, 'btn btn-outline-warning mb-1'); button.type = 'button'; button.onclick = () => send(saved.payload, key); box.append(button);
    }} catch (_) {}
  }
  async function load() {
    const current = ++generation; const params = new URLSearchParams(new FormData(filters)); params.set('page', page);
    message('ep-feedback', 'Učitavanje plana izvoza…');
    try { const r = await fetch(root.dataset.url + '?' + params, {headers:{Accept:'application/json'}}), body = await r.json(); if (!r.ok) throw new Error(body.message || 'Pregled nije dostupan.'); if (generation !== current) return;
      data = body.data; page = data.page; const picker = document.getElementById('ep-provider'), chosen = picker.value; picker.replaceChildren(el('option','Svi izvođači')); picker.firstChild.value = '';
      data.providers.forEach(p => {const o=el('option', p.name || p.code); o.value=p.id; picker.append(o);}); picker.value=chosen;
      render(); pendingButtons(); message('ep-feedback', ''); return true;
    } catch (e) { if (current === generation) message('ep-feedback', e.message, true); return false; }
  }
  function iconButton(label, icon) {
    const trigger = el('button', null, 'wo-eye-action');
    trigger.type = 'button';
    trigger.title = label;
    trigger.setAttribute('aria-label', label);
    trigger.innerHTML = feather.icons[icon].toSvg({ 'aria-hidden': 'true' });
    return trigger;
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
    results.replaceChildren(); const wrap=el('div',null,'table-responsive'), table=el('table',null,'invoice-list-table table mb-0'), head=el('thead'), hr=el('tr');
    ['Narudžba / pozicija','Naručitelj / proizvod','Traženo','Spremno ukupno','Zapakovano','Otpremljeno','Broj paketa','Rok isporuke','Status / razlog','Akcije'].forEach(v=>hr.append(el('th',v))); hr.lastElementChild.classList.add('wo-invoice-list-action-col'); head.append(hr); const body=el('tbody'); let previous=null;
    for (const row of data.rows) {
      const group = data.group === 'customer' ? row.customer : data.group === 'deadline' ? date(row.deadline) : data.group === 'order' ? row.order_number : null;
      if (group !== null && group !== previous) {const tr=el('tr',null,'ep-group'), th=el('th',group); th.colSpan=10; th.scope='colgroup'; tr.append(th); body.append(tr); previous=group;}
      const tr=el('tr'); tr.dataset.position=row.reference;
      const identity=el('td',row.order_number+' / '+row.position,'ep-cell-lines');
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
        controls.append(pack);
      }
      if (data.can_pack) {
        const close = iconButton('Zatvori poziciju', 'check-circle');
        close.disabled = !row.can_close;
        if (close.disabled) close.title = 'Zatvori poziciju · Potrebna je cijela zapakovana količina i potvrđeni izvori.';
        close.onclick = () => open(row, 'close');
        controls.append(close);
      }
      controls.append(historyButton(row));
      actions.append(controls);
      tr.append(actions);
      body.append(tr);
    }
    table.append(head,body); wrap.append(table); results.append(wrap); if(!data.rows.length) results.append(el('p','Nema pozicija za odabrane filtere.','p-1 mb-0'));
    document.getElementById('ep-page').textContent='Stranica '+data.page+' / '+Math.max(1,Math.ceil(data.total/data.per_page))+' · '+data.total+' pozicija';
    document.getElementById('ep-prev').disabled=data.page<=1; document.getElementById('ep-next').disabled=data.page*data.per_page>=data.total;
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
  async function send(payload, storageKey) {
    if(busy)return; busy=true; save.disabled=true;
    try {const r=await fetch(root.dataset.packingUrl,{method:'POST',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content},body:JSON.stringify(payload)}), body=await r.json();
      if(r.ok || (r.status>=400&&r.status<500)) try{sessionStorage.removeItem(storageKey);}catch(_){}
      if(!r.ok)throw new Error(body.message||'Spremanje nije uspjelo.'); bootstrap.Modal.getInstance(modalElement)?.hide(); const refreshed = await load(); message('ep-feedback',refreshed ? 'Sačuvano. Pantheon otprema ostaje zaseban podatak.' : 'Pakovanje je sačuvano, ali pregled nije osvježen. Ponovo primijeni filtere.', !refreshed);
    }catch(e){message('ep-packing-feedback',e.message,true); message('ep-feedback',e.message,true);}finally{busy=false;save.disabled=false;pendingButtons();}
  }
  form.onsubmit=async event=>{event.preventDefault();if(busy||!selected)return;
    const payload={action,order_key:selected.order_key,position:selected.position,item_id:selected.id,snapshot_token:selected.snapshot_token};
    if(action==='pack'){payload.allocations=Array.from(form.querySelectorAll('[data-rn]')).filter(i=>i.value.trim()!==''&&Number(i.value.replace(',','.'))!==0).map(i=>({work_order_key:i.dataset.rn,quantity:i.value.trim()})); payload.note=form.querySelector('[name=note]').value;}
    const digest=Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256',new TextEncoder().encode(JSON.stringify(payload))))).map(v=>v.toString(16).padStart(2,'0')).join('');
    const key=pendingPrefix()+digest; let saved; try{saved=JSON.parse(sessionStorage.getItem(key));}catch(_){} saved||={payload:{...payload,request_id:crypto.randomUUID()}}; try{sessionStorage.setItem(key,JSON.stringify(saved));}catch(_){} await send(saved.payload,key);
  };
  filters.onsubmit=e=>{e.preventDefault();page=1;load();};
  filters.onreset = () => setTimeout(() => {
    filters.querySelectorAll('.shared-filter-date').forEach(input => {
      input._flatpickr?.setDate(input.id === 'ep-from' ? input.dataset.minDate : '');
    });
    page = 1;
    load();
  }, 0);
  document.getElementById('ep-prev').onclick=()=>{if(page>1){page--;load();}}; document.getElementById('ep-next').onclick=()=>{page++;load();};
  const initial = new URLSearchParams(location.search); if(initial.get('export_order')) filters.elements.order.value=initial.get('export_order');
  load();
});
</script>
