<?php

namespace KolayBi\ActivityLog\Tests\Fixtures;

use Illuminate\Contracts\Auth\Authenticatable;
use KolayBi\ActivityLog\Contracts\ActivityVisibility;

class TestVisibility implements ActivityVisibility
{
    public array $types = [];

    public array $calls = [];

    public function visibleTypes(Authenticatable $viewer, int|string|null $tenantId): array
    {
        $this->calls[] = [$viewer, $tenantId];

        return $this->types;
    }
}
