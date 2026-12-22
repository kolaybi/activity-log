<?php

namespace KolayBi\ActivityLog\Exceptions;

use LogicException;

final class InvalidActivityException extends LogicException
{
    public static function creatorIsNotAnActor(string $activityClass, string $creatorClass): self
    {
        return new self("{$activityClass}: creator {$creatorClass} must implement ActivityActor.");
    }

    public static function unsavedRecord(string $activityClass, string $role, string $modelClass): self
    {
        return new self("{$activityClass}: {$role} {$modelClass} has no key; save it before logging.");
    }

    public static function duplicateParameters(string $activityClass, array $keys): self
    {
        return new self("{$activityClass}: parameter keys repeated across groups: " . implode(', ', $keys) . '.');
    }

    public static function reservedParameters(string $activityClass, array $keys): self
    {
        return new self("{$activityClass}: reserved parameter keys used: " . implode(', ', $keys) . '.');
    }
}
