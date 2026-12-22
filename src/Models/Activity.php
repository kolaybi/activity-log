<?php

namespace KolayBi\ActivityLog\Models;

use BackedEnum;
use DateTimeInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletes;
use KolayBi\ActivityLog\Contracts\ActivityGroup;
use KolayBi\ActivityLog\Contracts\ActivityVisibility;
use KolayBi\ActivityLog\Enums\EntryVariant;
use KolayBi\ActivityLog\Exceptions\MissingVisibilityContextException;
use KolayBi\ActivityLog\Support\EntryRenderer;
use KolayBi\ActivityLog\Support\VisibilityContext;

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
 *
 * @property-read string|null $entry
 */
class Activity extends Model
{
    use HasUlids;
    use SoftDeletes;

    protected $guarded = [];

    protected $hidden = ['parameters', 'subject_type', 'subject_id', 'target_type', 'target_id'];

    private ?VisibilityContext $visibilityContext = null;

    public function getConnectionName(): ?string
    {
        return config('kolaybi.activity-log.connection');
    }

    public function getTable(): string
    {
        return config('kolaybi.activity-log.table', 'activities');
    }

    public function visibility(): ?VisibilityContext
    {
        return $this->visibilityContext;
    }

    public function setVisibility(VisibilityContext $context): static
    {
        $this->visibilityContext = $context;

        return $this;
    }

    public function entryVariant(): ?EntryVariant
    {
        $context = $this->visibilityContext ?? throw MissingVisibilityContextException::forActivity((string) $this->getKey());
        $subjectVisible = $context->allows($this->subject_type);
        $targetVisible = $context->allows($this->target_type);

        return match (true) {
            $subjectVisible && (null === $this->target_type || $targetVisible) => EntryVariant::FULL,
            $subjectVisible                                                    => EntryVariant::SUBJECT,
            $targetVisible                                                     => EntryVariant::TARGET,
            default                                                            => null,
        };
    }

    public function scopeVisibleTo(Builder $query, Authenticatable $viewer, int|string $tenantId): void
    {
        $query->forTenant($tenantId);

        $this->restrictToVisibleTypes($query, $viewer, $tenantId);
    }

    public function scopeVisibleAcrossTenantsTo(Builder $query, Authenticatable $viewer): void
    {
        $this->restrictToVisibleTypes($query, $viewer, null);
    }

    public function scopeUnrestricted(Builder $query): void
    {
        $this->attachVisibility($query, VisibilityContext::unrestricted());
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
            $query->whereNull($this->qualifyColumn('creator_type'));

            return;
        }

        $this->whereMorph($query, 'creator', $creator);
    }

    public function scopeInGroup(Builder $query, ActivityGroup|string ...$groups): void
    {
        $query->whereIn($this->qualifyColumn('group'), array_map(fn(ActivityGroup|string $group) => $group instanceof BackedEnum ? $group->value : $group, $groups));
    }

    public function scopeOfType(Builder $query, string ...$types): void
    {
        $query->whereIn($this->qualifyColumn('type'), $types);
    }

    public function scopeBetween(Builder $query, ?DateTimeInterface $from, ?DateTimeInterface $to): void
    {
        $query
            ->when($from, fn(Builder $query) => $query->where($this->getQualifiedCreatedAtColumn(), '>=', $from))
            ->when($to, fn(Builder $query) => $query->where($this->getQualifiedCreatedAtColumn(), '<=', $to));
    }

    public function scopeForTenant(Builder $query, int|string $tenantId): void
    {
        $query->where($this->qualifyColumn(config('kolaybi.activity-log.columns.tenant', 'tenant_id')), (string) $tenantId);
    }

    public function scopeLatestFirst(Builder $query): void
    {
        $query->orderByDesc($this->getQualifiedKeyName());
    }

    protected function entry(): Attribute
    {
        return Attribute::get(fn() => app(EntryRenderer::class)->render($this));
    }

    protected function casts(): array
    {
        return [
            'parameters' => 'array',
        ];
    }

    private function restrictToVisibleTypes(Builder $query, Authenticatable $viewer, int|string|null $tenantId): void
    {
        $morphClasses = array_map(
            Relation::getMorphAlias(...),
            app(ActivityVisibility::class)->visibleTypes($viewer, $tenantId),
        );

        $query->where(fn(Builder $query) => $query
            ->whereIn($this->qualifyColumn('subject_type'), $morphClasses)
            ->orWhereIn($this->qualifyColumn('target_type'), $morphClasses));

        $this->attachVisibility($query, VisibilityContext::forMorphClasses($morphClasses));
    }

    private function attachVisibility(Builder $query, VisibilityContext $context): void
    {
        $query->afterQuery(function (iterable $activities) use ($context): void {
            foreach ($activities as $activity) {
                if ($activity instanceof self) {
                    $activity->setVisibility($activity->visibility()?->intersect($context) ?? $context);
                }
            }
        });
    }

    private function whereMorph(Builder $query, string $name, Model $record): Builder
    {
        return $query
            ->where($this->qualifyColumn("{$name}_type"), $record->getMorphClass())
            ->where($this->qualifyColumn("{$name}_id"), (string) $record->getKey());
    }
}
