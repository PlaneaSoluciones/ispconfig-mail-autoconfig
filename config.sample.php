<?php

// Copy to config.php next to src/ (outside the web root) and adapt.

return [
    // Shown by the mail clients while they set up the account.
    'provider' => [
        'id' => 'example.com',          // Your own domain: identifies you as the provider
        'name' => 'Example Hosting',
        'short_name' => 'Example',      // Optional
    ],

    // Mail servers, by the hostname clients must connect to (it must match their TLS certificate).
    // A domain is served by the server its MX points to: by name, or by IP when the MX is a name of
    // the customer (mail.customer.tld) pointing at the server. 'ips' is optional: without it the
    // hostname is resolved on each request. Domains whose MX points elsewhere get a 404.
    'servers' => [
        'mail1.example.com' => ['ips' => ['192.0.2.10', '2001:db8::10']],
        'mail2.example.com' => ['ips' => ['192.0.2.20']],
    ],

    // Optional. Endpoints per protocol, preferred first (these are the defaults). Thunderbird lists
    // them all; Outlook and Apple take only the first one. An empty list disables the protocol.
    // 'protocols' => [
    //     'imap' => [['port' => 993, 'socket' => 'SSL'], ['port' => 143, 'socket' => 'STARTTLS']],
    //     'pop3' => [['port' => 995, 'socket' => 'SSL'], ['port' => 110, 'socket' => 'STARTTLS']],
    //     'smtp' => [['port' => 465, 'socket' => 'SSL'], ['port' => 587, 'socket' => 'STARTTLS']],
    // ],

    // Optional. Where Autodiscover v2 (JSON) sends Outlook. Default: the host of the request.
    // 'autodiscover_url' => 'https://autodiscover.example.com/autodiscover/autodiscover.xml',

    // Apple configuration profiles at /email.mobileconfig?email=...
    'mobileconfig' => [
        'enabled' => true,
        // 'identifier' => 'com.example.autoconfig',   // Default: reversed provider id + .autoconfig
        // Optional signature, so devices show the profile as verified. The web server user must be
        // able to read these files: do not point at keys only root can read.
        // 'sign_cert' => '/path/to/cert.pem',
        // 'sign_key' => '/path/to/privkey.pem',
        // 'sign_chain' => '/path/to/chain.pem',
    ],
];
