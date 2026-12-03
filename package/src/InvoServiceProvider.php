<?php

declare(strict_types=1);

namespace EvoDemo\Invo;

use EvoDemo\Invo\Console\InstallCommand;
use EvolutionCMS\ServiceProvider;

/**
 * The CMS side of the INVO demo: the install command and the manager plugin.
 * The Phalcon side is EvoDemo\Invo\Phalcon\InvoProvider, named in
 * core/custom/config/aphalcon.php.
 */
class InvoServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->loadPluginsFrom(dirname(__DIR__) . '/plugins/');

        if ($this->app->runningInConsole()) {
            $this->commands([InstallCommand::class]);
        }
    }
}
