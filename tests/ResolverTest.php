<?php

declare(strict_types=1);

namespace MailAutoconfig\Tests;

use MailAutoconfig\Config;
use MailAutoconfig\EmailAddress;
use MailAutoconfig\MxResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ResolverTest extends TestCase
{
    public function testLowestPreferenceMxByNameWins(): void
    {
        self::assertSame('mail1.example.com', Fixture::resolver()->serverFor('byname.test'));
    }

    public function testBackupMxPointingAtUsIsIgnored(): void
    {
        // Mail moved to another provider; the old pri 20 MX to our server is still in the zone.
        self::assertNull(Fixture::resolver()->serverFor('leftover.test'));
    }

    public function testAnyOfTheMostPreferredMxCanMatch(): void
    {
        self::assertSame('mail2.example.com', Fixture::resolver()->serverFor('tie.test'));
    }

    public function testMxOfTheCustomerMatchesByIp(): void
    {
        self::assertSame('mail2.example.com', Fixture::resolver()->serverFor('byip.test'));
    }

    public function testIpv6IsComparedInCanonicalForm(): void
    {
        self::assertSame('mail2.example.com', Fixture::resolver()->serverFor('ipv6.test'));
    }

    public function testServerWithoutIpsIsResolved(): void
    {
        $resolver = new MxResolver(
            Fixture::config(),
            static fn (string $d): array => [['target' => 'mx.customer.test', 'pri' => 0]],
            static fn (string $h): array => ['mx.customer.test' => ['192.0.2.30'], 'mail3.example.com' => ['192.0.2.30']][$h] ?? [],
        );
        self::assertSame('mail3.example.com', $resolver->serverFor('customer.test'));
    }

    public function testForeignOrMissingMxGivesNull(): void
    {
        self::assertNull(Fixture::resolver()->serverFor('elsewhere.test'));
        self::assertNull(Fixture::resolver()->serverFor('nomx.test'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidAddresses(): iterable
    {
        yield 'empty' => [''];
        yield 'no at' => ['user.example.com'];
        yield 'two at' => ['a@b@example.com'];
        yield 'no local part' => ['@example.com'];
        yield 'no tld' => ['user@localhost'];
        yield 'ip literal' => ['user@[192.0.2.1]'];
        yield 'markup' => ['<x>@example.com'];
        yield 'newline' => ["user@example.com\nX-Injected: 1"];
        yield 'too long' => [str_repeat('a', 250) . '@example.com'];
    }

    #[DataProvider('invalidAddresses')]
    public function testInvalidAddressesAreRejected(string $raw): void
    {
        self::assertNull(EmailAddress::parse($raw));
    }

    public function testAddressIsNormalised(): void
    {
        $email = EmailAddress::parse(' Info@Example.COM. ');
        self::assertNotNull($email);
        self::assertSame('Info@example.com', $email->address);
        self::assertSame('example.com', $email->domain);
    }

    public function testInternationalDomainBecomesPunycode(): void
    {
        if (!function_exists('idn_to_ascii')) {
            self::markTestSkipped('ext-intl not available');
        }
        $email = EmailAddress::parse('info@españa.test');
        self::assertNotNull($email);
        self::assertSame('xn--espaa-rta.test', $email->domain);
    }

    public function testConfigRejectsBadValues(): void
    {
        $bad = [
            ['servers' => []],
            ['servers' => ['not a host' => []]],
            ['servers' => ['mail.example.com' => ['ips' => ['999.1.1.1']]]],
            ['protocols' => ['imap' => [['port' => 993, 'socket' => 'TLS']]]],
            ['protocols' => ['carrier-pigeon' => []]],
            ['autodiscover_url' => 'http://example.com/x'],
            ['mobileconfig' => ['sign_cert' => '/x.pem']],
        ];
        foreach ($bad as $override) {
            try {
                Fixture::config($override);
                self::fail('Accepted: ' . json_encode($override));
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testConfigDefaults(): void
    {
        $config = Fixture::config();
        self::assertSame(993, $config->protocols['imap'][0]['port']);
        self::assertSame(Config::SOCKET_STARTTLS, $config->protocols['smtp'][1]['socket']);
        self::assertSame('com.example.autoconfig', $config->mobileconfig['identifier']);
        self::assertSame(['192.0.2.20', '2001:db8::20'], $config->servers['mail2.example.com']);
    }
}
