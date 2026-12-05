<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Person;
use App\Entity\User;
use App\Exception\DomainValidationException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Creates and updates people, sharing the validation used by the HTTP API
 * and the AI tools.
 */
class PersonService
{
    public function __construct(
        private CompanyResolver $companyResolver,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws DomainValidationException
     */
    public function create(User $user, array $data): Person
    {
        $name = trim((string) ($data['name'] ?? ''));
        if ('' === $name) {
            throw new DomainValidationException('A name is required.');
        }

        $email = self::nullableString($data['email'] ?? null);
        if (null !== $email && false === filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new DomainValidationException('Please provide a valid email address.');
        }

        $resolution = $this->companyResolver->resolve($data, $user);
        if (null !== $resolution->error) {
            throw new DomainValidationException($resolution->error);
        }

        $person = new Person();
        $person->setUser($user);
        $person->setName($name);
        $person->setCompany($resolution->company);
        $person->setEmail($email);
        $person->setLinkedInUrl(self::nullableString($data['linkedInUrl'] ?? null));
        $person->setNotes(self::nullableString($data['notes'] ?? null));

        $this->entityManager->persist($person);

        return $person;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws DomainValidationException
     */
    public function update(Person $person, User $user, array $data): Person
    {
        if (array_key_exists('name', $data)) {
            $name = trim((string) $data['name']);
            if ('' === $name) {
                throw new DomainValidationException('A name is required.');
            }
            $person->setName($name);
        }

        if (array_key_exists('email', $data)) {
            $email = self::nullableString($data['email']);
            if (null !== $email && false === filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new DomainValidationException('Please provide a valid email address.');
            }
            $person->setEmail($email);
        }

        if (array_key_exists('linkedInUrl', $data)) {
            $person->setLinkedInUrl(self::nullableString($data['linkedInUrl']));
        }

        if (array_key_exists('notes', $data)) {
            $person->setNotes(self::nullableString($data['notes']));
        }

        if (array_key_exists('companyId', $data) || array_key_exists('companyName', $data)) {
            $resolution = $this->companyResolver->resolve($data, $user);
            if (null !== $resolution->error) {
                throw new DomainValidationException($resolution->error);
            }
            $person->setCompany($resolution->company);
        }

        return $person;
    }

    private static function nullableString(mixed $value): ?string
    {
        if (null === $value || '' === $value) {
            return null;
        }

        return (string) $value;
    }
}
