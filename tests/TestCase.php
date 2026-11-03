<?php

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    // The migrations are MySQL-flavoured (raw DDL, SET FOREIGN_KEY_CHECKS, ALTER ... MODIFY),
    // so the suite runs against a dedicated empty MySQL schema instead of sqlite :memory:.
    // RefreshDatabase migrates it once and rolls each test back, so count assertions hold.
    use RefreshDatabase;
}
