<?php

declare(strict_types=1);

namespace EvoDemo\Invo\Console;

use EvoDemo\Invo\Content\Installer;
use Illuminate\Console\Command;

class InstallCommand extends Command
{
    /** @var string */
    protected $signature = 'invo:install {--force : Overwrite pages, chunks, views and configs edited since the last install}';

    /** @var string */
    protected $description = 'Install the INVO demo: INVO\'s tables and data, the page templates, the pages and chunks around the app';

    public function handle(): int
    {
        $installer = new Installer(
            dirname(__DIR__, 2),
            EVO_BASE_PATH,
            EVO_CORE_PATH,
            (bool) $this->option('force'),
        );

        foreach ($installer->install() as $line) {
            $this->line('  ' . $line);
        }

        $this->newLine();
        $this->info('INVO demo installed: pages at /, the app at /app/ (demo / phalcon).');

        return self::SUCCESS;
    }
}
