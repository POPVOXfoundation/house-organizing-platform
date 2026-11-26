<?php

namespace App\Http\Viewers;

use App\Ledger\BranchClock;
use App\Ledger\LedgerEvent;
use App\Ledger\Store;
use App\Ledger\Visibility;
use Illuminate\Support\Facades\DB;

/**
 * Who is reading, and what they may see. Every read goes through here.
 * An anonymous viewer sees only the public record.
 */
class Viewer
{
    /** @var array<string, list<string>> office ids held, per branch */
    protected array $offices = [];

    public function __construct(public readonly ?string $personId) {}

    public function isAnonymous(): bool
    {
        return $this->personId === null;
    }

    /** Offices in which the viewer holds a current role on a branch. */
    public function offices(string $branch): array
    {
        if ($this->personId === null) {
            return [];
        }

        return $this->offices[$branch] ??= BranchClock::current(
            DB::connection('house')->table('role_terms')->where('branch', $branch)->where('person_id', $this->personId),
            $branch,
        )->distinct()->pluck('office_id')->all();
    }

    public function canReadStore(Store $store, string $branch): bool
    {
        return $store === Store::House || in_array('party:'.$store->party(), $this->offices($branch), true);
    }

    public function canRead(LedgerEvent $event, ?string $branch = null): bool
    {
        $branch ??= $event->branch;

        if (! $this->canReadStore($event->store, $branch)) {
            return false;
        }

        return match ($event->visibility) {
            Visibility::Public => true,
            Visibility::Party => true,
            Visibility::Advisory => $this->offices($branch) !== [],
            Visibility::Internal => $this->personId !== null && (
                $event->actorPersonId === $this->personId
                || ($event->payload['grantee_person_id'] ?? null) === $this->personId
                || in_array($event->actorOfficeId, $this->offices($branch), true)
            ),
            Visibility::Controlled => array_intersect($event->payload['recipient_offices'] ?? [], $this->offices($branch)) !== [],
        };
    }
}
