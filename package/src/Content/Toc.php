<?php

declare(strict_types=1);

namespace EvoDemo\Invo\Content;

/**
 * Table of contents for a page body written in the manager.
 *
 * Editors write plain <h2>/<h3> headings in the rich text editor; this gives
 * each one an id (keeping an id already there) and lists them, so a docs or
 * legal page gets "On this page" links without anyone maintaining anchors.
 */
final class Toc
{
    /**
     * @return array{html: string, items: list<array{level: int, id: string, title: string}>}
     */
    public static function build(string $html, int $minLevel = 2, int $maxLevel = 3): array
    {
        $items = [];
        $used = [];
        $pattern = sprintf('~<h([%d-%d])(\s[^>]*)?>(.*?)</h\1>~is', $minLevel, $maxLevel);

        $html = (string) preg_replace_callback($pattern, static function (array $m) use (&$items, &$used): string {
            $level = (int) $m[1];
            $attributes = $m[2] ?? '';
            $inner = $m[3];
            $title = trim(html_entity_decode(strip_tags($inner), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            if (preg_match('~\sid\s*=\s*(["\'])(.*?)\1~i', $attributes, $existing)) {
                $id = $existing[2];
            } else {
                $id = self::uniqueId(self::slug($title), $used);
                $attributes .= ' id="' . htmlspecialchars($id, ENT_QUOTES, 'UTF-8') . '"';
            }
            $used[$id] = true;

            if ($title !== '') {
                $items[] = ['level' => $level, 'id' => $id, 'title' => $title];
            }

            return '<h' . $level . $attributes . '>' . $inner . '</h' . $level . '>';
        }, $html);

        return ['html' => $html, 'items' => $items];
    }

    public static function slug(string $title): string
    {
        $slug = mb_strtolower(trim((string) preg_replace('~[^\pL\pN]+~u', '-', $title), '-'));

        return $slug !== '' ? $slug : 'section';
    }

    /** @param array<string, bool> $used */
    private static function uniqueId(string $base, array $used): string
    {
        $id = $base;
        for ($n = 2; isset($used[$id]); $n++) {
            $id = $base . '-' . $n;
        }

        return $id;
    }
}
