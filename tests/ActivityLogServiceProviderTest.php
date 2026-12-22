<?php

use Illuminate\Database\Eloquent\Model;
use KolayBi\ActivityLog\Contracts\ActivityContextProvider;
use KolayBi\ActivityLog\Contracts\ActivityParameterResolver;
use KolayBi\ActivityLog\Contracts\ActivityVisibility;
use KolayBi\ActivityLog\Contracts\NullContextProvider;
use KolayBi\ActivityLog\Contracts\NullParameterResolver;
use KolayBi\ActivityLog\Contracts\NullVisibility;
use KolayBi\ActivityLog\Models\Activity;
use KolayBi\ActivityLog\Tests\Fixtures\TestVisibility;

it('merges config', function () {
    $config = config('kolaybi.activity-log');

    expect($config)->toBeArray()
        ->and($config['table'])->toBe('activities')
        ->and($config['connection'])->toBeNull()
        ->and($config['context_provider'])->toBeNull()
        ->and($config['visibility'])->toBeNull();
});

it('binds NullContextProvider when no provider is configured', function () {
    $provider = app(ActivityContextProvider::class);

    expect($provider)->toBeInstanceOf(NullContextProvider::class);
});

it('binds custom context provider when configured', function () {
    $customProvider = new class () implements ActivityContextProvider {
        public function creator(): ?Model
        {
            return null;
        }

        public function tenantId(): int|string|null
        {
            return 'custom-tenant';
        }
    };

    config(['kolaybi.activity-log.context_provider' => $customProvider::class]);
    app()->forgetInstance(ActivityContextProvider::class);

    $provider = app(ActivityContextProvider::class);

    expect($provider->creator())->toBeNull()
        ->and($provider->tenantId())->toBe('custom-tenant');
});

it('binds NullParameterResolver when no resolver is configured', function () {
    $resolver = app(ActivityParameterResolver::class);

    expect($resolver)->toBeInstanceOf(NullParameterResolver::class);
});

it('binds custom parameter resolver when configured', function () {
    $customResolver = new class () implements ActivityParameterResolver {
        public function __invoke(Activity $activity): array
        {
            return ['custom' => 'value'];
        }
    };

    config(['kolaybi.activity-log.parameter_resolver' => $customResolver::class]);
    app()->forgetInstance(ActivityParameterResolver::class);

    $resolver = app(ActivityParameterResolver::class);

    expect($resolver(new Activity()))->toBe(['custom' => 'value']);
});

it('binds NullVisibility when no visibility is configured', function () {
    expect(app(ActivityVisibility::class))->toBeInstanceOf(NullVisibility::class);
});

it('binds the configured visibility', function () {
    config(['kolaybi.activity-log.visibility' => TestVisibility::class]);
    app()->forgetInstance(ActivityVisibility::class);

    expect(app(ActivityVisibility::class))->toBeInstanceOf(TestVisibility::class);
});

it('ships the creator labels', function () {
    expect(__('activity-log::actors.system'))->toBe('System')
        ->and(__('activity-log::actors.deleted'))->toBe('Deleted user')
        ->and(__('activity-log::actors.system', locale: 'tr'))->toBe('Sistem');
});

it('resolves the contracts once per request or job', function (string $contract) {
    $first = app($contract);

    expect(app($contract))->toBe($first);

    app()->forgetScopedInstances();

    expect(app($contract))->not->toBe($first);
})->with([
    'context provider'   => [ActivityContextProvider::class],
    'parameter resolver' => [ActivityParameterResolver::class],
    'visibility'         => [ActivityVisibility::class],
]);
