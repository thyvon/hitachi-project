<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        // PHPUnit's <env> entries populate $_ENV/putenv only — never $_SERVER —
        // and Laravel's Env repository reads $_SERVER first, so the API
        // container's process env (CACHE_STORE=redis, DB_DATABASE=hitachi)
        // would win: tests would share the dev Redis rate limiter and
        // RefreshDatabase would wipe the dev database. Mirror the forced
        // values into $_SERVER before parent::setUp() boots the application.
        // Keys PHPUnit skipped (DB_HOST — already set by container/CI) are
        // absent from $_ENV and keep their process value here.
        foreach ($_ENV as $key => $value) {
            $_SERVER[$key] = $value;
        }

        parent::setUp();
    }
}
