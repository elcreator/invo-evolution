<?php

declare(strict_types=1);

namespace EvoDemo\Invo\Tests;

use NginxConfig;
use PHPUnit\Framework\TestCase;

final class NginxConfigTest extends TestCase
{
    private const VALUES = [
        'domain' => 'example.com',
        'domain_path' => 'var/www/invo/evolution',
        'public_path' => 'var/www/invo/public_html',
        'log_path' => 'var/log/nginx/example.com',
        'php_backend' => '127.0.0.1:9000',
        'ssl_cert' => 'etc/ssl/cert.pem',
        'ssl_key' => 'etc/ssl/key.pem',
    ];

    private function template(): string
    {
        return (string) file_get_contents(__DIR__ . '/fixtures/ng.inx');
    }

    public function testTheRootIsThePublicFolder(): void
    {
        $config = NginxConfig::render($this->template(), self::VALUES, true);

        self::assertMatchesRegularExpression('~^    root /var/www/invo/public_html;$~m', $config);
        self::assertMatchesRegularExpression('~^    # root /var/www/invo/evolution;$~m', $config);
        self::assertSame('', self::placeholders($config));
    }

    public function testThePhpFallThroughIsTheOutsideTheWebRootVariant(): void
    {
        $config = NginxConfig::render($this->template(), self::VALUES, true);

        self::assertStringContainsString("    # location ~ \\.php\$ { access_log off; return 404; }\n", $config);
        self::assertStringContainsString("    location ~ ^/(manager|install)/.*\\.php\$ { access_log off; return 404; }\n", $config);
        self::assertStringContainsString("\n    location ~ \\.php\$ {\n        try_files \$uri =404;\n", $config);
        self::assertStringContainsString("\n    location ^~ /.well-known/acme-challenge/ { root /var/www/invo/public_html; }\n", $config);
        self::assertStringContainsString("\n    # location ^~ /.well-known/acme-challenge/ { root /var/www/invo/evolution; }\n", $config);
    }

    public function testTlsKeepsCertificatesAndTheRedirectServer(): void
    {
        $config = NginxConfig::render($this->template(), self::VALUES, true);

        self::assertStringContainsString('ssl_certificate     /etc/ssl/cert.pem;', $config);
        self::assertStringContainsString('listen 443 ssl;', $config);
        self::assertSame(2, substr_count($config, "\nserver {"));
    }

    public function testPlainHttpForALocalDemo(): void
    {
        $config = NginxConfig::render($this->template(), self::VALUES, false);

        self::assertStringContainsString("    listen 80;\n", $config);
        self::assertDoesNotMatchRegularExpression('~^\s*listen .*443~m', $config);
        self::assertStringNotContainsString('ssl_', $config);
        self::assertStringNotContainsString('Strict-Transport-Security', $config);
        self::assertStringNotContainsString('fastcgi_param HTTPS on;', $config);
        self::assertStringNotContainsString('return 301 https://', $config);
        self::assertSame(1, substr_count($config, "\nserver {"));
        // The allowlist and the denies are untouched.
        self::assertStringContainsString('location ~ ^/(core|views|vendor|tmp)(/|$) { access_log off; return 404; }', $config);
        self::assertStringContainsString('location = /index.php {', $config);
    }

    public function testAnUnexpectedTemplateIsRefused(): void
    {
        $this->expectException(\RuntimeException::class);

        NginxConfig::render("server {\n    root /{domain_path};\n}\n", self::VALUES, false);
    }

    /** Placeholders left in the output: {name} with a lowercase name, outside nginx's own braces. */
    private static function placeholders(string $config): string
    {
        preg_match_all('~\{(domain|domain_path|public_path|log_path|php_backend|ssl_cert|ssl_key)\}~', $config, $m);

        return implode('', $m[0]);
    }
}
