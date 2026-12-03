<?php

declare(strict_types=1);

namespace EvoDemo\Invo\Tests;

use EvoDemo\Invo\Content\DemoContent;
use EvoDemo\Invo\Content\Installer;
use EvoDemo\Invo\Manager\DashboardWidget;
use EvoDemo\Invo\Phalcon\CmsPagesPlugin;
use PHPUnit\Framework\TestCase;

final class SmallPartsTest extends TestCase
{
    public function testInvoPublicScreensMapToCmsPages(): void
    {
        self::assertSame('', CmsPagesPlugin::target('index', 'index'));
        self::assertSame('', CmsPagesPlugin::target('Index', 'anything'));
        self::assertSame('about', CmsPagesPlugin::target('about', 'index'));
        self::assertSame('contact', CmsPagesPlugin::target('contact', 'index'));
        // The form still posts to the app, and app screens stay the app's.
        self::assertNull(CmsPagesPlugin::target('contact', 'send'));
        self::assertNull(CmsPagesPlugin::target('companies', 'index'));
        self::assertNull(CmsPagesPlugin::target('session', 'index'));
    }

    public function testReadDatParsesInvoSeedFiles(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'dat');
        file_put_contents($file, "1,Acme,31566564,Address,Hello\n2,\"Acme Inc\",\"+44 564612345\",\"Guildhall, PO Box 270, London\",London\n\n3,short\n");

        $rows = Installer::readDat($file, ['id', 'name', 'telephone', 'address', 'city']);
        unlink($file);

        self::assertCount(2, $rows);
        self::assertSame('Guildhall, PO Box 270, London', $rows[1]['address']);
        self::assertSame([], Installer::readDat('/no/such/file.dat', ['id']));
    }

    public function testLinkTagsTurnAliasesIntoIds(): void
    {
        self::assertSame(
            '<a href="[~12~]">docs</a> [~missing~] [~5~]',
            Installer::linkTags('<a href="[~docs~]">docs</a> [~missing~] [~5~]', ['docs' => 12]),
        );
    }

    public function testDTuiEditorIsTheEditorWhenInstalled(): void
    {
        self::assertSame(['use_editor' => '1', 'which_editor' => 'dTuiEditor'], Installer::editorSettings(true));
        self::assertSame([], Installer::editorSettings(false));
    }

    public function testDashboardWidgetEscapesVisitorText(): void
    {
        $html = DashboardWidget::body(
            ['users' => 1, 'companies' => 2, 'products' => 7, 'messages' => 1],
            [['created_at' => '2026-11-22 10:00:00', 'name' => '<b>Eve</b>', 'email' => 'eve@example.com', 'comments' => '<script>x</script>']],
        );

        self::assertStringContainsString('1 users, 2 companies, 7 products', $html);
        self::assertStringContainsString('&lt;b&gt;Eve&lt;/b&gt;', $html);
        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('No messages yet', DashboardWidget::body(['users' => 0, 'companies' => 0, 'products' => 0, 'messages' => 0], []));
    }

    public function testDemoContentIsConsistent(): void
    {
        $aliases = [];
        $walk = function (array $pages, string $path) use (&$walk, &$aliases): void {
            foreach ($pages as $page) {
                self::assertArrayHasKey($page['template'], DemoContent::TEMPLATES, $path . $page['alias']);
                foreach (array_keys($page['tvs'] ?? []) as $tv) {
                    self::assertContains($tv, DemoContent::TEMPLATES[$page['template']][2], 'TV ' . $tv . ' on ' . $page['alias']);
                }
                self::assertNotContains($path . $page['alias'], $aliases);
                $aliases[] = $path . $page['alias'];
                $walk($page['children'] ?? [], $path . $page['alias'] . '/');
            }
        };
        $walk(DemoContent::pages(), '/');

        foreach (DemoContent::TEMPLATES as $alias => [, , $tvs]) {
            self::assertFileExists(dirname(__DIR__) . '/package/views/' . $alias . '.latte');
            foreach ($tvs as $tv) {
                self::assertArrayHasKey($tv, DemoContent::TVS);
            }
        }
        self::assertContains('/docs/how-it-works', $aliases);
        self::assertContains('/legal/terms', $aliases);
    }
}
