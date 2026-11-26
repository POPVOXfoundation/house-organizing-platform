<?php

namespace App\Authority;

/**
 * Proof that a person could sign for a requirement at a given moment, and
 * how: by holding the role directly, or under a delegation.
 */
final class AuthorityGrant
{
    public function __construct(
        public readonly string $personId,
        public readonly CapacityRequirement $requirement,
        public readonly string $via,
        public readonly string $basisId,
        public readonly ?string $grantorPersonId = null,
    ) {}

    public function toSignature(string $signedAt): array
    {
        return [
            'person_id' => $this->personId,
            'capacity' => $this->requirement->capacity,
            'office_id' => $this->requirement->officeId,
            'via' => $this->via,
            'role_term_id' => $this->via === 'role' ? $this->basisId : null,
            'delegation_id' => $this->via === 'delegation' ? $this->basisId : null,
            'delegated_by' => $this->grantorPersonId,
            'signed_at' => $signedAt,
        ];
    }
}
