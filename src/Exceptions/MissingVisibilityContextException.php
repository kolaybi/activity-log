<?php

namespace KolayBi\ActivityLog\Exceptions;

use LogicException;

final class MissingVisibilityContextException extends LogicException
{
    public static function forActivity(string $id): self
    {
        return new self("Activity {$id} was not loaded through visibleTo(), visibleAcrossTenantsTo() or unrestricted().");
    }
}
