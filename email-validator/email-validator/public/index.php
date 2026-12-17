<?php

declare(strict_types=1);

use App\Dns\NativeDnsResolver;
use App\Http\Api;
use App\Storage\StoreFactory;
use App\Validation\EmailValidator;
use App\Validation\RateLimiter;

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

$store = StoreFactory::fromEnv();
$validator = new EmailValidator(new NativeDnsResolver(), $store);
$limiter = new RateLimiter(
    $store,
    (int) (getenv('RATE_LIMIT') ?: 60),
    (int) (getenv('RATE_WINDOW') ?: 60),
);

(new Api($validator, $limiter, $store, $root))->handle();
