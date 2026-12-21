<?php

namespace App\Http\Controllers;

use App\Services\Production\PantheonProductionSource;
use App\Services\Production\ProtectionExecutionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;

class ProtectionExecutionController extends Controller
{
    public function data(Request $request, ProtectionExecutionService $service): JsonResponse
    {
        abort_if($request->user()->getRole() === 'supplier', 403);
        $input = $request->validate(['search' => 'nullable|string|max:100', 'page' => 'nullable|integer|min:1|max:100000']);
        return $this->respond(fn () => $service->overview(trim($input['search'] ?? ''), (int) ($input['page'] ?? 1))
            + ['permissions' => $service->permissions($request->user()), 'today' => $service->today(), 'actor_id' => (int) $request->user()->id]);
    }

    public function providers(Request $request, PantheonProductionSource $source): JsonResponse
    {
        abort_if($request->user()->getRole() === 'supplier', 403);
        $input = $request->validate(['search' => 'nullable|string|max:100']);
        return $this->respond(fn () => $source->providers(trim($input['search'] ?? '')));
    }

    public function storeDispatch(Request $request, ProtectionExecutionService $service): JsonResponse
    {
        abort_unless($service->permissions($request->user())['dispatch'], 403);
        $data = $request->validate([
            'request_id' => 'required|uuid', 'provider_id' => 'required|integer|min:1', 'dispatched_at' => 'required|date_format:Y-m-d',
            'lines' => 'required|array|min:1|max:100', 'lines.*.work_order_key' => 'required|string|max:30|distinct',
            'lines.*.quantity' => 'required|string|max:30', 'lines.*.expected_return_at' => 'nullable|date_format:Y-m-d',
        ]);
        return $this->respond(fn () => $service->dispatch($data, $request->user()));
    }

    public function receive(Request $request, ProtectionExecutionService $service): JsonResponse
    {
        abort_unless($service->permissions($request->user())['receive'], 403);
        $data = $request->validate([
            'request_id' => 'required|uuid', 'handover_id' => 'required|uuid', 'returned_at' => 'required|date_format:Y-m-d',
            'lines' => 'required|array|min:1|max:100', 'lines.*.line_id' => 'required|uuid|distinct',
            'lines.*.quantity' => 'required|string|max:30',
        ]);
        return $this->respond(fn () => $service->receive($data, $request->user()));
    }

    private function respond(callable $callback): JsonResponse
    {
        try { return response()->json(['data' => $callback()]); }
        catch (AuthorizationException $exception) { throw $exception; }
        catch (QueryException $exception) {
            Log::error('Protection execution Pantheon query failed.', ['exception' => $exception]);
            return response()->json(['message' => 'Pantheon trenutno nije dostupan. Pokušajte ponovo.'], 503);
        }
        catch (InvalidArgumentException|RuntimeException $exception) { return response()->json(['message' => $exception->getMessage()], 422); }
    }
}
