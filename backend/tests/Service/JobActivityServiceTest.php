<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\User;
use App\Exception\DomainValidationException;
use App\Service\JobActivityService;
use App\Tests\EntityFactoryTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class JobActivityServiceTest extends TestCase
{
    use EntityFactoryTrait;

    private User $user;

    protected function setUp(): void
    {
        $this->user = $this->makeUser(1);
    }

    public function testCreatePersistsAValidActivity(): void
    {
        $persisted = null;
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())
            ->method('persist')
            ->willReturnCallback(function (mixed $entity) use (&$persisted): void {
                $persisted = $entity;
            });

        $service = new JobActivityService($entityManager);

        $activity = $service->create($this->user, [
            'description' => '  Phone screen  ',
            'date' => '2026-09-25',
            'hoursSpent' => '0.5',
            'details' => 'Went well.',
        ]);

        $this->assertSame($activity, $persisted);
        $this->assertSame($this->user, $activity->getUser());
        $this->assertSame('Phone screen', $activity->getDescription());
        $this->assertSame('2026-09-25', $activity->getDate()?->format('Y-m-d'));
        $this->assertSame(0.5, $activity->getHoursSpent());
        $this->assertSame('Went well.', $activity->getDetails());
    }

    public function testCreateRejectsABlankDescription(): void
    {
        $this->expectException(DomainValidationException::class);
        $this->expectExceptionMessage('A description is required.');

        (new JobActivityService($this->createMock(EntityManagerInterface::class)))
            ->create($this->user, ['description' => '', 'date' => '2026-09-25', 'hoursSpent' => 1]);
    }

    public function testCreateRequiresAValidDate(): void
    {
        $this->expectException(DomainValidationException::class);
        $this->expectExceptionMessage('A valid date (YYYY-MM-DD) is required.');

        (new JobActivityService($this->createMock(EntityManagerInterface::class)))
            ->create($this->user, ['description' => 'Networking', 'date' => 'yesterday', 'hoursSpent' => 1]);
    }

    public function testCreateRejectsACalendarDateThatDoesNotExist(): void
    {
        $this->expectException(DomainValidationException::class);
        $this->expectExceptionMessage('A valid date (YYYY-MM-DD) is required.');

        // PHP's parser would silently normalise this to 2027-03-03.
        (new JobActivityService($this->createMock(EntityManagerInterface::class)))
            ->create($this->user, ['description' => 'Networking', 'date' => '2027-02-31', 'hoursSpent' => 1]);
    }

    #[DataProvider('invalidHours')]
    public function testCreateRejectsInvalidHours(mixed $hoursSpent): void
    {
        $this->expectException(DomainValidationException::class);
        $this->expectExceptionMessage('Hours spent must be a number greater than 0 and at most 24.');

        (new JobActivityService($this->createMock(EntityManagerInterface::class)))
            ->create($this->user, ['description' => 'Networking', 'date' => '2026-09-25', 'hoursSpent' => $hoursSpent]);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidHours(): array
    {
        return [
            'zero' => [0],
            'negative' => [-1],
            'too large' => [25],
            'not numeric' => ['lots'],
            'missing' => [null],
        ];
    }

    public function testUpdateModifiesSuppliedFields(): void
    {
        $activity = $this->makeActivity(3, 'Old', '2026-09-20', hoursSpent: 1.0);

        $service = new JobActivityService($this->createMock(EntityManagerInterface::class));

        $service->update($activity, [
            'description' => 'New',
            'date' => '2026-10-01',
            'hoursSpent' => 3,
            'details' => null,
        ]);

        $this->assertSame('New', $activity->getDescription());
        $this->assertSame('2026-10-01', $activity->getDate()?->format('Y-m-d'));
        $this->assertSame(3.0, $activity->getHoursSpent());
        $this->assertNull($activity->getDetails());
    }

    public function testUpdateRejectsABlankDescription(): void
    {
        $this->expectException(DomainValidationException::class);
        $this->expectExceptionMessage('A description is required.');

        (new JobActivityService($this->createMock(EntityManagerInterface::class)))
            ->update($this->makeActivity(3, 'Old', '2026-09-20', hoursSpent: 1.0), ['description' => '  ']);
    }

    public function testUpdateRejectsAnInvalidDate(): void
    {
        $this->expectException(DomainValidationException::class);
        $this->expectExceptionMessage('The date must be a valid date (YYYY-MM-DD).');

        (new JobActivityService($this->createMock(EntityManagerInterface::class)))
            ->update($this->makeActivity(3, 'Old', '2026-09-20', hoursSpent: 1.0), ['date' => 'nope']);
    }

    public function testUpdateRejectsInvalidHours(): void
    {
        $this->expectException(DomainValidationException::class);
        $this->expectExceptionMessage('Hours spent must be a number greater than 0 and at most 24.');

        (new JobActivityService($this->createMock(EntityManagerInterface::class)))
            ->update($this->makeActivity(3, 'Old', '2026-09-20', hoursSpent: 1.0), ['hoursSpent' => -1]);
    }
}
