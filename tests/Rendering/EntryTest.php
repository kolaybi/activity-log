<?php

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use KolayBi\ActivityLog\Contracts\ActivityContextProvider;
use KolayBi\ActivityLog\Contracts\ActivityParameterResolver;
use KolayBi\ActivityLog\Contracts\ActivityVisibility;
use KolayBi\ActivityLog\Exceptions\MissingEntryTranslationException;
use KolayBi\ActivityLog\Exceptions\MissingVisibilityContextException;
use KolayBi\ActivityLog\Models\Activity;
use KolayBi\ActivityLog\Tests\Fixtures\TestContextProvider;
use KolayBi\ActivityLog\Tests\Fixtures\TestParameterResolver;
use KolayBi\ActivityLog\Tests\Fixtures\TestPost;
use KolayBi\ActivityLog\Tests\Fixtures\TestPostPublishedActivity;
use KolayBi\ActivityLog\Tests\Fixtures\TestPostTaggedActivity;
use KolayBi\ActivityLog\Tests\Fixtures\TestStatus;
use KolayBi\ActivityLog\Tests\Fixtures\TestTag;
use KolayBi\ActivityLog\Tests\Fixtures\TestUser;
use KolayBi\ActivityLog\Tests\Fixtures\TestVisibility;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    $this->ali = TestUser::create(['name' => 'Ali']);
    TestUser::create(['name' => 'Viewer']);

    $this->context = new TestContextProvider();
    $this->context->actor = $this->ali;
    $this->context->tenantId = 'A';
    app()->instance(ActivityContextProvider::class, $this->context);

    $this->visibility = new TestVisibility();
    app()->instance(ActivityVisibility::class, $this->visibility);

    $this->resolver = new TestParameterResolver();
    app()->instance(ActivityParameterResolver::class, $this->resolver);

    $this->post = TestPost::create(['title' => 'Hello']);
    $this->tag = TestTag::create(['name' => 'News']);
    TestPostTaggedActivity::with($this->post, $this->tag, TestStatus::ACTIVE)->log();

    app('translator')->addLines([
        'activities.' . TestPostTaggedActivity::class . '.full'    => ':creator tagged [:post_title](:app_url/posts/:subject_id) with [:tag_name](:app_url/tags/:target_id) as :status.',
        'activities.' . TestPostTaggedActivity::class . '.subject' => ':creator tagged [:post_title](:app_url/posts/:subject_id) with a tag as :status.',
        'activities.' . TestPostTaggedActivity::class . '.target'  => ':creator tagged a post with [:tag_name](:app_url/tags/:target_id) as :status.',
        'activities.' . TestPostPublishedActivity::class           => ':creator published [:post_title](:app_url/posts/:subject_id).',
    ], 'en');
});

function feedEntry(array $types): ?string
{
    app(ActivityVisibility::class)->types = $types;

    return Activity::visibleTo(TestUser::firstWhere('name', 'Viewer'), 'A')->latestFirst()->first()?->entry;
}

it('renders the full sentence when both parts are visible', function () {
    expect(feedEntry([TestPost::class, TestTag::class]))
        ->toBe("Ali tagged [Hello](https://app.test/posts/{$this->post->id}) with [News](https://app.test/tags/{$this->tag->id}) as Active.");
});

it('renders the subject-only sentence', function () {
    expect(feedEntry([TestPost::class]))
        ->toBe("Ali tagged [Hello](https://app.test/posts/{$this->post->id}) with a tag as Active.");
});

it('renders the target-only sentence', function () {
    expect(feedEntry([TestTag::class]))
        ->toBe("Ali tagged a post with [News](https://app.test/tags/{$this->tag->id}) as Active.");
});

it('renders the full sentence for unrestricted queries', function () {
    expect(Activity::unrestricted()->sole()->entry)->toContain('[Hello]')->toContain('[News]');
});

it('refuses to render without a visibility context', function () {
    Activity::sole()->entry;
})->throws(MissingVisibilityContextException::class);

it('renders a plain string translation as the full sentence', function () {
    TestPostPublishedActivity::with($this->post)->log();

    expect(feedEntry([TestPost::class]))->toBe("Ali published [Hello](https://app.test/posts/{$this->post->id}).");
});

it('never passes hidden values to the translator', function () {
    app('translator')->addLines(['activities.' . TestPostTaggedActivity::class . '.target' => ':post_title :subject_id :tag_name'], 'en');

    expect(feedEntry([TestTag::class]))->toBe(':post_title :subject_id News');
});

it('returns null and reports when the needed variant is missing', function () {
    Exceptions::fake();
    app('translator')->addLines(['activities.' . TestPostTaggedActivity::class . '.subject' => null], 'en');

    expect(feedEntry([TestPost::class]))->toBeNull();
    Exceptions::assertReported(MissingEntryTranslationException::class);
});

it('falls back to the fallback locale for a missing variant', function () {
    app()->setLocale('tr');
    app('translator')->addLines(['activities.' . TestPostTaggedActivity::class . '.full' => ':creator etiketledi.'], 'tr');

    expect(feedEntry([TestPost::class]))->toBe("Ali tagged [Hello](https://app.test/posts/{$this->post->id}) with a tag as Active.")
        ->and(feedEntry([TestPost::class, TestTag::class]))->toBe('Ali etiketledi.');
});

it('labels the system and deleted creators', function () {
    TestPostPublishedActivity::with($this->post)->by(null)->log();
    expect(feedEntry([TestPost::class]))->toStartWith('System published');

    Activity::query()->delete();
    TestPostPublishedActivity::with($this->post)->log();
    $this->ali->forceDelete();
    expect(feedEntry([TestPost::class]))->toStartWith('Deleted user published');

    app()->setLocale('tr');
    expect(feedEntry([TestPost::class]))->toStartWith('Silinmiş kullanıcı published');
});

it('keeps package values above the resolver and activity values above the resolver', function () {
    $this->resolver->values = ['app_url' => 'https://app.test', 'creator' => 'X', 'subject_id' => '99', 'target_id' => '98', 'post_title' => 'R'];
    expect(feedEntry([TestPost::class]))->toBe("Ali tagged [Hello](https://app.test/posts/{$this->post->id}) with a tag as Active.");

    app('translator')->addLines(['activities.' . TestPostTaggedActivity::class . '.target' => ':subject_id'], 'en');
    expect(feedEntry([TestTag::class]))->toBe(':subject_id');
});

it('escapes Markdown in parameter values and the creator name', function () {
    $this->context->actor = TestUser::create(['name' => '*Eve*']);
    TestPostPublishedActivity::with(TestPost::create(['title' => '[Click](https://evil)']))->log();

    expect(feedEntry([TestPost::class]))->toStartWith('\*Eve\* published [\[Click\]\(https\://evil\)](https://app.test/posts/');
});

it('turns newlines in values into spaces', function () {
    TestPostPublishedActivity::with(TestPost::create(['title' => "line\n# heading"]))->log();

    expect(feedEntry([TestPost::class]))->toContain('[line \# heading]');
});

it('does not escape in plain format', function () {
    config(['kolaybi.activity-log.entry_format' => 'plain']);
    TestPostPublishedActivity::with(TestPost::create(['title' => '[Click](https://evil)']))->log();

    expect(feedEntry([TestPost::class]))->toContain('[[Click](https://evil)]');
});

it('does not trigger the missing-key handler while choosing a sentence', function () {
    Exceptions::fake();
    app('translator')->handleMissingKeysUsing(fn(string $key) => "MISSING[{$key}]");
    TestPostPublishedActivity::with($this->post)->log();

    expect(feedEntry([TestPost::class]))->toBe("Ali published [Hello](https://app.test/posts/{$this->post->id}).");

    Activity::query()->where('type', TestPostPublishedActivity::class)->delete();
    app('translator')->addLines(['activities.' . TestPostTaggedActivity::class . '.target' => null], 'en');

    expect(feedEntry([TestTag::class]))->toBeNull();
    Exceptions::assertReported(MissingEntryTranslationException::class);
});

it('prefers a plain sentence in the current locale over variants in the fallback locale', function () {
    app()->setLocale('tr');
    app('translator')->addLines(['activities.' . TestPostTaggedActivity::class => ':creator etiketledi.'], 'tr');

    expect(feedEntry([TestPost::class, TestTag::class]))->toBe('Ali etiketledi.');
});

it('keeps escaping unless the format is exactly plain', function () {
    config(['kolaybi.activity-log.entry_format' => 'Markdown']);
    TestPostPublishedActivity::with(TestPost::create(['title' => '[Click](https://evil)']))->log();

    expect(feedEntry([TestPost::class]))->toContain('[\[Click\]');
});

it('ignores reserved keys stored in parameter groups', function () {
    Activity::query()->delete();
    Activity::create([
        'tenant_id'    => 'A',
        'creator_type' => $this->ali->getMorphClass(),
        'creator_id'   => (string) $this->ali->id,
        'group'        => 'testing',
        'type'         => TestPostTaggedActivity::class,
        'subject_type' => $this->post->getMorphClass(),
        'subject_id'   => (string) $this->post->id,
        'target_type'  => $this->tag->getMorphClass(),
        'target_id'    => $this->tag->id,
        'parameters'   => ['subject' => [], 'target' => ['creator' => 'Mallory'], 'details' => ['subject_id' => 'LEAKED']],
    ]);
    app('translator')->addLines(['activities.' . TestPostTaggedActivity::class . '.target' => ':creator :subject_id'], 'en');

    expect(feedEntry([TestTag::class]))->toBe('Ali :subject_id');
});

it('drops values it cannot render instead of failing the entry', function () {
    $activity = Activity::sole();
    $activity->update(['parameters' => [
        ...$activity->parameters,
        'details' => ['status' => ['enum' => 'App\Enums\Removed', 'value' => 'active', 'function' => 'label']],
    ]]);

    expect(feedEntry([TestPost::class, TestTag::class]))->toStartWith('Ali tagged [Hello]')->toEndWith('as :status.');
});
