<?php

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use KolayBi\ActivityLog\Contracts\ActivityContextProvider;
use KolayBi\ActivityLog\Models\Activity;
use KolayBi\ActivityLog\Tests\Fixtures\TestContextProvider;
use KolayBi\ActivityLog\Tests\Fixtures\TestPost;
use KolayBi\ActivityLog\Tests\Fixtures\TestPostTaggedActivity;
use KolayBi\ActivityLog\Tests\Fixtures\TestStatus;
use KolayBi\ActivityLog\Tests\Fixtures\TestTag;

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

it('keeps parameters and subject and target columns out of serialised output', function () {
    app()->instance(ActivityContextProvider::class, new TestContextProvider());
    TestPostTaggedActivity::with(TestPost::create(['title' => 'Hello']), TestTag::create(['name' => 'News']), TestStatus::ACTIVE)->log();

    $activity = Activity::sole();
    $serialised = array_keys($activity->toArray());

    expect(array_values(array_intersect($serialised, ['parameters', 'subject_type', 'subject_id', 'target_type', 'target_id'])))->toBe([])
        ->and($activity->parameters['subject'])->toBe(['post_title' => 'Hello']);
});
