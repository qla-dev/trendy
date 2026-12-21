<?php

namespace App\Services\WorkOrder;

use App\Models\User;
use App\Services\Production\PantheonProductionSource;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class PantheonRemainderGateway
{
    private ?bool $hasStatement = null;
    public function connection(): ConnectionInterface { return DB::connection(config('services.work_order.target_connection', 'work_order_target')); }
    public function wip(): string { return config('work_order_closing.work_in_progress_warehouse', 'Proizvodnja u toku - skladište'); }
    public function destination(): string { return 'Skladište viškova'; }

    public function order(string $locator, bool $lock = false): array
    {
        $key = preg_replace('/\D+/', '', $locator);
        if (strlen($key) !== 13) throw new InvalidArgumentException('Ključ RN-a nije ispravan.');
        $hint = $lock ? ' WITH (UPDLOCK,HOLDLOCK)' : '';
        $row = $this->connection()->selectOne("SELECT TOP 1 * FROM dbo.tHF_WOEx$hint WHERE acKey=? OR REPLACE(REPLACE(acKeyView,'-',''),' ','')=?", [$key, $key]);
        if (!$row) throw new RuntimeException('Radni nalog nije pronađen.');
        return (array) $row;
    }

    public function items(string $key): array
    {
        $this->hasStatement ??= $this->connection()->getSchemaBuilder()->hasColumn('dbo.tHF_WOExItem', 'acStatement');
        $statement = $this->hasStatement ? 'i.acStatement' : DB::raw("CAST('' AS varchar(1)) AS acStatement");
        return $this->connection()->table('dbo.tHF_WOExItem as i')->leftJoin('dbo.tHE_SetItem as s', 's.acIdent', '=', 'i.acIdent')
            ->where('i.acKey', $key)->orderBy('i.anNo')->get(['i.anQId', 'i.anNo', 'i.acIdent', 'i.acDescr', 'i.acUM', 'i.acOperationType',
                'i.acIssueFinished', 'i.anPlanQty', 'i.anQty', 'i.anQty1', 'i.anQtyBase', $statement, 's.acSetOfItem'])
            ->map(function ($row) {
                $code = trim($row->acIdent); $name = trim($row->acDescr ?? '');
                $operation = in_array(trim($row->acOperationType), ['D', 'O'], true) || trim($row->acSetOfItem) === 'OPR';
                $checkpoint = in_array(strtoupper($code), ['OP50', 'OP60'], true) || str_contains(mb_strtolower($name), 'bravar') || str_contains(mb_strtolower($name), 'kontrol');
                return ['id' => (int) $row->anQId, 'position' => (int) $row->anNo, 'code' => $code, 'name' => $name, 'unit' => trim($row->acUM),
                    'operation' => $operation, 'checkpoint' => $checkpoint, 'finished' => trim($row->acIssueFinished) === 'Y',
                    'basis' => (int) $row->anQtyBase, 'norm' => self::number($row->anPlanQty), 'actual_quantity' => self::number($row->anQty),
                    'statement' => trim($row->acStatement ?? '')];
            })->all();
    }

    public function finalDocuments(string $key): bool
    {
        return $this->connection()->table('dbo.tHE_Move as m')->whereIn('m.acDocType', ['6100', '6600', '7100', '7300'])
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('dbo.tHF_LinkMoveWOEx as l')->whereColumn('l.acKey', 'm.acKey')->where('l.acLnkKey', $key))->exists();
    }

    public function deliveries(string $key, string $quantity): array
    {
        $source = app(PantheonProductionSource::class); $current = $source->workOrders([$key])[$key] ?? null; $result = [];
        foreach ($current['order_positions'] ?? [] as $position) {
            $item = $this->connection()->table('dbo.tHE_OrderItem')->where('acKey', $position['order_key'])->where('anNo', $position['position'])->first(['anQty', 'anQtyDispDoc']);
            // Resolve the small candidate set first. A correlated OR/NOT EXISTS
            // over every historical RN takes minutes on the native database.
            $relatedKeys = $this->connection()->table('dbo.tHF_LinkWOExOrderItem')->where('acLnkKey', $position['order_key'])
                ->where('anLnkNo', $position['position'])->pluck('acKey')->map(fn ($v) => trim($v))->all();
            $headers = $this->connection()->table('dbo.tHF_WOEx')->where('acLnkKey', $position['order_key'])
                ->where('anLnkNo', $position['position'])->pluck('acKey')->map(fn ($v) => trim($v))->all();
            foreach (array_chunk($headers, 500) as $chunk) {
                $withLinks = $this->connection()->table('dbo.tHF_LinkWOExOrderItem')->whereIn('acKey', $chunk)
                    ->distinct()->pluck('acKey')->map(fn ($v) => trim($v))->all();
                $relatedKeys = array_merge($relatedKeys, array_diff($chunk, $withLinks));
            }
            $orders = $source->workOrders(array_values(array_unique($relatedKeys)));
            $coverage = '0'; $certain = $item !== null;
            foreach ($orders as $relatedKey => $relatedOrder) {
                if (count($relatedOrder['order_positions']) !== 1) $certain = false;
                $coverage = bcadd($coverage, (string) $relatedKey === $key ? $quantity : $relatedOrder['plan_quantity'], 6);
            }
            $required = $item ? self::number($item->anQty) : null;
            $gap = $certain ? bcsub($required, $coverage, 6) : null;
            $result[] = $position + ['required_quantity' => $required, 'dispatched_quantity' => $item ? self::number($item->anQtyDispDoc) : null,
                'planned_coverage' => $certain ? $coverage : null, 'planned_gap' => $gap !== null && bccomp($gap, '0', 6) > 0 ? $gap : ($certain ? '0.000000' : null),
                'coverage_note' => $certain ? null : 'Raspodjela RN-a na više pozicija nije potvrđena; količina narudžbe ostaje nepromijenjena.'];
        }
        return $result;
    }

    public function updatePlan(array $order, string $quantity, string $plannedScrap, int $actor): array
    {
        $this->connection()->table('dbo.tHF_WOEx')->where('acKey', trim($order['acKey']))->update([
            'anPlanQty' => $quantity, 'anPlanScrapQty' => $plannedScrap, 'adTimeChg' => now(), 'anUserChg' => $actor,
        ]);
        return $this->order(trim($order['acKey']));
    }

    public function sources(string $key): array
    {
        $db = $this->connection(); $materials = array_values(array_filter($this->items($key), fn ($i) => !$i['operation']));
        $rows = $db->table('dbo.tHE_MoveItem as i')->join('dbo.tHE_Move as m', 'm.acKey', '=', 'i.acKey')
            ->whereIn('m.acDocType', ['2005', '6400'])->where('i.anQty', '>', 0)
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('dbo.tHF_LinkMoveWOEx as l')->whereColumn('l.acKey', 'm.acKey')->where('l.acLnkKey', $key))
            ->orderBy('m.acKey')->orderBy('i.anNo')->get(['i.anQId', 'i.anNo', 'i.acIdent', 'i.acName', 'i.acUM', 'i.anQty', 'i.anStockPrice', 'i.anPVValue',
                'm.acKey', 'm.acKeyView', 'm.acDocType', 'm.adDate', 'm.acIssuer', 'm.acReceiver', 'm.acIssuerStock', 'm.acReceiverStock', 'm.acCurrency']);
        $links = $rows->isEmpty() ? collect() : $db->table('dbo.tHF_LinkMoveItemWOExItem')->whereIn('anMoveItemQId', $rows->pluck('anQId'))
            ->whereIn('anWOExItemQid', array_column($materials, 'id'))->get(['anMoveItemQId', 'anWOExItemQid'])->groupBy('anMoveItemQId');
        return $rows->map(function ($row) use ($materials, $links) {
            $ids = isset($links[$row->anQId]) ? $links[$row->anQId]->pluck('anWOExItemQid')->map(fn ($v) => (int) $v)->unique()->values()->all() : [];
            if (!$ids) $ids = array_column(array_filter($materials, fn ($item) => mb_strtolower($item['code']) === mb_strtolower(trim($row->acIdent))), 'id');
            return ['id' => (int) $row->anQId, 'position' => (int) $row->anNo, 'document_key' => trim($row->acKey), 'document_number' => trim($row->acKeyView ?: $row->acKey),
                'document_type' => trim($row->acDocType), 'document_date' => Carbon::parse($row->adDate)->toDateString(),
                'code' => trim($row->acIdent), 'name' => trim($row->acName), 'unit' => trim($row->acUM),
                'quantity' => self::number($row->anQty), 'price' => self::number($row->anStockPrice), 'value' => self::number($row->anPVValue),
                'currency' => trim($row->acCurrency), 'issuer' => trim($row->acIssuer), 'receiver' => trim($row->acReceiver),
                'issuer_stock' => trim($row->acIssuerStock), 'receiver_stock' => trim($row->acReceiverStock), 'material_item_ids' => $ids];
        })->all();
    }

    public function findReturnDocument(string $key, string $id): ?array
    {
        $row = $this->connection()->table('dbo.tHE_Move as m')->join('dbo.tHE_MoveItem as i', 'i.acKey', '=', 'm.acKey')
            ->where('m.acDocType', '1U00')->where('m.acInternalNote', 'FAZA3_RETURN:' . $id)
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('dbo.tHF_LinkMoveWOEx as l')->whereColumn('l.acKey', 'm.acKey')->where('l.acLnkKey', $key))
            ->first(['m.acKey', 'm.acKeyView', 'm.acIssuer', 'm.acReceiver', 'm.acIssuerStock', 'm.acReceiverStock', 'm.anValue', 'i.acIdent', 'i.anQty']);
        if (!$row) return null;
        if (trim($row->acIssuer) !== $this->wip() || trim($row->acReceiver) !== $this->destination() || $row->acIssuerStock !== 'Y' || $row->acReceiverStock !== 'Y') {
            throw new RuntimeException('Postojeći 1U00 nema potvrđena oba skladišna kraka; potrebna je provjera.');
        }
        return ['key' => trim($row->acKey), 'number' => trim($row->acKeyView ?: $row->acKey), 'type' => '1U00',
            'code' => trim($row->acIdent), 'quantity' => self::number($row->anQty), 'value' => self::number($row->anValue)];
    }

    public function postWipReturn(array $order, array $source, array $record, User $actor): array
    {
        if ($record['origin'] !== 'wip' || $source['document_type'] !== '2005') throw new RuntimeException('Već razduženi ostatak čeka potvrđenu korekciju.');
        $key = trim($order['acKey']);
        if ($existing = $this->findReturnDocument($key, $record['id'])) return $existing;
        $db = $this->connection();
        $type = $db->table('dbo.tPA_SetDocType')->where('acDocType', '1U00')->first(['acReceiver', 'acEvidence']);
        if (!$type || trim($type->acReceiver) !== $this->destination() || trim($type->acEvidence) === 'T') throw new RuntimeException('Nije potvrđena konfiguracija dokumenta 1U00 za skladište viškova.');
        foreach ([$this->wip(), $this->destination()] as $warehouse) {
            $subject = $db->table('dbo.tHE_SetSubj')->where('acSubject', $warehouse)->first(['anQId', 'acStockManage']);
            if (!$subject || trim($subject->acStockManage) === '0') throw new RuntimeException('Skladište ne vodi potvrđenu zalihu: ' . $warehouse);
        }
        $stock = $db->selectOne('SELECT TOP 1 anQId,anStock,anValue FROM dbo.tHE_Stock WITH(UPDLOCK,HOLDLOCK) WHERE acWarehouse=? AND acIdent=?', [$this->wip(), $source['code']]);
        $quantity = $record['quantity'];
        if (!$stock || bccomp(self::number($stock->anStock), $quantity, 6) < 0) throw new RuntimeException('Na proizvodnji u toku nema dovoljno fizički evidentirane zalihe.');
        $stockQuantity = self::number($stock->anStock); $stockValue = self::number($stock->anValue);
        if (bccomp($stockValue, '0', 6) < 0 || (bccomp($stockValue, '0', 6) === 0 && bccomp($source['price'], '0', 6) > 0)) {
            throw new RuntimeException('Vrijednost zalihe proizvodnje u toku nije usklađena s izvorom. Fizički povrat je sačuvan; potrebna je provjera vrijednosti.');
        }
        $price = bcdiv($stockValue, $stockQuantity, 12);
        $value = bcdiv(bcmul($stockValue, $quantity, 12), $stockQuantity, 6);
        $catalog = $db->table('dbo.tHE_SetItem')->where('acIdent', $source['code'])->first(['anQId', 'acName', 'acUM']);
        if (!$catalog || strtoupper(trim($catalog->acUM)) !== strtoupper($source['unit'])) throw new RuntimeException('Jedinica materijala ne odgovara izvornom dokumentu; potrebna je provjera.');
        $mapping = config('work_order_closing.pantheon_maker_map', []);
        $maker = trim((string) ($mapping[mb_strtolower($actor->username ?? '')] ?? $actor->name));
        if (!$db->table('dbo.tHE_SetSubj')->where('acSubject', $maker)->exists()) throw new RuntimeException('Korisnik nema potvrđenu Pantheon odgovornu osobu. Fizički povrat ostaje sačuvan.');
        $now = Carbon::now(); $date = Carbon::parse($record['received']['date'])->startOfDay();
        $number = app(PantheonDocumentNumberGenerator::class)->next($db, '1U00', $date);
        $writer = app(PantheonDocumentWriter::class);
        $header = $writer->insertHeader($db, $number, $order, ['issuer' => $this->wip(), 'receiver' => $this->destination(),
            'issuer_stock' => 'Y', 'receiver_stock' => 'Y', 'maker' => $maker, 'department' => trim($order['acDept'] ?? ''),
            'department_qid' => $order['anDeptQId'] ?? null, 'way_of_sale' => 'P', 'total_value' => $value, 'internal_note' => 'FAZA3_RETURN:' . $record['id']], $now, (int) $actor->id);
        $db->table('dbo.tHE_Move')->where('anQId', $header)->update(['adDate' => $date, 'adDateInv' => $date, 'adDateVAT' => $date, 'adDateDue' => $date]);
        $note = 'FAZA 3 / ' . $record['reference'] . ' / RN ' . $key . ' / Izvor ' . $source['document_number'] . ':' . $source['position']
            . ' / Dimenzije: ' . $record['dimensions'] . ' / Fizički prijem: ' . $record['received']['name'] . ' / Razlog: ' . $record['reason'];
        $moveItem = $writer->insertItem($db, ['acKey' => $number['key'], 'anNo' => 1, 'acIdent' => $source['code'], 'acName' => $catalog->acName,
            'acUM' => $source['unit'], 'anQty' => $quantity, 'anQtyTemp' => $quantity, 'anPrice' => $price, 'anStockPrice' => $price,
            'anPriceCurrency' => $price, 'anPVValue' => $value, 'anPVVATBase' => $value, 'anPVForPay' => $value,
            'anPVOCValue' => $value, 'anPVOCVATBase' => $value, 'anPVOCForPay' => $value, 'acVATCode' => 'I0', 'anVAT' => 0,
            'acLnkKey' => $source['document_key'], 'anLnkNo' => $source['position'], 'acNote' => mb_substr($note, 0, 4000),
            'anMoveQId' => $header, 'anIdentQId' => (int) $catalog->anQId, 'anDeptQId' => (int) $db->table('dbo.tHE_Move')->where('anQId', $header)->value('anDeptQId'),
            'adTimeIns' => $now, 'adTimeChg' => $now, 'anUserIns' => (int) $actor->id, 'anUserChg' => (int) $actor->id]);
        $writer->linkWorkOrder($db, $number, $header, $key, 'P', $now, (int) $actor->id);
        $writer->linkItem($db, $number, 1, $moveItem, (int) $record['material_item_id'], $now, (int) $actor->id, 'A ');
        $db->table('dbo.tHE_Stock')->where('anQId', (int) $stock->anQId)->update(['anStock' => bcsub($stockQuantity, $quantity, 6),
            'anValue' => bcsub($stockValue, $value, 6), 'adTimeChg' => $now, 'anUserChg' => (int) $actor->id]);
        app(PantheonFinishedGoodsStockService::class)->receive($db, $this->destination(), $source['code'], $quantity, $value, $price, $now, (int) $actor->id);
        // Native money fields/triggers apply document rounding. Return their
        // persisted value on both the first response and every later retry.
        // The two stock legs above still carry the same precise stock value.
        return $this->findReturnDocument($key, $record['id'])
            ?? throw new RuntimeException('Kreirani 1U00 nije potvrđen u Pantheonu.');
    }

    public static function number(mixed $value): string { return bcadd(WorkOrderClosingCalculator::decimal($value), '0', 6); }

    /** Quantity was issued by the existing closing stock service. Carry the same
     * documented value for an RN with returned material, without changing prices.
     */
    public function reduceIssuedValue(string $warehouse, array $materials, Carbon $now, int $actor): void
    {
        foreach ($materials as $material) {
            $row = $this->connection()->selectOne('SELECT TOP 1 anQId,anStock,anValue FROM dbo.tHE_Stock WITH(UPDLOCK,HOLDLOCK) WHERE acWarehouse=? AND acIdent=?', [$warehouse, $material['code']]);
            if (!$row) throw new RuntimeException('Nedostaje zaliha za vrijednosno usklađenje materijala.');
            $next = bcsub(self::number($row->anValue), self::number($material['total']), 6);
            if (bccomp($next, '-0.000001', 6) >= 0 && bccomp($next, '0.000001', 6) <= 0) $next = '0.000000';
            // Native stock uses float and native document amounts are rounded.
            // When the physical quantity is exactly exhausted, only a residual
            // below half a currency cent is a rounding adjustment. Larger
            // mismatches (or remaining physical stock) still require review.
            if (bccomp(self::number($row->anStock), '0', 6) === 0
                && bccomp($next, '-0.005000', 6) > 0 && bccomp($next, '0.005000', 6) < 0) $next = '0.000000';
            if (bccomp($next, '0', 6) < 0 || (bccomp(self::number($row->anStock), '0', 6) === 0 && bccomp($next, '0', 6) !== 0)) {
                throw new RuntimeException('Vrijednost razduženja materijala ' . $material['code'] . ' nije usklađena s preostalom zalihom. Rad je sačuvan; potrebna je provjera Pantheon vrijednosti.');
            }
            $this->connection()->table('dbo.tHE_Stock')->where('anQId', (int) $row->anQId)->update(['anValue' => $next, 'adTimeChg' => $now, 'anUserChg' => $actor]);
        }
    }
}
