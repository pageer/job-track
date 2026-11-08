<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Contact;
use App\Entity\Person;
use App\Exception\DomainValidationException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Creates and updates contacts, sharing the validation used by the HTTP API
 * and the AI tools.
 */
class ContactService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws DomainValidationException
     */
    public function create(Person $person, array $data): Contact
    {
        $date = self::parseDate($data['date'] ?? null);
        if (null === $date) {
            throw new DomainValidationException('A valid date (YYYY-MM-DD) is required.');
        }

        $contact = new Contact();
        $contact->setPerson($person);
        $contact->setDate($date);
        $contact->setDescription(self::nullableString($data['description'] ?? null));
        $contact->setNeedsFollowUp(true === ($data['needsFollowUp'] ?? false));

        $this->entityManager->persist($contact);

        return $contact;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws DomainValidationException
     */
    public function update(Contact $contact, array $data): Contact
    {
        if (array_key_exists('date', $data)) {
            $date = self::parseDate($data['date']);
            if (null === $date) {
                throw new DomainValidationException('The date must be a valid date (YYYY-MM-DD).');
            }
            $contact->setDate($date);
        }

        if (array_key_exists('description', $data)) {
            $contact->setDescription(self::nullableString($data['description']));
        }

        if (array_key_exists('needsFollowUp', $data)) {
            $contact->setNeedsFollowUp(true === $data['needsFollowUp']);
        }

        return $contact;
    }

    private static function parseDate(mixed $value): ?\DateTimeImmutable
    {
        if (null === $value || '' === $value || !is_string($value)) {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return false === $date ? null : $date;
    }

    private static function nullableString(mixed $value): ?string
    {
        if (null === $value || '' === $value) {
            return null;
        }

        return (string) $value;
    }
}
