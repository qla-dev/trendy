<?php

namespace App\Http\Controllers;

use App\Services\WorkOrder\WorkOrderScrapService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;

class WorkOrderScrapController extends Controller
{
    public function show(Request $request, string $id, WorkOrderScrapService $service): JsonResponse
    {
        abort_if($request->user()->getRole() === 'supplier', 403);
        return $this->respond(fn () => $service->show($id) + ['permissions' => $service->permissions($request->user())]);
    }

    public function update(Request $request, string $id, WorkOrderScrapService $service): JsonResponse
    {
        $data = $request->validate([
            'action' => 'required|in:report,receive,replace,complete,inspect,sync_plan',
            'request_id' => 'required|uuid',
            'quantity' => 'nullable|string|max:30',
            'reason' => 'nullable|string|max:1000',
            'reason_id' => 'nullable|integer|min:1',
            'auto_replace' => 'sometimes|boolean',
            'source_reference' => 'nullable|string|max:160',
            'operation_qid' => 'nullable|integer|min:1',
            'operation_qids' => 'nullable|array|max:100',
            'operation_qids.*' => 'required|integer|min:1|distinct',
            'scrap_id' => 'nullable|uuid',
            'replacement_id' => 'nullable|uuid',
            'operation_id' => 'nullable|uuid',
            'accepted_quantity' => 'nullable|string|max:30',
            'net_minutes' => 'nullable|string|max:30',
        ]);
        $action = $data['action'];
        unset($data['action']);
        return $this->respond(fn () => $service->act($id, $action, $data, $request->user()));
    }

    private function respond(callable $callback): JsonResponse
    {
        try {
            return response()->json(['data' => $callback()]);
        } catch (AuthorizationException $exception) {
            throw $exception;
        } catch (QueryException $exception) {
            Log::error('Scrap Pantheon query failed.', ['exception' => $exception]);
            return response()->json(['message' => 'Pantheon trenutno nije dostupan. Pokušajte ponovo.'], 503);
        } catch (InvalidArgumentException|RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }
}
