<?php

namespace KolayBi\ActivityLog\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use KolayBi\ActivityLog\Contracts\ActivityContextProvider;

class TestContextProvider implements ActivityContextProvider
{
    public ?Model $actor = null;

    public int|string|null $tenantId = null;

    public function creator(): ?Model
    {
        return $this->actor;
    }

    public function tenantId(): int|string|null
    {
        return $this->tenantId;
    }
}
