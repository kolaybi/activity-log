<?php

namespace KolayBi\ActivityLog\Exceptions;

final class CreatorIsNotAnActorException extends InvalidActivityException
{
    public function __construct(string $activityClass, string $creatorClass)
    {
        parent::__construct("{$activityClass}: creator {$creatorClass} must implement ActivityActor.");
    }
}
