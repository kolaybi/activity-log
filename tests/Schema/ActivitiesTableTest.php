<?php

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(LazilyRefreshDatabase::class);

it('indexes every feed access pattern, newest first', function () {
    $indexes = collect(Schema::getIndexes('activities'))
        ->reject(fn(array $index) => $index['primary'])
        ->map(fn(array $index) => $index['columns'])
        ->values()
        ->all();

    expect($indexes)->toEqualCanonicalizing([
        ['tenant_id', 'id'],
        ['tenant_id', 'created_at'],
        ['creator_type', 'creator_id', 'id'],
        ['subject_type', 'subject_id', 'id'],
        ['target_type', 'target_id', 'id'],
        ['created_at'],
        ['group'],
        ['type'],
    ]);
});
