<?php

use App\Http\Controllers\Api\V1\ActController;
use App\Http\Controllers\Api\V1\CommitteeWorkbenchController;
use App\Http\Controllers\Api\V1\EventController;
use App\Http\Controllers\Api\V1\RecordController;
use Illuminate\Support\Facades\Route;

/*
| Version 1 of the backbone API. Resources are institutional records and
| acts, not interface views. Reads are open; what a viewer sees depends on
| who they are. Writes are acts, and require a login linked to a person.
| Every read accepts ?branch= (default: main).
*/
Route::prefix('v1')->group(function () {
    Route::get('act-types', [ActController::class, 'types']);
    Route::get('branches', [EventController::class, 'branches']);

    Route::get('stores/{store}/events', [EventController::class, 'index']);
    Route::get('stores/{store}/events/{id}', [EventController::class, 'show']);
    Route::get('stores/{store}/verify', [EventController::class, 'verify']);

    Route::get('people', [RecordController::class, 'people']);
    Route::get('people/{id}', [RecordController::class, 'person']);
    Route::get('committees', [RecordController::class, 'committees']);
    Route::get('committees/overview', [CommitteeWorkbenchController::class, 'overview']);
    Route::get('committees/{id}', [RecordController::class, 'committee']);
    Route::get('committees/{id}/workbench', [CommitteeWorkbenchController::class, 'show']);
    Route::get('bills', [RecordController::class, 'bills']);
    Route::get('bills/{id}', [RecordController::class, 'bill']);
    Route::get('congresses/{congress}', [RecordController::class, 'congress'])->whereNumber('congress');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('me', [RecordController::class, 'me']);
        Route::get('delegations', [RecordController::class, 'delegations']);
        Route::post('acts', [ActController::class, 'submit']);
        Route::get('stores/{store}/pending-acts/{id}', [ActController::class, 'showPending']);
        Route::post('stores/{store}/pending-acts/{id}/signatures', [ActController::class, 'sign']);
    });
});
