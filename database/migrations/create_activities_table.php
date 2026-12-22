<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::connection(config('kolaybi.activity-log.connection'))
            ->create(config('kolaybi.activity-log.table', 'activities'), function (Blueprint $table) {
                $tenantColumn = config('kolaybi.activity-log.columns.tenant', 'tenant_id');

                $table->ulid('id')->primary();
                $table->timestamps();
                $table->softDeletes();
                $table->string($tenantColumn)->nullable();
                $table->string('creator_type')->nullable();
                $table->string('creator_id')->nullable();
                $table->string('group')->index();
                $table->string('type')->index();
                $table->string('subject_type');
                $table->string('subject_id');
                $table->string('target_type')->nullable();
                $table->string('target_id')->nullable();
                $table->json('parameters');

                $table->index('created_at');
                $table->index([$tenantColumn, 'id']);
                $table->index([$tenantColumn, 'created_at']);
                $table->index(['creator_type', 'creator_id', 'id']);
                $table->index(['subject_type', 'subject_id', 'id']);
                $table->index(['target_type', 'target_id', 'id']);
            });
    }

    public function down(): void
    {
        Schema::connection(config('kolaybi.activity-log.connection'))
            ->dropIfExists(config('kolaybi.activity-log.table', 'activities'));
    }
};
