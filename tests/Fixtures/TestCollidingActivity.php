<?php

namespace KolayBi\ActivityLog\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use KolayBi\ActivityLog\AbstractActivity;

class TestCollidingActivity extends AbstractActivity
{
    protected const TestActivityGroup GROUP = TestActivityGroup::TESTING;

    public function __construct(
        private readonly TestPost $post,
        private readonly TestTag $tag,
    ) {}

    protected function subject(): Model
    {
        return $this->post;
    }

    protected function target(): ?Model
    {
        return $this->tag;
    }

    protected function subjectParameters(): array
    {
        return ['name' => $this->post->title];
    }

    protected function targetParameters(): array
    {
        return ['name' => $this->tag->name];
    }
}
