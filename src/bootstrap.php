<?php

declare(strict_types=1);

// No Composer at runtime: the service is a handful of classes loaded in order.
foreach (['Config', 'EmailAddress', 'MxResolver', 'Response', 'Renderer', 'ProfileSigner', 'App'] as $class) {
    require_once __DIR__ . '/' . $class . '.php';
}
