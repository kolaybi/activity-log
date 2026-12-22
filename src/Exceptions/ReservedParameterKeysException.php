<?php

namespace KolayBi\ActivityLog\Exceptions;

final class ReservedParameterKeysException extends InvalidActivityException
{
    public function __construct(string $activityClass, array $keys)
    {
        parent::__construct("{$activityClass}: reserved parameter keys used: " . implode(', ', $keys) . '.');
    }
}
