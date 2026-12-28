<?php

declare(strict_types=1);

namespace MailAutoconfig;

use DOMDocument;
use Throwable;

/**
 * Routes a request to the right document. Only the discovery paths answer; anything else is 404.
 */
final class App
{
    public const VERSION = '0.1.1';

    private const MAX_BODY = 16384;

    private readonly Renderer $renderer;

    public function __construct(
        private readonly Config $config,
        private readonly MxResolver $resolver,
    ) {
        $this->renderer = new Renderer($config);
    }

    /**
     * @param array<mixed> $query
     */
    public function handle(string $method, string $uri, array $query, string $body, string $host): Response
    {
        $path = strtolower(rawurldecode((string) parse_url($uri, PHP_URL_PATH)));
        $method = strtoupper($method);

        return match ($path) {
            '/mail/config-v1.1.xml',
            '/.well-known/autoconfig/mail/config-v1.1.xml' => $this->thunderbird($method, $query),
            '/autodiscover/autodiscover.xml' => $this->autodiscover($method, $body),
            '/autodiscover/autodiscover.json' => $this->autodiscoverJson($method, $query, $host),
            '/email.mobileconfig' => $this->mobileconfig($method, $query),
            '/', '/index.php' => $this->landing($method),
            '/robots.txt' => Response::text(200, "User-agent: *\nDisallow: /\n"),
            default => Response::text(404, "Not found\n"),
        };
    }

    /**
     * @param array<mixed> $query
     */
    private function thunderbird(string $method, array $query): Response
    {
        if ($method !== 'GET' && $method !== 'HEAD') {
            return new Response(405, '', ['Allow' => 'GET, HEAD']);
        }
        $email = EmailAddress::parse(self::queryString($query, 'emailaddress'));
        if ($email === null) {
            return Response::text(400, "emailaddress missing or invalid\n");
        }
        $server = $this->resolver->serverFor($email->domain);
        if ($server === null) {
            return Response::text(404, "Unknown domain\n");
        }
        return self::xml($this->renderer->thunderbird($email, $server));
    }

    private function autodiscover(string $method, string $body): Response
    {
        if ($method !== 'POST') {
            return new Response(405, '', ['Allow' => 'POST']);
        }
        $email = EmailAddress::parse(self::autodiscoverEmail($body));
        if ($email === null) {
            return Response::text(400, "EMailAddress missing or invalid\n");
        }
        $server = $this->resolver->serverFor($email->domain);
        if ($server === null) {
            return Response::text(404, "Unknown domain\n");
        }
        return self::xml($this->renderer->autodiscover($email, $server));
    }

    /**
     * Autodiscover v2 (JSON) only says where the v1 (XML) endpoint is. Other protocols (ActiveSync,
     * EWS...) are Exchange-only and get the documented error.
     *
     * @param array<mixed> $query
     */
    private function autodiscoverJson(string $method, array $query, string $host): Response
    {
        if ($method !== 'GET' && $method !== 'HEAD') {
            return new Response(405, '', ['Allow' => 'GET, HEAD']);
        }
        $protocol = strtolower((string) self::queryString($query, 'protocol'));
        $email = EmailAddress::parse(self::queryString($query, 'email'));
        if ($protocol !== 'autodiscoverv1' || $email === null || $this->resolver->serverFor($email->domain) === null) {
            return self::json(400, [
                'ErrorCode' => 'InvalidProtocol',
                'ErrorMessage' => 'The given protocol value is invalid. Supported values are AutodiscoverV1.',
            ]);
        }
        $url = $this->config->autodiscoverUrl;
        if ($url === null) {
            $url = Config::isHostname($host) ? "https://$host/autodiscover/autodiscover.xml" : null;
        }
        if ($url === null) {
            return Response::text(404, "Not found\n");
        }
        return self::json(200, ['Protocol' => 'AutodiscoverV1', 'Url' => $url]);
    }

    /**
     * @param array<mixed> $query
     */
    private function mobileconfig(string $method, array $query): Response
    {
        if (!$this->config->mobileconfig['enabled']) {
            return Response::text(404, "Not found\n");
        }
        if ($method !== 'GET' && $method !== 'HEAD') {
            return new Response(405, '', ['Allow' => 'GET, HEAD']);
        }
        $email = EmailAddress::parse(self::queryString($query, 'email'));
        if ($email === null) {
            return Response::text(400, "email missing or invalid\n");
        }
        $server = $this->resolver->serverFor($email->domain);
        if ($server === null) {
            return Response::text(404, "Unknown domain\n");
        }
        $profile = $this->renderer->mobileconfig($email, $server);
        $mc = $this->config->mobileconfig;
        if ($mc['cert'] !== null && $mc['key'] !== null) {
            try {
                $profile = (new ProfileSigner($mc['cert'], $mc['key'], $mc['chain']))->sign($profile);
            } catch (Throwable $e) {
                // An unsigned profile still works; a broken certificate must not take the service down.
                error_log('mail-autoconfig: profile not signed: ' . $e->getMessage());
            }
        }
        $filename = preg_replace('/[^a-z0-9._-]/i', '_', $email->address) . '.mobileconfig';
        return new Response(200, $profile, [
            'Content-Type' => 'application/x-apple-aspen-config',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control' => 'no-store',
        ]);
    }

    private function landing(string $method): Response
    {
        if ($method !== 'GET' && $method !== 'HEAD') {
            return new Response(405, '', ['Allow' => 'GET, HEAD']);
        }
        $name = htmlspecialchars($this->config->displayName, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $form = '';
        if ($this->config->mobileconfig['enabled']) {
            $form = <<<HTML
                <h2>iPhone, iPad, Mac</h2>
                <form method="get" action="/email.mobileconfig">
                  <label for="email">Email</label>
                  <input type="email" id="email" name="email" required autocomplete="email">
                  <button type="submit">Download profile</button>
                </form>
            HTML;
        }
        $html = <<<HTML
            <!DOCTYPE html>
            <html lang="en">
            <head>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <meta name="robots" content="noindex">
            <title>$name · email setup</title>
            <style>body{font-family:system-ui,sans-serif;max-width:32rem;margin:3rem auto;padding:0 1rem;color:#222}
            input{width:100%;padding:.5rem;margin:.5rem 0;box-sizing:border-box}button{padding:.5rem 1rem}</style>
            </head>
            <body>
            <h1>$name</h1>
            <p>Email clients such as Thunderbird and Outlook find their settings here automatically:
            just enter your address and password.</p>
            $form
            </body>
            </html>
            HTML;
        return new Response(200, $html, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; form-action 'self'",
        ]);
    }

    /**
     * EMailAddress from an Outlook autodiscover request. The body is parsed without network access
     * or entity expansion; anything that is not well-formed XML yields null.
     */
    public static function autodiscoverEmail(string $body): ?string
    {
        if ($body === '' || strlen($body) > self::MAX_BODY) {
            return null;
        }
        $doc = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            if (!$doc->loadXML($body, LIBXML_NONET)) {
                return null;
            }
            if ($doc->doctype !== null) {
                return null;
            }
            $nodes = $doc->getElementsByTagNameNS('*', 'EMailAddress');
            if ($nodes->length === 0) {
                $nodes = $doc->getElementsByTagName('EMailAddress');
            }
            $node = $nodes->item(0);
            return $node !== null ? trim($node->textContent) : null;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /**
     * @param array<mixed> $query
     */
    private static function queryString(array $query, string $name): ?string
    {
        foreach ($query as $key => $value) {
            if (strcasecmp((string) $key, $name) === 0) {
                return is_string($value) ? $value : null;
            }
        }
        return null;
    }

    private static function xml(string $body): Response
    {
        return new Response(200, $body, [
            'Content-Type' => 'application/xml; charset=utf-8',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    /**
     * @param array<string, string> $data
     */
    private static function json(int $status, array $data): Response
    {
        return new Response(
            $status,
            (string) json_encode($data, JSON_UNESCAPED_SLASHES),
            ['Content-Type' => 'application/json; charset=utf-8'],
        );
    }
}
