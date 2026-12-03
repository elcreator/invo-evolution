<?php

declare(strict_types=1);

namespace EvoDemo\Invo\Manager;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The "INVO" dashboard widget: the app's numbers and its latest contact messages. */
final class DashboardWidget
{
    /** @return array<string, string>|null */
    public static function make(): ?array
    {
        if (!Schema::hasTable('invo_contact')) {
            return null;
        }

        $messages = DB::table('invo_contact')->orderByDesc('id')->limit(8)->get()
            ->map(static fn (object $row): array => (array) $row)
            ->all();

        $counts = [
            'users' => DB::table('invo_users')->count(),
            'companies' => DB::table('invo_companies')->count(),
            'products' => DB::table('invo_products')->count(),
            'messages' => DB::table('invo_contact')->count(),
        ];

        return [
            'menuindex' => '15',
            'id' => 'invo',
            'cols' => 'col-sm-12',
            'icon' => 'tabler-users',
            'title' => 'INVO app (Phalcon)',
            'body' => self::body($counts, $messages),
            'hide' => '0',
        ];
    }

    /**
     * @param array<string, int>               $counts
     * @param list<array<string, mixed>>       $messages
     */
    public static function body(array $counts, array $messages): string
    {
        $html = '<div class="card-body">'
            . '<p>' . sprintf(
                '%d users, %d companies, %d products in the app. %d messages through the contact page:',
                $counts['users'],
                $counts['companies'],
                $counts['products'],
                $counts['messages'],
            ) . '</p>';

        if ($messages === []) {
            return $html . '<p><em>No messages yet.</em></p></div>';
        }

        $html .= '<div class="table-responsive"><table class="table data"><thead><tr>'
            . '<th>Date</th><th>Name</th><th>E-mail</th><th>Message</th></tr></thead><tbody>';
        foreach ($messages as $message) {
            $html .= '<tr><td style="white-space:nowrap">' . self::text((string) ($message['created_at'] ?? '')) . '</td>'
                . '<td>' . self::text((string) ($message['name'] ?? '')) . '</td>'
                . '<td>' . self::text((string) ($message['email'] ?? '')) . '</td>'
                . '<td>' . self::text(mb_strimwidth((string) ($message['comments'] ?? ''), 0, 160, '…')) . '</td></tr>';
        }

        return $html . '</tbody></table></div></div>';
    }

    /** Visitor text: escaped for HTML and for the manager's template parser, which runs over widget bodies. */
    private static function text(string $value): string
    {
        return function_exists('escape_html_and_tags')
            ? (string) escape_html_and_tags($value)
            : htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
