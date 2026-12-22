<?php

namespace KolayBi\ActivityLog\Tests\Fixtures;

class TestTenantFreeActivity extends TestPostPublishedActivity
{
    protected function shouldLogTenant(): bool
    {
        return false;
    }
}
