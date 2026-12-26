<?php

namespace ESolution\Chatwoot\Console;

use ElgiborSolution\Support\Console\InstallsPackage;
use Illuminate\Console\Command;

class InstallCommand extends Command
{
    use InstallsPackage;

    protected $signature = 'chatwoot:install
        {--database-config : Also publish the chatwoot_configs migration (CHATWOOT_CONFIG_SOURCE=database)}
        {--force : Overwrite already published files}';

    protected $description = 'Publish the Chatwoot bridge config and print the next setup steps';

    public function handle(): int
    {
        $this->publishTags($this->option('database-config') ? ['chatwoot-config', 'chatwoot-migrations'] : ['chatwoot-config']);
        $this->permissionsHint('chatwoot');
        $steps = ['Set CHATWOOT_BASE_URL, CHATWOOT_API_TOKEN and CHATWOOT_ACCOUNT_ID in .env'];
        if ($this->option('database-config')) {
            $steps[] = 'php artisan migrate, then set CHATWOOT_CONFIG_SOURCE=database';
        }
        $this->nextSteps($steps);

        return self::SUCCESS;
    }
}
