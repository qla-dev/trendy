<?php

namespace App\Http\Controllers;

use App\Services\WorkOrder\WorkOrderPlanService;
use App\Services\WorkOrder\WorkOrderReadinessService;
use App\Services\WorkOrder\WorkOrderRemainderService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;

class WorkOrderPlanController extends Controller
{
    public function show(Request $request, string $id, WorkOrderPlanService $plans, WorkOrderRemainderService $remainders, WorkOrderReadinessService $readiness): JsonResponse
    {
        abort_if($request->user()->getRole() === 'supplier', 403);
        $data = $request->validate(['quantity' => 'nullable|string|max:30']);
        return $this->respond(fn () => ['plan' => $plans->show($id, $data['quantity'] ?? null), 'returns' => $remainders->show($id),
            'readiness' => $readiness->show($id), 'permissions' => $remainders->permissions($request->user()) + ['change_plan' => $request->user()->isAdmin()],
            'actor_id' => (int) $request->user()->id, 'request_namespace' => hash('sha256', app(\App\Services\WorkOrder\WorkOrderScrapStore::class)->directory())]);
    }

    public function update(Request $request, string $id, WorkOrderPlanService $plans): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $request->validate(['request_id' => 'required|uuid', 'quantity' => 'required|string|max:30',
            'reason' => 'required|string|max:1000', 'preview_token' => 'required|string|size:64']);
        return $this->respond(fn () => $plans->change($id, $data, $request->user()));
    }

    public function remainder(Request $request, string $id, WorkOrderRemainderService $service): JsonResponse
    {
        abort_if($request->user()->getRole() === 'supplier', 403);
        $data = $request->validate(['action' => 'required|in:report,confirm,post,cancel', 'request_id' => 'required|uuid',
            'source_item_id' => 'nullable|integer|min:1', 'quantity' => 'nullable|string|max:30', 'dimensions' => 'nullable|string|max:200',
            'reason' => 'nullable|string|max:1000', 'remainder_id' => 'nullable|uuid', 'date' => 'nullable|date_format:Y-m-d']);
        $action = $data['action']; unset($data['action']);
        return $this->respond(fn () => $service->act($id, $action, $data, $request->user()));
    }

    public function readiness(Request $request, string $id, WorkOrderReadinessService $service): JsonResponse
    {
        abort_if($request->user()->getRole() === 'supplier', 403);
        return $this->respond(fn () => $service->show($id));
    }

    private function respond(callable $callback): JsonResponse
    {
        try { return response()->json(['data' => $callback()]); }
        catch (AuthorizationException $exception) { throw $exception; }
        catch (QueryException $exception) {
            Log::error('Work order plan/return query failed.', ['exception' => $exception]);
            return response()->json(['message' => 'Pantheon trenutno nije dostupan. Sačuvani rad ostaje u evidenciji; pokušajte ponovo.'], 503);
        }
        catch (InvalidArgumentException|RuntimeException $exception) { return response()->json(['message' => $exception->getMessage()], 422); }
    }
}
