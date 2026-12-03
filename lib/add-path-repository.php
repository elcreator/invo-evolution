<?php

declare(strict_types=1);

/*
 * php add-path-repository.php <core/custom/composer.json> <path relative to core/custom>
 * Adds a Composer "path" repository to the site's custom composer.json (created from
 * the shipped example when missing), so `artisan package:installrequire` finds a
 * package kept under core/custom/packages/.
 */

[$script, $file, $path] = $argv + [null, null, null];
if ($file === null || $path === null) {
    fwrite(STDERR, "usage: add-path-repository.php <composer.json> <path>\n");
    exit(2);
}

// The skeleton the CMS itself writes for a core that never had a custom package
// (not the example file, which requires a package of its own).
$json = is_file($file)
    ? (json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR) ?: [])
    : ['name' => 'evolutioncms/custom', 'autoload' => ['psr-4' => ['EvolutionCMS\\Custom\\' => 'src/']]];
$repositories = $json['repositories'] ?? [];
foreach ($repositories as $repository) {
    if (($repository['type'] ?? '') === 'path' && ($repository['url'] ?? '') === $path) {
        exit(0);
    }
}
$repositories[] = ['type' => 'path', 'url' => $path, 'options' => ['symlink' => true]];
$json['repositories'] = $repositories;

file_put_contents($file, json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
