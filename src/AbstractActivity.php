<?php

namespace KolayBi\ActivityLog;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Bus\PendingClosureDispatch;
use Illuminate\Foundation\Bus\PendingDispatch;
use KolayBi\ActivityLog\Contracts\ActivityActor;
use KolayBi\ActivityLog\Contracts\ActivityContextProvider;
use KolayBi\ActivityLog\Exceptions\CreatorIsNotAnActorException;
use KolayBi\ActivityLog\Exceptions\DuplicateParameterKeysException;
use KolayBi\ActivityLog\Exceptions\ReservedParameterKeysException;
use KolayBi\ActivityLog\Exceptions\UnsavedRecordException;
use Throwable;

abstract class AbstractActivity
{
    public const array RESERVED_PARAMETERS = ['creator', 'subject_id', 'target_id'];

    private const array IN_PROCESS_QUEUE_DRIVERS = ['sync', 'deferred', 'background'];

    private bool $withoutTenant = false;

    private bool $creatorOverridden = false;

    private ?Model $creatorOverride = null;

    public function by(?Model $actor): static
    {
        $this->creatorOverridden = true;
        $this->creatorOverride = $actor;

        return $this;
    }

    public function withoutTenant(): static
    {
        $this->withoutTenant = true;

        return $this;
    }

    public function log(): PendingClosureDispatch|PendingDispatch
    {
        $modelClass = config('kolaybi.activity-log.model');
        $attributes = $this->toActivityAttributes(new $modelClass());
        $connection = config('kolaybi.activity-log.queue.connection') ?? config('queue.default');
        $swallowFailures = in_array(config("queue.connections.{$connection}.driver"), self::IN_PROCESS_QUEUE_DRIVERS, true);

        return dispatch(static fn() => static::persist($modelClass, $attributes, $swallowFailures))
            ->afterCommit()
            ->onConnection($connection);
    }

    protected function shouldLogTenant(): bool
    {
        return !$this->withoutTenant;
    }

    protected function target(): ?Model
    {
        return null;
    }

    protected function targetParameters(): array
    {
        return [];
    }

    protected function parameters(): array
    {
        return [];
    }

    protected function toActivityAttributes(Model $activity): array
    {
        $context = app(ActivityContextProvider::class);
        $creator = $this->creatorOverridden ? $this->creatorOverride : $context->creator();
        $tenantId = $this->shouldLogTenant() ? $context->tenantId() : null;
        $timestamp = $activity->freshTimestampString();
        $tenantColumn = config('kolaybi.activity-log.columns.tenant', 'tenant_id');

        return [
            $activity->getKeyName()         => $activity->newUniqueId(),
            $activity->getCreatedAtColumn() => $timestamp,
            $activity->getUpdatedAtColumn() => $timestamp,
            $tenantColumn                   => null === $tenantId ? null : (string) $tenantId,
            ...$this->morphAttributes('creator', $this->ensureActor($creator)),
            'group' => static::GROUP->value,
            'type'  => static::class,
            ...$this->morphAttributes('subject', $this->subject()),
            ...$this->morphAttributes('target', $this->target()),
            'parameters' => $this->groupedParameters(),
        ];
    }

    private function ensureActor(?Model $creator): ?Model
    {
        if (null !== $creator && !$creator instanceof ActivityActor) {
            throw new CreatorIsNotAnActorException(static::class, $creator::class);
        }

        return $creator;
    }

    private function groupedParameters(): array
    {
        $groups = [
            'subject' => $this->subjectParameters(),
            'target'  => $this->targetParameters(),
            'details' => $this->parameters(),
        ];

        $keys = array_merge(...array_map(array_keys(...), array_values($groups)));
        $duplicates = array_values(array_unique(array_diff_assoc($keys, array_unique($keys))));
        $reserved = array_values(array_intersect($keys, self::RESERVED_PARAMETERS));

        if ([] !== $duplicates) {
            throw new DuplicateParameterKeysException(static::class, $duplicates);
        }

        if ([] !== $reserved) {
            throw new ReservedParameterKeysException(static::class, $reserved);
        }

        return $groups;
    }

    private function morphAttributes(string $name, ?Model $model): array
    {
        if (null !== $model && in_array($model->getKey(), [null, ''], true)) {
            throw new UnsavedRecordException(static::class, $name, $model::class);
        }

        return [
            "{$name}_type" => $model?->getMorphClass(),
            "{$name}_id"   => null === $model ? null : (string) $model->getKey(),
        ];
    }

    public static function with(mixed ...$args): static
    {
        return new static(...$args);
    }

    protected static function persist(string $modelClass, array $attributes, bool $swallowFailures): void
    {
        try {
            $modelClass::create($attributes);
        } catch (Throwable $exception) {
            if ($exception instanceof UniqueConstraintViolationException) {
                return;
            }

            throw_unless($swallowFailures, $exception);

            report($exception);
        }
    }

    abstract protected function subject(): Model;

    abstract protected function subjectParameters(): array;
}
