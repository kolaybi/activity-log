<?php

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use KolayBi\ActivityLog\Contracts\ActivityContextProvider;
use KolayBi\ActivityLog\Tests\Fixtures\TestContextProvider;
use KolayBi\ActivityLog\Tests\Fixtures\TestPost;
use KolayBi\ActivityLog\Tests\Fixtures\TestPostPublishedActivity;
use KolayBi\ActivityLog\Tests\Fixtures\TestPostTaggedActivity;
use KolayBi\ActivityLog\Tests\Fixtures\TestStatus;
use KolayBi\ActivityLog\Tests\Fixtures\TestTag;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    app()->instance(ActivityContextProvider::class, new TestContextProvider());
    $this->post = TestPost::create(['title' => 'Hello']);
    $this->tag = TestTag::create(['name' => 'News']);
});

it('lists activities where the model is the subject or the target', function () {
    TestPostTaggedActivity::with($this->post, $this->tag, TestStatus::ACTIVE)->log();
    TestPostPublishedActivity::with($this->post)->log();

    expect($this->post->activitiesAsSubject()->count())->toBe(2)
        ->and($this->tag->activitiesAsTarget()->count())->toBe(1)
        ->and($this->tag->activitiesAsSubject()->count())->toBe(0)
        ->and($this->post->activities()->count())->toBe(2)
        ->and($this->tag->activities()->count())->toBe(1);
});

it('binds integer parent keys as strings when lazy loading', function () {
    expect($this->post->activitiesAsSubject()->getBindings())
        ->toContain((string) $this->post->id)
        ->each->toBeString();
});

it('binds integer parent keys as strings when eager loading', function () {
    TestPostPublishedActivity::with($this->post)->log();
    DB::enableQueryLog();

    $posts = TestPost::with('activitiesAsSubject')->get();

    expect(collect(DB::getQueryLog())->last()['bindings'])
        ->toContain((string) $this->post->id)
        ->each->toBeString()
        ->and($posts->sole()->activitiesAsSubject)->toHaveCount(1);
});
