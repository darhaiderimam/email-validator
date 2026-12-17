<?php

declare(strict_types=1);

namespace App\Storage;

/** In-memory store. Used in tests and as a fallback when Redis is unavailable. */
final class ArrayStore implements Store
{
    /** @var array<string, array{0: string|int, 1: int}> */
    private array $data = [];

    public function get(string $key): ?string
    {
        $this->purge($key);

        return isset($this->data[$key]) ? (string) $this->data[$key][0] : null;
    }

    public function set(string $key, string $value, int $ttl): void
    {
        $this->data[$key] = [$value, time() + $ttl];
    }

    public function increment(string $key, int $ttl): int
    {
        $this->purge($key);

        if (!isset($this->data[$key])) {
            $this->data[$key] = [0, time() + $ttl];
        }

        $this->data[$key][0] = (int) $this->data[$key][0] + 1;

        return (int) $this->data[$key][0];
    }

    public function ttl(string $key): int
    {
        $this->purge($key);

        return isset($this->data[$key]) ? max(0, $this->data[$key][1] - time()) : 0;
    }

    private function purge(string $key): void
    {
        if (isset($this->data[$key]) && $this->data[$key][1] <= time()) {
            unset($this->data[$key]);
        }
    }
}
