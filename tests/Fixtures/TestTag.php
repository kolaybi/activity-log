<?php

namespace KolayBi\ActivityLog\Tests\Fixtures;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class TestTag extends Model
{
    use HasUlids;

    protected $table = 'test_tags';

    protected $guarded = [];
}
