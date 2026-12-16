<?php

namespace App\Services\WorkOrder;

use App\Models\User;
use App\Services\Procurement\ProcurementAccess;
use DateTimeImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class WorkOrderRemainderService
{
    public function __construct(private WorkOrderScrapStore $store, private PantheonRemainderGateway $gateway) {}

    public function permissions(User $user): array
    {
        $warehouse = app(ProcurementAccess::class)->can($user, 'receive');
        return ['report' => $user->isAdmin() || $warehouse || in_array($user->getRole(), [User::ROLE_PROIZVODNJA, User::ROLE_USER, User::ROLE_BRAVARIJA], true),
            'confirm' => $warehouse, 'post' => $user->isAdmin()];
    }

    public function show(string $locator): array
    {
        $order = $this->gateway->order($locator); $key = trim($order['acKey']); $state = $this->store->read($key);
        $entries = array_values($state['remainders'] ?? []);
        foreach ($entries as &$entry) {
            $entry['display_status'] = $entry['status'];
            if ($entry['status'] === 'posted' && !$this->gateway->findReturnDocument($key, $entry['id'])) $entry['display_status'] = 'posting_unconfirmed';
        }
        unset($entry);
        return ['work_order_key' => $key, 'sources' => $this->availability($this->gateway->sources($key), $state),
            'remainders' => $entries, 'destination' => $this->gateway->destination(),
            'today' => now()->timezone('Europe/Sarajevo')->toDateString()];
    }

    public function act(string $locator, string $action, array $data, User $user): array
    {
        if ($user->hasRole(User::ROLE_SUPPLIER)) throw new AuthorizationException();
        if ($action !== 'cancel' && !($this->permissions($user)[$action] ?? false)) throw new AuthorizationException();
        $id = (string) ($data['request_id'] ?? '');
        if (!Str::isUuid($id)) throw new InvalidArgumentException('Identitet zahtjeva mora biti UUID.');
        ksort($data); $fingerprint = hash('sha256', json_encode([$action, (int) $user->id, $data], JSON_THROW_ON_ERROR));
        return $this->gateway->connection()->transaction(function () use ($locator, $action, $data, $user, $id, $fingerprint) {
            $order = $this->gateway->order($locator, true); $key = trim($order['acKey']);
            return $this->store->update($key, function (array &$state) use ($order, $key, $action, $data, $user, $id, $fingerprint) {
                if (isset($state['remainder_requests'][$id])) {
                    $saved = $state['remainder_requests'][$id];
                    if (!hash_equals($saved['fingerprint'], $fingerprint)) throw new RuntimeException('Zahtjev je već upotrijebljen s drugim sadržajem ili korisnikom.');
                    if ($action === 'post') {
                        $result = $this->postRecord($state, $saved['result']['remainder_id'], $order, $user);
                        $state['remainder_requests'][$id]['result'] = $result; return $result;
                    }
                    return $saved['result'];
                }
                $audit = ['by' => (int) $user->id, 'name' => $user->name, 'at' => now()->toIso8601String()];
                if ($action === 'report') {
                    $sourceId = (int) ($data['source_item_id'] ?? 0);
                    $source = collect($this->availability($this->gateway->sources($key), $state))->firstWhere('id', $sourceId);
                    if (!$source || $source['blocker'] !== null) throw new RuntimeException($source['blocker'] ?? 'Izvorna stavka materijala nije pronađena na RN-u.');
                    $quantity = WorkOrderPlanService::quantity($data['quantity'] ?? null);
                    if (bccomp($quantity, $source['available_quantity'], 6) > 0) throw new RuntimeException('Zahtjev prelazi neraspoređenu količinu izvornog materijala.');
                    $dimensions = trim((string) ($data['dimensions'] ?? '')); $reason = trim((string) ($data['reason'] ?? ''));
                    if ($dimensions === '' || mb_strlen($dimensions) > 200 || $reason === '' || mb_strlen($reason) > 1000) throw new InvalidArgumentException('Navedite dimenzije ostatka s jedinicom i razlog povrata.');
                    $event = (string) Str::uuid();
                    $state['remainders'][$event] = ['id' => $event, 'reference' => 'OST-' . now()->format('Ymd') . '-' . strtoupper(substr($event, 0, 8)),
                        'origin' => $source['document_type'] === '2005' ? 'wip' : 'issued', 'source' => $source, 'material_item_id' => $source['material_item_ids'][0],
                        'quantity' => $quantity, 'unit' => $source['unit'], 'dimensions' => $dimensions, 'reason' => $reason,
                        'reported' => $audit, 'received' => null, 'status' => 'requested', 'document' => null];
                    $result = ['remainder_id' => $event];
                } else {
                    $event = (string) ($data['remainder_id'] ?? '');
                    if (!isset($state['remainders'][$event])) throw new RuntimeException('Zahtjev za povrat nije pronađen.');
                    $entry = &$state['remainders'][$event];
                    if ($action === 'cancel') {
                        if (!$user->isAdmin() && (int) $entry['reported']['by'] !== (int) $user->id) throw new AuthorizationException();
                        if ($entry['received'] !== null || $entry['status'] === 'cancelled') throw new RuntimeException('Potvrđeni fizički povrat se ne otkazuje ovim postupkom.');
                        $reason = trim((string) ($data['reason'] ?? ''));
                        if ($reason === '' || mb_strlen($reason) > 1000) throw new InvalidArgumentException('Navedite razlog otkazivanja zahtjeva.');
                        $entry['status'] = 'cancelled'; $entry['cancelled'] = $audit + ['reason' => $reason];
                    } elseif ($action === 'confirm') {
                        if ($entry['status'] !== 'requested') throw new RuntimeException('Fizički povrat je već potvrđen ili otkazan.');
                        $date = $this->date($data['date'] ?? '');
                        if ($date > now()->timezone('Europe/Sarajevo')->toDateString() || $date < ($entry['source']['document_date'] ?? '1900-01-01')) throw new InvalidArgumentException('Datum povrata mora biti između izvornog dokumenta i današnjeg datuma.');
                        $entry['received'] = $audit + ['date' => $date];
                        $entry['status'] = $entry['origin'] === 'issued' ? 'awaiting_correction' : 'received';
                        if ($entry['origin'] === 'wip') {
                            $available = collect($this->availability($this->gateway->sources($key), $state, $event))->firstWhere('id', $entry['source']['id']);
                            if (!$available || $available['blocker'] !== null || bccomp($available['available_quantity'], $entry['quantity'], 6) < 0) {
                                $entry['status'] = 'awaiting_correction'; $entry['posting_blocker'] = 'Izvorna nerazdužena količina više nije potvrđena. Potrebna je provjera korekcije.';
                            }
                        }
                    } elseif ($action !== 'post') throw new InvalidArgumentException('Nepoznata radnja povrata.');
                    unset($entry);
                    $result = $action === 'post' ? $this->postRecord($state, $event, $order, $user) : ['remainder_id' => $event];
                }
                $state['remainder_requests'][$id] = compact('fingerprint', 'result'); return $result;
            });
        });
    }

    private function postRecord(array &$state, string $id, array $order, User $user): array
    {
        $entry = &$state['remainders'][$id];
        if (!$entry['received'] || $entry['origin'] !== 'wip' || in_array($entry['status'], ['cancelled', 'awaiting_correction'], true)) {
            throw new RuntimeException('Potreban je fizički prijem i potvrđen nerazduženi ostatak; već razduženi čeka potvrđenu korekciju.');
        }
        $document = $this->gateway->findReturnDocument(trim($order['acKey']), $id);
        if (!$document) {
            $source = collect($this->availability($this->gateway->sources(trim($order['acKey'])), $state, $id))->firstWhere('id', $entry['source']['id']);
            if (!$source || $source['blocker'] !== null || bccomp($source['available_quantity'], $entry['quantity'], 6) < 0) throw new RuntimeException('Nema potvrđene nerazdužene količine za ovaj povrat. Fizički prijem je sačuvan.');
            $document = $this->gateway->postWipReturn($order, $source, $entry, $user);
        }
        if ($document['code'] !== $entry['source']['code'] || bccomp($document['quantity'], $entry['quantity'], 6) !== 0) throw new RuntimeException('Postojeći dokument ne odgovara izvornom povratu; potrebna je provjera.');
        $entry['status'] = 'posted'; $entry['document'] = $document;
        $entry['posted'] ??= ['by' => (int) $user->id, 'name' => $user->name, 'at' => now()->toIso8601String()];
        return ['remainder_id' => $id, 'document' => $document];
    }

    public function availability(array $sources, array $state, ?string $ignore = null): array
    {
        $totals = []; $units = [];
        foreach ($sources as $source) {
            if (count($source['material_item_ids']) !== 1) continue;
            $item = $source['material_item_ids'][0]; $units[$item][strtoupper($source['unit'])] = true;
            $totals[$item] ??= ['prepared' => '0', 'issued' => '0', 'reserved' => '0'];
            if ($source['document_type'] === '2005' && $source['receiver'] === $this->gateway->wip() && $source['receiver_stock'] === 'Y') $totals[$item]['prepared'] = bcadd($totals[$item]['prepared'], $source['quantity'], 6);
            if ($source['document_type'] === '6400' && $source['issuer_stock'] === 'Y') $totals[$item]['issued'] = bcadd($totals[$item]['issued'], $source['quantity'], 6);
        }
        $sourceReserved = [];
        foreach ($state['remainders'] ?? [] as $entry) {
            if ($entry['id'] === $ignore || $entry['status'] === 'cancelled') continue;
            $sourceReserved[$entry['source']['id']] = bcadd($sourceReserved[$entry['source']['id']] ?? '0', $entry['quantity'], 6);
            if ($entry['origin'] === 'wip' && isset($totals[$entry['material_item_id']])) $totals[$entry['material_item_id']]['reserved'] = bcadd($totals[$entry['material_item_id']]['reserved'], $entry['quantity'], 6);
        }
        foreach ($sources as &$source) {
            $item = count($source['material_item_ids']) === 1 ? $source['material_item_ids'][0] : null;
            $blocker = match (true) {
                $item === null => 'Izvor nema jednoznačnu vezu na stavku materijala RN-a.',
                count($units[$item] ?? []) > 1 => 'Jedinice povezanih dokumenata nisu usklađene.',
                !in_array($source['currency'], ['KM', 'BAM'], true) => 'Za povrat je potrebna potvrđena KM vrijednost izvora.',
                $source['document_type'] === '2005' && ($source['receiver'] !== $this->gateway->wip() || $source['receiver_stock'] !== 'Y') => 'Izvor nije prijem u proizvodnju u toku.',
                $source['document_type'] === '6400' && $source['issuer_stock'] !== 'Y' => 'Izvor ne potvrđuje razduženje zalihe.',
                default => null,
            };
            $available = bcsub($source['quantity'], $sourceReserved[$source['id']] ?? '0', 6);
            if ($item !== null && $source['document_type'] === '2005') {
                $group = $totals[$item]; $remaining = bcsub(bcsub($group['prepared'], $group['issued'], 6), $group['reserved'], 6);
                if (bccomp($remaining, $available, 6) < 0) $available = $remaining;
            }
            $source['available_quantity'] = $blocker === null && bccomp($available, '0', 6) > 0 ? $available : '0.000000';
            $source['blocker'] = $blocker;
        }
        unset($source); return $sources;
    }

    private function date(mixed $value): string
    {
        $raw = (string) $value; $date = DateTimeImmutable::createFromFormat('!Y-m-d', $raw);
        if (!$date || $date->format('Y-m-d') !== $raw) throw new InvalidArgumentException('Datum fizičkog povrata nije ispravan.');
        return $raw;
    }
}
