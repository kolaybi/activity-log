<?php

namespace KolayBi\ActivityLog\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use KolayBi\ActivityLog\AbstractActivity;

class TestReservedKeyActivity extends AbstractActivity
{
    protected const TestActivityGroup GROUP = TestActivityGroup::TESTING;

    public function __construct(
        private readonly TestPost $post,
    ) {}

    protected function subject(): Model
    {
        return $this->post;
    }

    protected function subjectParameters(): array
    {
        return ['post_title' => $this->post->title];
    }

    protected function parameters(): array
    {
        return ['subject_id' => 'x'];
    }
}
