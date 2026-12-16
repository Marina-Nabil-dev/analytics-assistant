<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $tableName = (string) config('analytics-assistant.snapshot_table', 'analytics_question_snapshots');

        if (!Schema::hasTable($tableName)) {
            return;
        }

        if (!Schema::hasColumn($tableName, 'count_all')) {
            Schema::table($tableName, static function (Blueprint $table): void {
                $table->decimal('count_all', 18, 2)->default(0)->after('count_30_days');
            });
        }
    }

    public function down(): void
    {
        $tableName = (string) config('analytics-assistant.snapshot_table', 'analytics_question_snapshots');

        if (!Schema::hasTable($tableName)) {
            return;
        }

        if (Schema::hasColumn($tableName, 'count_all')) {
            Schema::table($tableName, static function (Blueprint $table): void {
                $table->dropColumn('count_all');
            });
        }
    }
};
