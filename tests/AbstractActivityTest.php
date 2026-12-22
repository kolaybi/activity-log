<?php

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Queue\CallQueuedClosure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use KolayBi\ActivityLog\Contracts\ActivityContextProvider;
use KolayBi\ActivityLog\Exceptions\CreatorIsNotAnActorException;
use KolayBi\ActivityLog\Exceptions\DuplicateParameterKeysException;
use KolayBi\ActivityLog\Exceptions\InvalidActivityException;
use KolayBi\ActivityLog\Exceptions\ReservedParameterKeysException;
use KolayBi\ActivityLog\Exceptions\UnsavedRecordException;
use KolayBi\ActivityLog\Models\Activity;
use KolayBi\ActivityLog\Tests\Fixtures\TestBot;
use KolayBi\ActivityLog\Tests\Fixtures\TestCollidingActivity;
use KolayBi\ActivityLog\Tests\Fixtures\TestContextProvider;
use KolayBi\ActivityLog\Tests\Fixtures\TestPlainActor;
use KolayBi\ActivityLog\Tests\Fixtures\TestPost;
use KolayBi\ActivityLog\Tests\Fixtures\TestPostPublishedActivity;
use KolayBi\ActivityLog\Tests\Fixtures\TestPostTaggedActivity;
use KolayBi\ActivityLog\Tests\Fixtures\TestReservedKeyActivity;
use KolayBi\ActivityLog\Tests\Fixtures\TestStatus;
use KolayBi\ActivityLog\Tests\Fixtures\TestTag;
use KolayBi\ActivityLog\Tests\Fixtures\TestTenantFreeActivity;
use KolayBi\ActivityLog\Tests\Fixtures\TestUser;
use Symfony\Component\Uid\Ulid;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    $this->context = new TestContextProvider();
    app()->instance(ActivityContextProvider::class, $this->context);
    $this->user = TestUser::create(['name' => 'Ali']);
    $this->post = TestPost::create(['title' => 'Hello']);
    $this->tag = TestTag::create(['name' => 'News']);
});

afterEach(fn() => Relation::morphMap([], false));

it('stores creator, tenant, subject and grouped parameters', function () {
    $this->context->actor = $this->user;
    $this->context->tenantId = 42;

    TestPostPublishedActivity::with($this->post)->log();

    $activity = Activity::sole();
    expect($activity->creator_type)->toBe($this->user->getMorphClass())
        ->and($activity->creator_id)->toBe((string) $this->user->id)
        ->and($activity->tenant_id)->toBe('42')
        ->and($activity->group)->toBe('testing')
        ->and($activity->type)->toBe(TestPostPublishedActivity::class)
        ->and($activity->subject_type)->toBe($this->post->getMorphClass())
        ->and($activity->subject_id)->toBe((string) $this->post->id)
        ->and($activity->target_type)->toBeNull()
        ->and($activity->target_id)->toBeNull()
        ->and($activity->parameters)->toBe(['subject' => ['post_title' => 'Hello'], 'target' => [], 'details' => []]);
});

it('stores the target and its parameters', function () {
    TestPostTaggedActivity::with($this->post, $this->tag, TestStatus::ACTIVE)->log();

    $activity = Activity::sole();
    expect($activity->target_type)->toBe($this->tag->getMorphClass())
        ->and($activity->target_id)->toBe($this->tag->id)
        ->and($activity->parameters['target'])->toBe(['tag_name' => 'News'])
        ->and($activity->parameters['details'])->toBe(['status' => ['enum' => TestStatus::class, 'value' => 'active', 'function' => 'label']]);
});

it('stores morph map aliases for creator, subject and target', function () {
    Relation::morphMap(['user' => TestUser::class, 'post' => TestPost::class, 'tag' => TestTag::class]);
    $this->context->actor = $this->user;

    TestPostTaggedActivity::with($this->post, $this->tag, TestStatus::ACTIVE)->log();

    expect(Activity::sole())
        ->creator_type->toBe('user')
        ->subject_type->toBe('post')
        ->target_type->toBe('tag');
});

it('fixes the id and created_at when log() is called, not when the job runs', function () {
    Queue::fake();
    config(['kolaybi.activity-log.queue.connection' => 'redis']);
    $this->travelTo('2026-01-01 10:00:00');
    Str::createUlidsUsing(fn() => Ulid::fromString('01JH0000000000000000000000'));

    TestPostPublishedActivity::with($this->post)->log();

    Str::createUlidsNormally();
    $this->travelTo('2026-01-01 10:05:00');
    runQueuedActivityJobs();

    $activity = Activity::sole();
    expect($activity->id)->toBe('01jh0000000000000000000000')
        ->and($activity->created_at->toDateTimeString())->toBe('2026-01-01 10:00:00');
});

it('uses the context provider creator when by() is not called', function () {
    $this->context->actor = $this->user;

    TestPostPublishedActivity::with($this->post)->log();

    expect(Activity::sole()->creator_id)->toBe((string) $this->user->id);
});

it('overrides the creator with by()', function () {
    $bot = TestBot::create(['name' => 'Importer']);
    $this->context->actor = $this->user;

    TestPostPublishedActivity::with($this->post)->by($bot)->log();

    expect(Activity::sole())
        ->creator_type->toBe($bot->getMorphClass())
        ->creator_id->toBe($bot->id);
});

it('records the system as creator with by(null)', function () {
    $this->context->actor = $this->user;

    TestPostPublishedActivity::with($this->post)->by(null)->log();

    expect(Activity::sole())->creator_type->toBeNull()->creator_id->toBeNull();
});

it('drops the tenant with withoutTenant() and keeps the creator', function () {
    $this->context->actor = $this->user;
    $this->context->tenantId = 42;

    TestPostPublishedActivity::with($this->post)->withoutTenant()->log();

    expect(Activity::sole())->tenant_id->toBeNull()->creator_id->toBe((string) $this->user->id);
});

it('drops the tenant when shouldLogTenant() returns false', function () {
    $this->context->tenantId = 42;

    TestTenantFreeActivity::with($this->post)->log();

    expect(Activity::sole()->tenant_id)->toBeNull();
});

it('rejects parameter keys repeated across groups', function () {
    TestCollidingActivity::with($this->post, $this->tag)->log();
})->throws(DuplicateParameterKeysException::class);

it('rejects reserved parameter keys', function () {
    TestReservedKeyActivity::with($this->post)->log();
})->throws(ReservedParameterKeysException::class);

it('rejects a creator that does not implement ActivityActor', function () {
    TestPostPublishedActivity::with($this->post)->by(TestPlainActor::create())->log();
})->throws(CreatorIsNotAnActorException::class);

it('reports and swallows a failed insert on the sync connection', function () {
    Exceptions::fake();
    Schema::drop('activities');

    TestPostPublishedActivity::with($this->post)->log();

    Exceptions::assertReported(QueryException::class);
});

it('reports and swallows a failed insert that runs after a transaction commits', function () {
    Exceptions::fake();
    Schema::drop('activities');

    DB::transaction(fn() => TestPostPublishedActivity::with($this->post)->log());

    Exceptions::assertReported(QueryException::class);
    expect(TestPost::count())->toBe(1);
});

it('logs nothing when the surrounding transaction rolls back', function () {
    rescue(fn() => DB::transaction(function () {
        TestPostPublishedActivity::with($this->post)->log();

        throw new RuntimeException('rollback');
    }), report: false);

    expect(Activity::count())->toBe(0);
});

it('lets a failed insert fail the job on an async connection', function () {
    Queue::fake();
    config(['kolaybi.activity-log.queue.connection' => 'redis']);
    TestPostPublishedActivity::with($this->post)->log();
    Schema::drop('activities');

    runQueuedActivityJobs();
})->throws(QueryException::class);

it('treats a duplicate insert from a retried job as success', function () {
    Queue::fake();
    Exceptions::fake();
    config(['kolaybi.activity-log.queue.connection' => 'redis']);
    TestPostPublishedActivity::with($this->post)->log();

    runQueuedActivityJobs();
    runQueuedActivityJobs();

    expect(Activity::count())->toBe(1);
    Exceptions::assertNothingReported();
});

it('with() returns an instance of the concrete activity', function () {
    expect(TestPostPublishedActivity::with($this->post))->toBeInstanceOf(TestPostPublishedActivity::class);
});

it('dispatches on the configured queue connection', function () {
    Queue::fake();
    config(['kolaybi.activity-log.queue.connection' => 'redis']);

    TestPostPublishedActivity::with($this->post)->log();

    expect(Queue::pushed(CallQueuedClosure::class)->sole()->connection)->toBe('redis');
});

it('swallows failures on the default queue connection when none is configured', function () {
    Exceptions::fake();
    config(['kolaybi.activity-log.queue.connection' => null, 'queue.default' => 'sync']);
    Schema::drop('activities');

    TestPostPublishedActivity::with($this->post)->log();

    Exceptions::assertReported(QueryException::class);
});

it('rejects an unsaved subject', function () {
    TestPostPublishedActivity::with(new TestPost(['title' => 'Draft']))->log();
})->throws(UnsavedRecordException::class);

it('rejects an unsaved target', function () {
    TestPostTaggedActivity::with($this->post, new TestTag(['name' => 'Draft']), TestStatus::ACTIVE)->log();
})->throws(UnsavedRecordException::class);

it('accepts a subject that was deleted before logging', function () {
    $this->post->delete();

    TestPostPublishedActivity::with($this->post)->log();

    expect(Activity::sole()->subject_id)->toBe((string) $this->post->id);
});

it('rejects an unsaved creator', function () {
    TestPostPublishedActivity::with($this->post)->by(new TestUser(['name' => 'Ghost']))->log();
})->throws(UnsavedRecordException::class);

it('groups every invalid-activity error under InvalidActivityException', function (InvalidActivityException $exception, string $message) {
    expect($exception->getMessage())->toBe($message);
})->with([
    'creator'   => [fn() => new CreatorIsNotAnActorException('App\Act', 'App\Bot'), 'App\Act: creator App\Bot must implement ActivityActor.'],
    'unsaved'   => [fn() => new UnsavedRecordException('App\Act', 'subject', 'App\Post'), 'App\Act: subject App\Post has no key; save it before logging.'],
    'duplicate' => [fn() => new DuplicateParameterKeysException('App\Act', ['name', 'title']), 'App\Act: parameter keys repeated across groups: name, title.'],
    'reserved'  => [fn() => new ReservedParameterKeysException('App\Act', ['creator']), 'App\Act: reserved parameter keys used: creator.'],
]);
