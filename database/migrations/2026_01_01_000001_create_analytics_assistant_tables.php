<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('analytics_intents', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->string('metric');
            $table->string('report_type')->default('single_metric');
            $table->json('supported_sources');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('analytics_intent_examples', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('intent_id')->constrained('analytics_intents')->cascadeOnDelete();
            $table->string('locale', 12);
            $table->text('original_phrase');
            $table->text('normalized_phrase');
            $table->unsignedBigInteger('usage_count')->default(0);
            $table->string('source', 24)->default('manual');
            $table->boolean('is_approved')->default(true);
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['locale', 'is_approved']);
        });

        Schema::create('analytics_intent_keywords', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('intent_id')->constrained('analytics_intents')->cascadeOnDelete();
            $table->string('locale', 12)->nullable();
            $table->string('keyword');
            $table->decimal('weight', 5, 2)->default(1.00);
            $table->boolean('is_negative')->default(false);
            $table->timestamps();
        });

        Schema::create('analytics_period_phrases', function (Blueprint $table): void {
            $table->id();
            $table->string('period', 40);
            $table->string('locale', 12);
            $table->string('phrase');
            $table->string('normalized_phrase');
            $table->timestamps();

            $table->index('normalized_phrase');
        });

        Schema::create('analytics_metric_aliases', function (Blueprint $table): void {
            $table->id();
            $table->string('metric_key');
            $table->string('locale', 12);
            $table->string('alias');
            $table->string('normalized_alias');
            $table->timestamps();
        });

        Schema::create('analytics_imports', function (Blueprint $table): void {
            $table->id();
            $table->string('original_filename');
            $table->string('disk_path');
            $table->string('file_hash', 64)->index();
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->string('status', 32)->default('pending');
            $table->unsignedInteger('row_count')->default(0);
            $table->unsignedInteger('version')->default(1);
            $table->json('detected_sheets')->nullable();
            $table->json('column_mapping')->nullable();
            $table->json('validation_errors')->nullable();
            $table->timestamp('imported_at')->nullable();
            $table->timestamps();
        });

        Schema::create('analytics_import_sheets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('import_id')->constrained('analytics_imports')->cascadeOnDelete();
            $table->string('sheet_name');
            $table->unsignedInteger('row_count')->default(0);
            $table->json('headers')->nullable();
            $table->timestamps();
        });

        Schema::create('analytics_import_columns', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('import_id')->constrained('analytics_imports')->cascadeOnDelete();
            $table->string('source_header');
            $table->string('canonical_field')->nullable();
            $table->boolean('is_mapped')->default(false);
            $table->timestamps();
        });

        Schema::create('analytics_import_rows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('import_id')->constrained('analytics_imports')->cascadeOnDelete();
            $table->string('occurred_at')->nullable();
            $table->string('status')->nullable();
            $table->string('dealer_id')->nullable();
            $table->decimal('amount', 15, 2)->nullable();
            $table->json('raw_payload')->nullable();
            $table->timestamps();

            $table->index(['import_id', 'status']);
        });

        Schema::create('analytics_conversations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('title')->nullable();
            $table->string('locale', 12)->default('ar-EG');
            $table->timestamps();
        });

        Schema::create('analytics_report_runs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->text('original_question');
            $table->text('normalized_question');
            $table->string('question_hash', 64);
            $table->string('locale', 12);
            $table->json('structured_intent');
            $table->string('source', 24);
            $table->timestamp('period_start')->nullable();
            $table->timestamp('period_end')->nullable();
            $table->json('metric_versions')->nullable();
            $table->string('status', 32);
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['question_hash', 'source']);
        });

        Schema::create('analytics_report_values', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('report_run_id')->constrained('analytics_report_runs')->cascadeOnDelete();
            $table->string('metric_key');
            $table->string('period_key');
            $table->decimal('value', 18, 4);
            $table->json('breakdown')->nullable();
            $table->timestamps();
        });

        Schema::create('analytics_metric_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->string('cache_key')->unique();
            $table->string('metric_key');
            $table->string('source', 24);
            $table->unsignedBigInteger('import_id')->nullable();
            $table->string('period_key', 40);
            $table->timestamp('period_start');
            $table->timestamp('period_end');
            $table->json('filters_json')->nullable();
            $table->string('filters_hash', 64);
            $table->string('grouping')->nullable();
            $table->decimal('value', 18, 4);
            $table->unsignedInteger('metric_version')->default(1);
            $table->timestamp('calculated_at');
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['metric_key', 'source', 'period_key']);
        });

        Schema::create('analytics_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conversation_id')->constrained('analytics_conversations')->cascadeOnDelete();
            $table->foreignId('report_run_id')->nullable()->constrained('analytics_report_runs')->nullOnDelete();
            $table->string('role', 20);
            $table->text('body');
            $table->json('payload')->nullable();
            $table->timestamps();
        });

        Schema::create('analytics_ai_usage', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('provider', 40);
            $table->string('model', 80);
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->decimal('estimated_cost', 10, 6)->default(0);
            $table->unsignedInteger('response_time_ms')->default(0);
            $table->string('status', 32);
            $table->decimal('intent_confidence', 5, 4)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_ai_usage');
        Schema::dropIfExists('analytics_messages');
        Schema::dropIfExists('analytics_metric_snapshots');
        Schema::dropIfExists('analytics_report_values');
        Schema::dropIfExists('analytics_report_runs');
        Schema::dropIfExists('analytics_conversations');
        Schema::dropIfExists('analytics_import_rows');
        Schema::dropIfExists('analytics_import_columns');
        Schema::dropIfExists('analytics_import_sheets');
        Schema::dropIfExists('analytics_imports');
        Schema::dropIfExists('analytics_metric_aliases');
        Schema::dropIfExists('analytics_period_phrases');
        Schema::dropIfExists('analytics_intent_keywords');
        Schema::dropIfExists('analytics_intent_examples');
        Schema::dropIfExists('analytics_intents');
    }
};
