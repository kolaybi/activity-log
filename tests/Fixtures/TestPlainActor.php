<?php

namespace KolayBi\ActivityLog\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

class TestPlainActor extends Model
{
    protected $table = 'test_plain_actors';

    protected $guarded = [];
}
