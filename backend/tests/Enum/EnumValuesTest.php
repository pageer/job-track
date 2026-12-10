<?php

declare(strict_types=1);

namespace App\Tests\Enum;

use App\Enum\CoverLetterKind;
use App\Enum\ResumeKind;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class EnumValuesTest extends TestCase
{
    /**
     * @param list<string> $expected
     */
    #[TestWith([CoverLetterKind::class, ['text', 'link']])]
    #[TestWith([ResumeKind::class, ['file', 'link']])]
    public function testValuesReturnsTheStoredCaseValues(string $enum, array $expected): void
    {
        $this->assertSame($expected, $enum::values());
    }
}
