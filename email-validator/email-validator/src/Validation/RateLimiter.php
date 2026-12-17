<?php

declare(strict_types=1);

namespace App\Validation;

use App\Storage\Store;

final class RateLimiter
{
    public function __construct(private Store $store, private int $limit = 60, private int $window = 60)
    {
    }

    /** @return array{allowed: bool, limit: int, remaining: int, reset: int} */
    public function hit(string $identifier): array
    {
        $key = 'rl:' . $identifier;
        $count = $this->store->increment($key, $this->window);
        $reset = $this->store->ttl($key) ?: $this->window;

        return [
            'allowed' => $count <= $this->limit,
            'limit' => $this->limit,
            'remaining' => max(0, $this->limit - $count),
            'reset' => $reset,
        ];
    }
}
