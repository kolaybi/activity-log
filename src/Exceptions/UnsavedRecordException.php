<?php

namespace KolayBi\ActivityLog\Exceptions;

final class UnsavedRecordException extends InvalidActivityException
{
    public function __construct(string $activityClass, string $role, string $modelClass)
    {
        parent::__construct("{$activityClass}: {$role} {$modelClass} has no key; save it before logging.");
    }
}
