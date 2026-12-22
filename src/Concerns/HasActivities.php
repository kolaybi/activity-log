<?php

namespace KolayBi\ActivityLog\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use KolayBi\ActivityLog\Relations\StringKeyMorphMany;

trait HasActivities
{
    public function activitiesAsSubject(): MorphMany
    {
        return $this->activityLogRelation('subject');
    }

    public function activitiesAsTarget(): MorphMany
    {
        return $this->activityLogRelation('target');
    }

    public function activities(): Builder
    {
        return config('kolaybi.activity-log.model')::query()->involving($this);
    }

    private function activityLogRelation(string $name): MorphMany
    {
        $activity = $this->newRelatedInstance(config('kolaybi.activity-log.model'));

        return new StringKeyMorphMany(
            $activity->newQuery(),
            $this,
            $activity->qualifyColumn("{$name}_type"),
            $activity->qualifyColumn("{$name}_id"),
            $this->getKeyName(),
        );
    }
}
