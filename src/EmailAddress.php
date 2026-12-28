<?php

declare(strict_types=1);

namespace MailAutoconfig;

/**
 * A syntactically valid address with an ASCII (punycode) domain.
 */
final class EmailAddress
{
    private function __construct(
        public readonly string $address,
        public readonly string $domain,
    ) {
    }

    public static function parse(?string $raw): ?self
    {
        if ($raw === null) {
            return null;
        }
        $raw = trim($raw);
        if ($raw === '' || strlen($raw) > 254 || substr_count($raw, '@') !== 1) {
            return null;
        }
        [$local, $domain] = explode('@', $raw);
        $domain = rtrim(strtolower($domain), '.');
        if ($local === '' || strlen($local) > 64) {
            return null;
        }
        if (preg_match('/[^\x20-\x7e]/', $domain) === 1) {
            if (!function_exists('idn_to_ascii')) {
                return null;
            }
            $ascii = idn_to_ascii($domain, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
            if ($ascii === false) {
                return null;
            }
            $domain = $ascii;
        }
        if (!Config::isHostname($domain)) {
            return null;
        }
        $address = $local . '@' . $domain;
        if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }
        return new self($address, $domain);
    }
}
