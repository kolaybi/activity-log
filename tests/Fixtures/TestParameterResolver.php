<?php

namespace KolayBi\ActivityLog\Tests\Fixtures;

use KolayBi\ActivityLog\Contracts\ActivityParameterResolver;
use KolayBi\ActivityLog\Models\Activity;

class TestParameterResolver implements ActivityParameterResolver
{
    public array $values = ['app_url' => 'https://app.test'];

    public function __invoke(Activity $activity): array
    {
        return $this->values;
    }
}
