<?php

declare(strict_types=1);

namespace App\Validation;

use App\Dns\DnsResolver;
use App\Storage\Store;

final class EmailValidator
{
    private const ROLE_ACCOUNTS = [
        'admin', 'administrator', 'info', 'support', 'sales', 'contact', 'help', 'hello',
        'office', 'billing', 'team', 'noreply', 'no-reply', 'postmaster', 'webmaster',
        'abuse', 'root', 'hostmaster', 'marketing', 'jobs', 'careers', 'press',
    ];

    private const FREE_PROVIDERS = [
        'gmail.com', 'googlemail.com', 'yahoo.com', 'ymail.com', 'outlook.com', 'hotmail.com',
        'live.com', 'msn.com', 'icloud.com', 'me.com', 'mac.com', 'aol.com', 'gmx.com',
        'mail.com', 'zoho.com', 'yandex.com', 'protonmail.com', 'proton.me', 'pm.me',
    ];

    private const POPULAR_DOMAINS = [
        'gmail.com', 'yahoo.com', 'outlook.com', 'hotmail.com', 'icloud.com', 'protonmail.com', 'aol.com',
    ];

    /** @var array<string, int> */
    private array $disposable;

    /**
     * @param list<string>|null $disposableDomains Overrides the bundled list (useful in tests).
     */
    public function __construct(
        private DnsResolver $dns,
        private ?Store $cache = null,
        ?array $disposableDomains = null,
        private int $mxCacheTtl = 21600,
    ) {
        $this->disposable = array_flip($disposableDomains ?? self::loadDisposableList());
    }

    /**
     * @return array{
     *   email: string, valid: bool, status: string, score: int, reason: ?string, suggestion: ?string,
     *   checks: array{syntax: bool, mx: ?bool, disposable: bool, role_account: bool, free_provider: bool}
     * }
     */
    public function validate(string $input): array
    {
        $email = trim($input);
        $result = [
            'email' => $email,
            'valid' => false,
            'status' => 'invalid',
            'score' => 0,
            'reason' => null,
            'suggestion' => null,
            'checks' => [
                'syntax' => false,
                'mx' => null,
                'disposable' => false,
                'role_account' => false,
                'free_provider' => false,
            ],
        ];

        if (!$this->hasValidSyntax($email)) {
            $result['reason'] = 'Invalid email syntax';

            return $result;
        }

        $result['checks']['syntax'] = true;

        $at = strrpos($email, '@');
        $local = strtolower(substr($email, 0, $at));
        $domain = strtolower(substr($email, $at + 1));

        $score = 100;
        $reasons = [];

        $result['checks']['mx'] = $this->hasMailServer($domain);

        if ($result['checks']['mx'] === false) {
            $result['score'] = 10;
            $result['reason'] = 'Domain cannot receive email';

            return $result;
        }

        if (isset($this->disposable[$domain])) {
            $result['checks']['disposable'] = true;
            $score -= 60;
            $reasons[] = 'Disposable email provider';
        }

        if (in_array($local, self::ROLE_ACCOUNTS, true)) {
            $result['checks']['role_account'] = true;
            $score -= 20;
            $reasons[] = 'Role-based address (not a personal inbox)';
        }

        $result['checks']['free_provider'] = in_array($domain, self::FREE_PROVIDERS, true);

        $fix = $this->suggestDomain($domain);
        if ($fix !== null) {
            $result['suggestion'] = substr($email, 0, $at + 1) . $fix;
            $score -= 30;
            $reasons[] = "Possible typo, did you mean {$fix}?";
        }

        $result['score'] = $score;
        $result['status'] = $score >= 80 ? 'valid' : ($score >= 40 ? 'risky' : 'invalid');
        $result['valid'] = $result['status'] === 'valid';
        $result['reason'] = $reasons ? implode('; ', $reasons) : null;

        return $result;
    }

    private function hasValidSyntax(string $email): bool
    {
        if ($email === '' || strlen($email) > 254 || substr_count($email, '@') !== 1) {
            return false;
        }

        [$local, $domain] = explode('@', $email);

        if ($local === '' || strlen($local) > 64 || !str_contains($domain, '.')) {
            return false;
        }

        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    private function hasMailServer(string $domain): bool
    {
        $key = 'mx:' . $domain;
        $cached = $this->cache?->get($key);

        if ($cached !== null) {
            return $cached === '1';
        }

        $ok = $this->dns->hasMailServer($domain);
        // Failures are cached for less time, in case the lookup was only a temporary error.
        $this->cache?->set($key, $ok ? '1' : '0', $ok ? $this->mxCacheTtl : 3600);

        return $ok;
    }

    private function suggestDomain(string $domain): ?string
    {
        if (in_array($domain, self::FREE_PROVIDERS, true) || strlen($domain) < 6) {
            return null;
        }

        $best = null;
        $bestDistance = 3;

        foreach (self::POPULAR_DOMAINS as $candidate) {
            $distance = levenshtein($domain, $candidate);
            if ($distance < $bestDistance) {
                $best = $candidate;
                $bestDistance = $distance;
            }
        }

        return $best;
    }

    /** @return list<string> */
    private static function loadDisposableList(): array
    {
        $lines = @file(__DIR__ . '/../../data/disposable-domains.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        $domains = [];

        foreach ($lines as $line) {
            $line = strtolower(trim($line));
            if ($line !== '' && $line[0] !== '#') {
                $domains[] = $line;
            }
        }

        return $domains;
    }
}
