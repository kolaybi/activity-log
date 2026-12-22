<?php

namespace KolayBi\ActivityLog\Tests\Fixtures;

use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User;
use KolayBi\ActivityLog\Contracts\ActivityActor;

class TestUser extends User implements ActivityActor
{
    use SoftDeletes;

    protected $table = 'test_users';

    protected $guarded = [];

    public function activityActorName(): string
    {
        return $this->name;
    }
}
