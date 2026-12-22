<?php

namespace KolayBi\ActivityLog\Enums;

enum EntryVariant: string
{
    case FULL = 'full';
    case SUBJECT = 'subject';
    case TARGET = 'target';
}
