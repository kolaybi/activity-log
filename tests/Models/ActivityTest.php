<?php

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use KolayBi\ActivityLog\Models\Activity;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    config(['kolaybi.activity-log.connection' => 'testing']);
});

it('uses table name from config', function () {
    expect(new Activity()->getTable())->toBe('activities');

    config(['kolaybi.activity-log.table' => 'custom_activities']);

    expect(new Activity()->getTable())->toBe('custom_activities');
});

it('uses connection from config', function () {
    expect(new Activity()->getConnectionName())->toBe('testing');

    config(['kolaybi.activity-log.connection' => 'custom']);

    expect(new Activity()->getConnectionName())->toBe('custom');
});
