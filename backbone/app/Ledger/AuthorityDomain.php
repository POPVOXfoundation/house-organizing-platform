<?php

namespace App\Ledger;

/**
 * Whose rules give an act its authority. Only House-domain acts change the
 * House record. Party acts are real acts under party rules, recorded in that
 * party's own store.
 */
enum AuthorityDomain: string
{
    case House = 'house';
    case Party = 'party';
    case Office = 'office';
    case Professional = 'professional';
    case Committee = 'committee';
    case Analysis = 'analysis';
}
