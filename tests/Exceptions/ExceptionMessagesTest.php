<?php

use KolayBi\ActivityLog\Enums\EntryVariant;
use KolayBi\ActivityLog\Exceptions\MissingEntryTranslationException;
use KolayBi\ActivityLog\Exceptions\MissingVisibilityContextException;

it('names the activity that was loaded without a visibility scope', function () {
    expect(new MissingVisibilityContextException('01abc')->getMessage())
        ->toBe('Activity 01abc was not loaded through visibleTo(), visibleAcrossTenantsTo() or unrestricted().');
});

it('names the type, variant and locale of a missing sentence', function () {
    expect(new MissingEntryTranslationException('App\Act', EntryVariant::SUBJECT, 'tr')->getMessage())
        ->toBe("No 'subject' sentence for activity App\\Act in locale 'tr'.");
});
