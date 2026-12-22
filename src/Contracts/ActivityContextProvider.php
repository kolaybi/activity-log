<?php

namespace KolayBi\ActivityLog\Contracts;

use Illuminate\Database\Eloquent\Model;

interface ActivityContextProvider
{
    public function creator(): ?Model;

    public function tenantId(): int|string|null;
}
