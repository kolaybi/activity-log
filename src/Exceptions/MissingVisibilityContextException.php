<?php

namespace KolayBi\ActivityLog\Exceptions;

use LogicException;

final class MissingVisibilityContextException extends LogicException
{
    public function __construct(string $activityId)
    {
        parent::__construct("Activity {$activityId} was not loaded through visibleTo(), visibleAcrossTenantsTo() or unrestricted().");
    }
}
