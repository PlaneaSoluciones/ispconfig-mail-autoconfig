<?php

declare(strict_types=1);

namespace MailAutoconfig\Tests;

use DOMDocument;
use DOMXPath;
use MailAutoconfig\App;
use PHPUnit\Framework\TestCase;

final class AppTest extends TestCase
{
    private const OUTLOOK_REQUEST = <<<'XML'
        <?xml version="1.0" encoding="utf-8"?>
        <Autodiscover xmlns="http://schemas.microsoft.com/exchange/autodiscover/outlook/requestschema/2006">
          <Request>
            <EMailAddress>%s</EMailAddress>
            <AcceptableResponseSchema>http://schemas.microsoft.com/exchange/autodiscover/outlook/responseschema/2006a</AcceptableResponseSchema>
          </Request>
        </Autodiscover>
        XML;

    public function testThunderbirdListsEveryEndpointPreferredFirst(): void
    {
        $r = Fixture::app()->handle('GET', '/mail/config-v1.1.xml?emailaddress=x', ['emailaddress' => 'info@byip.test'], '', 'h');
        self::assertSame(200, $r->status);
        $x = self::xpath($r->body);

        self::assertSame('byip.test', $x->evaluate('string(/clientConfig/emailProvider/domain)'));
        self::assertSame('example.com', $x->evaluate('string(/clientConfig/emailProvider/@id)'));
        self::assertSame('Example <Hosting> & Co', $x->evaluate('string(//displayName)'));

        $in = [];
        foreach ($x->query('//incomingServer') ?: [] as $node) {
            $in[] = $x->evaluate('string(@type)', $node) . ':' . $x->evaluate('string(port)', $node) . ':'
                . $x->evaluate('string(socketType)', $node) . ':' . $x->evaluate('string(hostname)', $node);
        }
        self::assertSame([
            'imap:993:SSL:mail2.example.com',
            'imap:143:STARTTLS:mail2.example.com',
            'pop3:995:SSL:mail2.example.com',
            'pop3:110:STARTTLS:mail2.example.com',
        ], $in);
        self::assertSame('465', $x->evaluate('string(//outgoingServer[1]/port)'));
        self::assertSame('SSL', $x->evaluate('string(//outgoingServer[1]/socketType)'));
        self::assertSame('587', $x->evaluate('string(//outgoingServer[2]/port)'));
        self::assertSame('%EMAILADDRESS%', $x->evaluate('string(//outgoingServer[2]/username)'));
    }

    public function testThunderbirdWellKnownPathAndCaseInsensitiveParameter(): void
    {
        $r = Fixture::app()->handle('GET', '/.well-known/autoconfig/mail/config-v1.1.xml', ['EmailAddress' => 'a@byname.test'], '', 'h');
        self::assertSame(200, $r->status);
        self::assertStringContainsString('<hostname>mail1.example.com</hostname>', $r->body);
    }

    public function testDisabledProtocolIsLeftOut(): void
    {
        $app = Fixture::app(['protocols' => ['pop3' => []]]);
        $r = $app->handle('GET', '/mail/config-v1.1.xml', ['emailaddress' => 'a@byname.test'], '', 'h');
        self::assertStringNotContainsString('pop3', $r->body);
    }

    public function testThunderbirdErrors(): void
    {
        $app = Fixture::app();
        self::assertSame(400, $app->handle('GET', '/mail/config-v1.1.xml', [], '', 'h')->status);
        self::assertSame(400, $app->handle('GET', '/mail/config-v1.1.xml', ['emailaddress' => ['a']], '', 'h')->status);
        self::assertSame(404, $app->handle('GET', '/mail/config-v1.1.xml', ['emailaddress' => 'a@elsewhere.test'], '', 'h')->status);
        self::assertSame(405, $app->handle('POST', '/mail/config-v1.1.xml', ['emailaddress' => 'a@byip.test'], '', 'h')->status);
    }

    public function testOutlookGetsPreferredEndpointsWithoutSpa(): void
    {
        $body = sprintf(self::OUTLOOK_REQUEST, 'Info@ByIp.test');
        $r = Fixture::app()->handle('POST', '/Autodiscover/Autodiscover.xml', [], $body, 'h');
        self::assertSame(200, $r->status);

        $x = self::xpath($r->body);
        $x->registerNamespace('a', 'http://schemas.microsoft.com/exchange/autodiscover/outlook/responseschema/2006a');
        $protocols = [];
        foreach ($x->query('//a:Protocol') ?: [] as $node) {
            $protocols[$x->evaluate('string(a:Type)', $node)] = [
                $x->evaluate('string(a:Server)', $node),
                $x->evaluate('string(a:Port)', $node),
                $x->evaluate('string(a:Encryption)', $node),
                $x->evaluate('string(a:SPA)', $node),
                $x->evaluate('string(a:LoginName)', $node),
            ];
        }
        self::assertSame([
            'IMAP' => ['mail2.example.com', '993', 'SSL', 'off', 'Info@byip.test'],
            'POP3' => ['mail2.example.com', '995', 'SSL', 'off', 'Info@byip.test'],
            'SMTP' => ['mail2.example.com', '465', 'SSL', 'off', 'Info@byip.test'],
        ], $protocols);
    }

    public function testOutlookStarttlsIsAnnouncedAsTls(): void
    {
        $app = Fixture::app(['protocols' => ['smtp' => [['port' => 587, 'socket' => 'STARTTLS']]]]);
        $r = $app->handle('POST', '/autodiscover/autodiscover.xml', [], sprintf(self::OUTLOOK_REQUEST, 'a@byip.test'), 'h');
        self::assertMatchesRegularExpression('#<Port>587</Port>.*?<Encryption>TLS</Encryption>#s', $r->body);
    }

    public function testOutlookRejectsBadBodies(): void
    {
        $app = Fixture::app();
        $xxe = '<?xml version="1.0"?><!DOCTYPE r [<!ENTITY e SYSTEM "file:///etc/passwd">]>'
            . '<Autodiscover><Request><EMailAddress>&e;</EMailAddress></Request></Autodiscover>';
        self::assertNull(App::autodiscoverEmail($xxe));
        self::assertNull(App::autodiscoverEmail('not xml'));
        self::assertNull(App::autodiscoverEmail(str_repeat(' ', 20000)));
        self::assertSame(400, $app->handle('POST', '/autodiscover/autodiscover.xml', [], 'not xml', 'h')->status);
        self::assertSame(405, $app->handle('GET', '/autodiscover/autodiscover.xml', [], '', 'h')->status);
        $foreign = sprintf(self::OUTLOOK_REQUEST, 'a@elsewhere.test');
        self::assertSame(404, $app->handle('POST', '/autodiscover/autodiscover.xml', [], $foreign, 'h')->status);
    }

    public function testAutodiscoverJsonPointsToTheXmlEndpoint(): void
    {
        $query = ['Email' => 'a@byip.test', 'Protocol' => 'AutodiscoverV1'];
        $r = Fixture::app()->handle('GET', '/autodiscover/autodiscover.json', $query, '', 'autodiscover.example.com');
        self::assertSame(200, $r->status);
        self::assertSame(
            ['Protocol' => 'AutodiscoverV1', 'Url' => 'https://autodiscover.example.com/autodiscover/autodiscover.xml'],
            json_decode($r->body, true),
        );

        $configured = Fixture::app(['autodiscover_url' => 'https://ad.example.com/autodiscover/autodiscover.xml']);
        $r = $configured->handle('GET', '/autodiscover/autodiscover.json', $query, '', 'evil.test');
        self::assertStringContainsString('https://ad.example.com/', $r->body);

        $r = Fixture::app()->handle('GET', '/autodiscover/autodiscover.json', ['Email' => 'a@byip.test', 'Protocol' => 'ActiveSync'], '', 'h.example.com');
        self::assertSame(400, $r->status);
    }

    public function testMobileconfigIsAValidPlist(): void
    {
        $r = Fixture::app()->handle('GET', '/email.mobileconfig', ['email' => 'info@byname.test'], '', 'h');
        self::assertSame(200, $r->status);
        self::assertSame('application/x-apple-aspen-config', $r->headers['Content-Type']);
        self::assertStringContainsString('info_byname.test.mobileconfig', $r->headers['Content-Disposition']);

        $x = self::xpath($r->body);
        $value = static fn (string $key): string => (string) $x->evaluate("string(//array/dict/key[.='$key']/following-sibling::*[1])");
        self::assertSame('mail1.example.com', $value('IncomingMailServerHostName'));
        self::assertSame('993', $value('IncomingMailServerPortNumber'));
        self::assertSame('465', $value('OutgoingMailServerPortNumber'));
        self::assertSame('EmailTypeIMAP', $value('EmailAccountType'));
        self::assertSame(1, (int) $x->evaluate("count(//array/dict/key[.='OutgoingPasswordSameAsIncomingPassword']/following-sibling::*[1][self::true])"));

        $again = Fixture::app()->handle('GET', '/email.mobileconfig', ['email' => 'info@byname.test'], '', 'h');
        self::assertSame($r->body, $again->body, 'Same address, same UUIDs');
        self::assertMatchesRegularExpression('#<key>PayloadUUID</key>\s*<string>[0-9A-F]{8}-[0-9A-F]{4}-3[0-9A-F]{3}-[89AB][0-9A-F]{3}-[0-9A-F]{12}</string>#', $r->body);
    }

    public function testMobileconfigCanBeDisabled(): void
    {
        $app = Fixture::app(['mobileconfig' => ['enabled' => false]]);
        self::assertSame(404, $app->handle('GET', '/email.mobileconfig', ['email' => 'a@byip.test'], '', 'h')->status);
        self::assertStringNotContainsString('mobileconfig', $app->handle('GET', '/', [], '', 'h')->body);
    }

    public function testSignedMobileconfigIsDerWithTheProfileInside(): void
    {
        if (!function_exists('openssl_pkey_new')) {
            self::markTestSkipped('ext-openssl not available');
        }
        $dir = sys_get_temp_dir() . '/mc-test-' . bin2hex(random_bytes(4));
        mkdir($dir);
        try {
            $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
            self::assertNotFalse($key);
            $csr = openssl_csr_new(['commonName' => 'autoconfig.example.com'], $key);
            self::assertNotFalse($csr);
            $cert = openssl_csr_sign($csr, null, $key, 1);
            self::assertNotFalse($cert);
            openssl_x509_export_to_file($cert, "$dir/cert.pem");
            openssl_pkey_export_to_file($key, "$dir/key.pem");

            $app = Fixture::app(['mobileconfig' => ['sign_cert' => "$dir/cert.pem", 'sign_key' => "$dir/key.pem"]]);
            $r = $app->handle('GET', '/email.mobileconfig', ['email' => 'info@byname.test'], '', 'h');
            self::assertSame(200, $r->status);
            self::assertSame("\x30", $r->body[0], 'DER sequence');
            self::assertStringContainsString('<key>IncomingMailServerHostName</key>', $r->body);

            file_put_contents("$dir/signed.der", $r->body);
            $pem = "-----BEGIN PKCS7-----\n" . chunk_split(base64_encode($r->body), 64, "\n") . "-----END PKCS7-----\n";
            file_put_contents("$dir/signed.pem", $pem);
            self::assertTrue(openssl_pkcs7_read($pem, $certs));
            self::assertCount(1, $certs);
        } finally {
            array_map('unlink', glob("$dir/*") ?: []);
            rmdir($dir);
        }
    }

    public function testBrokenSigningCertificateFallsBackToUnsigned(): void
    {
        $app = Fixture::app(['mobileconfig' => ['sign_cert' => '/nonexistent/cert.pem', 'sign_key' => '/nonexistent/key.pem']]);
        $log = ini_set('error_log', '/dev/null');
        try {
            $r = $app->handle('GET', '/email.mobileconfig', ['email' => 'info@byname.test'], '', 'h');
        } finally {
            ini_set('error_log', $log === false ? '' : $log);
        }
        self::assertSame(200, $r->status);
        self::assertStringStartsWith('<?xml', $r->body);
    }

    public function testOtherPathsAre404AndLandingEscapes(): void
    {
        $app = Fixture::app();
        foreach (['/.env', '/wp-login.php', '/mail/', '/autodiscover/', '/index.php/../x'] as $path) {
            self::assertSame(404, $app->handle('GET', $path, [], '', 'h')->status, $path);
        }
        $landing = $app->handle('GET', '/', [], '', 'h');
        self::assertSame(200, $landing->status);
        self::assertStringContainsString('Example &lt;Hosting&gt; &amp; Co', $landing->body);
        self::assertSame("User-agent: *\nDisallow: /\n", $app->handle('GET', '/robots.txt', [], '', 'h')->body);
    }

    private static function xpath(string $xml): DOMXPath
    {
        $doc = new DOMDocument();
        self::assertTrue($doc->loadXML($xml), 'Well-formed XML');
        return new DOMXPath($doc);
    }
}
