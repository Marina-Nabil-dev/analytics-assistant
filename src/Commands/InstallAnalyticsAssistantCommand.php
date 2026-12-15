<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Commands;

use Illuminate\Console\Command;

final class InstallAnalyticsAssistantCommand extends Command
{
    protected $signature = 'analytics-assistant:install {--generate-keywords : Also generate keywords.json immediately after publishing}';

    protected $description = 'Publish configuration and migrations, and optionally generate project keywords.json.';

    public function handle(): int
    {
        $this->call('vendor:publish', [
            '--tag' => 'analytics-assistant-config',
        ]);

        $this->call('vendor:publish', [
            '--tag' => 'analytics-assistant-migrations',
        ]);

        if ((bool) $this->option('generate-keywords')) {
            $this->call('analytics-assistant:generate-keywords');
        } else {
            $this->info('Run `php artisan analytics-assistant:generate-keywords` to inspect scopes/relations and generate keywords.json.');
        }

        $this->info('Bolbol Analytics Assistant installed successfully.');

        return self::SUCCESS;
    }
}
