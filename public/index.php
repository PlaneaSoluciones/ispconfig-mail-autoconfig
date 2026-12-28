<?php

declare(strict_types=1);

use MailAutoconfig\App;
use MailAutoconfig\Config;
use MailAutoconfig\MxResolver;
use MailAutoconfig\Response;

/*
 * Front controller. Looks for the code and the configuration outside the web root:
 *   - MAIL_AUTOCONFIG_HOME (environment): folder holding src/ and config.php
 *   - ../private/ispconfig-mail-autoconfig/ (ISPConfig site layout: web/ and private/ are siblings)
 *   - ../ (running straight from a checkout of the repository)
 */
$homes = array_filter([
    getenv('MAIL_AUTOCONFIG_HOME') ?: null,
    __DIR__ . '/../private/ispconfig-mail-autoconfig',
    __DIR__ . '/..',
]);
$home = null;
foreach ($homes as $candidate) {
    if (is_file($candidate . '/src/bootstrap.php')) {
        $home = $candidate;
        break;
    }
}
if ($home === null) {
    http_response_code(500);
    error_log('mail-autoconfig: src/bootstrap.php not found');
    exit;
}
require $home . '/src/bootstrap.php';

try {
    $config = Config::load($home . '/config.php');
} catch (Throwable $e) {
    error_log('mail-autoconfig: ' . $e->getMessage());
    Response::text(500, "Service not configured\n")->send();
    exit;
}

$app = new App($config, new MxResolver($config));
$method = is_string($_SERVER['REQUEST_METHOD'] ?? null) ? $_SERVER['REQUEST_METHOD'] : 'GET';
$body = $method === 'POST' ? (string) file_get_contents('php://input', false, null, 0, 16385) : '';
$host = strtolower((string) preg_replace('/:\d+$/', '', is_string($_SERVER['HTTP_HOST'] ?? null) ? $_SERVER['HTTP_HOST'] : ''));
$uri = is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '/';
$response = $app->handle($method, $uri, $_GET, $body, $host);
if ($method === 'HEAD') {
    $response = new Response($response->status, '', $response->headers);
}
$response->send();
