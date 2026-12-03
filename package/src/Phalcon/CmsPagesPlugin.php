<?php

declare(strict_types=1);

namespace EvoDemo\Invo\Phalcon;

use Phalcon\Di\Injectable;
use Phalcon\Events\Event;
use Phalcon\Mvc\Dispatcher;

/**
 * Sends INVO's public pages to the CMS documents that replaced them.
 *
 * INVO's home, about and contact screens are now pages editors manage in the
 * manager. A link or a forward inside the app that still lands on one of
 * them (session/end and contact/send forward to index/index) becomes a
 * redirect to the document; flash messages are in the session and are shown
 * by the CMS page.
 */
final class CmsPagesPlugin extends Injectable
{
    /**
     * controller => [action or '*' => document alias, or '' for the site start]
     */
    public const PAGES = [
        'index' => ['*' => ''],
        'about' => ['*' => 'about'],
        'contact' => ['index' => 'contact'],
    ];

    public function beforeExecuteRoute(Event $event, Dispatcher $dispatcher): bool
    {
        $target = self::target($dispatcher->getControllerName(), $dispatcher->getActionName());
        if ($target === null) {
            return true;
        }

        /** @var Portal $portal */
        $portal = $this->getDI()->getShared('portal');
        if ($target === '') {
            $url = $portal->home();
        } else {
            $document = $portal->byAlias($target);
            if ($document === null) {
                // No such page in the CMS: INVO's own screen still works.
                return true;
            }
            $url = $portal->url((int) $document['id']);
        }

        $this->view->disable();
        $this->response->redirect($url, true);
        $event->stop();

        return false;
    }

    /** The alias a controller/action maps to ('' = site start), or null for an app screen. */
    public static function target(string $controller, string $action): ?string
    {
        $map = self::PAGES[strtolower($controller)] ?? null;
        if ($map === null) {
            return null;
        }

        return $map[strtolower($action)] ?? $map['*'] ?? null;
    }
}
