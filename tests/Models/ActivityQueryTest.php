<?php

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use KolayBi\ActivityLog\Contracts\ActivityContextProvider;
use KolayBi\ActivityLog\Contracts\ActivityVisibility;
use KolayBi\ActivityLog\Models\Activity;
use KolayBi\ActivityLog\Tests\Fixtures\TestActivityGroup;
use KolayBi\ActivityLog\Tests\Fixtures\TestBot;
use KolayBi\ActivityLog\Tests\Fixtures\TestContextProvider;
use KolayBi\ActivityLog\Tests\Fixtures\TestPost;
use KolayBi\ActivityLog\Tests\Fixtures\TestPostPublishedActivity;
use KolayBi\ActivityLog\Tests\Fixtures\TestPostTaggedActivity;
use KolayBi\ActivityLog\Tests\Fixtures\TestStatus;
use KolayBi\ActivityLog\Tests\Fixtures\TestTag;
use KolayBi\ActivityLog\Tests\Fixtures\TestUser;
use KolayBi\ActivityLog\Tests\Fixtures\TestVisibility;
use Symfony\Component\Uid\Ulid;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    $this->context = new TestContextProvider();
    app()->instance(ActivityContextProvider::class, $this->context);
    $this->user = TestUser::create(['name' => 'Ali']);
    $this->post = TestPost::create(['title' => 'Hello']);
    $this->other = TestPost::create(['title' => 'Other']);
    $this->tag = TestTag::create(['name' => 'News']);
});

it('involving matches the record as subject or target', function () {
    TestPostPublishedActivity::with($this->post)->log();
    TestPostTaggedActivity::with($this->other, $this->tag, TestStatus::ACTIVE)->log();
    TestPostPublishedActivity::with($this->other)->log();

    expect(Activity::involving($this->tag)->count())->toBe(1)
        ->and(Activity::involving($this->post)->count())->toBe(1)
        ->and(Activity::involving($this->other)->count())->toBe(2);
});

it('involving combined with forTenant stays inside the tenant', function () {
    $this->context->tenantId = 'A';
    TestPostPublishedActivity::with($this->post)->log();
    $this->context->tenantId = 'B';
    TestPostTaggedActivity::with($this->other, $this->tag, TestStatus::ACTIVE)->log();

    expect(Activity::forTenant('A')->involving($this->tag)->count())->toBe(0);
});

it('forSubject and forTarget match one side only', function () {
    TestPostTaggedActivity::with($this->post, $this->tag, TestStatus::ACTIVE)->log();

    expect(Activity::forSubject($this->tag)->count())->toBe(0)
        ->and(Activity::forTarget($this->tag)->count())->toBe(1)
        ->and(Activity::forSubject($this->post)->count())->toBe(1);
});

it('binds record keys as strings', function () {
    expect(Activity::forSubject($this->post)->getBindings())->toBe([$this->post->getMorphClass(), (string) $this->post->id])
        ->and(Activity::involving($this->post)->getBindings())->each->toBeString()
        ->and(Activity::byCreator($this->user)->getBindings())->each->toBeString();
});

it('byCreator filters by creator and null means the system', function () {
    $this->context->actor = $this->user;
    TestPostPublishedActivity::with($this->post)->log();
    TestPostPublishedActivity::with($this->post)->by(null)->log();

    expect(Activity::byCreator($this->user)->count())->toBe(1)
        ->and(Activity::byCreator(null)->count())->toBe(1);
});

it('inGroup accepts enums and strings; ofType filters by class', function () {
    TestPostPublishedActivity::with($this->post)->log();

    expect(Activity::inGroup(TestActivityGroup::TESTING)->count())->toBe(1)
        ->and(Activity::inGroup('none')->count())->toBe(0)
        ->and(Activity::ofType(TestPostTaggedActivity::class)->count())->toBe(0)
        ->and(Activity::ofType(TestPostPublishedActivity::class, TestPostTaggedActivity::class)->count())->toBe(1);
});

it('forTenant matches integer and string tenant ids alike', function () {
    $this->context->tenantId = 42;
    TestPostPublishedActivity::with($this->post)->log();

    expect(Activity::forTenant(42)->count())->toBe(1)
        ->and(Activity::forTenant('42')->count())->toBe(1)
        ->and(Activity::forTenant(43)->count())->toBe(0);
});

it('between is inclusive and each bound is optional', function () {
    foreach (['2026-01-01 09:00:00', '2026-01-01 10:00:00', '2026-01-01 11:00:00'] as $time) {
        $this->travelTo($time);
        TestPostPublishedActivity::with($this->post)->log();
    }

    expect(Activity::between(Carbon::parse('2026-01-01 10:00:00'), Carbon::parse('2026-01-01 11:00:00'))->count())->toBe(2)
        ->and(Activity::between(null, Carbon::parse('2026-01-01 09:00:00'))->count())->toBe(1)
        ->and(Activity::between(Carbon::parse('2026-01-01 10:30:00'), null)->count())->toBe(1);
});

it('latestFirst orders by id, newest first, even within the same second', function () {
    $this->travelTo('2026-01-01 10:00:00');
    $ids = ['01JH0000000000000000000001', '01JH0000000000000000000003', '01JH0000000000000000000002'];
    Str::createUlidsUsing(function () use (&$ids) {
        return Ulid::fromString(array_shift($ids));
    });

    foreach (range(1, 3) as $ignored) {
        TestPostPublishedActivity::with($this->post)->log();
    }

    Str::createUlidsNormally();

    expect(Activity::latestFirst()->pluck('id')->all())->toBe([
        '01jh0000000000000000000003',
        '01jh0000000000000000000002',
        '01jh0000000000000000000001',
    ]);
});

it('excludes soft-deleted activities', function () {
    TestPostPublishedActivity::with($this->post)->log();
    Activity::sole()->delete();

    expect(Activity::involving($this->post)->count())->toBe(0);
});

it('resolves soft-deleted creators', function () {
    TestPostPublishedActivity::with($this->post)->by($this->user)->log();
    $this->user->delete();

    expect(Activity::sole()->creator?->name)->toBe('Ali');
});

it('eager loads creators of mixed types, with and without soft deletes', function () {
    $bot = TestBot::create(['name' => 'Importer']);
    TestPostPublishedActivity::with($this->post)->by($this->user)->log();
    TestPostPublishedActivity::with($this->post)->by($bot)->log();
    $this->user->delete();

    $names = Activity::with('creator')->get()
        ->map(fn(Activity $activity) => $activity->creator?->activityActorName())
        ->sort()
        ->values()
        ->all();

    expect($names)->toBe(['Ali', 'Importer']);
});

it('returns no creator when the creator row no longer exists', function () {
    TestPostPublishedActivity::with($this->post)->by($this->user)->log();
    $this->user->forceDelete();

    expect(Activity::sole()->creator)->toBeNull();
});

it('keeps working when the query joins a table with the same column names', function () {
    $this->context->tenantId = 'A';
    $this->context->actor = $this->user;
    TestPostTaggedActivity::with($this->post, $this->tag, TestStatus::ACTIVE)->log();

    $activities = Activity::query()
        ->select('activities.*')
        ->join('test_posts', 'test_posts.id', '=', 'activities.subject_id')
        ->forTenant('A')
        ->involving($this->post)
        ->byCreator($this->user)
        ->inGroup('testing')
        ->ofType(TestPostTaggedActivity::class)
        ->between(Carbon::parse('2000-01-01'), Carbon::parse('2100-01-01'))
        ->latestFirst()
        ->get();

    expect($activities)->toHaveCount(1);
});

it('qualifies every column its scopes filter or sort on', function () {
    $visibility = new TestVisibility();
    $visibility->types = [TestPost::class];
    app()->instance(ActivityVisibility::class, $visibility);

    $sql = Activity::query()
        ->visibleTo($this->user, 'A')
        ->involving($this->post)
        ->byCreator($this->user)
        ->inGroup('testing')
        ->ofType(TestPostPublishedActivity::class)
        ->between(now(), now())
        ->latestFirst()
        ->toSql();

    foreach (['tenant_id', 'creator_type', 'creator_id', 'group', 'type', 'subject_type', 'subject_id', 'target_type', 'target_id', 'created_at', 'id'] as $column) {
        expect($sql)->not->toMatch('/(?<!\.)"' . $column . '"/');
    }
});
