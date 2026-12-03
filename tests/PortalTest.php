<?php

declare(strict_types=1);

namespace EvoDemo\Invo\Tests;

use Elcreator\aPhalcon\Cms;
use Elcreator\aPhalcon\Frontend\Documents;
use Elcreator\aPhalcon\Frontend\Frontend;
use EvoDemo\Invo\Phalcon\Portal;
use Phalcon\Db\Adapter\Pdo\Sqlite;
use Phalcon\Di\Di;
use PHPUnit\Framework\TestCase;

/** The 'portal' service over a small document tree in sqlite, through Phalcon's adapter. */
final class PortalTest extends TestCase
{
    private Portal $portal;

    protected function setUp(): void
    {
        if (!extension_loaded('phalcon')) {
            self::markTestSkipped('needs the phalcon extension');
        }

        $db = new Sqlite(['dbname' => ':memory:']);
        $db->execute('CREATE TABLE evo_site_content (id INTEGER PRIMARY KEY, parent INT, pagetitle TEXT, longtitle TEXT DEFAULT \'\','
            . ' menutitle TEXT DEFAULT \'\', description TEXT DEFAULT \'\', introtext TEXT DEFAULT \'\', alias TEXT, isfolder INT DEFAULT 0,'
            . ' menuindex INT DEFAULT 0, hidemenu INT DEFAULT 0, template INT DEFAULT 1, type TEXT DEFAULT \'document\','
            . ' published INT DEFAULT 1, deleted INT DEFAULT 0, pub_date INT DEFAULT 0, unpub_date INT DEFAULT 0, content TEXT DEFAULT \'\')');
        $db->execute('CREATE TABLE evo_site_htmlsnippets (id INTEGER PRIMARY KEY, name TEXT, snippet TEXT, disabled INT DEFAULT 0)');

        $rows = [
            // id, parent, pagetitle, menutitle, alias, menuindex, hidemenu, published, deleted
            [1, 0, 'Home', '', 'index', 0, 0, 1, 0],
            [2, 0, 'Documentation', 'Docs', 'docs', 2, 0, 1, 0],
            [3, 2, 'Getting started', '', 'getting-started', 0, 0, 1, 0],
            [4, 2, 'Managing data', '', 'managing-data', 1, 0, 1, 0],
            [5, 4, 'Companies', '', 'companies', 0, 0, 1, 0],
            [6, 2, 'Draft', '', 'draft', 2, 0, 0, 0],
            [7, 0, 'Pricing', '', 'pricing', 1, 0, 1, 0],
            [8, 0, 'Legal', '', 'legal', 3, 1, 1, 0],
            [9, 0, 'Old', '', 'old', 4, 0, 1, 1],
        ];
        foreach ($rows as $r) {
            $db->execute(
                'INSERT INTO evo_site_content (id, parent, pagetitle, menutitle, alias, menuindex, hidemenu, published, deleted) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                $r,
            );
        }
        $db->execute('INSERT INTO evo_site_htmlsnippets (name, snippet) VALUES (?, ?)', ['invoFooter', '<a href="[~2~]">Docs</a>']);
        $db->execute('INSERT INTO evo_site_htmlsnippets (name, snippet, disabled) VALUES (?, ?, 1)', ['off', 'x']);

        $di = new Di();
        $di->setShared('db', function () use ($db) {
            return $db;
        });
        $di->setShared('tablePrefix', function () {
            return 'evo_';
        });
        $db->execute('CREATE TABLE evo_site_tmplvars (id INTEGER PRIMARY KEY, name TEXT, type TEXT DEFAULT "text", display TEXT DEFAULT "",'
            . ' display_params TEXT DEFAULT "", default_text TEXT DEFAULT "", rank INT DEFAULT 0)');
        $db->execute('CREATE TABLE evo_site_tmplvar_templates (tmplvarid INT, templateid INT)');
        $db->execute('CREATE TABLE evo_site_tmplvar_contentvalues (tmplvarid INT, contentid INT, value TEXT)');
        $db->execute('INSERT INTO evo_site_tmplvars (id, name, default_text) VALUES (?, ?, ?)', [1, 'planPrice', '0']);
        $db->execute('INSERT INTO evo_site_tmplvar_templates (tmplvarid, templateid) VALUES (?, ?)', [1, 1]);
        $db->execute('INSERT INTO evo_site_tmplvar_contentvalues (tmplvarid, contentid, value) VALUES (?, ?, ?)', [1, 3, '29']);

        $settings = ['site_start' => 1, 'site_url' => 'http://x/', 'base_url' => '/'];
        $evo = new class ($settings) {
            public function __construct(private array $settings)
            {
            }

            public function makeUrl(int $id): string
            {
                return '/doc/' . $id;
            }

            public function getConfig(string $name, mixed $default = null): mixed
            {
                return $this->settings[$name] ?? $default;
            }

            public function parseDocumentSource(string $html): string
            {
                return str_replace('{{greeting}}', 'Hello', $html);
            }

            public function rewriteUrls(string $html): string
            {
                return (string) preg_replace_callback('#\[~(\d+)~\]#', fn (array $m): string => $this->makeUrl((int) $m[1]), $html);
            }
        };
        $cms = new Cms(static fn (): string => '', static fn (): bool => false, static fn (): object => $evo);
        $documents = new Documents($db, 'evo_', static fn (string $name, mixed $default): mixed => $settings[$name] ?? $default);

        // Phalcon binds a service closure to the container, so none of them can be static.
        $di->setShared('cms', fn () => $cms);
        $di->setShared('site', fn () => new Frontend($documents, $cms));

        $this->portal = new Portal($di);
    }

    public function testMenuListsLiveVisibleTopLevelPagesAndMarksTheSection(): void
    {
        $menu = $this->portal->menu(5);

        self::assertSame(['Home', 'Pricing', 'Docs'], array_column($menu, 'title'));
        self::assertSame([false, false, true], array_column($menu, 'active'));
        self::assertSame('/doc/2', $menu[2]['url']);
    }

    public function testSectionAncestorsAndCrumbs(): void
    {
        self::assertSame(2, $this->portal->section(5));
        self::assertSame(2, $this->portal->section(2));
        self::assertSame([4, 2], $this->portal->ancestors(5));
        self::assertSame(['Docs', 'Managing data'], array_column($this->portal->crumbs(5), 'title'));
    }

    public function testTreeSkipsUnpublishedPages(): void
    {
        $tree = $this->portal->tree(2);

        self::assertSame(['Getting started', 'Managing data'], array_column($tree, 'title'));
        self::assertSame(['Companies'], array_column($tree[1]['children'], 'title'));
    }

    public function testNeighboursStartAtTheSectionPage(): void
    {
        self::assertNull($this->portal->neighbours(2, 2)['prev']);
        self::assertSame('Getting started', $this->portal->neighbours(2, 2)['next']['title']);
        self::assertSame('Managing data', $this->portal->neighbours(2, 5)['prev']['title']);
        self::assertNull($this->portal->neighbours(2, 5)['next']);
    }

    public function testDocumentsByIdAndAlias(): void
    {
        self::assertSame('Legal', $this->portal->byAlias('legal', 0)['pagetitle']);
        self::assertNull($this->portal->byAlias('old'));
        self::assertNull($this->portal->document(6));
        self::assertSame('Companies', $this->portal->document(5)['pagetitle']);
    }

    public function testChunksAreLinkedAndDisabledOnesAreEmpty(): void
    {
        self::assertSame('<a href="/doc/2">Docs</a>', $this->portal->chunk('invoFooter'));
        self::assertSame('', $this->portal->chunk('off'));
        self::assertSame('', $this->portal->chunk('none'));
    }

    public function testChildrenWithTvsCarryContentAndValues(): void
    {
        $children = $this->portal->childrenWithTvs(2);

        self::assertSame(['Getting started', 'Managing data'], array_column($children, 'title'));
        self::assertSame(['29', '0'], array_column($children, 'planPrice'));
        self::assertArrayHasKey('content', $children[0]);
    }

    public function testTocRunsTheBodyThroughTheParser(): void
    {
        $toc = $this->portal->toc('<h2>{{greeting}}</h2><p><a href="[~3~]">x</a></p>');

        self::assertStringContainsString('Hello</h2>', $toc['html']);
        self::assertStringContainsString('href="/doc/3"', $toc['html']);
        self::assertSame('Hello', $toc['items'][0]['title']);
    }

    public function testAVisitorWithoutASessionIsAGuest(): void
    {
        unset($_COOKIE[session_name()]);

        self::assertNull($this->portal->auth());
        self::assertSame('', $this->portal->flash());
        self::assertSame(PHP_SESSION_NONE, session_status());
    }

    public function testMediaAndInitials(): void
    {
        self::assertSame('/assets/images/a.png', $this->portal->media('assets/images/a.png'));
        self::assertSame('https://cdn/x.png', $this->portal->media('https://cdn/x.png'));
        self::assertSame('/fallback.svg', $this->portal->media('', '/fallback.svg'));
        self::assertSame('PD', $this->portal->initials(['name' => 'Phalcon Demo']));
        self::assertSame('?', $this->portal->initials(null));
    }
}
