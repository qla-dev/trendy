<?php

namespace App\Http\Controllers;

use App\Services\Production\ExportPackingService;
use App\Services\Production\ExportPlanService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;

class ExportPlanController extends Controller
{
    public function data(Request $request, ExportPlanService $plan): JsonResponse
    {
        abort_if($request->user()->getRole() === 'supplier', 403);
        $filters = $request->validate(['customer' => 'nullable|string|max:100', 'order' => 'nullable|string|max:100', 'product' => 'nullable|string|max:100',
            'document' => 'nullable|string|max:100', 'rn' => 'nullable|string|max:30', 'date_from' => 'nullable|date_format:Y-m-d', 'date_to' => 'nullable|date_format:Y-m-d',
            'status' => 'nullable|in:waiting,ready,packing,ready_to_close,closed,shipped,review', 'provider' => 'nullable|integer|min:1', 'late_only' => 'nullable|boolean',
            'group' => 'nullable|in:none,customer,deadline,order', 'page' => 'nullable|integer|min:1', 'include_shipped' => 'nullable|boolean',
            'search' => 'nullable|string|max:100', 'per_page' => 'nullable|integer|in:10,25,50']);
        return $this->respond(fn () => $plan->overview($filters) + ['can_pack' => $plan->canPack($request->user()), 'actor_id' => (int) $request->user()->id]);
    }

    public function update(Request $request, ExportPackingService $packing): JsonResponse
    {
        $data = $request->validate(['action' => 'required|in:pack,close', 'request_id' => 'required|uuid', 'order_key' => 'required|digits:13',
            'position' => 'required|integer|min:1', 'item_id' => 'required|integer|min:1', 'snapshot_token' => 'required|string|size:64',
            'allocations' => 'nullable|array|max:100', 'allocations.*.work_order_key' => 'required|digits:13', 'allocations.*.quantity' => 'required|string|max:30', 'note' => 'nullable|string|max:1000']);
        $action = $data['action']; unset($data['action']);
        return $this->respond(fn () => $packing->act($action, $data, $request->user()));
    }

    private function respond(callable $callback): JsonResponse
    {
        try { return response()->json(['data' => $callback()]); }
        catch (AuthorizationException $e) { throw $e; }
        catch (QueryException $e) { Log::error('Export plan Pantheon query failed.', ['exception' => $e]); return response()->json(['message' => 'Pantheon trenutno nije dostupan. Evidencija pakovanja ostaje sačuvana.'], 503); }
        catch (InvalidArgumentException|RuntimeException $e) { return response()->json(['message' => $e->getMessage()], 422); }
    }
}
