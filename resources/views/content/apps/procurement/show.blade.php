@extends('layouts/contentLayoutMaster')
@section('title', 'Detalji nabavke sirovina')
@section('content')
@include('content.apps.procurement.common')
@php($pending = count(array_filter($purchase['items'], fn ($item) => !empty($item['price_pending']))) > 0)
@php($inquiry = $purchase['document_type'] === 'inquiry')
@php($fmt = \App\Services\Procurement\ProcurementFormat::class)
@php($access = app(\App\Services\Procurement\ProcurementAccess::class))
<div class="card"><div class="card-header"><h4 class="mb-0">{{ $inquiry ? 'Pregled upita' : 'Narudžba' }} {{ $purchase['number'] }} — {{ $purchase['supplier'] }}</h4><span class="badge bg-light-{{ $due['class'] }}">{{ $due['label'] }}</span></div><div class="card-body">
<p>{{ $inquiry ? 'Datum upita' : 'Datum narudžbe' }}: {{ \Carbon\Carbon::parse($purchase['header']['document_date'] ?? $purchase['created_at'])->format('d.m.Y.') }} · Rok: {{ \Carbon\Carbon::parse($purchase['deadline'])->format('d.m.Y.') }} · {{ ['inquiry'=>'Upit','open'=>'U transportu','partial'=>'U transportu · djelimično stiglo','delivered'=>'Materijal stigao','cancelled'=>'Otkazano'][$status] }}</p>
@if(!empty($purchase['supplier_confirmed_at']))<p class="text-success">Dobavljač je potvrdio narudžbenicu: {{ $purchase['supplier_confirmed_at'] }}</p>@endif
<div class="row g-1 mb-2">@foreach(['carrier'=>'Prijevoznik','department'=>'Odjel','procurement_type'=>'Vrsta nabavke','responsible_person'=>'Odgovorna osoba','reference_person'=>'Referent','valid_until'=>'Važi do','exchange_rate'=>'Kurs','notes'=>'Napomene'] as $field=>$label)@if(!empty($purchase['header'][$field]))<div class="col-md-3"><strong>{{ $label }}:</strong> {{ $purchase['header'][$field] }}</div>@endif @endforeach</div>
@if(!$inquiry)<div class="alert alert-{{ $purchase['sync_status']==='synced' ? 'success':'warning' }} p-1">Pantheon: {{ $purchase['sync_message'] }} {{ $purchase['pantheon_number'] ?? '' }}</div>@endif
<div class="d-flex gap-1 mb-2 flex-wrap">
<a class="btn btn-outline-primary" target="_blank" href="{{ route('app-procurement-print',$purchase['id']) }}">{{ $inquiry ? 'Pregled PDF-a' : 'Isprintaj narudžbenicu' }}</a>@if(!$inquiry)<a class="btn btn-outline-primary" target="_blank" href="{{ route('app-procurement-print',['id'=>$purchase['id'],'items'=>1]) }}">QR artikala — odvojeni papiri</a>@endif
@if($access->can(auth()->user(),'edit') && !$purchase['cancelled_at'] && !$purchase['receipts'] && !$purchase['pantheon_key'])<a class="btn btn-outline-primary" href="{{ route('app-procurement-edit',$purchase['id']) }}">Izmijeni</a>@endif
@if(!$inquiry)<a class="btn btn-outline-primary" href="{{ route('app-procurement-labels',['orders'=>[$purchase['id']]]) }}">Generiši naljepnice</a>@endif
@if($inquiry && !$purchase['cancelled_at'] && $access->can(auth()->user(),'edit'))<form method="post" action="{{ route('app-procurement-confirm-inquiry',$purchase['id']) }}">@csrf<button class="btn btn-primary">Potvrdi upit kao narudžbu</button></form>@endif
@if($access->can(auth()->user(),'manage'))<a class="btn btn-outline-secondary" href="{{ route('app-procurement-draft',$purchase['id']) }}">Pripremi poruku dobavljaču</a>@if(!$inquiry)<form method="post" action="{{ route('app-procurement-sync',$purchase['id']) }}">@csrf<button class="btn btn-outline-secondary">Pokušaj Pantheon prijenos</button></form>@endif @if(in_array($status,['open','inquiry'],true) && !$purchase['pantheon_key'])<form method="post" action="{{ route('app-procurement-cancel',$purchase['id']) }}" data-confirm="Otkazati ovu nabavku?">@csrf<button class="btn btn-outline-danger">Otkaži</button></form>@endif @endif
</div>
<div class="table-responsive"><table class="table procurement-compact"><thead><tr><th>Poz.</th><th>Materijal / dimenzije</th><th>Radni nalozi</th><th class="text-end">Količina</th><th class="text-end">Cijena/JM</th><th>Rabat %</th><th class="text-end">Bez PDV-a</th><th>PDV %</th><th class="text-end">PDV</th><th class="text-end">Ukupno</th><th>Rok / najava</th><th class="text-end">Primljeno / nedostaje</th></tr></thead><tbody>
@foreach($purchase['items'] as $index=>$item)
@php($unit = $item['unit'] ?? 'KG')
@php($lineDue = app(\App\Services\Procurement\ProcurementCalculator::class)->deadline(['document_type'=>$purchase['document_type'],'items'=>[$item],'deadline'=>$item['deadline'] ?? $purchase['deadline'],'cancelled_at'=>$purchase['cancelled_at']]))
<tr class="{{ $lineDue['days']>0 ? 'table-danger':'' }}"><td>{{ $index+1 }}</td><td title="{{ $item['source']['name'] }} · {{ $item['source']['dimensions'] }}">{{ $item['source']['material'] }} · {{ $item['ordered_dimensions'] ?? $item['source']['dimensions'] }}</td><td>@foreach($item['allocations'] ?? [['source'=>$item['source'],'quantity'=>$item['quantity']]] as $allocation)@if(empty($allocation['source']['stock_order']))<a title="{{ $allocation['quantity'] }} {{ $unit }}" href="{{ route('app-invoice-preview',$allocation['source']['work_order_key']) }}">{{ $allocation['source']['work_order'] }}</a>@else Za skladište @endif @endforeach</td><td class="text-end">{{ $fmt::quantity($item['quantity'],$unit) }} {{ $unit }}</td><td class="text-end">{{ !empty($item['price_pending']) ? '—' : $fmt::number($item['price'],6,true) }}</td><td>{{ $fmt::number($item['discountRate'] ?? '0',2,true) }}</td><td class="text-end">{{ !empty($item['price_pending']) ? '—' : $fmt::number($item['net']) }}</td><td>{{ $fmt::number($item['vatRate'],2,true) }}</td><td class="text-end">{{ !empty($item['price_pending']) ? '—' : $fmt::number($item['vat']) }}</td><td class="text-end">{{ !empty($item['price_pending']) ? '—' : $fmt::number($item['gross']) }}</td><td title="{{ $item['delay_reason'] ?? '' }}">{{ $item['deadline'] ?? $purchase['deadline'] }} · {{ $lineDue['label'] }} @if(!empty($item['expected_date']))· Najava: {{ $item['expected_date'] }}@endif</td><td class="text-end">{{ $fmt::quantity($item['received'],$unit) }} / {{ $fmt::quantity(bcsub($item['quantity'],$item['received'],6),$unit) }} {{ $unit }}</td></tr>
@endforeach
</tbody><tfoot><tr><th colspan="6">UKUPNO</th><th class="text-end">{{ $pending ? '—' : $fmt::number($purchase['totals']['net']) }}</th><th></th><th class="text-end">{{ $pending ? '—' : $fmt::number($purchase['totals']['vat']) }}</th><th colspan="3">{{ $pending ? '—' : $fmt::number($purchase['totals']['gross']) }} {{ $purchase['currency'] }}</th></tr></tfoot></table></div>
<p class="mt-1">Ukupni rabat: {{ $fmt::number(array_reduce($purchase['items'],fn($sum,$line)=>bcadd($sum,$line['discount'] ?? '0',2),'0')) }} {{ $purchase['currency'] }}. Pokušaji prijenosa: {{ $purchase['sync_attempts'] }}.</p>
</div></div>
@php($qualityUser = auth()->user())
@if(!$inquiry && $qualityUser && method_exists($qualityUser,'canSeeFaza3Preview') && $qualityUser->canSeeFaza3Preview())
@php($canInspect = $qualityUser->canRecordQuality() && !$purchase['cancelled_at'])
@php($lineNames = collect($purchase['items'])->mapWithKeys(fn ($line) => [$line['id'] => $line['source']['material'] . ' · ' . ($line['ordered_dimensions'] ?? $line['source']['dimensions'])]))
<div class="card" id="ulazna-kontrola"><div class="card-header"><h4 class="mb-0">Ulazna kontrola</h4></div><div class="card-body">
<p class="text-muted">Neispravan primljeni materijal se izdvaja iz raspoloživog za proizvodnju dok se nalaz ne riješi. RN-ovi za koje je stavka naručena vide manjak. Odbijena sirovina nije proizvodni škart.</p>
@if($errors->has('procurement'))<div class="alert alert-danger p-1">{{ $errors->first('procurement') }}</div>@endif
@if($canInspect && collect($purchase['items'])->contains(fn ($line) => bccomp($line['received'] ?? '0','0',6) > 0))
<form method="post" action="{{ route('app-procurement-inspection',$purchase['id']) }}" class="row g-1 align-items-end mb-2">@csrf
<input type="hidden" name="submission" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
<div class="col-md-4"><label class="form-label" for="inspection-line">Stavka</label><select class="form-select" id="inspection-line" name="line_id" required>@foreach($purchase['items'] as $line)@if(bccomp($line['received'] ?? '0','0',6) > 0)<option value="{{ $line['id'] }}">{{ $lineNames[$line['id']] }} (primljeno {{ $fmt::quantity($line['received'],$line['unit'] ?? 'KG') }} {{ $line['unit'] ?? 'KG' }})</option>@endif @endforeach</select></div>
<div class="col-6 col-md-2"><label class="form-label" for="inspection-quantity">Neispravna količina</label><input class="form-control" id="inspection-quantity" name="quantity" inputmode="decimal" required></div>
<div class="col-6 col-md-2"><label class="form-label" for="inspection-reason">Razlog</label><select class="form-select" id="inspection-reason" name="reason">@foreach(\App\Services\Procurement\ProcurementService::INSPECTION_REASONS as $value=>$label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></div>
<div class="col-md-4"><label class="form-label" for="inspection-note">Opis</label><input class="form-control" id="inspection-note" name="note" maxlength="1000" placeholder="npr. udubljenje na 3 lima"></div>
<div class="col-md-8"><div class="form-check"><input class="form-check-input" type="checkbox" id="inspection-complaint" name="complaint" value="1"><label class="form-check-label" for="inspection-complaint">Otvori reklamaciju dobavljaču za ovu količinu</label></div></div>
<div class="col-md-4 text-md-end"><button class="btn btn-danger">Izdvoji neispravan materijal</button></div>
</form>
@endif
@if(!empty($purchase['inspections']))
<div class="table-responsive"><table class="table table-sm"><thead><tr><th>Datum</th><th>Stavka</th><th class="text-end">Količina</th><th>Razlog</th><th>Kontrolor</th><th>Status</th><th></th></tr></thead><tbody>
@foreach(array_reverse($purchase['inspections']) as $inspection)
@php($line = collect($purchase['items'])->firstWhere('id',$inspection['line_id']))
<tr><td>{{ \Carbon\Carbon::parse($inspection['at'])->format('d.m.Y. H:i') }}</td><td>{{ $lineNames[$inspection['line_id']] ?? '' }}</td>
<td class="text-end">{{ $fmt::quantity($inspection['quantity'],$line['unit'] ?? 'KG') }} {{ $line['unit'] ?? 'KG' }}</td>
<td>{{ \App\Services\Procurement\ProcurementService::INSPECTION_REASONS[$inspection['reason']] ?? $inspection['reason'] }}@if($inspection['note'] !== ''): {{ $inspection['note'] }}@endif @if($inspection['complaint_id'])<br><small class="text-muted">Reklamacija {{ collect($purchase['complaints'])->firstWhere('id',$inspection['complaint_id'])['number'] ?? '' }}</small>@endif</td>
<td>{{ $inspection['user_name'] }}</td>
<td><span class="badge bg-light-{{ ['blocked'=>'danger','released'=>'success','returned'=>'secondary'][$inspection['status']] }}">{{ ['blocked'=>'Izdvojeno iz proizvodnje','released'=>'Pušteno u proizvodnju','returned'=>'Vraćeno dobavljaču'][$inspection['status']] }}</span>@if($inspection['resolution'])<br><small class="text-muted">{{ $inspection['resolution']['notes'] }} ({{ $inspection['resolution']['user_name'] }})</small>@endif</td>
<td>@if($canInspect && $inspection['status']==='blocked')<form method="post" action="{{ route('app-procurement-inspection-resolve',[$purchase['id'],$inspection['id']]) }}" class="d-flex flex-wrap gap-50">@csrf<input class="form-control form-control-sm" name="notes" required maxlength="1000" placeholder="Napomena" aria-label="Napomena uz rješenje" style="min-width:10rem"><button class="btn btn-sm btn-outline-success" name="resolution" value="released">Pusti u proizvodnju</button><button class="btn btn-sm btn-outline-secondary" name="resolution" value="returned">Vraćeno dobavljaču</button></form>@endif</td></tr>
@endforeach
</tbody></table></div>
@else<p class="mb-0 text-muted">Nema nalaza ulazne kontrole.</p>@endif
</div></div>
@endif
@endsection
@section('page-script')<script src="{{ asset('js/scripts/pages/procurement.js') }}?v=2"></script>@endsection
