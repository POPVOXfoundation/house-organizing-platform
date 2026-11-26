<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Every record store is rolled back after each test. */
    protected array $connectionsToTransact = ['pgsql', 'house', 'party_d', 'party_r'];
}
