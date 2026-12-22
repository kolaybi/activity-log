<?php

namespace KolayBi\ActivityLog\Models;

use BackedEnum;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use KolayBi\ActivityLog\Contracts\ActivityGroup;

/**
 * @property string      $id
 * @property string|null $creator_type
 * @property string|null $creator_id
 * @property string      $group
 * @property string      $type
 * @property string      $subject_type
 * @property string      $subject_id
 * @property string|null $target_type
 * @property string|null $target_id
 * @property array       $parameters
 */
class Activity extends Model
{
    use HasUlids;
    use SoftDeletes;

    protected $guarded = [];

    public function getConnectionName(): ?string
    {
        return config('kolaybi.activity-log.connection');
    }

    public function getTable(): string
    {
        return config('kolaybi.activity-log.table', 'activities');
    }

    public function creator(): MorphTo
    {
        return $this->morphTo()->withTrashed();
    }

    public function scopeInvolving(Builder $query, Model $record): void
    {
        $query->where(fn(Builder $query) => $query
            ->where(fn(Builder $query) => $this->whereMorph($query, 'subject', $record))
            ->orWhere(fn(Builder $query) => $this->whereMorph($query, 'target', $record)));
    }

    public function scopeForSubject(Builder $query, Model $record): void
    {
        $this->whereMorph($query, 'subject', $record);
    }

    public function scopeForTarget(Builder $query, Model $record): void
    {
        $this->whereMorph($query, 'target', $record);
    }

    public function scopeByCreator(Builder $query, ?Model $creator): void
    {
        if (null === $creator) {
            $query->whereNull('creator_type');

            return;
        }

        $this->whereMorph($query, 'creator', $creator);
    }

    public function scopeInGroup(Builder $query, ActivityGroup|string ...$groups): void
    {
        $query->whereIn('group', array_map(fn(ActivityGroup|string $group) => $group instanceof BackedEnum ? $group->value : $group, $groups));
    }

    public function scopeOfType(Builder $query, string ...$types): void
    {
        $query->whereIn('type', $types);
    }

    public function scopeBetween(Builder $query, ?DateTimeInterface $from, ?DateTimeInterface $to): void
    {
        $query
            ->when($from, fn(Builder $query) => $query->where($this->getCreatedAtColumn(), '>=', $from))
            ->when($to, fn(Builder $query) => $query->where($this->getCreatedAtColumn(), '<=', $to));
    }

    public function scopeForTenant(Builder $query, int|string $tenantId): void
    {
        $query->where(config('kolaybi.activity-log.columns.tenant', 'tenant_id'), (string) $tenantId);
    }

    public function scopeLatestFirst(Builder $query): void
    {
        $query->orderByDesc($this->getKeyName());
    }

    protected function casts(): array
    {
        return [
            'parameters' => 'array',
        ];
    }

    private function whereMorph(Builder $query, string $name, Model $record): Builder
    {
        return $query
            ->where("{$name}_type", $record->getMorphClass())
            ->where("{$name}_id", (string) $record->getKey());
    }
}
