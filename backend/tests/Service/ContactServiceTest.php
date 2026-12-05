<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Contact;
use App\Entity\Person;
use App\Exception\DomainValidationException;
use App\Service\ContactService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class ContactServiceTest extends TestCase
{
    public function testCreatePersistsAValidContact(): void
    {
        $person = $this->createPerson(5);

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

        $contact = $service->create($this->createPerson(5), ['date' => '2026-09-27']);

        $this->assertFalse($contact->getNeedsFollowUp());
        $this->assertNull($contact->getDescription());
    }

    public function testCreateRequiresAValidDate(): void
    {
        $service = new ContactService($this->createMock(EntityManagerInterface::class));

        $this->expectException(DomainValidationException::class);
        $this->expectExceptionMessage('A valid date (YYYY-MM-DD) is required.');

        $service->create($this->createPerson(5), ['date' => 'not-a-date']);
    }

    public function testCreateRejectsACalendarDateThatDoesNotExist(): void
    {
        $service = new ContactService($this->createMock(EntityManagerInterface::class));

        $this->expectException(DomainValidationException::class);
        $this->expectExceptionMessage('A valid date (YYYY-MM-DD) is required.');

        // PHP's parser would silently normalise this to 2027-03-03.
        $service->create($this->createPerson(5), ['date' => '2027-02-31']);
    }

    public function testUpdateModifiesSuppliedFields(): void
    {
        $contact = $this->createContact(8);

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

        $service->update($this->createContact(8), ['date' => 'nope']);
    }

    public function testUpdateCanClearFollowUpAndDescription(): void
    {
        $contact = $this->createContact(8);
        $contact->setNeedsFollowUp(true)->setDescription('Old');

        $service = new ContactService($this->createMock(EntityManagerInterface::class));

        $service->update($contact, ['needsFollowUp' => false, 'description' => '']);

        $this->assertFalse($contact->getNeedsFollowUp());
        $this->assertNull($contact->getDescription());
    }

    private function createPerson(int $id): Person
    {
        $person = new Person();
        $this->setId($person, $id);
        $person->setName('Jane Doe');

        return $person;
    }

    private function createContact(int $id): Contact
    {
        $contact = new Contact();
        $this->setId($contact, $id);
        $contact->setPerson($this->createPerson(5));
        $contact->setDate(new \DateTimeImmutable('2026-09-01'));

        return $contact;
    }

    private function setId(object $entity, int $id): void
    {
        $property = new ReflectionProperty($entity, 'id');
        $property->setValue($entity, $id);
    }
}
