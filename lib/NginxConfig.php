<?php

declare(strict_types=1);

/**
 * Renders Evolution CMS's ng.inx for a site whose CMS folder lives next to
 * the public folder (`artisan site:link`): the placeholders filled in, and the
 * lines ng.inx marks "outside the web root" swapped for the ones they replace.
 *
 * With $tls false the result is a plain HTTP server for a local demo: no
 * certificate, no redirect to https, no HSTS. Everything else - the PHP
 * allowlist, the denies, the manager section - stays as Evolution ships it.
 */
final class NginxConfig
{
    /**
     * @param array{domain: string, domain_path: string, public_path: string, log_path: string, php_backend: string, ssl_cert?: string, ssl_key?: string} $values
     *        paths without the leading slash, as ng.inx expects them
     */
    public static function render(string $template, array $values, bool $tls): string
    {
        if (trim($template) === '') {
            throw new RuntimeException('ng.inx is empty or missing');
        }
        $config = self::outsideWebRoot(str_replace("\r\n", "\n", $template));
        if (!$tls) {
            $config = self::plainHttp($config);
        }

        $map = [];
        foreach (['domain_path', 'public_path', 'log_path', 'php_backend', 'ssl_cert', 'ssl_key', 'domain'] as $key) {
            $map['{' . $key . '}'] = (string) ($values[$key] ?? '');
        }

        return strtr($config, $map);
    }

    public static function outsideWebRoot(string $config): string
    {
        $config = self::swap($config, '    root /{domain_path};', '    # root /{public_path};');
        $config = self::swap(
            $config,
            '    location ^~ /.well-known/acme-challenge/ { root /{domain_path}; }',
            '    # location ^~ /.well-known/acme-challenge/ { root /{public_path}; }',
        );

        // The PHP fall-through: the deny-all line out, the two commented blocks in.
        $config = self::comment($config, '    location ~ \.php$ { access_log off; return 404; }');
        $start = strpos($config, '    # location ~ ^/(manager|install)/.*\.php$');
        if ($start === false) {
            throw new RuntimeException('ng.inx: the "outside the web root" PHP handler was not found');
        }
        $end = strpos($config, "    # }\n", $start);
        if ($end === false) {
            throw new RuntimeException('ng.inx: the end of the "outside the web root" PHP handler was not found');
        }
        $end += strlen("    # }\n");
        $block = substr($config, $start, $end - $start);
        $block = (string) preg_replace('~^    # ?~m', '    ', $block);

        return substr($config, 0, $start) . $block . substr($config, $end);
    }

    public static function plainHttp(string $config): string
    {
        // The HTTP server of ng.inx only redirects to https: dropped, the main one listens on 80.
        $redirect = strrpos($config, "server {\n    listen 80;");
        if ($redirect !== false) {
            $config = rtrim(substr($config, 0, $redirect)) . "\n";
        }

        $config = strtr($config, [
            "    listen 443 ssl;\n" => "    listen 80;\n",
            "    listen [::]:443 ssl;\n" => "    listen [::]:80;\n",
            'return 301 https://{domain}$request_uri;' => 'return 301 http://{domain}$request_uri;',
        ]);

        $drop = [
            '~^\s*http2 on;.*\n~m',
            '~^\s*ssl_[a-z_]+\s.*\n~m',
            '~^\s*add_header Strict-Transport-Security.*\n~m',
            '~^\s*fastcgi_param HTTPS on;\n~m',
        ];

        return (string) preg_replace($drop, '', $config);
    }

    private static function swap(string $config, string $active, string $alternative): string
    {
        if (!str_contains($config, $active) || !str_contains($config, $alternative)) {
            throw new RuntimeException('ng.inx: expected line not found: ' . trim($active));
        }

        return str_replace(
            [$active, $alternative],
            ["    # " . ltrim($active), '    ' . ltrim(substr(ltrim($alternative), 1))],
            $config,
        );
    }

    private static function comment(string $config, string $line): string
    {
        if (!str_contains($config, $line . "\n")) {
            throw new RuntimeException('ng.inx: expected line not found: ' . trim($line));
        }

        return str_replace($line . "\n", '    # ' . ltrim($line) . "\n", $config);
    }
}
