<?php

namespace App\Http\Controllers\Api\V1;

use App\Authority\ActRegistry;
use App\Authority\ActService;
use App\Ledger\Ledger;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Submitting and signing acts. This is the only way a user changes
 * anything; every request is checked against the act type's rules and the
 * person's authority as of the act's effective date.
 */
class ActController extends Controller
{
    public function types(ActRegistry $registry): JsonResponse
    {
        return response()->json(['data' => array_values(array_map(fn ($t) => $t->describe(), $registry->all()))]);
    }

    public function submit(Request $request, ActService $acts): JsonResponse
    {
        $person = $this->person($request);
        $data = $request->validate([
            'act_type' => ['required', 'string'],
            'payload' => ['required', 'array'],
            'branch' => ['nullable', 'string'],
            'effective_at' => ['nullable', 'date'],
        ]);

        $result = $acts->submit(
            $person,
            $data['act_type'],
            $data['payload'],
            $data['branch'] ?? Ledger::MAIN,
            isset($data['effective_at']) ? CarbonImmutable::parse($data['effective_at']) : null,
        );

        return $this->respond($result);
    }

    public function showPending(Request $request, string $store, string $id, ActService $acts): JsonResponse
    {
        $store = $this->store($store);
        $view = rescue(fn () => $acts->pendingView($store, $id), null, false) ?? throw new NotFoundHttpException;
        $this->assertSignatory($request, $view);

        return response()->json(['data' => $view]);
    }

    public function sign(Request $request, string $store, string $id, ActService $acts): JsonResponse
    {
        $data = $request->validate(['payload_hash' => ['required', 'string', 'size:64']]);

        return $this->respond($acts->sign($this->person($request), $this->store($store), $id, $data['payload_hash']));
    }

    protected function respond(array $result): JsonResponse
    {
        return $result['status'] === 'recorded'
            ? response()->json(['status' => 'recorded', 'data' => $result['event']->toArray()], 201)
            : response()->json(['status' => 'pending', 'data' => $result['pending']], 202);
    }

    protected function person(Request $request): string
    {
        return $request->user()?->person_id ?? throw new AccessDeniedHttpException('This login is not linked to a person in the record.');
    }

    /** A pending act is visible only to the offices whose signatures it needs. */
    protected function assertSignatory(Request $request, array $view): void
    {
        $offices = $this->viewer($request)->offices($view['branch']);
        $needed = array_column($view['required_signatures'], 'office_id');
        if (array_intersect($offices, $needed) === []) {
            throw new NotFoundHttpException;
        }
    }
}
