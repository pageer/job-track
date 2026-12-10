<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\JobActivity;
use App\Entity\User;
use App\Exception\DomainValidationException;
use App\Service\IsoDate;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Creates and updates job activities, sharing the validation used by the HTTP
 * API and the AI tools.
 */
class JobActivityService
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
    public function create(User $user, array $data): JobActivity
    {
        $description = trim((string) ($data['description'] ?? ''));
        if ('' === $description) {
            throw new DomainValidationException('A description is required.');
        }

        $date = IsoDate::parse($data['date'] ?? null);
        if (null === $date) {
            throw new DomainValidationException('A valid date (YYYY-MM-DD) is required.');
        }

        $hoursSpent = self::validateHours($data['hoursSpent'] ?? null);

        $activity = new JobActivity();
        $activity->setUser($user);
        $activity->setDescription($description);
        $activity->setDetails(Text::nullableString($data['details'] ?? null));
        $activity->setDate($date);
        $activity->setHoursSpent($hoursSpent);

        $this->entityManager->persist($activity);

        return $activity;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws DomainValidationException
     */
    public function update(JobActivity $activity, array $data): JobActivity
    {
        if (array_key_exists('description', $data)) {
            $description = trim((string) $data['description']);
            if ('' === $description) {
                throw new DomainValidationException('A description is required.');
            }
            $activity->setDescription($description);
        }

        if (array_key_exists('date', $data)) {
            $date = IsoDate::parse($data['date']);
            if (null === $date) {
                throw new DomainValidationException('The date must be a valid date (YYYY-MM-DD).');
            }
            $activity->setDate($date);
        }

        if (array_key_exists('hoursSpent', $data)) {
            $activity->setHoursSpent(self::validateHours($data['hoursSpent']));
        }

        if (array_key_exists('details', $data)) {
            $activity->setDetails(Text::nullableString($data['details']));
        }

        return $activity;
    }

    private static function validateHours(mixed $hoursSpent): float
    {
        if (!is_numeric($hoursSpent) || (float) $hoursSpent <= 0 || (float) $hoursSpent > 24) {
            throw new DomainValidationException('Hours spent must be a number greater than 0 and at most 24.');
        }

        return (float) $hoursSpent;
    }
}
