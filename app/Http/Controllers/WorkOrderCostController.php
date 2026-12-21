<?php

namespace App\Http\Controllers;

use App\Services\WorkOrder\WorkOrderCostService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;

class WorkOrderCostController extends Controller
{
    public function show(Request $request, string $id, WorkOrderCostService $service): JsonResponse
    {
        abort_if($request->user()->getRole() === 'supplier', 403);
        return $this->respond(fn () => $service->show($id) + ['can_allocate' => $request->user()->isAdmin()]);
    }

    public function update(Request $request, string $id, WorkOrderCostService $service): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $request->validate([
            'action' => 'required|in:allocate,confirm_material,replacement_time', 'request_id' => 'required|uuid',
            'source_reference' => 'required|string|max:160', 'item_qid' => 'nullable|integer|min:1',
            'quantity' => 'nullable|string|max:30', 'reason' => 'nullable|string|max:1000',
            'net_minutes' => 'nullable|string|max:30',
        ]);
        $action = $data['action']; unset($data['action']);
        return $this->respond(fn () => match ($action) {
            'allocate' => $service->allocate($id, $data, $request->user()),
            'replacement_time' => $service->recordReplacementTime($id, $data, $request->user()),
            default => $service->confirmMaterial($id, $data, $request->user()),
        });
    }

    private function respond(callable $callback): JsonResponse
    {
        try { return response()->json(['data' => $callback()]); }
        catch (AuthorizationException $exception) { throw $exception; }
        catch (QueryException $exception) {
            Log::error('Work order cost query failed.', ['exception' => $exception]);
            return response()->json(['message' => 'Pantheon trenutno nije dostupan. Pokušajte ponovo.'], 503);
        }
        catch (InvalidArgumentException|RuntimeException $exception) { return response()->json(['message' => $exception->getMessage()], 422); }
    }
}
