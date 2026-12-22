<?php

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use KolayBi\ActivityLog\AbstractActivity;
use KolayBi\ActivityLog\Contracts\ActivityContextProvider;
use KolayBi\ActivityLog\Contracts\ActivityVisibility;
use KolayBi\ActivityLog\Enums\EntryVariant;
use KolayBi\ActivityLog\Exceptions\MissingVisibilityContextException;
use KolayBi\ActivityLog\Models\Activity;
use KolayBi\ActivityLog\Tests\Fixtures\TestContextProvider;
use KolayBi\ActivityLog\Tests\Fixtures\TestPost;
use KolayBi\ActivityLog\Tests\Fixtures\TestPostPublishedActivity;
use KolayBi\ActivityLog\Tests\Fixtures\TestPostTaggedActivity;
use KolayBi\ActivityLog\Tests\Fixtures\TestStatus;
use KolayBi\ActivityLog\Tests\Fixtures\TestTag;
use KolayBi\ActivityLog\Tests\Fixtures\TestUser;
use KolayBi\ActivityLog\Tests\Fixtures\TestVisibility;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    $this->visibility = new TestVisibility();
    app()->instance(ActivityVisibility::class, $this->visibility);
    $this->context = new TestContextProvider();
    app()->instance(ActivityContextProvider::class, $this->context);
    $this->viewer = TestUser::create(['name' => 'Viewer']);
    $this->post = TestPost::create(['title' => 'Hello']);
    $this->tag = TestTag::create(['name' => 'News']);
});

afterEach(fn() => Relation::morphMap([], false));

function logIn(int|string|null $tenant, AbstractActivity $activity): void
{
    app(ActivityContextProvider::class)->tenantId = $tenant;
    $activity->log();
}

it('shows nothing when no visibility is configured', function () {
    app()->forgetInstance(ActivityVisibility::class);
    logIn('A', TestPostPublishedActivity::with($this->post));

    expect(Activity::visibleTo($this->viewer, 'A')->count())->toBe(0);
});

it('applies the subject and target matrix', function (array $types, ?EntryVariant $expected) {
    $this->visibility->types = $types;
    logIn('A', TestPostTaggedActivity::with($this->post, $this->tag, TestStatus::ACTIVE));

    $activity = Activity::visibleTo($this->viewer, 'A')->first();

    expect($activity?->entryVariant())->toBe($expected);
})->with([
    'both'         => [[TestPost::class, TestTag::class], EntryVariant::FULL],
    'subject only' => [[TestPost::class], EntryVariant::SUBJECT],
    'target only'  => [[TestTag::class], EntryVariant::TARGET],
    'neither'      => [[], null],
]);

it('shows a target-less entry in full when its subject is visible and hides it otherwise', function () {
    logIn('A', TestPostPublishedActivity::with($this->post));

    $this->visibility->types = [TestPost::class];
    expect(Activity::visibleTo($this->viewer, 'A')->sole()->entryVariant())->toBe(EntryVariant::FULL);

    $this->visibility->types = [TestTag::class];
    expect(Activity::visibleTo($this->viewer, 'A')->count())->toBe(0);
});

it('isolates tenants and shows tenant-less rows only across tenants', function () {
    $this->visibility->types = [TestPost::class];
    logIn('A', TestPostPublishedActivity::with($this->post));
    logIn('B', TestPostPublishedActivity::with($this->post));
    logIn('A', TestPostPublishedActivity::with($this->post)->withoutTenant());

    expect(Activity::visibleTo($this->viewer, 'A')->count())->toBe(1)
        ->and(Activity::visibleAcrossTenantsTo($this->viewer)->count())->toBe(3);
});

it('tenant feed excludes other tenants even when their target type is visible', function () {
    $this->visibility->types = [TestTag::class];
    logIn('B', TestPostTaggedActivity::with($this->post, $this->tag, TestStatus::ACTIVE));

    expect(Activity::visibleTo($this->viewer, 'A')->count())->toBe(0);
});

it('passes the feed tenant to visibleTypes', function () {
    Activity::visibleTo($this->viewer, 'A')->get();
    Activity::visibleAcrossTenantsTo($this->viewer)->get();

    expect($this->visibility->calls)->toBe([[$this->viewer, 'A'], [$this->viewer, null]]);
});

it('maps visible class names to morph aliases', function () {
    Relation::morphMap(['post' => TestPost::class]);
    $this->visibility->types = [TestPost::class];
    logIn('A', TestPostPublishedActivity::with($this->post));

    expect(Activity::visibleTo($this->viewer, 'A')->count())->toBe(1);
});

it('unrestricted shows every row in full', function () {
    logIn('B', TestPostTaggedActivity::with($this->post, $this->tag, TestStatus::ACTIVE));

    expect(Activity::unrestricted()->sole()->entryVariant())->toBe(EntryVariant::FULL);
});

it('keeps counts and contexts when paginating', function () {
    $this->visibility->types = [TestPost::class];
    logIn('A', TestPostPublishedActivity::with($this->post));
    logIn('A', TestPostPublishedActivity::with($this->post));

    $page = Activity::visibleTo($this->viewer, 'A')->latestFirst()->paginate(1);

    expect($page->total())->toBe(2)
        ->and($page->items()[0]->entryVariant())->toBe(EntryVariant::FULL);
});

it('gives each query its own context', function () {
    logIn('A', TestPostTaggedActivity::with($this->post, $this->tag, TestStatus::ACTIVE));

    $this->visibility->types = [TestPost::class];
    $first = Activity::visibleTo($this->viewer, 'A')->sole();
    $this->visibility->types = [TestTag::class];
    $second = Activity::visibleTo($this->viewer, 'A')->sole();

    expect($first->entryVariant())->toBe(EntryVariant::SUBJECT)
        ->and($second->entryVariant())->toBe(EntryVariant::TARGET);
});

it('activities loaded without a visibility scope have no context', function () {
    logIn('A', TestPostPublishedActivity::with($this->post));

    Activity::first()->entryVariant();
})->throws(MissingVisibilityContextException::class);

it('activities loaded through a relation have no visibility context', function () {
    logIn('A', TestPostPublishedActivity::with($this->post));

    $this->post->activitiesAsSubject()->first()->entryVariant();
})->throws(MissingVisibilityContextException::class);

it('stacking visibility scopes never widens what renders', function () {
    logIn('A', TestPostTaggedActivity::with($this->post, $this->tag, TestStatus::ACTIVE));
    $this->visibility->types = [TestPost::class];

    expect(Activity::visibleTo($this->viewer, 'A')->unrestricted()->sole()->entryVariant())->toBe(EntryVariant::SUBJECT);

    $query = Activity::visibleTo($this->viewer, 'A');
    $this->visibility->types = [TestPost::class, TestTag::class];

    expect($query->visibleTo($this->viewer, 'A')->sole()->entryVariant())->toBe(EntryVariant::SUBJECT);
});

it('plucks columns from visibility-scoped queries', function () {
    $this->visibility->types = [TestPost::class];
    logIn('A', TestPostPublishedActivity::with($this->post));

    expect(Activity::visibleTo($this->viewer, 'A')->pluck('subject_id')->all())->toBe([(string) $this->post->id])
        ->and(Activity::unrestricted()->pluck('subject_id')->all())->toBe([(string) $this->post->id]);
});
