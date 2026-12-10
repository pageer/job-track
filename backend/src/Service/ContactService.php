<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Contact;
use App\Entity\Person;
use App\Exception\DomainValidationException;
use App\Service\IsoDate;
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
        $date = IsoDate::parse($data['date'] ?? null);
        if (null === $date) {
            throw new DomainValidationException('A valid date (YYYY-MM-DD) is required.');
        }

        $contact = new Contact();
        $contact->setPerson($person);
        $contact->setDate($date);
        $contact->setDescription(Text::nullableString($data['description'] ?? null));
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
            $date = IsoDate::parse($data['date']);
            if (null === $date) {
                throw new DomainValidationException('The date must be a valid date (YYYY-MM-DD).');
            }
            $contact->setDate($date);
        }

        if (array_key_exists('description', $data)) {
            $contact->setDescription(Text::nullableString($data['description']));
        }

        if (array_key_exists('needsFollowUp', $data)) {
            $contact->setNeedsFollowUp(true === $data['needsFollowUp']);
        }

        return $contact;
    }
}
