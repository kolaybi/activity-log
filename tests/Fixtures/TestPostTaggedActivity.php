<?php

namespace KolayBi\ActivityLog\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use KolayBi\ActivityLog\AbstractActivity;

class TestPostTaggedActivity extends AbstractActivity
{
    protected const TestActivityGroup GROUP = TestActivityGroup::TESTING;

    public function __construct(
        private readonly TestPost $post,
        private readonly TestTag $tag,
        private readonly TestStatus $status,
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
        return ['post_title' => $this->post->title];
    }

    protected function targetParameters(): array
    {
        return ['tag_name' => $this->tag->name];
    }

    protected function parameters(): array
    {
        return [
            'status' => [
                'enum'     => TestStatus::class,
                'value'    => $this->status->value,
                'function' => 'label',
            ],
        ];
    }
}
