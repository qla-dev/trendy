<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\OperatorWork\OperatorWorkException;
use App\Services\OperatorWork\OperatorWorkService;
use App\Services\WorkOrder\PantheonWorkerSearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * FAZA 3, task 01: pregled za voditelja. Otvoreni radovi, ispravka propuštenog
 * završetka (ko, kada, zašto), veza korisnik → Pantheon radnik i spisak mašina.
 */
class OperatorWorkController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $user = $request->user();
            if (!$user instanceof User || !$user->isAdmin() || !$user->canSeeFaza3Preview()) {
                abort(403);
            }

            return $this->runWithWorkOrderTargetConnection(fn () => $next($request));
        });
    }

    public function index()
    {
        return view('content.apps.operator-work.app-operator-work', [
            'pageConfigs' => ['pageHeader' => false],
        ]);
    }

    public function data(OperatorWorkService $work): JsonResponse
    {
        $overview = $work->overview();
        $workers = $overview['workers'];
        $users = User::query()
            ->whereIn('role', [User::ROLE_PROIZVODNJA, User::ROLE_ADMIN])
            ->orderBy('name')
            ->get(['id', 'name', 'username', 'role'])
            ->map(fn (User $user): array => [
                'id' => (int) $user->id,
                'name' => (string) ($user->name ?: $user->username),
                'username' => (string) $user->username,
                'role' => (string) $user->role,
                'worker' => $workers[(string) $user->id] ?? null,
            ])
            ->values()
            ->all();
        unset($overview['workers']);

        return response()->json(['data' => $overview + ['users' => $users]]);
    }

    /** FAZA 3, task 03: historija zastoja s filterima i zbirom po razlogu. */
    public function holdups(Request $request, OperatorWorkService $work): JsonResponse
    {
        $data = Validator::make($request->query(), [
            'work_order' => ['nullable', 'string', 'max:40'],
            'reason' => ['nullable', 'string', 'max:120'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ])->validate();

        return response()->json(['data' => $work->holdupHistory($data)]);
    }

    public function correct(Request $request, string $intervalId, OperatorWorkService $work): JsonResponse
    {
        $data = Validator::make($request->all(), [
            'ended_at' => ['required', 'date'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'ended_at.required' => 'Unesite vrijeme završetka.',
            'reason.required' => 'Upišite razlog ispravke.',
            'reason.min' => 'Upišite razlog ispravke.',
        ])->validate();

        return $this->respond(fn () => $work->correct($this->actor($request), $intervalId, $data['ended_at'], $data['reason']));
    }

    public function linkWorker(Request $request, OperatorWorkService $work, PantheonWorkerSearchService $workers): JsonResponse
    {
        $data = Validator::make($request->all(), [
            'user_id' => ['required', 'integer', 'min:1'],
            'worker_id' => ['nullable', 'integer', 'min:1'],
        ])->validate();

        $user = User::query()->find((int) $data['user_id']);
        if ($user === null) {
            return response()->json(['message' => 'Korisnik nije pronađen.'], 404);
        }
        $worker = null;
        if (!empty($data['worker_id'])) {
            $worker = $workers->findActive((int) $data['worker_id']);
            if ($worker === null) {
                return response()->json(['message' => 'Pantheon radnik nije pronađen ili nije aktivan.'], 422);
            }
        }

        return $this->respond(function () use ($work, $request, $user, $worker) {
            $work->linkWorker($this->actor($request), (int) $user->id, $worker);

            return ['message' => $worker ? 'Korisnik je povezan s radnikom ' . $worker['text'] . '.' : 'Veza s radnikom je uklonjena.'];
        });
    }

    public function machines(Request $request, OperatorWorkService $work): JsonResponse
    {
        $data = Validator::make($request->all(), [
            'machines' => ['present', 'array', 'max:200'],
            'machines.*' => ['nullable', 'string', 'max:80'],
        ])->validate();

        return $this->respond(fn () => ['message' => 'Spisak mašina je sačuvan.', 'machines' => $work->saveMachines($data['machines'])]);
    }

    private function actor(Request $request): array
    {
        $user = $request->user();

        return ['user_id' => (int) $user->id, 'user_name' => trim((string) ($user->name ?: $user->username))];
    }

    private function respond(callable $callback): JsonResponse
    {
        try {
            $result = $callback();

            return response()->json(['message' => $result['message'] ?? 'Sačuvano.', 'data' => $result]);
        } catch (OperatorWorkException $exception) {
            return response()->json(['message' => $exception->getMessage(), 'reason' => $exception->reason()], $exception->status());
        }
    }
}
