<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\WebUrl;
use PHPUnit\Framework\TestCase;

final class WebUrlTest extends TestCase
{
    public function testSanitizeAcceptsHttpAndHttps(): void
    {
        $this->assertSame('https://example.com/job', WebUrl::sanitize('https://example.com/job'));
        $this->assertSame('http://example.com/job', WebUrl::sanitize(' http://example.com/job '));
    }

    public function testSanitizeDropsDangerousAndUnusableSchemes(): void
    {
        $this->assertNull(WebUrl::sanitize('javascript:alert(1)'));
        $this->assertNull(WebUrl::sanitize('javascript://example.com/x'));
        $this->assertNull(WebUrl::sanitize('data:text/html,<script>'));
        $this->assertNull(WebUrl::sanitize('file:///etc/passwd'));
        $this->assertNull(WebUrl::sanitize('ftp://example.com/file'));
    }

    public function testSanitizeTreatsEmptyAsAbsent(): void
    {
        $this->assertNull(WebUrl::sanitize(null));
        $this->assertNull(WebUrl::sanitize(''));
        $this->assertNull(WebUrl::sanitize('   '));
        $this->assertNull(WebUrl::sanitize(42));
    }

    public function testRequireValidThrowsOnNonEmptyGarbage(): void
    {
        $this->expectException(\App\Exception\DomainValidationException::class);
        $this->expectExceptionMessage('The URL must start with http:// or https://.');

        WebUrl::requireValid('javascript:alert(1)');
    }

    public function testRequireValidAllowsEmptyAndClearsWhitespaceOnly(): void
    {
        $this->assertNull(WebUrl::requireValid(null));
        $this->assertNull(WebUrl::requireValid(''));
        $this->assertNull(WebUrl::requireValid('   '));
        $this->assertSame('https://example.com/x', WebUrl::requireValid(' https://example.com/x '));
    }
}
