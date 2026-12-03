<?php

declare(strict_types=1);

namespace EvoDemo\Invo\Tests;

use EvoDemo\Invo\Content\DocumentTree;
use PHPUnit\Framework\TestCase;

final class DocumentTreeTest extends TestCase
{
    /** @return list<array<string, mixed>> */
    private function rows(): array
    {
        return [
            ['id' => '11', 'parent' => '10', 'menuindex' => '1', 'title' => 'Managing data'],
            ['id' => '12', 'parent' => '10', 'menuindex' => '0', 'title' => 'Getting started'],
            ['id' => '13', 'parent' => '11', 'menuindex' => '0', 'title' => 'Companies'],
            ['id' => '14', 'parent' => '11', 'menuindex' => '0', 'title' => 'Products'],
            ['id' => '15', 'parent' => '10', 'menuindex' => '2', 'title' => 'Invoices'],
        ];
    }

    public function testNestOrdersByMenuIndexThenId(): void
    {
        $tree = DocumentTree::nest($this->rows(), 10);

        self::assertSame(['12', '11', '15'], array_column($tree, 'id'));
        self::assertSame(['13', '14'], array_column($tree[1]['children'], 'id'));
        self::assertSame([], $tree[0]['children']);
    }

    public function testFlattenIsReadingOrder(): void
    {
        $flat = DocumentTree::flatten(DocumentTree::nest($this->rows(), 10));

        self::assertSame(['12', '11', '13', '14', '15'], array_column($flat, 'id'));
        self::assertArrayNotHasKey('children', $flat[0]);
    }

    public function testNeighbours(): void
    {
        $flat = DocumentTree::flatten(DocumentTree::nest($this->rows(), 10));

        $middle = DocumentTree::neighbours($flat, 13);
        self::assertSame('11', $middle['prev']['id']);
        self::assertSame('14', $middle['next']['id']);

        self::assertNull(DocumentTree::neighbours($flat, 12)['prev']);
        self::assertNull(DocumentTree::neighbours($flat, 15)['next']);
        self::assertSame(['prev' => null, 'next' => null], DocumentTree::neighbours($flat, 99));
    }

    public function testACycleInTheDataDoesNotHang(): void
    {
        $tree = DocumentTree::nest([
            ['id' => 1, 'parent' => 2, 'menuindex' => 0],
            ['id' => 2, 'parent' => 1, 'menuindex' => 0],
        ], 1);

        self::assertSame(2, $tree[0]['id']);
    }

    public function testIsLive(): void
    {
        $now = 1_000_000;
        self::assertTrue(DocumentTree::isLive(['published' => '1', 'deleted' => '0'], $now));
        self::assertFalse(DocumentTree::isLive(['published' => '0', 'deleted' => '0'], $now));
        self::assertFalse(DocumentTree::isLive(['published' => '1', 'deleted' => '1'], $now));
        self::assertFalse(DocumentTree::isLive(['published' => '1', 'deleted' => '0', 'pub_date' => $now + 1], $now));
        self::assertFalse(DocumentTree::isLive(['published' => '1', 'deleted' => '0', 'unpub_date' => $now], $now));
        self::assertTrue(DocumentTree::isLive(['published' => '1', 'deleted' => '0', 'pub_date' => $now, 'unpub_date' => $now + 1], $now));
    }
}
