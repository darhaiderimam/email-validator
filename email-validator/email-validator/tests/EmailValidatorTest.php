<?php

declare(strict_types=1);

namespace Tests;

use App\Dns\DnsResolver;
use App\Storage\ArrayStore;
use App\Validation\EmailValidator;
use PHPUnit\Framework\TestCase;

final class FakeDns implements DnsResolver
{
    public int $lookups = 0;

    public function __construct(private bool $answer = true)
    {
    }

    public function hasMailServer(string $domain): bool
    {
        $this->lookups++;

        return $this->answer;
    }
}

final class EmailValidatorTest extends TestCase
{
    private function validator(bool $mx = true, ?ArrayStore $cache = null): EmailValidator
    {
        return new EmailValidator(new FakeDns($mx), $cache, ['mailinator.com', 'yopmail.com']);
    }

    public function testValidAddressIsAccepted(): void
    {
        $result = $this->validator()->validate('jane.doe@example.com');

        $this->assertTrue($result['valid']);
        $this->assertSame('valid', $result['status']);
        $this->assertSame(100, $result['score']);
        $this->assertNull($result['reason']);
    }

    public function testInvalidSyntaxIsRejected(): void
    {
        foreach (['', 'plainaddress', 'missing@tld', '@no-local.com', 'two@@example.com', 'spaces in@example.com'] as $bad) {
            $result = $this->validator()->validate($bad);

            $this->assertSame('invalid', $result['status'], "Expected '$bad' to be invalid");
            $this->assertFalse($result['checks']['syntax']);
            $this->assertSame(0, $result['score']);
        }
    }

    public function testTooLongAddressIsRejected(): void
    {
        $long = str_repeat('a', 65) . '@example.com';

        $this->assertSame('invalid', $this->validator()->validate($long)['status']);
    }

    public function testDomainWithoutMailServerIsInvalid(): void
    {
        $result = $this->validator(false)->validate('user@no-mail-here.test');

        $this->assertSame('invalid', $result['status']);
        $this->assertFalse($result['checks']['mx']);
        $this->assertSame('Domain cannot receive email', $result['reason']);
    }

    public function testDisposableProviderIsRisky(): void
    {
        $result = $this->validator()->validate('someone@Mailinator.com');

        $this->assertTrue($result['checks']['disposable']);
        $this->assertSame('risky', $result['status']);
        $this->assertFalse($result['valid']);
        $this->assertSame(40, $result['score']);
    }

    public function testRoleAccountIsFlagged(): void
    {
        $result = $this->validator()->validate('support@example.com');

        $this->assertTrue($result['checks']['role_account']);
        $this->assertSame('valid', $result['status']);
        $this->assertSame(80, $result['score']);
    }

    public function testTypoInPopularDomainGetsSuggestion(): void
    {
        $result = $this->validator()->validate('sam@gmial.com');

        $this->assertSame('sam@gmail.com', $result['suggestion']);
        $this->assertSame('risky', $result['status']);
    }

    public function testRealFreeProvidersAreNotFlaggedAsTypos(): void
    {
        $result = $this->validator()->validate('sam@ymail.com');

        $this->assertNull($result['suggestion']);
        $this->assertTrue($result['checks']['free_provider']);
        $this->assertSame('valid', $result['status']);
    }

    public function testMxResultIsCached(): void
    {
        $dns = new FakeDns(true);
        $validator = new EmailValidator($dns, new ArrayStore(), []);

        $validator->validate('a@example.org');
        $validator->validate('b@example.org');

        $this->assertSame(1, $dns->lookups);
    }
}
