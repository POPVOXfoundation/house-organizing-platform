<?php

namespace App\Ledger;

/**
 * Who may see an event. Visibility is checked on every read.
 */
enum Visibility: string
{
    /** Published institutional record. */
    case Public = 'public';
    /** Shared with named offices for a stated purpose. */
    case Controlled = 'controlled';
    /** Analysis or advice that informs a decision. */
    case Advisory = 'advisory';
    /** Internal to the office that created it, such as a delegation. */
    case Internal = 'internal';
    /** One party's work product, readable only within that party's store. */
    case Party = 'party';
}
