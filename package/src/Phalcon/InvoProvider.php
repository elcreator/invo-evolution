<?php

declare(strict_types=1);

namespace EvoDemo\Invo\Phalcon;

use Invo\Plugins\NotFoundPlugin;
use Invo\Plugins\SecurityPlugin;
use Invo\Providers\SessionProvider;
use Phalcon\Config\Config;
use Phalcon\Di\DiInterface;
use Phalcon\Di\ServiceProviderInterface;
use Phalcon\Events\Manager as EventsManager;
use Phalcon\Flash\Session as FlashSession;
use Phalcon\Mvc\Dispatcher;
use Phalcon\Mvc\Model\Manager as ModelsManager;
use Phalcon\Mvc\Url;
use Phalcon\Mvc\View;
use Phalcon\Mvc\View\Engine\Volt;
use Phalcon\Session\Bag;

/**
 * INVO's services, registered into aPhalcon's DI instead of INVO's own.
 *
 * What INVO's providers did, with four changes: 'db' is aPhalcon's (the CMS
 * connection), models read the CMS's prefixed tables, the app lives under
 * /app/ with its static files in /assets/invo/, and flash messages are kept in
 * the session so they survive a redirect to a CMS page. INVO's controllers,
 * forms, models and plugins are used unchanged.
 *
 * Every closure is non-static: Phalcon binds DI definitions to the container.
 */
final class InvoProvider implements ServiceProviderInterface
{
    public const TABLE_PREFIX = 'invo_';

    public function register(DiInterface $di): void
    {
        $package = dirname(__DIR__, 2);
        $invo = $package . '/invo';

        $di->setShared('rootPath', function () use ($invo) {
            return $invo;
        });

        $di->setShared('config', function () {
            $base = rtrim((string) $this->getShared('cms')->setting('base_url', '/'), '/') . '/';

            return new Config([
                'application' => [
                    'baseUri' => $base . 'app/',
                    'staticBaseUri' => $base . 'assets/invo/',
                ],
            ]);
        });

        $di->setShared('modelsManager', function () {
            $manager = new ModelsManager();
            $manager->setModelPrefix($this->getShared('tablePrefix') . InvoProvider::TABLE_PREFIX);

            return $manager;
        });

        $di->setShared('dispatcher', function () {
            $events = new EventsManager();
            // First: public pages of the app are CMS documents now.
            $events->attach('dispatch:beforeExecuteRoute', new CmsPagesPlugin());
            $events->attach('dispatch:beforeExecuteRoute', new SecurityPlugin());
            $events->attach('dispatch:beforeException', new NotFoundPlugin());

            $dispatcher = new Dispatcher();
            $dispatcher->setDefaultNamespace('Invo\Controllers');
            $dispatcher->setEventsManager($events);

            return $dispatcher;
        });

        $di->setShared('flash', function () {
            // Not Phalcon's default "_flashMessages": Evolution 3.6's session proxy did not keep
            // "_" keys of $_SESSION in its store, so messages were lost across a redirect.
            $flash = new FlashSession(null, null, 'invoFlash');
            $flash->setCssClasses([
                'error' => 'alert alert-danger',
                'success' => 'alert alert-success',
                'notice' => 'alert alert-info',
                'warning' => 'alert alert-warning',
            ]);

            return $flash;
        });

        $di->setShared('url', function () {
            $config = $this->getShared('config')->application;
            $url = new Url();
            $url->setBaseUri($config->baseUri);
            $url->setStaticBaseUri($config->staticBaseUri);

            return $url;
        });

        // The overrides first: the views a directory earlier in the list has win.
        $viewsDirs = [$package . '/volt/', $invo . '/themes/invo/'];
        $di->setShared('view', function () use ($viewsDirs) {
            $view = new View();
            $view->setViewsDir($viewsDirs);
            $view->registerEngines(['.volt' => 'volt']);

            return $view;
        });

        $di->setShared('volt', function () {
            $volt = new Volt($this->getShared('view'), $this);
            $volt->setOptions(['path' => InvoProvider::compiledPath()]);
            $volt->getCompiler()->addFunction('is_a', 'is_a');

            return $volt;
        });

        $di->setShared('portal', function () {
            return new Portal($this);
        });

        // INVO's session provider starts the session lazily; its bag provider
        // would start it while the DI is built, i.e. on every CMS page.
        (new SessionProvider())->register($di);
        $di->setShared('sessionBag', function () {
            return new Bag($this->getShared('session'), 'bag');
        });
    }

    /** Where Volt writes compiled templates: the CMS's storage, never the package. */
    public static function compiledPath(): string
    {
        $base = defined('EVO_CORE_PATH') ? EVO_CORE_PATH . 'storage/' : sys_get_temp_dir() . '/';
        $path = $base . 'invo/volt/';
        if (!is_dir($path)) {
            @mkdir($path, 0775, true);
        }

        return $path;
    }
}
