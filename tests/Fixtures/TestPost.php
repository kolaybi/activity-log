<?php

namespace KolayBi\ActivityLog\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use KolayBi\ActivityLog\Concerns\HasActivities;

class TestPost extends Model
{
    use HasActivities;

    protected $table = 'test_posts';

    protected $guarded = [];
}
