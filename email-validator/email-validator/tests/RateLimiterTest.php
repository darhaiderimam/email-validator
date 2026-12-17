<?php

declare(strict_types=1);

namespace Tests;

use App\Storage\ArrayStore;
use App\Validation\RateLimiter;
use PHPUnit\Framework\TestCase;

final class RateLimiterTest extends TestCase
{
    public function testAllowsRequestsUpToTheLimitThenBlocks(): void
    {
        $limiter = new RateLimiter(new ArrayStore(), 3, 60);

        for ($i = 1; $i <= 3; $i++) {
            $hit = $limiter->hit('1.2.3.4');
            $this->assertTrue($hit['allowed']);
            $this->assertSame(3 - $i, $hit['remaining']);
        }

        $blocked = $limiter->hit('1.2.3.4');
        $this->assertFalse($blocked['allowed']);
        $this->assertSame(0, $blocked['remaining']);
        $this->assertGreaterThan(0, $blocked['reset']);
    }

    public function testClientsAreCountedSeparately(): void
    {
        $limiter = new RateLimiter(new ArrayStore(), 1, 60);

        $this->assertTrue($limiter->hit('1.1.1.1')['allowed']);
        $this->assertTrue($limiter->hit('2.2.2.2')['allowed']);
        $this->assertFalse($limiter->hit('1.1.1.1')['allowed']);
    }
}
