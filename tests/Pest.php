<?php

use Illuminate\Queue\CallQueuedClosure;
use Illuminate\Support\Facades\Queue;
use KolayBi\ActivityLog\Tests\TestCase;

uses(TestCase::class)->in(__DIR__);

function runQueuedActivityJobs(): void
{
    Queue::pushed(CallQueuedClosure::class)->each(fn(CallQueuedClosure $job) => $job->handle(app()));
}
