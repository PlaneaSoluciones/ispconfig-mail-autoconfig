<?php

declare(strict_types=1);

namespace MailAutoconfig;

use InvalidArgumentException;

/**
 * Validated configuration. See config.sample.php for every key.
 */
final class Config
{
    public const SOCKET_SSL = 'SSL';
    public const SOCKET_STARTTLS = 'STARTTLS';

    private const DEFAULT_PROTOCOLS = [
        'imap' => [['port' => 993, 'socket' => self::SOCKET_SSL], ['port' => 143, 'socket' => self::SOCKET_STARTTLS]],
        'pop3' => [['port' => 995, 'socket' => self::SOCKET_SSL], ['port' => 110, 'socket' => self::SOCKET_STARTTLS]],
        'smtp' => [['port' => 465, 'socket' => self::SOCKET_SSL], ['port' => 587, 'socket' => self::SOCKET_STARTTLS]],
    ];

    /**
     * @param array<string, list<string>> $servers hostname => IPs (may be empty: then resolved at runtime)
     * @param array<string, list<array{port: int, socket: string}>> $protocols protocol => endpoints, preferred first
     * @param array{enabled: bool, identifier: string, cert: ?string, key: ?string, chain: ?string} $mobileconfig
     */
    private function __construct(
        public readonly string $providerId,
        public readonly string $displayName,
        public readonly string $displayShortName,
        public readonly array $servers,
        public readonly array $protocols,
        public readonly ?string $autodiscoverUrl,
        public readonly array $mobileconfig,
    ) {
    }

    /**
     * @param array<mixed> $raw
     */
    public static function fromArray(array $raw): self
    {
        $provider = self::arr($raw, 'provider');
        $providerId = self::str($provider, 'id');
        $displayName = self::str($provider, 'name');
        $short = isset($provider['short_name']) ? self::str($provider, 'short_name') : $displayName;

        $servers = [];
        foreach (self::arr($raw, 'servers') as $host => $def) {
            if (!is_string($host) || !self::isHostname($host)) {
                throw new InvalidArgumentException('servers: invalid hostname ' . var_export($host, true));
            }
            $ips = [];
            if (is_array($def) && isset($def['ips'])) {
                if (!is_array($def['ips'])) {
                    throw new InvalidArgumentException("servers.$host.ips must be a list");
                }
                foreach ($def['ips'] as $ip) {
                    if (!is_string($ip) || filter_var($ip, FILTER_VALIDATE_IP) === false) {
                        throw new InvalidArgumentException("servers.$host.ips: invalid IP");
                    }
                    $ips[] = strtolower((string) inet_ntop((string) inet_pton($ip)));
                }
            }
            $servers[strtolower($host)] = $ips;
        }
        if ($servers === []) {
            throw new InvalidArgumentException('servers: at least one mail server is required');
        }

        $protocols = self::DEFAULT_PROTOCOLS;
        if (isset($raw['protocols'])) {
            if (!is_array($raw['protocols'])) {
                throw new InvalidArgumentException('protocols must be an array');
            }
            foreach ($raw['protocols'] as $name => $endpoints) {
                if (!isset(self::DEFAULT_PROTOCOLS[$name])) {
                    throw new InvalidArgumentException("protocols: unknown protocol $name");
                }
                $protocols[$name] = self::endpoints((string) $name, $endpoints);
            }
        }

        $autodiscoverUrl = null;
        if (isset($raw['autodiscover_url'])) {
            $autodiscoverUrl = self::str($raw, 'autodiscover_url');
            if (!str_starts_with($autodiscoverUrl, 'https://')) {
                throw new InvalidArgumentException('autodiscover_url must start with https://');
            }
        }

        $mc = isset($raw['mobileconfig']) && is_array($raw['mobileconfig']) ? $raw['mobileconfig'] : [];
        $mobileconfig = [
            'enabled' => (bool) ($mc['enabled'] ?? true),
            'identifier' => isset($mc['identifier']) ? self::str($mc, 'identifier') : self::reverseDns($providerId),
            'cert' => self::optionalPath($mc, 'sign_cert'),
            'key' => self::optionalPath($mc, 'sign_key'),
            'chain' => self::optionalPath($mc, 'sign_chain'),
        ];
        if (($mobileconfig['cert'] === null) !== ($mobileconfig['key'] === null)) {
            throw new InvalidArgumentException('mobileconfig: sign_cert and sign_key go together');
        }

        return new self($providerId, $displayName, $short, $servers, $protocols, $autodiscoverUrl, $mobileconfig);
    }

    public static function load(string $path): self
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new InvalidArgumentException("Config file not readable: $path");
        }
        $raw = require $path;
        if (!is_array($raw)) {
            throw new InvalidArgumentException("Config file must return an array: $path");
        }
        return self::fromArray($raw);
    }

    /**
     * @return list<array{port: int, socket: string}>
     */
    private static function endpoints(string $name, mixed $endpoints): array
    {
        if (!is_array($endpoints)) {
            throw new InvalidArgumentException("protocols.$name must be a list (empty to disable)");
        }
        $out = [];
        foreach ($endpoints as $e) {
            $port = is_array($e) ? ($e['port'] ?? null) : null;
            $socket = is_array($e) ? ($e['socket'] ?? null) : null;
            if (!is_int($port) || $port < 1 || $port > 65535) {
                throw new InvalidArgumentException("protocols.$name: invalid port");
            }
            if ($socket !== self::SOCKET_SSL && $socket !== self::SOCKET_STARTTLS) {
                throw new InvalidArgumentException("protocols.$name: socket must be SSL or STARTTLS");
            }
            $out[] = ['port' => $port, 'socket' => $socket];
        }
        return $out;
    }

    public static function isHostname(string $host): bool
    {
        return strlen($host) <= 253
            && preg_match('/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]$/i', $host) === 1;
    }

    private static function reverseDns(string $domain): string
    {
        return implode('.', array_reverse(explode('.', strtolower($domain)))) . '.autoconfig';
    }

    /**
     * @param array<mixed> $a
     * @return array<mixed>
     */
    private static function arr(array $a, string $key): array
    {
        if (!isset($a[$key]) || !is_array($a[$key])) {
            throw new InvalidArgumentException("$key must be an array");
        }
        return $a[$key];
    }

    /**
     * @param array<mixed> $a
     */
    private static function str(array $a, string $key): string
    {
        if (!isset($a[$key]) || !is_string($a[$key]) || trim($a[$key]) === '') {
            throw new InvalidArgumentException("$key must be a non-empty string");
        }
        return trim($a[$key]);
    }

    /**
     * @param array<mixed> $a
     */
    private static function optionalPath(array $a, string $key): ?string
    {
        if (!isset($a[$key]) || $a[$key] === '') {
            return null;
        }
        return self::str($a, $key);
    }
}
