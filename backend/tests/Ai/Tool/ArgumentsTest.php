<?php

declare(strict_types=1);

namespace App\Tests\Ai\Tool;

use App\Ai\Tool\Arguments;
use PHPUnit\Framework\TestCase;

final class ArgumentsTest extends TestCase
{
    public function testOptionalDateParsesAWellFormedDate(): void
    {
        $date = Arguments::optionalDate(['from' => '2026-03-14'], 'from');

        $this->assertNotNull($date);
        $this->assertSame('2026-03-14', $date->format('Y-m-d'));
    }

    public function testOptionalDateTreatsMissingAndEmptyAsAbsent(): void
    {
        $this->assertNull(Arguments::optionalDate([], 'from'));
        $this->assertNull(Arguments::optionalDate(['from' => null], 'from'));
        $this->assertNull(Arguments::optionalDate(['from' => ''], 'from'));
    }

    public function testOptionalDateRejectsNonStringValues(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('must be a date');

        Arguments::optionalDate(['from' => 42], 'from');
    }

    public function testOptionalDateRejectsMalformedValues(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('must be a date');

        Arguments::optionalDate(['from' => '14/03/2026'], 'from');
    }

    public function testOptionalDateRejectsCalendarDatesThatDoNotExist(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('must be a date');

        // PHP's parser would silently normalise this to 2027-03-03.
        Arguments::optionalDate(['from' => '2027-02-31'], 'from');
    }

    public function testRequiredDateRejectsAMissingValue(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('must be a date');

        Arguments::requiredDate([], 'date');
    }
}
