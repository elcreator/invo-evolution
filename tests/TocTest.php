<?php

declare(strict_types=1);

namespace EvoDemo\Invo\Tests;

use EvoDemo\Invo\Content\Toc;
use PHPUnit\Framework\TestCase;

final class TocTest extends TestCase
{
    public function testHeadingsGetIdsAndAreListed(): void
    {
        $toc = Toc::build('<p>Intro</p><h2>Create an account</h2><p>x</p><h3>Signing <em>out</em></h3><h4>Ignored</h4>');

        self::assertSame([
            ['level' => 2, 'id' => 'create-an-account', 'title' => 'Create an account'],
            ['level' => 3, 'id' => 'signing-out', 'title' => 'Signing out'],
        ], $toc['items']);
        self::assertStringContainsString('<h2 id="create-an-account">Create an account</h2>', $toc['html']);
        self::assertStringContainsString('<h3 id="signing-out">Signing <em>out</em></h3>', $toc['html']);
        self::assertStringContainsString('<h4>Ignored</h4>', $toc['html']);
    }

    public function testAnIdTheEditorGaveIsKept(): void
    {
        $toc = Toc::build('<h2 class="x" id="custom">Fees</h2>');

        self::assertSame('custom', $toc['items'][0]['id']);
        self::assertSame('<h2 class="x" id="custom">Fees</h2>', $toc['html']);
    }

    public function testRepeatedHeadingsGetDistinctIds(): void
    {
        $toc = Toc::build('<h2>Prices</h2><h2>Prices</h2><h2 id="prices-2">Taken</h2>');

        self::assertSame(['prices', 'prices-2', 'prices-2'], array_column($toc['items'], 'id'));
    }

    public function testSlugsKeepLettersOfAnyScriptAndDecodeEntities(): void
    {
        self::assertSame('dashboards-reports', Toc::slug('Dashboards & reports'));
        self::assertSame('условия-использования', Toc::slug('Условия использования'));
        self::assertSame('section', Toc::slug('!!!'));
        self::assertSame('a-b', Toc::build('<h2>A &amp; B</h2>')['items'][0]['id']);
    }

    public function testHeadingTextIsDecodedForTheList(): void
    {
        self::assertSame('Terms & conditions', Toc::build('<h2>Terms &amp; conditions</h2>')['items'][0]['title']);
    }
}
