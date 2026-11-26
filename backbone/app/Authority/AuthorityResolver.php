<?php

namespace App\Authority;

use App\Ledger\Store;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Decides whether a person holds a capacity at a given moment, either
 * directly or under a delegation. Authority is always checked as of the
 * act's effective date, not as of today.
 */
class AuthorityResolver
{
    public function roleTerm(string $personId, string $capacity, string $officeId, CarbonImmutable $at, string $branch): ?object
    {
        $time = $at->format('Y-m-d H:i:s.uP');

        return DB::connection('house')->table('role_terms')
            ->where('branch', $branch)
            ->where('person_id', $personId)
            ->where('capacity', $capacity)
            ->where('office_id', $officeId)
            ->where('starts_at', '<=', $time)
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $time))
            ->orderByDesc('starts_at')
            ->first();
    }

    /** Who holds a capacity in an office at a moment, if anyone. */
    public function holder(string $capacity, string $officeId, CarbonImmutable $at, string $branch): ?string
    {
        $time = $at->format('Y-m-d H:i:s.uP');

        return DB::connection('house')->table('role_terms')
            ->where('branch', $branch)->where('capacity', $capacity)->where('office_id', $officeId)
            ->where('starts_at', '<=', $time)
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $time))
            ->orderByDesc('starts_at')->value('person_id');
    }

    public function resolve(string $personId, CapacityRequirement $req, string $actType, bool $delegable, CarbonImmutable $at, string $branch): ?AuthorityGrant
    {
        if ($term = $this->roleTerm($personId, $req->capacity, $req->officeId, $at, $branch)) {
            return new AuthorityGrant($personId, $req, 'role', $term->id);
        }

        if (! $delegable) {
            return null;
        }

        $time = $at->format('Y-m-d H:i:s.uP');
        // A delegation is recorded in the store that owns the authority:
        // party delegations in that party's store, others in the House store.
        $delegations = DB::connection(self::delegationStore($req->officeId)->connection())->table('delegations')
            ->where('branch', $branch)
            ->where('grantee_person_id', $personId)
            ->where('grantor_capacity', $req->capacity)
            ->where('starts_at', '<=', $time)
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $time))
            ->where(fn ($q) => $q->whereNull('revoked_at')->orWhere('revoked_at', '>', $time))
            ->get();

        foreach ($delegations as $delegation) {
            $types = json_decode($delegation->act_types, true);
            $scope = json_decode($delegation->scope, true) ?: [];
            if (! in_array($actType, $types, true) || ($scope['office_id'] ?? $req->officeId) !== $req->officeId) {
                continue;
            }
            // A delegation is only as good as the grantor's own authority at
            // that moment. Delegated authority cannot be delegated again.
            if ($this->roleTerm($delegation->grantor_person_id, $req->capacity, $req->officeId, $at, $branch)) {
                return new AuthorityGrant($personId, $req, 'delegation', $delegation->id, $delegation->grantor_person_id);
            }
        }

        return null;
    }

    public static function delegationStore(string $officeId): Store
    {
        return str_starts_with($officeId, 'party:') ? Store::forParty(substr($officeId, 6)) : Store::House;
    }
}
