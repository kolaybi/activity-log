<?php

namespace KolayBi\ActivityLog\Contracts;

use Illuminate\Database\Eloquent\Model;

class NullContextProvider implements ActivityContextProvider
{
    public function creator(): ?Model
    {
        return null;
    }

    public function tenantId(): int|string|null
    {
        return null;
    }
}
