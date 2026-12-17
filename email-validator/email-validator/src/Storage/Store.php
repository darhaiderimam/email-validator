<?php

declare(strict_types=1);

namespace App\Storage;

interface Store
{
    public function get(string $key): ?string;

    public function set(string $key, string $value, int $ttl): void;

    /** Increase a counter and return the new value. The TTL starts on the first increment. */
    public function increment(string $key, int $ttl): int;

    /** Seconds until the key expires (0 if missing). */
    public function ttl(string $key): int;
}
