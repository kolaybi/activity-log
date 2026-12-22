<?php

namespace KolayBi\ActivityLog\Exceptions;

use KolayBi\ActivityLog\Enums\EntryVariant;
use RuntimeException;

final class MissingEntryTranslationException extends RuntimeException
{
    public static function for(string $type, EntryVariant $variant, string $locale): self
    {
        return new self("No '{$variant->value}' sentence for activity {$type} in locale '{$locale}'.");
    }
}
