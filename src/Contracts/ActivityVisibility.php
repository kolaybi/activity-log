<?php

namespace KolayBi\ActivityLog\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

interface ActivityVisibility
{
    /**
     * @return list<class-string<Model>>
     */
    public function visibleTypes(Authenticatable $viewer, int|string|null $tenantId): array;
}
