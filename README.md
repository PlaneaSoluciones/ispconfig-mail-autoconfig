# ispconfig-mail-autoconfig

Mail client autoconfiguration for hosting providers with **several mail servers**, such as a fleet of
independent [ISPConfig](https://www.ispconfig.org/) servers. Users type their address and password;
the client gets the right server, ports and encryption.

| Client | Mechanism | Endpoint |
|---|---|---|
| Thunderbird, Thunderbird for Android/K-9, Evolution, KMail… | Mozilla autoconfig | `/mail/config-v1.1.xml`, `/.well-known/autoconfig/mail/config-v1.1.xml` |
| Outlook (classic) | Autodiscover v1 (POX) | `POST /autodiscover/autodiscover.xml` |
| Outlook (v2 lookup) | Autodiscover v2 (JSON) | `/autodiscover/autodiscover.json` (points to v1) |
| iPhone, iPad, Mac | Configuration profile | `/email.mobileconfig?email=…` (optionally signed) |

## How it finds the server

One central instance serves every domain. For each address it looks up the **MX** of the domain and
picks the configured server its most preferred records point to, by name or by IP (so
`mail.customer.tld` pointing at a server counts too). Domains whose preferred MX point elsewhere get
a 404, even if a backup MX still points at one of your servers.

No database, no ISPConfig remote API, no credentials, nothing installed on the mail servers: if the
MX is right, the settings are right, because the MX is what delivers the mail. It also works when a
customer's website and mailboxes live on different servers.

## How clients reach it

- **Thunderbird** needs, in each customer zone, a CNAME to this service:
  `autoconfig.customer.tld. CNAME autoconfig.example.com.` and the site must answer for any
  `autoconfig.*` name (Apache: `ServerAlias autoconfig.*`). The certificate cannot cover every
  customer name, so HTTPS fails and Thunderbird retries over plain HTTP, which works (tested with
  Thunderbird 162). It does not fall back to the domain of the MX: without the CNAME it ends up
  guessing `imap.<domain>` with STARTTLS. A wildcard `*` record in the zone does not help either:
  it sends the name to the customer's website.
- **Outlook** needs, in each customer zone, an SRV record pointing at this service's name:
  `_autodiscover._tcp.customer.tld. SRV 0 0 443 autodiscover.example.com.`
  Outlook shows a one-time redirect confirmation.
- **Apple** devices do not look anything up: send users to `https://autoconfig.example.com/` (a
  small page with a form) or to `/email.mobileconfig?email=…` directly.

Serve it over HTTPS with a valid certificate for `autoconfig.example.com` and
`autodiscover.example.com`.

## Defaults

Implicit TLS first, STARTTLS as fallback (RFC 8314): IMAP 993/143, POP3 995/110, SMTP 465/587.
Thunderbird gets them all, in that order; Outlook and Apple get the first of each. Login is the full
address with a plain password over TLS (Outlook `SPA` off). Everything is configurable, POP3 can be
disabled.

## Requirements

PHP 8.2+ with `dom` and `xmlwriter`; `intl` for internationalised domains, `openssl` to sign Apple
profiles. Apache with `mod_rewrite` (a `.htaccess` is included) or any server that sends every
request to `public/index.php`.

## Install

```bash
# Code and configuration outside the web root; only public/ is served.
git clone https://github.com/PlaneaSoluciones/ispconfig-mail-autoconfig.git
cd ispconfig-mail-autoconfig
cp config.sample.php config.php   # set provider name and mail servers
```

Point the document root at `public/`. On an **ISPConfig** website, where `web/` is the document
root and `private/` sits next to it:

```text
web/index.php                         <- public/index.php
web/.htaccess                         <- public/.htaccess
private/ispconfig-mail-autoconfig/src/
private/ispconfig-mail-autoconfig/config.php
```

Add `autodiscover.example.com` as an alias domain of the site, `ServerAlias autoconfig.*` to its
Apache directives and enable Let's Encrypt. Elsewhere,
set `MAIL_AUTOCONFIG_HOME` to the folder holding `src/` and `config.php`.

Check it:

```bash
curl "https://autoconfig.example.com/mail/config-v1.1.xml?emailaddress=user@customer.tld"
```

and, for Outlook, Microsoft's [Remote Connectivity Analyzer](https://testconnectivity.microsoft.com/).

## Development

```bash
composer install
composer check        # phpcs (PSR-12), phpstan (max), phpunit
php -S 127.0.0.1:8080 -t public public/index.php   # with a config.php in the root
```

## License

MIT. Made by [Planea Soluciones](https://planeasoluciones.com).
