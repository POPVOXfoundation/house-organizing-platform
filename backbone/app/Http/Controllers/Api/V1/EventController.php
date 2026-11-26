<?php

namespace App\Http\Controllers\Api\V1;

use App\Ledger\Ledger;
use App\Ledger\LedgerEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The event log, filtered to what the viewer may see. An event the viewer
 * may not see is indistinguishable from one that does not exist.
 */
class EventController extends Controller
{
    public function index(Request $request, string $store, Ledger $ledger): JsonResponse
    {
        $store = $this->store($store);
        $branch = $this->branch($request, $store);
        $viewer = $this->viewer($request);

        if (! $viewer->canReadStore($store, $branch)) {
            throw new NotFoundHttpException;
        }

        $filters = $request->only(['object_type', 'object_id', 'action_type', 'event_class']);
        $events = array_filter($ledger->stream($store, $branch), function (LedgerEvent $e) use ($filters, $viewer, $branch) {
            foreach ($filters as $field => $value) {
                $actual = match ($field) {
                    'object_type' => $e->objectType,
                    'object_id' => $e->objectId,
                    'action_type' => $e->actionType,
                    'event_class' => $e->eventClass->value,
                };
                if ($actual !== $value) {
                    return false;
                }
            }

            return $viewer->canRead($e, $branch);
        });

        return response()->json([
            'data' => array_values(array_map(fn (LedgerEvent $e) => $e->toArray(), $events)),
            'meta' => ['store' => $store->value, 'branch' => $branch],
        ]);
    }

    public function show(Request $request, string $store, string $id, Ledger $ledger): JsonResponse
    {
        $event = $ledger->find($this->store($store), $id);
        if (! $event || ! $this->viewer($request)->canRead($event)) {
            throw new NotFoundHttpException;
        }

        return response()->json(['data' => $event->toArray()]);
    }

    public function verify(Request $request, string $store, Ledger $ledger): JsonResponse
    {
        $store = $this->store($store);
        $branch = $this->branch($request, $store);
        if (! $this->viewer($request)->canReadStore($store, $branch)) {
            throw new NotFoundHttpException;
        }

        return response()->json(['data' => $ledger->verify($store, $branch)]);
    }

    public function branches(Request $request): JsonResponse
    {
        return response()->json(['data' => \DB::connection('house')->table('branches')->orderBy('created_at')->get()]);
    }
}
