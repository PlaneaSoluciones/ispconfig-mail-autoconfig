<?php

declare(strict_types=1);

namespace MailAutoconfig;

use RuntimeException;
use XMLWriter;

/**
 * Builds the documents each mail client expects. Every value goes through XMLWriter, so nothing
 * taken from the request can break the markup.
 */
final class Renderer
{
    private const AUTODISCOVER_RESPONSE_NS = 'http://schemas.microsoft.com/exchange/autodiscover/responseschema/2006';
    private const AUTODISCOVER_OUTLOOK_NS = 'http://schemas.microsoft.com/exchange/autodiscover/outlook/responseschema/2006a';

    public function __construct(private readonly Config $config)
    {
    }

    /**
     * Mozilla autoconfig (Thunderbird, K-9/Thunderbird for Android, Evolution, KMail...).
     * Every endpoint is listed, preferred first: clients try them in order.
     */
    public function thunderbird(EmailAddress $email, string $server): string
    {
        $w = $this->writer();
        $w->startElement('clientConfig');
        $w->writeAttribute('version', '1.1');
        $w->startElement('emailProvider');
        $w->writeAttribute('id', $this->config->providerId);
        $w->writeElement('domain', $email->domain);
        $w->writeElement('displayName', $this->config->displayName);
        $w->writeElement('displayShortName', $this->config->displayShortName);

        foreach (['imap' => 'incomingServer', 'pop3' => 'incomingServer', 'smtp' => 'outgoingServer'] as $proto => $tag) {
            foreach ($this->config->protocols[$proto] as $endpoint) {
                $w->startElement($tag);
                $w->writeAttribute('type', $proto);
                $w->writeElement('hostname', $server);
                $w->writeElement('port', (string) $endpoint['port']);
                $w->writeElement('socketType', $endpoint['socket']);
                $w->writeElement('authentication', 'password-cleartext');
                $w->writeElement('username', '%EMAILADDRESS%');
                $w->endElement();
            }
        }

        $w->endElement();
        $w->endElement();
        return $w->outputMemory();
    }

    /**
     * Outlook "POX" autodiscover. Outlook takes a single endpoint per protocol: the preferred one.
     * SPA stays off (it means NTLM, which IMAP/SMTP servers like Dovecot and Postfix do not offer).
     */
    public function autodiscover(EmailAddress $email, string $server): string
    {
        $w = $this->writer();
        $w->startElement('Autodiscover');
        $w->writeAttribute('xmlns', self::AUTODISCOVER_RESPONSE_NS);
        $w->startElement('Response');
        $w->writeAttribute('xmlns', self::AUTODISCOVER_OUTLOOK_NS);
        $w->startElement('User');
        $w->writeElement('DisplayName', $email->address);
        $w->endElement();
        $w->startElement('Account');
        $w->writeElement('AccountType', 'email');
        $w->writeElement('Action', 'settings');

        foreach (['imap' => 'IMAP', 'pop3' => 'POP3', 'smtp' => 'SMTP'] as $proto => $type) {
            $endpoint = $this->config->protocols[$proto][0] ?? null;
            if ($endpoint === null) {
                continue;
            }
            $w->startElement('Protocol');
            $w->writeElement('Type', $type);
            $w->writeElement('Server', $server);
            $w->writeElement('Port', (string) $endpoint['port']);
            $w->writeElement('LoginName', $email->address);
            $w->writeElement('DomainRequired', 'off');
            $w->writeElement('SPA', 'off');
            $w->writeElement('SSL', 'on');
            $w->writeElement('Encryption', $endpoint['socket'] === Config::SOCKET_SSL ? 'SSL' : 'TLS');
            $w->writeElement('AuthRequired', 'on');
            if ($proto === 'smtp') {
                $w->writeElement('UsePOPAuth', 'on');
                $w->writeElement('SMTPLast', 'off');
            }
            $w->endElement();
        }

        $w->endElement();
        $w->endElement();
        $w->endElement();
        return $w->outputMemory();
    }

    /**
     * Apple configuration profile (iOS, iPadOS, macOS). IMAP (or POP3 if IMAP is disabled) and SMTP,
     * preferred endpoint of each. The password is asked on install and reused for SMTP.
     */
    public function mobileconfig(EmailAddress $email, string $server): string
    {
        $incomingProto = $this->config->protocols['imap'] !== [] ? 'imap' : 'pop3';
        $in = $this->config->protocols[$incomingProto][0] ?? null;
        $out = $this->config->protocols['smtp'][0] ?? null;
        if ($in === null || $out === null) {
            throw new RuntimeException('mobileconfig needs an incoming protocol and SMTP');
        }
        $id = $this->config->mobileconfig['identifier'];
        $seed = $id . '|' . strtolower($email->address);

        $w = $this->writer();
        $w->writeDtd('plist', '-//Apple//DTD PLIST 1.0//EN', 'http://www.apple.com/DTDs/PropertyList-1.0.dtd');
        $w->startElement('plist');
        $w->writeAttribute('version', '1.0');
        $w->startElement('dict');
        self::plistKey($w, 'PayloadContent');
        $w->startElement('array');
        $w->startElement('dict');
        self::plistString($w, 'EmailAccountDescription', $email->address);
        self::plistString($w, 'EmailAccountName', $email->address);
        self::plistString($w, 'EmailAccountType', $incomingProto === 'imap' ? 'EmailTypeIMAP' : 'EmailTypePOP');
        self::plistString($w, 'EmailAddress', $email->address);
        self::plistString($w, 'IncomingMailServerAuthentication', 'EmailAuthPassword');
        self::plistString($w, 'IncomingMailServerHostName', $server);
        self::plistInt($w, 'IncomingMailServerPortNumber', $in['port']);
        self::plistBool($w, 'IncomingMailServerUseSSL', true);
        self::plistString($w, 'IncomingMailServerUsername', $email->address);
        self::plistString($w, 'OutgoingMailServerAuthentication', 'EmailAuthPassword');
        self::plistString($w, 'OutgoingMailServerHostName', $server);
        self::plistInt($w, 'OutgoingMailServerPortNumber', $out['port']);
        self::plistBool($w, 'OutgoingMailServerUseSSL', true);
        self::plistString($w, 'OutgoingMailServerUsername', $email->address);
        self::plistBool($w, 'OutgoingPasswordSameAsIncomingPassword', true);
        self::plistString($w, 'PayloadDescription', $this->config->displayName);
        self::plistString($w, 'PayloadDisplayName', $email->address);
        self::plistString($w, 'PayloadIdentifier', $id . '.account.' . self::uuid($seed . '|account'));
        self::plistString($w, 'PayloadType', 'com.apple.mail.managed');
        self::plistString($w, 'PayloadUUID', self::uuid($seed . '|account'));
        self::plistInt($w, 'PayloadVersion', 1);
        self::plistBool($w, 'PreventAppSheet', false);
        self::plistBool($w, 'PreventMove', false);
        self::plistBool($w, 'SMIMEEnabled', false);
        $w->endElement();
        $w->endElement();
        self::plistString($w, 'PayloadDescription', $this->config->displayName . ': ' . $email->address);
        self::plistString($w, 'PayloadDisplayName', $this->config->displayName);
        self::plistString($w, 'PayloadIdentifier', $id . '.' . self::uuid($seed));
        self::plistString($w, 'PayloadOrganization', $this->config->displayName);
        self::plistBool($w, 'PayloadRemovalDisallowed', false);
        self::plistString($w, 'PayloadType', 'Configuration');
        self::plistString($w, 'PayloadUUID', self::uuid($seed));
        self::plistInt($w, 'PayloadVersion', 1);
        $w->endElement();
        $w->endElement();
        return $w->outputMemory();
    }

    private function writer(): XMLWriter
    {
        $w = new XMLWriter();
        $w->openMemory();
        $w->setIndent(true);
        $w->setIndentString('  ');
        $w->startDocument('1.0', 'UTF-8');
        return $w;
    }

    /**
     * Deterministic UUID (same address, same profile): reinstalling replaces instead of duplicating.
     */
    private static function uuid(string $seed): string
    {
        $h = md5($seed);
        $h[12] = '3';
        $h[16] = dechex((hexdec($h[16]) & 0x3) | 0x8);
        return strtoupper(sprintf(
            '%s-%s-%s-%s-%s',
            substr($h, 0, 8),
            substr($h, 8, 4),
            substr($h, 12, 4),
            substr($h, 16, 4),
            substr($h, 20, 12),
        ));
    }

    private static function plistKey(XMLWriter $w, string $key): void
    {
        $w->writeElement('key', $key);
    }

    private static function plistString(XMLWriter $w, string $key, string $value): void
    {
        self::plistKey($w, $key);
        $w->writeElement('string', $value);
    }

    private static function plistInt(XMLWriter $w, string $key, int $value): void
    {
        self::plistKey($w, $key);
        $w->writeElement('integer', (string) $value);
    }

    private static function plistBool(XMLWriter $w, string $key, bool $value): void
    {
        self::plistKey($w, $key);
        $w->startElement($value ? 'true' : 'false');
        $w->endElement();
    }
}
