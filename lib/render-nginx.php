<?php

declare(strict_types=1);

/*
 * php render-nginx.php <ng.inx> <domain> <cms dir> <public dir> <log dir> <php backend> <tls 0|1> [cert] [key]
 * Prints the nginx server config for a CMS installed next to its public folder.
 */

require __DIR__ . '/NginxConfig.php';

if ($argc < 8) {
    fwrite(STDERR, "usage: render-nginx.php <ng.inx> <domain> <cms dir> <public dir> <log dir> <php backend> <tls 0|1> [cert] [key]\n");
    exit(2);
}

$noSlash = static fn (string $path): string => trim($path, '/');

echo NginxConfig::render((string) file_get_contents($argv[1]), [
    'domain' => $argv[2],
    'domain_path' => $noSlash($argv[3]),
    'public_path' => $noSlash($argv[4]),
    'log_path' => $noSlash($argv[5]),
    'php_backend' => $argv[6],
    'ssl_cert' => $noSlash($argv[8] ?? ''),
    'ssl_key' => $noSlash($argv[9] ?? ''),
], $argv[7] === '1');
