<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Exception\DomainValidationException;
use App\Service\ContactService;
use App\Tests\EntityFactoryTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

final class ContactServiceTest extends TestCase
{
    use EntityFactoryTrait;

    public function testCreatePersistsAValidContact(): void
    {
        $person = $this->makePerson(5);

        $persisted = null;
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())
            ->method('persist')
            ->willReturnCallback(function (mixed $entity) use (&$persisted): void {
                $persisted = $entity;
            });

        $service = new ContactService($entityManager);

        $contact = $service->create($person, [
            'date' => '2026-09-27',
            'description' => '  Coffee chat  ',
            'needsFollowUp' => true,
        ]);

        $this->assertSame($contact, $persisted);
        $this->assertSame($person, $contact->getPerson());
        $this->assertSame('2026-09-27', $contact->getDate()?->format('Y-m-d'));
        $this->assertSame('  Coffee chat  ', $contact->getDescription());
        $this->assertTrue($contact->getNeedsFollowUp());
    }

    public function testCreateDefaultsToNoFollowUpAndNoDescription(): void
    {
        $service = new ContactService($this->createMock(EntityManagerInterface::class));

        $contact = $service->create($this->makePerson(5), ['date' => '2026-09-27']);

        $this->assertFalse($contact->getNeedsFollowUp());
        $this->assertNull($contact->getDescription());
    }

    public function testCreateRequiresAValidDate(): void
    {
        $service = new ContactService($this->createMock(EntityManagerInterface::class));

        $this->expectException(DomainValidationException::class);
        $this->expectExceptionMessage('A valid date (YYYY-MM-DD) is required.');

        $service->create($this->makePerson(5), ['date' => 'not-a-date']);
    }

    public function testCreateRejectsACalendarDateThatDoesNotExist(): void
    {
        $service = new ContactService($this->createMock(EntityManagerInterface::class));

        $this->expectException(DomainValidationException::class);
        $this->expectExceptionMessage('A valid date (YYYY-MM-DD) is required.');

        // PHP's parser would silently normalise this to 2027-03-03.
        $service->create($this->makePerson(5), ['date' => '2027-02-31']);
    }

    public function testUpdateModifiesSuppliedFields(): void
    {
        $contact = $this->makeContact(8, $this->makePerson(5), '2026-09-01');

        $service = new ContactService($this->createMock(EntityManagerInterface::class));

        $service->update($contact, [
            'date' => '2026-10-01',
            'description' => '  Sent resume  ',
            'needsFollowUp' => true,
        ]);

        $this->assertSame('2026-10-01', $contact->getDate()?->format('Y-m-d'));
        $this->assertSame('  Sent resume  ', $contact->getDescription());
        $this->assertTrue($contact->getNeedsFollowUp());
    }

    public function testUpdateRejectsAnInvalidDate(): void
    {
        $service = new ContactService($this->createMock(EntityManagerInterface::class));

        $this->expectException(DomainValidationException::class);
        $this->expectExceptionMessage('The date must be a valid date (YYYY-MM-DD).');

        $service->update($this->makeContact(8, $this->makePerson(5), '2026-09-01'), ['date' => 'nope']);
    }

    public function testUpdateCanClearFollowUpAndDescription(): void
    {
        $contact = $this->makeContact(8, $this->makePerson(5), '2026-09-01');
        $contact->setNeedsFollowUp(true)->setDescription('Old');

        $service = new ContactService($this->createMock(EntityManagerInterface::class));

        $service->update($contact, ['needsFollowUp' => false, 'description' => '']);

        $this->assertFalse($contact->getNeedsFollowUp());
        $this->assertNull($contact->getDescription());
    }
}
