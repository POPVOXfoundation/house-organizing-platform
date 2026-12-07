<?php

namespace App\Providers;

use App\Authority\ActRegistry;
use App\Authority\Acts;
use App\Projections\HouseProjector;
use App\Projections\PartyProjector;
use App\Projections\ProjectorRegistry;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ProjectorRegistry::class, fn () => new ProjectorRegistry([
            new HouseProjector,
            new PartyProjector,
        ]));

        $this->app->singleton(ActRegistry::class, fn () => new ActRegistry([
            new Acts\DelegationGranted,
            new Acts\DelegationRevoked,
            new Acts\SubcommitteeEstablished,
            new Acts\SubcommitteeRenamed,
            new Acts\SubcommitteeAbolished,
            new Acts\SubcommitteeReferralMade,
            new Acts\CommitteeMeetingPublished,
            new Acts\OversightLetterRecorded,
            new Acts\PartyOversightLetterRecorded,
            new Acts\ReferralRecommended,
            new Acts\ReferralMade,
            new Acts\RatioAgreed,
            new Acts\SlateEntryDrafted,
        ]));
    }

    public function boot(): void
    {
        //
    }
}
