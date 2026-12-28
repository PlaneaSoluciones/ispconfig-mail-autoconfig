<?php

declare(strict_types=1);

namespace MailAutoconfig;

use Closure;

/**
 * Finds which configured mail server handles a domain by looking at its MX records.
 *
 * Only the most preferred MX records count (lowest preference value): that is where the mail is
 * delivered. A backup MX pointing at one of our servers, often left behind when a domain moves its
 * mail elsewhere, must not make us claim the domain. A target matches a server when its name is the
 * server's hostname or when it resolves to one of the server's IPs (so "mail.client.tld" pointing
 * at the server also counts). Domains whose preferred MX point elsewhere get null.
 */
final class MxResolver
{
    /** @var Closure(string): list<array{target: string, pri: int}> */
    private Closure $mxLookup;

    /** @var Closure(string): list<string> */
    private Closure $ipLookup;

    /** @var array<string, list<string>> */
    private array $serverIps = [];

    /**
     * @param (callable(string): list<array{target: string, pri: int}>)|null $mxLookup
     * @param (callable(string): list<string>)|null $ipLookup
     */
    public function __construct(
        private readonly Config $config,
        ?callable $mxLookup = null,
        ?callable $ipLookup = null,
    ) {
        $this->mxLookup = $mxLookup !== null ? Closure::fromCallable($mxLookup) : self::systemMx(...);
        $this->ipLookup = $ipLookup !== null ? Closure::fromCallable($ipLookup) : self::systemIps(...);
    }

    public function serverFor(string $domain): ?string
    {
        $records = ($this->mxLookup)($domain);
        if ($records === []) {
            return null;
        }
        $best = min(array_column($records, 'pri'));

        foreach ($records as $mx) {
            if ($mx['pri'] !== $best) {
                continue;
            }
            $target = rtrim(strtolower($mx['target']), '.');
            if ($target === '') {
                continue;
            }
            if (isset($this->config->servers[$target])) {
                return $target;
            }
            $ips = ($this->ipLookup)($target);
            foreach (array_keys($this->config->servers) as $server) {
                if (array_intersect($ips, $this->ipsOf($server)) !== []) {
                    return $server;
                }
            }
        }
        return null;
    }

    /**
     * @return list<string>
     */
    private function ipsOf(string $server): array
    {
        if ($this->config->servers[$server] !== []) {
            return $this->config->servers[$server];
        }
        return $this->serverIps[$server] ??= ($this->ipLookup)($server);
    }

    /**
     * @return list<array{target: string, pri: int}>
     */
    private static function systemMx(string $domain): array
    {
        $records = @dns_get_record($domain . '.', DNS_MX);
        if (!is_array($records)) {
            return [];
        }
        $out = [];
        foreach ($records as $r) {
            if (isset($r['target'], $r['pri']) && is_string($r['target']) && is_int($r['pri'])) {
                $out[] = ['target' => $r['target'], 'pri' => $r['pri']];
            }
        }
        return $out;
    }

    /**
     * @return list<string>
     */
    private static function systemIps(string $host): array
    {
        $records = @dns_get_record($host . '.', DNS_A | DNS_AAAA);
        if (!is_array($records)) {
            return [];
        }
        $out = [];
        foreach ($records as $r) {
            $ip = $r['ip'] ?? $r['ipv6'] ?? null;
            if (is_string($ip)) {
                $packed = @inet_pton($ip);
                $out[] = $packed !== false ? strtolower((string) inet_ntop($packed)) : strtolower($ip);
            }
        }
        return $out;
    }
}
