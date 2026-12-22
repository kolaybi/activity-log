<?php

namespace KolayBi\ActivityLog\Relations;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class StringKeyMorphMany extends MorphMany
{
    public function getParentKey(): ?string
    {
        $key = parent::getParentKey();

        return null === $key ? null : (string) $key;
    }

    protected function whereInMethod(Model $model, $key): string
    {
        return 'whereIn';
    }

    protected function getKeys(array $models, $key = null): array
    {
        return array_map(strval(...), parent::getKeys($models, $key));
    }
}
