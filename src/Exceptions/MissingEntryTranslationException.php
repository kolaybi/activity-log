<?php

namespace KolayBi\ActivityLog\Exceptions;

use KolayBi\ActivityLog\Enums\EntryVariant;
use RuntimeException;

final class MissingEntryTranslationException extends RuntimeException
{
    public function __construct(string $type, EntryVariant $variant, string $locale)
    {
        parent::__construct("No '{$variant->value}' sentence for activity {$type} in locale '{$locale}'.");
    }
}
