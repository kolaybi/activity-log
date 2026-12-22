<?php

namespace KolayBi\ActivityLog\Tests\Fixtures;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use KolayBi\ActivityLog\Contracts\ActivityActor;

class TestBot extends Model implements ActivityActor
{
    use HasUlids;

    protected $table = 'test_bots';

    protected $guarded = [];

    public function activityActorName(): string
    {
        return $this->name;
    }
}
