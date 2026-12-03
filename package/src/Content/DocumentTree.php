<?php

declare(strict_types=1);

namespace EvoDemo\Invo\Content;

/**
 * Tree arithmetic over site_content rows, kept free of the database so the
 * docs navigation (sidebar, previous/next) can be tested on plain arrays.
 */
final class DocumentTree
{
    /**
     * Rows of one subtree, nested under 'children', in menu order.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public static function nest(array $rows, int $parent): array
    {
        $byParent = [];
        foreach ($rows as $row) {
            $byParent[(int) $row['parent']][] = $row;
        }

        $build = static function (int $parent, int $depth) use (&$build, $byParent): array {
            $level = $byParent[$parent] ?? [];
            usort($level, static fn (array $a, array $b): int => [(int) $a['menuindex'], (int) $a['id']] <=> [(int) $b['menuindex'], (int) $b['id']]);

            foreach ($level as &$row) {
                // A cycle in bad data must not hang the page.
                $row['children'] = $depth < 20 ? $build((int) $row['id'], $depth + 1) : [];
            }
            unset($row);

            return $level;
        };

        return $build($parent, 0);
    }

    /**
     * Depth-first reading order of a nested tree.
     *
     * @param list<array<string, mixed>> $nested
     * @return list<array<string, mixed>>
     */
    public static function flatten(array $nested): array
    {
        $flat = [];
        foreach ($nested as $row) {
            $children = $row['children'] ?? [];
            unset($row['children']);
            $flat[] = $row;
            array_push($flat, ...self::flatten($children));
        }

        return $flat;
    }

    /**
     * The pages before and after the current one in reading order.
     *
     * @param list<array<string, mixed>> $flat
     * @return array{prev: ?array<string, mixed>, next: ?array<string, mixed>}
     */
    public static function neighbours(array $flat, int $current): array
    {
        foreach ($flat as $i => $row) {
            if ((int) $row['id'] === $current) {
                return ['prev' => $flat[$i - 1] ?? null, 'next' => $flat[$i + 1] ?? null];
            }
        }

        return ['prev' => null, 'next' => null];
    }

    /** Published, not deleted, inside its publication window. */
    public static function isLive(array $row, ?int $now = null): bool
    {
        if ((int) ($row['published'] ?? 0) !== 1 || (int) ($row['deleted'] ?? 0) !== 0) {
            return false;
        }

        $now ??= time();
        $from = (int) ($row['pub_date'] ?? 0);
        $until = (int) ($row['unpub_date'] ?? 0);

        return ($from === 0 || $from <= $now) && ($until === 0 || $until > $now);
    }
}
