<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analytics_question_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->string('question_hash', 64)->unique();
            $table->text('normalized_question');
            $table->string('table_name', 100)->index();
            $table->string('metric_key', 150)->index();
            $table->string('source', 32)->default('database');
            $table->json('scopes')->nullable();
            $table->json('filters')->nullable();

            $table->decimal('count_today', 18, 2)->default(0);
            $table->decimal('count_7_days', 18, 2)->default(0);
            $table->decimal('count_30_days', 18, 2)->default(0);

            $table->json('payload')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_question_snapshots');
    }
};
