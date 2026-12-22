<?php

namespace KolayBi\ActivityLog\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;

final class NullVisibility implements ActivityVisibility
{
    public function visibleTypes(Authenticatable $viewer, int|string|null $tenantId): array
    {
        return [];
    }
}
