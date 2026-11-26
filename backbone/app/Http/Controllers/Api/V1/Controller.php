<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Viewers\Viewer;
use App\Ledger\Ledger;
use App\Ledger\Store;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

abstract class Controller
{
    protected function viewer(Request $request): Viewer
    {
        return new Viewer(auth('sanctum')->user()?->person_id);
    }

    protected function branch(Request $request, Store $store = Store::House): string
    {
        $branch = (string) $request->query('branch', Ledger::MAIN);
        if (! app(Ledger::class)->branchExists($store, $branch)) {
            throw new NotFoundHttpException("Unknown branch [{$branch}].");
        }

        return $branch;
    }

    protected function store(string $store): Store
    {
        return Store::tryFrom($store) ?? throw new NotFoundHttpException("Unknown store [{$store}].");
    }

    protected static function json(?string $value): mixed
    {
        return $value === null ? null : json_decode($value, true);
    }
}
