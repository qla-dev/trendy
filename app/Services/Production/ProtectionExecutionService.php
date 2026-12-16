<?php

namespace App\Services\Production;

use App\Models\User;
use App\Services\Procurement\ProcurementAccess;
use DateTimeImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class ProtectionExecutionService
{
    public function __construct(private ProductionExecutionStore $store, private PantheonProductionSource $source) {}

    public function permissions(User $user): array
    {
        $operate = $user->isAdmin() || $user->hasRole(User::ROLE_PROIZVODNJA) || app(ProcurementAccess::class)->can($user, 'receive');
        return ['dispatch' => $operate, 'receive' => $operate];
    }

    public function overview(string $search = '', int $page = 1): array
    {
        $state = $this->store->read();
        $candidates = $this->source->candidates($search, $page);
        $keys = $candidates['keys'];
        foreach ($state['handovers'] as $handover) foreach ($handover['lines'] as $line) $keys[] = $line['work_order']['key'];
        $orders = $this->source->workOrders(array_values(array_unique($keys)));
        $movements = $this->movements($state); $readiness = [];
        foreach (array_unique($keys) as $key) $readiness[$key] = $this->readiness($key, $orders[$key] ?? null, $state, $movements);
        $ready = [];
        foreach ($candidates['keys'] as $key) if (isset($orders[$key])) $ready[] = $readiness[$key];
        $handovers = [];
        foreach (array_reverse($state['handovers']) as $handover) {
            $view = $this->handoverView($handover, $readiness);
            if ($search !== '' && !str_contains(mb_strtolower(json_encode([$view['number'], $view['provider'], array_column($view['lines'], 'work_order')], JSON_UNESCAPED_UNICODE)), mb_strtolower($search))) continue;
            $handovers[] = $view;
        }
        unset($candidates['keys']);
        return ['ready' => $ready, 'handovers' => $handovers, 'pagination' => $candidates,
            'request_namespace' => hash('sha256', $this->store->directory())];
    }

    /** Shared task 10 contract: cumulative ready units, before packing consumes them. */
    public function packingReadiness(array $keys, ?array $lockedState = null): array
    {
        $keys = array_values(array_unique(array_map(fn ($key) => $this->key((string) $key), $keys)));
        $state = $lockedState ?? $this->store->read(); $orders = $this->source->workOrders($keys); $result = []; $movements = $this->movements($state);
        foreach ($keys as $key) $result[$key] = $this->readiness($key, $orders[$key] ?? null, $state, $movements);
        return $result;
    }

    /** Task 04 owns the canonical findings and publishes a cumulative UNIQUE approved quantity.
     * No HTTP approval shortcut is exposed by the protections module.
     */
    public function publishQuality(string $locator, array $data, User $user): array
    {
        if (!$user->isAdmin() && !$user->hasRole(User::ROLE_KONTROLA)) throw new AuthorizationException();
        $key = $this->key($locator);
        return $this->source->connection()->transaction(function () use ($key, $data, $user) {
            $orders = $this->source->workOrders([$key], true);
            return $this->store->update(function (array &$state) use ($key, $data, $user, $orders) {
                return $this->request($state, 'quality', $data, $user, function () use (&$state, $key, $data, $user, $orders) {
                    $order = $orders[$key] ?? null;
                    if (!$order) throw new RuntimeException('Radni nalog nije pronađen.');
                    $revision = filter_var($data['revision'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                    $reference = trim((string) ($data['source_reference'] ?? ''));
                    if ($revision === false || $reference === '' || mb_strlen($reference) > 160) throw new InvalidArgumentException('Nalaz kontrole mora imati referencu i pozitivnu verziju.');
                    $quantity = $this->quantity($data['approved_quantity'] ?? null, true);
                    if (bccomp($quantity, $order['plan_quantity'], 6) > 0) throw new RuntimeException('Odobrena jedinstvena količina prelazi cilj RN-a.');
                    $previous = $state['quality'][$key] ?? null;
                    if ($previous && $revision <= $previous['revision']) throw new RuntimeException('Postoji novija ili ista verzija nalaza kontrole.');
                    $history = $previous['history'] ?? [];
                    foreach ($history as $entry) if ($entry['source_reference'] === $reference) throw new RuntimeException('Ovaj izvorni nalaz je već objavljen.');
                    $entry = ['revision' => $revision, 'source_reference' => $reference, 'approved_quantity' => $quantity, 'audit' => $this->audit($user)];
                    $history[] = $entry; $state['quality'][$key] = $entry + ['history' => $history];
                    return ['work_order_key' => $key, 'revision' => $revision];
                }, $key);
            });
        });
    }

    public function dispatch(array $data, User $user): array
    {
        if (!$this->permissions($user)['dispatch']) throw new AuthorizationException();
        $inputs = $this->inputLines($data);
        $keys = array_map(fn ($line) => $this->key((string) ($line['work_order_key'] ?? '')), $inputs);
        if (count(array_unique($keys)) !== count($keys)) throw new InvalidArgumentException('RN može biti samo jednom na istoj listi predaje.');
        return $this->source->connection()->transaction(function () use ($data, $inputs, $keys, $user) {
            $orders = $this->source->workOrders($keys, true);
            return $this->store->update(function (array &$state) use ($data, $inputs, $keys, $orders, $user) {
                return $this->request($state, 'dispatch', $data, $user, function () use (&$state, $data, $inputs, $keys, $orders, $user) {
                    $provider = $this->source->provider((int) ($data['provider_id'] ?? 0));
                    if (!$provider) throw new RuntimeException('Odaberite aktivnog izvođača iz Pantheon šifrarnika dobavljača.');
                    $date = $this->physicalDate($data['dispatched_at'] ?? '');
                    $lines = []; $movements = $this->movements($state);
                    foreach ($inputs as $i => $input) {
                        $key = $keys[$i]; $order = $orders[$key] ?? null;
                        if (!$order) throw new RuntimeException('RN nije pronađen: ' . $key);
                        $readiness = $this->readiness($key, $order, $state, $movements);
                        if (!$order['protection'] || trim($order['protection_code']) === '') throw new RuntimeException('RN nema važeću propisanu zaštitu: ' . $order['number']);
                        if ($readiness['hold_reason'] !== null) throw new RuntimeException($order['number'] . ': ' . $readiness['hold_reason']);
                        $quantity = $this->quantity($input['quantity'] ?? null);
                        if (bccomp($quantity, $readiness['ready_quantity'], 6) > 0) throw new RuntimeException($order['number'] . ': poslano prelazi preostalu odobrenu količinu.');
                        $expected = isset($input['expected_return_at']) && $input['expected_return_at'] !== ''
                            ? $this->date($input['expected_return_at']) : (new DateTimeImmutable($date))->modify('+' . $order['protection']['weeks'] . ' weeks')->format('Y-m-d');
                        if ($expected < $date) throw new InvalidArgumentException('Očekivani povrat ne može biti prije predaje.');
                        $lines[] = ['id' => (string) Str::uuid(), 'work_order' => $order, 'protection' => $order['protection'],
                            'quantity' => $quantity, 'expected_return_at' => $expected,
                            'quality_revision' => $readiness['quality']['revision'], 'quality_source' => $readiness['quality']['source_reference']];
                    }
                    $id = (string) Str::uuid();
                    $state['handovers'][$id] = ['id' => $id, 'number' => 'ZAS-' . str_replace('-', '', $date) . '-' . strtoupper(substr($id, 0, 8)),
                        'provider' => $provider, 'dispatched_at' => $date, 'lines' => $lines, 'returns' => [], 'audit' => $this->audit($user)];
                    return ['handover_id' => $id, 'number' => $state['handovers'][$id]['number']];
                });
            });
        });
    }

    public function receive(array $data, User $user): array
    {
        if (!$this->permissions($user)['receive']) throw new AuthorizationException();
        $inputs = $this->inputLines($data);
        return $this->store->update(function (array &$state) use ($data, $inputs, $user) {
            return $this->request($state, 'receive', $data, $user, function () use (&$state, $data, $inputs, $user) {
                $id = (string) ($data['handover_id'] ?? '');
                if (!isset($state['handovers'][$id])) throw new RuntimeException('Lista predaje nije pronađena.');
                $handover = &$state['handovers'][$id];
                $date = $this->physicalDate($data['returned_at'] ?? '');
                if ($date < $handover['dispatched_at']) throw new InvalidArgumentException('Povrat ne može biti prije predaje.');
                $lines = array_column($this->handoverLines($handover), null, 'id'); $seen = []; $items = [];
                foreach ($inputs as $input) {
                    $lineId = (string) ($input['line_id'] ?? '');
                    if (isset($seen[$lineId]) || !isset($lines[$lineId])) throw new RuntimeException('Stavka nije jedinstvena ili ne pripada ovoj listi predaje.');
                    $seen[$lineId] = true; $quantity = $this->quantity($input['quantity'] ?? null);
                    if (bccomp($quantity, $lines[$lineId]['remaining_quantity'], 6) > 0) throw new RuntimeException('Vraćena količina prelazi preostalu poslanu količinu.');
                    $items[] = ['line_id' => $lineId, 'quantity' => $quantity];
                }
                $event = (string) Str::uuid();
                $handover['returns'][] = ['id' => $event, 'returned_at' => $date, 'items' => $items, 'audit' => $this->audit($user)];
                unset($handover);
                return ['handover_id' => $id, 'return_id' => $event];
            });
        });
    }

    private function readiness(string $key, ?array $order, array $state, array $movements): array
    {
        $quality = $state['quality'][$key] ?? null;
        if ($quality) unset($quality['history']);
        $approved = $quality['approved_quantity'] ?? '0.000000';
        $movement = $movements[$key] ?? ['sent' => '0.000000', 'returned' => '0.000000', 'protections' => []];
        $sent = $movement['sent']; $returned = $movement['returned'];
        $changed = (bool) array_diff($movement['protections'], [(int) ($order['protection']['id'] ?? 0)]);
        $protected = $order && trim($order['protection_code']) !== '';
        $hold = match (true) {
            $order === null => 'RN više nije dostupan u Pantheonu.',
            $quality === null => 'Čeka nalaz kontrole i odobrenu količinu.',
            bccomp($approved, '0', 6) <= 0 => 'Kontrola još nije odobrila količinu.',
            bccomp($approved, $order['plan_quantity'], 6) > 0 => 'Plan RN-a je smanjen ispod odobrene količine; potrebna je provjera kontrole.',
            $changed => 'Propisana zaštita je promijenjena nakon predaje; potrebna je provjera toka.',
            $protected && !$order['protection'] => 'Propisana zaštita nema važeću stavku Pantheon šifrarnika.',
            bccomp($approved, $sent, 6) < 0 => 'Odobrenje kontrole je smanjeno ispod već poslane količine; potrebna je provjera.',
            default => null,
        };
        return ['work_order' => $order, 'work_order_key' => $key, 'quality' => $quality,
            'approved_quantity' => $approved, 'sent_quantity' => $sent, 'returned_quantity' => $returned,
            'outstanding_quantity' => bcsub($sent, $returned, 6),
            'ready_quantity' => $hold === null && $protected ? bcsub($approved, $sent, 6) : '0.000000',
            'packing_ready_quantity' => $hold !== null ? '0.000000' : ($protected ? $returned : $approved),
            'hold_reason' => $hold];
    }

    private function handoverLines(array $handover): array
    {
        $lines = array_column($handover['lines'], null, 'id');
        foreach ($lines as &$line) {
            $line['returned_quantity'] = '0.000000'; $line['returned_at'] = null;
        }
        unset($line);
        foreach ($handover['returns'] as $event) {
            foreach ($event['items'] as $item) {
                if (!isset($lines[$item['line_id']])) throw new RuntimeException('Povrat sadrži nepoznatu stavku liste.');
                $line = &$lines[$item['line_id']];
                $line['returned_quantity'] = bcadd($line['returned_quantity'], $item['quantity'], 6);
                if ($line['returned_at'] === null || $event['returned_at'] > $line['returned_at']) $line['returned_at'] = $event['returned_at'];
                unset($line);
            }
        }
        foreach ($lines as &$line) {
            $line['remaining_quantity'] = bcsub($line['quantity'], $line['returned_quantity'], 6);
            if (bccomp($line['remaining_quantity'], '0', 6) < 0) throw new RuntimeException('Povrat u evidenciji prelazi poslanu količinu.');
            $line['complete'] = bccomp($line['remaining_quantity'], '0', 6) === 0;
            $line['overdue'] = !$line['complete'] && $line['expected_return_at'] < $this->today();
        }
        unset($line);
        return array_values($lines);
    }

    private function handoverView(array $handover, array $readiness): array
    {
        $lines = $this->handoverLines($handover); $sent = '0'; $returned = '0';
        foreach ($lines as &$line) {
            $key = $line['work_order']['key'];
            $ready = $readiness[$key];
            $line['hold_reason'] = $ready['hold_reason'];
            $line['packing_ready_quantity'] = $ready['hold_reason'] === null ? $line['returned_quantity'] : '0.000000';
            $sent = bcadd($sent, $line['quantity'], 6); $returned = bcadd($returned, $line['returned_quantity'], 6);
        }
        unset($line);
        return array_replace($handover, ['lines' => $lines, 'sent_quantity' => $sent, 'returned_quantity' => $returned,
            'remaining_quantity' => bcsub($sent, $returned, 6), 'complete' => bccomp($sent, $returned, 6) === 0]);
    }

    private function movements(array $state): array
    {
        $totals = [];
        foreach ($state['handovers'] as $handover) {
            foreach ($this->handoverLines($handover) as $line) {
                $key = $line['work_order']['key'];
                $totals[$key] ??= ['sent' => '0.000000', 'returned' => '0.000000', 'protections' => []];
                $totals[$key]['sent'] = bcadd($totals[$key]['sent'], $line['quantity'], 6);
                $totals[$key]['returned'] = bcadd($totals[$key]['returned'], $line['returned_quantity'], 6);
                $totals[$key]['protections'][(int) $line['protection']['id']] = (int) $line['protection']['id'];
            }
        }
        return $totals;
    }

    private function request(array &$state, string $action, array $data, User $user, callable $callback, string $scope = ''): array
    {
        $id = (string) ($data['request_id'] ?? '');
        if (!Str::isUuid($id)) throw new InvalidArgumentException('Identitet zahtjeva mora biti UUID.');
        ksort($data);
        $fingerprint = hash('sha256', json_encode([$action, $scope, (int) $user->id, $data], JSON_THROW_ON_ERROR));
        if (isset($state['requests'][$id])) {
            $previous = $state['requests'][$id];
            if (!hash_equals($previous['fingerprint'], $fingerprint)) throw new RuntimeException('Zahtjev je već iskorišten s drugim sadržajem ili korisnikom.');
            return $previous['result'];
        }
        $result = $callback();
        $state['requests'][$id] = compact('fingerprint', 'result');
        return $result;
    }

    private function inputLines(array $data): array
    {
        $lines = $data['lines'] ?? null;
        if (!is_array($lines) || count($lines) < 1 || count($lines) > 100) throw new InvalidArgumentException('Lista mora sadržavati od jedne do sto stavki.');
        foreach ($lines as $line) if (!is_array($line)) throw new InvalidArgumentException('Stavka liste nije ispravna.');
        return array_values($lines);
    }

    private function quantity(mixed $value, bool $zero = false): string
    {
        $raw = trim(str_replace(',', '.', (string) ($value ?? '')));
        if (!preg_match('/^(?:\d{1,12}(?:\.\d{1,6})?|\.\d{1,6})$/', $raw) || bccomp($raw, '0', 6) < ($zero ? 0 : 1)) {
            throw new InvalidArgumentException('Količina mora biti ' . ($zero ? 'nenegativna' : 'pozitivna') . ', s najviše šest decimala.');
        }
        return bcadd($raw, '0', 6);
    }

    private function key(string $locator): string
    {
        $key = preg_replace('/\D+/', '', $locator);
        if (strlen($key) !== 13) throw new InvalidArgumentException('Ključ radnog naloga nije ispravan.');
        return $key;
    }

    private function date(mixed $value): string
    {
        $value = (string) $value;
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) throw new InvalidArgumentException('Datum mora biti važeći datum u formatu GGGG-MM-DD.');
        return $value;
    }

    private function physicalDate(mixed $value): string
    {
        $date = $this->date($value);
        if ($date > $this->today()) throw new InvalidArgumentException('Fizičku predaju ili povrat nije moguće potvrditi za budući datum.');
        return $date;
    }

    public function today(): string { return now()->timezone(config('workorders.timezone', 'Europe/Sarajevo'))->toDateString(); }
    private function audit(User $user): array { return ['by' => (int) $user->id, 'name' => $user->name, 'at' => now()->toIso8601String()]; }
}
