<?php

declare(strict_types=1);

namespace MailAutoconfig\Tests;

use MailAutoconfig\App;
use MailAutoconfig\Config;
use MailAutoconfig\MxResolver;

/**
 * A fake DNS with two servers and the usual cases: MX by name, MX by a customer's name pointing
 * at the server, MX elsewhere and no MX at all.
 */
final class Fixture
{
    /** @var array<string, list<array{target: string, pri: int}>> */
    public const MX = [
        'byname.test' => [['target' => 'mail.byname.test.', 'pri' => 10], ['target' => 'MAIL1.example.com.', 'pri' => 5]],
        'byip.test' => [['target' => 'mail.byip.test', 'pri' => 10]],
        'elsewhere.test' => [['target' => 'aspmx.l.google.com', 'pri' => 1]],
        'leftover.test' => [['target' => 'aspmx.l.google.com', 'pri' => 1], ['target' => 'mail1.example.com', 'pri' => 20]],
        'tie.test' => [['target' => 'aspmx.l.google.com', 'pri' => 5], ['target' => 'mail.byip.test', 'pri' => 5]],
        'ipv6.test' => [['target' => 'v6.ipv6.test', 'pri' => 10]],
        'xn--espaa-rta.test' => [['target' => 'mail1.example.com', 'pri' => 5]],
    ];

    /** @var array<string, list<string>> */
    public const IPS = [
        'mail.byname.test' => ['192.0.2.10'],
        'mail.byip.test' => ['192.0.2.20'],
        'aspmx.l.google.com' => ['198.51.100.1'],
        'v6.ipv6.test' => ['2001:db8::20'],
        'mail3.example.com' => ['192.0.2.30'],
    ];

    /**
     * @param array<string, mixed> $overrides
     */
    public static function config(array $overrides = []): Config
    {
        return Config::fromArray(array_replace([
            'provider' => ['id' => 'example.com', 'name' => 'Example <Hosting> & Co', 'short_name' => 'Example'],
            'servers' => [
                'mail1.example.com' => ['ips' => ['192.0.2.10']],
                'mail2.example.com' => ['ips' => ['192.0.2.20', '2001:DB8:0::20']],
                'mail3.example.com' => [],
            ],
        ], $overrides));
    }

    public static function resolver(?Config $config = null): MxResolver
    {
        return new MxResolver(
            $config ?? self::config(),
            static fn (string $domain): array => self::MX[$domain] ?? [],
            static fn (string $host): array => self::IPS[$host] ?? [],
        );
    }

    /**
     * @param array<string, mixed> $overrides
     */
    public static function app(array $overrides = []): App
    {
        $config = self::config($overrides);
        return new App($config, self::resolver($config));
    }
}
