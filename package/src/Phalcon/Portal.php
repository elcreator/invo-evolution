<?php

declare(strict_types=1);

namespace EvoDemo\Invo\Phalcon;

use Elcreator\aPhalcon\Cms;
use Elcreator\aPhalcon\Frontend\Documents;
use EvoDemo\Invo\Content\DocumentTree;
use EvoDemo\Invo\Content\Toc;
use Phalcon\Db\Enum;
use Phalcon\Di\DiInterface;

/**
 * The 'portal' DI service: what the shared layout needs from both sides.
 *
 * CMS pages (rendered by aPhalcon's front controller) and INVO's own Volt
 * pages are wrapped by the same views/invo-layout.latte, which asks this
 * service for the CMS menu, the docs tree, chunks, and the visitor's INVO
 * session. Everything is read through the DI's 'db' - the CMS connection.
 */
final class Portal
{
    private const COLUMNS = 'id, parent, pagetitle, longtitle, menutitle, description, introtext, alias, isfolder,'
        . ' menuindex, hidemenu, template, type, published, deleted, pub_date, unpub_date';

    /** Controllers whose pages are the signed-in app; the rest are public. */
    public const APP_CONTROLLERS = ['invoices', 'companies', 'products', 'producttypes'];

    /** @var array<int, ?array<string, mixed>> */
    private array $rows = [];

    public function __construct(private DiInterface $di)
    {
    }

    /** @return array<string, mixed>|null a live document */
    public function document(int $id): ?array
    {
        if (!array_key_exists($id, $this->rows)) {
            $row = $this->db()->fetchOne(
                'SELECT ' . self::COLUMNS . ' FROM ' . $this->table('site_content') . ' WHERE id = ?',
                Enum::FETCH_ASSOC,
                [$id],
            );
            $this->rows[$id] = $row && DocumentTree::isLive($row) ? $row : null;
        }

        return $this->rows[$id];
    }

    /** @return array<string, mixed>|null */
    public function byAlias(string $alias, ?int $parent = null): ?array
    {
        $sql = 'SELECT ' . self::COLUMNS . ' FROM ' . $this->table('site_content') . ' WHERE alias = ?';
        $bind = [$alias];
        if ($parent !== null) {
            $sql .= ' AND parent = ?';
            $bind[] = $parent;
        }

        foreach ($this->db()->fetchAll($sql . ' ORDER BY id', Enum::FETCH_ASSOC, $bind) as $row) {
            if (DocumentTree::isLive($row)) {
                return $row;
            }
        }

        return null;
    }

    /** @return list<array<string, mixed>> live children in menu order, each with 'url' and 'title' */
    public function children(int $parent, bool $menuOnly = false): array
    {
        return array_map($this->decorate(...), $this->documents()->children($parent, $menuOnly));
    }

    /**
     * Top-level menu documents, the one holding the current page marked active.
     *
     * @return list<array<string, mixed>>
     */
    public function menu(int $currentId = 0): array
    {
        $section = $currentId > 0 ? $this->section($currentId) : 0;

        return array_map(
            static fn (array $item): array => $item + ['active' => (int) $item['id'] === $section],
            $this->children(0, true),
        );
    }

    /** The top-level ancestor of a document: its section of the site. */
    public function section(int $id): int
    {
        $ancestors = $this->ancestors($id);

        return $ancestors === [] ? $id : (int) end($ancestors);
    }

    /** @return list<int> parent, grandparent, ... up to the top level */
    public function ancestors(int $id): array
    {
        return $this->documents()->ancestors($id);
    }

    /** @return list<array<string, mixed>> breadcrumb documents from the top level down to the parent */
    public function crumbs(int $id): array
    {
        $crumbs = [];
        foreach (array_reverse($this->ancestors($id)) as $ancestor) {
            $row = $this->document($ancestor);
            if ($row !== null) {
                $crumbs[] = $this->decorate($row);
            }
        }

        return $crumbs;
    }

    /**
     * A section's live subtree (menu-visible pages only), nested.
     *
     * @return list<array<string, mixed>>
     */
    public function tree(int $rootId): array
    {
        $rows = [];
        $queue = [$rootId];
        while ($queue !== [] && count($rows) < 500) {
            $parent = array_shift($queue);
            foreach ($this->children($parent, true) as $child) {
                $rows[] = $child;
                $queue[] = (int) $child['id'];
            }
        }

        return DocumentTree::nest($rows, $rootId);
    }

    /** @return array{prev: ?array<string, mixed>, next: ?array<string, mixed>} */
    public function neighbours(int $rootId, int $currentId): array
    {
        $root = $this->document($rootId);
        $flat = DocumentTree::flatten($this->tree($rootId));
        if ($root !== null) {
            array_unshift($flat, $this->decorate($root));
        }

        return DocumentTree::neighbours($flat, $currentId);
    }

    /**
     * The page body run through the CMS parser (as the |evo filter does), its headings anchored.
     *
     * @return array{html: string, items: list<array{level: int, id: string, title: string}>}
     */
    public function toc(string $html): array
    {
        return Toc::build($this->cms()->parse($html));
    }

    public function url(int|string $id): string
    {
        return $this->cms()->url((int) $id);
    }

    public function home(): string
    {
        return $this->url((int) $this->setting('site_start', 1));
    }

    /** A URL inside the INVO app (/app/...). */
    public function app(string $path = ''): string
    {
        return (string) $this->di->getShared('url')->get($path);
    }

    /** A static file of the INVO theme (/assets/invo/...). */
    public function asset(string $path): string
    {
        return (string) $this->di->getShared('url')->getStatic($path);
    }

    /** A file path as an image TV stores it (assets/images/x.png), as a URL. */
    public function media(string $path, string $fallback = ''): string
    {
        $path = trim($path);
        if ($path === '') {
            return $fallback;
        }
        if (preg_match('~^(https?:)?//|^/~i', $path)) {
            return $path;
        }

        return rtrim((string) $this->setting('base_url', '/'), '/') . '/' . ltrim($path, '/');
    }

    /**
     * Children with their template variables, for blocks such as pricing
     * plans that are documents of their own.
     *
     * @return list<array<string, mixed>>
     */
    public function childrenWithTvs(int $parent): array
    {
        $documents = $this->documents();

        return array_map(
            static fn (array $row): array => $row + $documents->tvs((int) $row['id'], (int) $row['template']),
            $this->children($parent),
        );
    }

    public function setting(string $name, mixed $default = null): mixed
    {
        return $this->cms()->setting($name, $default);
    }

    /** A chunk's markup, as stored: chunks edited in the manager are part of the layout. */
    public function chunk(string $name): string
    {
        $row = $this->db()->fetchOne(
            'SELECT snippet FROM ' . $this->table('site_htmlsnippets') . ' WHERE name = ? AND disabled = 0',
            Enum::FETCH_ASSOC,
            [$name],
        );

        return $row ? $this->cms()->links((string) $row['snippet']) : '';
    }

    /**
     * The signed-in INVO user, or null. A visitor without a session cookie
     * is a guest: the session is never started just to find that out.
     *
     * @return array{id: int|string, name: string}|null
     */
    public function auth(): ?array
    {
        if (!$this->hasSession()) {
            return null;
        }

        $auth = $this->di->getShared('session')->get('auth');

        return is_array($auth) ? $auth : null;
    }

    /** Initials for the avatar. */
    public function initials(?array $auth): string
    {
        $words = preg_split('~\s+~', trim((string) ($auth['name'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $letters = '';
        foreach (array_slice($words, 0, 2) as $word) {
            $letters .= mb_strtoupper(mb_substr($word, 0, 1));
        }

        return $letters !== '' ? $letters : '?';
    }

    /** Pending flash messages (INVO keeps them in the session across a redirect to a CMS page). */
    public function flash(): string
    {
        if (!$this->hasSession()) {
            return '';
        }

        ob_start();
        $this->di->getShared('flash')->output();

        return (string) ob_get_clean();
    }

    /**
     * Wrap a rendered INVO (Volt) page in the shared layout. Called from the
     * app's index.volt, so INVO's controllers and views stay as they are.
     */
    public function appPage(string $content, string $controller, string $action, mixed $title = ''): string
    {
        $controller = strtolower($controller);
        $auth = $this->auth();
        $text = trim(html_entity_decode(strip_tags((string) $title), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return $this->cms()->view('invo-app', [
            'content' => $content,
            'controller' => $controller,
            'action' => strtolower($action),
            'title' => $text !== '' ? $text : 'INVO',
            'auth' => $auth,
            'appNav' => $auth !== null && in_array($controller, self::APP_CONTROLLERS, true),
            'bare' => $controller === 'session',
            'id' => 0,
        ]);
    }

    /** @param array<string, mixed> $row */
    private function decorate(array $row): array
    {
        $row['url'] = $this->url((int) $row['id']);
        $row['title'] = (string) (($row['menutitle'] ?? '') !== '' ? $row['menutitle'] : $row['pagetitle']);

        return $row;
    }

    private function hasSession(): bool
    {
        return session_status() === PHP_SESSION_ACTIVE || isset($_COOKIE[session_name()]);
    }

    private function cms(): Cms
    {
        return $this->di->getShared('cms');
    }

    private function documents(): Documents
    {
        return $this->di->getShared('site')->documents();
    }

    private function db(): \Phalcon\Db\Adapter\AdapterInterface
    {
        return $this->di->getShared('db');
    }

    private function table(string $name): string
    {
        return (string) $this->di->getShared('tablePrefix') . $name;
    }
}
