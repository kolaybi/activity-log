<?php

namespace KolayBi\ActivityLog\Support;

final class Markdown
{
    public static function escape(string $value): string
    {
        $singleLine = preg_replace('/\r\n|\r|\n/', ' ', $value);

        return preg_replace('/([\\\`*_{}\[\]()<>#+\-.!|~:])/', '\\\$1', $singleLine);
    }
}
