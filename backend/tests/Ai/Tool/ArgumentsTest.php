<?php

declare(strict_types=1);

namespace App\Tests\Ai\Tool;

use App\Ai\Tool\Arguments;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ArgumentsTest extends TestCase
{
    public function testRequiredStringAcceptsNumericInputAndRejectsABlankValue(): void
    {
        $this->assertSame('9', Arguments::requiredString(['name' => 9], 'name'));
        $this->assertSame('Jane', Arguments::requiredString(['name' => ' Jane '], 'name'));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The "name" argument is required.');

        Arguments::requiredString(['name' => '   '], 'name');
    }

    public function testOptionalStringNormalizesValuesAndRejectsNonScalars(): void
    {
        $this->assertNull(Arguments::optionalString(['name' => null], 'name'));
        $this->assertNull(Arguments::optionalString(['name' => '   '], 'name'));
        $this->assertSame('Jane', Arguments::optionalString(['name' => ' Jane '], 'name'));
        $this->assertSame('9', Arguments::optionalString(['name' => 9], 'name'));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The "name" argument must be a string.');

        Arguments::optionalString(['name' => []], 'name');
    }

    public function testRequiredIntAcceptsNumericStringsAndRejectsInvalidValues(): void
    {
        $this->assertSame(9, Arguments::requiredInt(['id' => '9'], 'id'));
        $this->assertSame(9, Arguments::requiredInt(['id' => 9], 'id'));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The "id" argument must be an integer.');

        Arguments::requiredInt(['id' => '9x'], 'id');
    }

    public function testOptionalIntHandlesMissingAndNumericValues(): void
    {
        $this->assertNull(Arguments::optionalInt([], 'id'));
        $this->assertNull(Arguments::optionalInt(['id' => null], 'id'));
        $this->assertSame(9, Arguments::optionalInt(['id' => 9], 'id'));
        $this->assertSame(9, Arguments::optionalInt(['id' => '9'], 'id'));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The "id" argument must be an integer.');

        Arguments::optionalInt(['id' => 9.5], 'id');
    }

    public function testOptionalBoolAcceptsBothValuesAndRejectsNonBooleans(): void
    {
        $this->assertNull(Arguments::optionalBool([], 'flag'));
        $this->assertNull(Arguments::optionalBool(['flag' => null], 'flag'));
        $this->assertTrue(Arguments::optionalBool(['flag' => true], 'flag'));
        $this->assertFalse(Arguments::optionalBool(['flag' => false], 'flag'));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The "flag" argument must be a boolean.');

        Arguments::optionalBool(['flag' => 'true'], 'flag');
    }

    #[DataProvider('limitBoundaries')]
    public function testLimitAcceptsBoundariesAndUsesTheDefault(mixed $input, int $expected): void
    {
        $args = null === $input ? [] : ['limit' => $input];
        $this->assertSame($expected, Arguments::limit($args));
    }

    /**
     * @return array<string, array{mixed, int}>
     */
    public static function limitBoundaries(): array
    {
        return [
            'minimum' => [1, 1],
            'maximum' => [50, 50],
            'numeric string' => ['10', 10],
            'default' => [null, 20],
        ];
    }

    public function testLimitRejectsValuesOutsideTheRange(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The "limit" argument must be between 1 and 50.');

        Arguments::limit(['limit' => 51]);
    }

    public function testAllowlistReturnsOnlyKnownKeys(): void
    {
        $this->assertSame(
            ['name' => 'Jane', 'notes' => null],
            Arguments::allowlist(['name' => 'Jane', 'notes' => null, 'secret' => 'x'], ['name', 'notes']),
        );
    }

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
