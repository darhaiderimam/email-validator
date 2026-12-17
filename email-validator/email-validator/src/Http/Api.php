<?php

declare(strict_types=1);

namespace App\Http;

use App\Storage\RedisStore;
use App\Storage\Store;
use App\Validation\EmailValidator;
use App\Validation\RateLimiter;

final class Api
{
    private const MAX_BULK = 25;

    public function __construct(
        private EmailValidator $validator,
        private RateLimiter $limiter,
        private Store $store,
        private string $root,
    ) {
    }

    public function handle(): void
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $path = rtrim((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/') ?: '/';

        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type');

        if ($method === 'OPTIONS') {
            http_response_code(204);

            return;
        }

        match ("$method $path") {
            'GET /' => $this->file('public/app.html', 'text/html; charset=utf-8'),
            'GET /openapi.yaml' => $this->file('openapi.yaml', 'application/yaml'),
            'GET /api/health' => $this->json(200, [
                'status' => 'ok',
                'cache' => $this->store instanceof RedisStore ? 'redis' : 'memory',
            ]),
            'GET /api/validate' => $this->limited(fn () => $this->single((string) ($_GET['email'] ?? ''))),
            'POST /api/validate' => $this->limited(fn () => $this->single($this->body()['email'] ?? null)),
            'POST /api/validate/bulk' => $this->limited(fn () => $this->bulk($this->body()['emails'] ?? null)),
            default => $this->json(404, ['error' => 'Not found']),
        };
    }

    private function limited(callable $action): void
    {
        $rate = $this->limiter->hit($_SERVER['REMOTE_ADDR'] ?? 'unknown');

        header('X-RateLimit-Limit: ' . $rate['limit']);
        header('X-RateLimit-Remaining: ' . $rate['remaining']);

        if (!$rate['allowed']) {
            header('Retry-After: ' . $rate['reset']);
            $this->json(429, ['error' => 'Rate limit exceeded', 'retry_after' => $rate['reset']]);

            return;
        }

        $action();
    }

    private function single(mixed $email): void
    {
        if (!is_string($email) || $email === '' || strlen($email) > 320) {
            $this->json(422, ['error' => 'Provide an "email" value (string, up to 320 characters).']);

            return;
        }

        $this->json(200, $this->validator->validate($email));
    }

    private function bulk(mixed $emails): void
    {
        if (!is_array($emails) || $emails === [] || count($emails) > self::MAX_BULK) {
            $this->json(422, ['error' => 'Provide an "emails" array with 1 to ' . self::MAX_BULK . ' items.']);

            return;
        }

        $results = [];
        foreach ($emails as $email) {
            $results[] = $this->validator->validate(is_string($email) ? substr($email, 0, 320) : '');
        }

        $this->json(200, ['count' => count($results), 'results' => $results]);
    }

    /** @return array<string, mixed> */
    private function body(): array
    {
        $data = json_decode((string) file_get_contents('php://input'), true);

        return is_array($data) ? $data : [];
    }

    /** @param array<string, mixed> $data */
    private function json(int $status, array $data): void
    {
        http_response_code($status);
        header('Content-Type: application/json');
        echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function file(string $relative, string $type): void
    {
        $path = $this->root . '/' . $relative;

        if (!is_file($path)) {
            $this->json(404, ['error' => 'Not found']);

            return;
        }

        header('Content-Type: ' . $type);
        readfile($path);
    }
}
