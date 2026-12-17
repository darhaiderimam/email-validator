<?php

declare(strict_types=1);

namespace App\Storage;

use Predis\Client;

final class StoreFactory
{
    /** Redis when REDIS_HOST is set and reachable, otherwise an in-memory store. */
    public static function fromEnv(): Store
    {
        $host = getenv('REDIS_HOST');

        if ($host && class_exists(Client::class)) {
            try {
                $client = new Client([
                    'scheme' => 'tcp',
                    'host' => $host,
                    'port' => (int) (getenv('REDIS_PORT') ?: 6379),
                    'timeout' => 1.0,
                ]);
                $client->ping();

                return new RedisStore($client);
            } catch (\Throwable) {
                // fall through to the in-memory store
            }
        }

        return new ArrayStore();
    }
}
