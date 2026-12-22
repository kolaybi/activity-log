<?php

namespace KolayBi\ActivityLog\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property string      $id
 * @property string|null $creator_type
 * @property string|null $creator_id
 * @property string      $group
 * @property string      $type
 * @property string      $subject_type
 * @property string      $subject_id
 * @property string|null $target_type
 * @property string|null $target_id
 * @property array       $parameters
 */
class Activity extends Model
{
    use HasUlids;
    use SoftDeletes;

    protected $guarded = [];

    public function getConnectionName(): ?string
    {
        return config('kolaybi.activity-log.connection');
    }

    public function getTable(): string
    {
        return config('kolaybi.activity-log.table', 'activities');
    }

    protected function casts(): array
    {
        return [
            'parameters' => 'array',
        ];
    }
}
