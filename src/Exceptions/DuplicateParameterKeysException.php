<?php

namespace KolayBi\ActivityLog\Exceptions;

final class DuplicateParameterKeysException extends InvalidActivityException
{
    public function __construct(string $activityClass, array $keys)
    {
        parent::__construct("{$activityClass}: parameter keys repeated across groups: " . implode(', ', $keys) . '.');
    }
}
