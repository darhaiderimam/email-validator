<?php

declare(strict_types=1);

namespace App\Storage;

use Predis\Client;

final class RedisStore implements Store
{
    public function __construct(private Client $client, private string $prefix = 'ev:')
    {
    }

    public function get(string $key): ?string
    {
        $value = $this->client->get($this->prefix . $key);

        return $value === null ? null : (string) $value;
    }

    public function set(string $key, string $value, int $ttl): void
    {
        $this->client->setex($this->prefix . $key, $ttl, $value);
    }

    public function increment(string $key, int $ttl): int
    {
        $key = $this->prefix . $key;
        $count = (int) $this->client->incr($key);

        if ($count === 1) {
            $this->client->expire($key, $ttl);
        }

        return $count;
    }

    public function ttl(string $key): int
    {
        return max(0, (int) $this->client->ttl($this->prefix . $key));
    }
}
