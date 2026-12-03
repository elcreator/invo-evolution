<?php

declare(strict_types=1);

namespace EvoDemo\Invo\Content;

use EvolutionCMS\Models\Category;
use EvolutionCMS\Models\SiteContent;
use EvolutionCMS\Models\SiteHtmlsnippet;
use EvolutionCMS\Models\SiteTemplate;
use EvolutionCMS\Models\SiteTmplvar;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Puts INVO's data and the CMS side of the demo into a site.
 *
 * Idempotent: elements are found by name, pages by alias and parent, tables
 * by name, and nothing an editor changed is overwritten unless $force is set.
 */
final class Installer
{
    /** INVO's demo password "phalcon", as its migration 1.0.1 stores it. */
    private const DEMO_PASSWORD_HASH = '$2y$10$2iPUdY1zwrv45DTB04h6eeWFg63gnnayLX.UIVMU/9ds1Hs2BDuZq';

    /** @var list<string> */
    private array $log = [];

    /** @var array<string, int> page alias => document id, for [~alias~] links */
    private array $ids = [];

    public function __construct(
        private string $packagePath,
        private string $basePath,
        private string $corePath,
        private bool $force = false,
    ) {
    }

    /** @return list<string> */
    public function install(): array
    {
        $this->log = [];

        $this->createTables();
        $this->seedInvoData();
        $this->copyViews();
        $this->copyAssets();
        $this->writeConfigs();

        $category = (int) Category::query()->firstOrCreate(['category' => DemoContent::CATEGORY], ['rank' => 0])->getKey();
        $templates = $this->installTemplates($category);
        $tvs = $this->installTvs($category, $templates);

        foreach (DemoContent::pages() as $index => $page) {
            $this->installPage($page, 0, $index, $templates, $tvs);
        }
        $this->resolveLinkTags();
        $this->installChunks($category);
        $this->writeSettings();
        $this->clearCache();

        return $this->log;
    }

    private function createTables(): void
    {
        $tables = [
            'invo_companies' => function (Blueprint $t): void {
                $t->increments('id');
                $t->string('name', 70);
                $t->string('telephone', 30);
                $t->string('address', 40);
                $t->string('city', 40);
            },
            'invo_product_types' => function (Blueprint $t): void {
                $t->increments('id');
                $t->string('name', 70);
            },
            'invo_products' => function (Blueprint $t): void {
                $t->increments('id');
                $t->unsignedInteger('product_types_id');
                $t->string('name', 70);
                $t->decimal('price', 16, 2);
                $t->tinyInteger('active')->default(0);
            },
            'invo_users' => function (Blueprint $t): void {
                $t->increments('id');
                $t->string('username', 32);
                $t->string('password', 255);
                $t->string('name', 120);
                $t->string('email', 70);
                $t->timestamp('created_at')->useCurrent();
                $t->tinyInteger('active')->default(0);
            },
            'invo_contact' => function (Blueprint $t): void {
                $t->increments('id');
                $t->string('name', 70);
                $t->string('email', 70);
                $t->text('comments');
                $t->timestamp('created_at')->useCurrent();
            },
        ];

        foreach ($tables as $name => $definition) {
            if (Schema::hasTable($name)) {
                continue;
            }
            Schema::create($name, $definition);
            $this->note('table ' . $name);
        }
    }

    /** INVO's own seed rows, read from its migrations' .dat files. */
    private function seedInvoData(): void
    {
        $dir = $this->packagePath . '/invo/resources/migrations/1.0.0';
        $sets = [
            'invo_companies' => ['companies.dat', ['id', 'name', 'telephone', 'address', 'city']],
            'invo_product_types' => ['product_types.dat', ['id', 'name']],
            'invo_products' => ['products.dat', ['id', 'product_types_id', 'name', 'price', 'active']],
            'invo_users' => ['users.dat', ['id', 'username', 'password', 'name', 'email', 'created_at', 'active']],
        ];

        foreach ($sets as $table => [$file, $columns]) {
            if (DB::table($table)->exists()) {
                continue;
            }
            $rows = self::readDat($dir . '/' . $file, $columns);
            foreach ($rows as &$row) {
                if ($table === 'invo_users') {
                    // 1.0.0 stored a sha1; 1.0.1 re-hashed the demo user with bcrypt.
                    $row['password'] = self::DEMO_PASSWORD_HASH;
                }
            }
            unset($row);
            if ($rows !== []) {
                DB::table($table)->insert($rows);
            }
            $this->note(sprintf('%d rows into %s', count($rows), $table));
        }

        // INVO ships no messages; a few make the manager's dashboard widget show something.
        if (!DB::table('invo_contact')->exists()) {
            $messages = [
                ['Maria Keller', 'maria@example.com', 'Can we add our VAT number to every invoice? We need it for customers in the EU.', '-2 days'],
                ['Tom Baker', 'tom@example.com', 'Is there a way to import our product list from a spreadsheet instead of typing it in?', '-1 day'],
                ['Ana Silva', 'ana@example.com', 'The Starter plan looks right for us. Do you offer a discount for yearly billing?', '-3 hours'],
            ];
            foreach ($messages as [$name, $email, $comments, $when]) {
                DB::table('invo_contact')->insert([
                    'name' => $name,
                    'email' => $email,
                    'comments' => $comments,
                    'created_at' => date('Y-m-d H:i:s', (int) strtotime($when)),
                ]);
            }
            $this->note(count($messages) . ' sample messages into invo_contact');
        }
    }

    /**
     * @param list<string> $columns
     * @return list<array<string, string>>
     */
    public static function readDat(string $path, array $columns): array
    {
        $rows = [];
        $handle = is_file($path) ? fopen($path, 'rb') : false;
        if ($handle === false) {
            return [];
        }
        while (($fields = fgetcsv($handle, null, ',', '"', '')) !== false) {
            if ($fields === [null] || count($fields) !== count($columns)) {
                continue;
            }
            $rows[] = array_combine($columns, $fields);
        }
        fclose($handle);

        return $rows;
    }

    private function copyViews(): void
    {
        $target = rtrim($this->viewsPath(), '/');
        if (!is_dir($target)) {
            mkdir($target, 0775, true);
        }

        foreach (glob($this->packagePath . '/views/*.latte') ?: [] as $source) {
            $this->copyFile($source, $target . '/' . basename($source), 'view');
        }
    }

    private function copyAssets(): void
    {
        $target = $this->basePath . 'assets/invo';
        $sources = [
            $this->packagePath . '/invo/public' => ['css', 'img', 'js'],
            $this->packagePath . '/assets' => ['css'],
        ];

        foreach ($sources as $root => $folders) {
            foreach ($folders as $folder) {
                foreach (glob($root . '/' . $folder . '/*') ?: [] as $file) {
                    if (!is_file($file)) {
                        continue;
                    }
                    if (!is_dir($target . '/' . $folder)) {
                        mkdir($target . '/' . $folder, 0775, true);
                    }
                    // Theme files are INVO's and the demo's own: always refreshed.
                    copy($file, $target . '/' . $folder . '/' . basename($file));
                }
            }
        }
        $this->note('assets ' . $target);
    }

    private function writeConfigs(): void
    {
        $dir = $this->corePath . 'custom/config';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        foreach (glob($this->packagePath . '/config/*.php') ?: [] as $source) {
            $this->copyFile($source, $dir . '/' . basename($source), 'config');
        }
    }

    /**
     * @return array<string, int> view alias => template id
     */
    private function installTemplates(int $category): array
    {
        $ids = [];
        foreach (DemoContent::TEMPLATES as $alias => [$name, $description]) {
            $template = SiteTemplate::query()->firstOrNew(['templatealias' => $alias]);
            $template->fill([
                'templatename' => $name,
                'description' => $description . ' (views/' . $alias . '.latte)',
                'editor_type' => 0,
                'category' => $category,
                'icon' => '',
                'template_type' => 0,
                'templatealias' => $alias,
                // The view file is the template; the row says which engine's file to use.
                'templatesource' => 'file',
                'templatefileextension' => 'latte',
                'content' => '',
                'locked' => 0,
                'selectable' => 1,
            ])->save();
            $ids[$alias] = (int) $template->getKey();
        }
        $this->note(count($ids) . ' templates');

        return $ids;
    }

    /**
     * @param array<string, int> $templates
     * @return array<string, int> TV name => id
     */
    private function installTvs(int $category, array $templates): array
    {
        $ids = [];
        $rank = 0;
        foreach (DemoContent::TVS as $name => [$caption, $type, $description, $default, $elements]) {
            $tv = SiteTmplvar::query()->firstOrNew(['name' => $name]);
            if (!$tv->exists || $this->force) {
                $tv->fill([
                    'type' => $type,
                    'name' => $name,
                    'caption' => $caption,
                    'description' => $description,
                    'editor_type' => 0,
                    'category' => $category,
                    'locked' => 0,
                    'elements' => $elements,
                    'rank' => $rank,
                    'display' => '',
                    'display_params' => '',
                    'default_text' => $default,
                ])->save();
            }
            $ids[$name] = (int) $tv->getKey();
            $rank++;
        }

        foreach (DemoContent::TEMPLATES as $alias => [, , $names]) {
            foreach ($names as $rank => $name) {
                DB::table('site_tmplvar_templates')->updateOrInsert(
                    ['tmplvarid' => $ids[$name], 'templateid' => $templates[$alias]],
                    ['rank' => $rank],
                );
            }
        }
        $this->note(count($ids) . ' template variables');

        return $ids;
    }

    /**
     * @param array<string, mixed> $page
     * @param array<string, int>   $templates
     * @param array<string, int>   $tvs
     */
    private function installPage(array $page, int $parent, int $menuindex, array $templates, array $tvs): void
    {
        $document = null;
        if (!empty($page['home'])) {
            $document = SiteContent::withTrashed()->find((int) evo()->getConfig('site_start', 1));
        }
        $document ??= SiteContent::withTrashed()->where('alias', $page['alias'])->where('parent', $parent)->first();

        // The stock start page is taken over; any page the demo made before is left to its editors.
        $fresh = $document === null || !in_array((int) $document->template, $templates, true);

        if ($fresh || $this->force) {
            $now = time();
            $attributes = [
                'type' => 'document',
                'contentType' => 'text/html',
                'pagetitle' => $page['pagetitle'],
                'longtitle' => $page['longtitle'] ?? '',
                'menutitle' => $page['menutitle'] ?? '',
                'description' => $page['description'] ?? '',
                'introtext' => $page['introtext'] ?? '',
                'alias' => $page['alias'],
                'link_attributes' => '',
                'published' => 1,
                'pub_date' => 0,
                'unpub_date' => 0,
                'parent' => $parent,
                'isfolder' => (int) ($page['isfolder'] ?? (empty($page['children']) ? 0 : 1)),
                'content' => $page['content'],
                'richtext' => 1,
                'template' => $templates[$page['template']],
                'menuindex' => $menuindex,
                'searchable' => (int) ($page['searchable'] ?? 1),
                'cacheable' => 1,
                'createdby' => 1,
                'createdon' => $now,
                'editedby' => 1,
                'editedon' => $now,
                'deleted' => 0,
                'deletedby' => 0,
                'publishedon' => $now,
                'publishedby' => 1,
                'hide_from_tree' => 0,
                'privateweb' => 0,
                'privatemgr' => 0,
                'content_dispo' => 0,
                'hidemenu' => (int) ($page['hidemenu'] ?? 0),
                'alias_visible' => 1,
            ];
            if ($document === null) {
                $document = SiteContent::create($attributes);
            } else {
                $document->fill($attributes);
                if (method_exists($document, 'restore') && $document->trashed()) {
                    $document->restore();
                }
            }
            $document->save();

            foreach ((array) ($page['tvs'] ?? []) as $name => $value) {
                DB::table('site_tmplvar_contentvalues')->updateOrInsert(
                    ['tmplvarid' => $tvs[$name], 'contentid' => (int) $document->getKey()],
                    ['value' => $value],
                );
            }
            $this->note('page /' . $page['alias'] . ' #' . $document->getKey());
        }

        $id = (int) $document->getKey();
        $this->ids[$page['alias']] = $id;
        if (!empty($page['error_page'])) {
            $this->ids['@error_page'] = $id;
        }
        if (!empty($page['home'])) {
            $this->ids['@site_start'] = $id;
        }

        foreach (array_values((array) ($page['children'] ?? [])) as $index => $child) {
            $this->installPage($child, $id, $index, $templates, $tvs);
        }
    }

    /** [~alias~] in the shipped content becomes the [~id~] link tag editors' link picker writes. */
    private function resolveLinkTags(): void
    {
        foreach ($this->ids as $alias => $id) {
            if ($alias[0] === '@') {
                continue;
            }
            DB::table('site_content')
                ->where('content', 'like', '%[~' . $alias . '~]%')
                ->update(['content' => DB::raw('REPLACE(content, ' . DB::getPdo()->quote('[~' . $alias . '~]') . ', ' . DB::getPdo()->quote('[~' . $id . '~]') . ')')]);
        }
    }

    private function installChunks(int $category): void
    {
        foreach (DemoContent::CHUNKS as $name => [$description, $html]) {
            $chunk = SiteHtmlsnippet::query()->firstOrNew(['name' => $name]);
            if ($chunk->exists && !$this->force) {
                continue;
            }
            $chunk->fill([
                'name' => $name,
                'description' => $description,
                'editor_type' => 0,
                'category' => $category,
                'snippet' => self::linkTags($html, $this->ids),
                'locked' => 0,
                'disabled' => 0,
            ])->save();
            $this->note('chunk ' . $name);
        }
    }

    /** @param array<string, int> $ids */
    public static function linkTags(string $html, array $ids): string
    {
        return (string) preg_replace_callback(
            '#\[~([a-z0-9-]+)~\]#',
            static fn (array $m): string => isset($ids[$m[1]]) ? '[~' . $ids[$m[1]] . '~]' : $m[0],
            $html,
        );
    }

    /**
     * The rich-text editor for page bodies: dTui.editor, which Evolution 3.6 ships. The CMS's own
     * default (which_editor = TinyMCE4) names an editor that is not installed, so fields would be plain.
     *
     * @return array<string, string>
     */
    public static function editorSettings(bool $dtuiInstalled): array
    {
        return $dtuiInstalled ? ['use_editor' => '1', 'which_editor' => 'dTuiEditor'] : [];
    }

    private function writeSettings(): void
    {
        $settings = [
            'site_name' => 'INVO',
            'friendly_urls' => '1',
            'use_alias_path' => '1',
            'friendly_url_prefix' => '',
            'friendly_url_suffix' => '',
        ] + self::editorSettings(class_exists(\EvolutionCMS\dTuiEditor\DTuiEditorServiceProvider::class));
        if (isset($this->ids['@site_start'])) {
            $settings['site_start'] = (string) $this->ids['@site_start'];
        }
        if (isset($this->ids['@error_page'])) {
            $settings['error_page'] = (string) $this->ids['@error_page'];
        }

        foreach ($settings as $name => $value) {
            DB::table('system_settings')->updateOrInsert(['setting_name' => $name], ['setting_value' => $value]);
        }

        // Settings are configured: the manager opens on its dashboard, not on System Settings.
        if (!DB::table('system_settings')->where('setting_name', 'settings_version')->where('setting_value', '!=', '')->exists()) {
            $version = (string) (evo()->getVersionData('version') ?? '');
            if ($version !== '') {
                DB::table('system_settings')->updateOrInsert(['setting_name' => 'settings_version'], ['setting_value' => $version]);
            }
        }
        $this->note('settings: ' . implode(', ', array_keys($settings)));
    }

    private function copyFile(string $source, string $target, string $label): void
    {
        $body = (string) file_get_contents($source);
        if (is_file($target) && file_get_contents($target) !== $body && !$this->force) {
            $this->note('kept ' . $label . ' ' . $target . ' (edited; --force replaces it)');

            return;
        }
        file_put_contents($target, $body);
        $this->note($label . ' ' . $target);
    }

    private function viewsPath(): string
    {
        foreach ((array) config('view.paths', []) as $path) {
            if (is_string($path) && $path !== '') {
                return $path;
            }
        }

        return $this->basePath . 'views';
    }

    private function clearCache(): void
    {
        try {
            evo()->clearCache('full');
            $this->note('cleared the site cache');
        } catch (\Throwable $e) {
            $this->note('could not clear the cache: ' . $e->getMessage());
        }
    }

    private function note(string $line): void
    {
        $this->log[] = $line;
    }
}
