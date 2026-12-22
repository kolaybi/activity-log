<?php

namespace KolayBi\ActivityLog\Tests\Fixtures;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use KolayBi\ActivityLog\Concerns\HasActivities;

class TestTag extends Model
{
    use HasActivities;
    use HasUlids;

    protected $table = 'test_tags';

    protected $guarded = [];
}
