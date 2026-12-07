<?php

namespace Tests;

use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function tearDown(): void
    {
        // Session-level settings outlive the test transaction; never leak context.
        if ($this->app) {
            $this->app->make(TenantContext::class)->clear();
        }
        parent::tearDown();
    }
}
