<?php

declare(strict_types=1);

namespace App\Ai\Tool;

use App\Entity\Company;
use App\Entity\Contact;
use App\Entity\Job;
use App\Entity\JobActivity;
use App\Entity\JobNote;
use App\Entity\Person;

/**
 * Hand-built result payloads. Keeping them here means tool output never
 * depends on (or accidentally widens) entity serialization groups.
 */
final class Payloads
{
    /**
     * @return array<string, mixed>
     */
    public static function personSummary(Person $person): array
    {
        return [
            'id' => $person->getId(),
            'name' => $person->getName(),
            'email' => $person->getEmail(),
            'companyName' => $person->getCompany()?->getName(),
            'lastContactDate' => Dates::date($person->getLastContact()?->getDate()),
            'needsFollowUp' => $person->getNeedsFollowUp(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function person(Person $person): array
    {
        return [
            'id' => $person->getId(),
            'name' => $person->getName(),
            'email' => $person->getEmail(),
            'linkedInUrl' => $person->getLinkedInUrl(),
            'notes' => $person->getNotes(),
            'companyId' => $person->getCompany()?->getId(),
            'companyName' => $person->getCompany()?->getName(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function contact(Contact $contact): array
    {
        return [
            'id' => $contact->getId(),
            'date' => Dates::date($contact->getDate()),
            'description' => $contact->getDescription(),
            'needsFollowUp' => $contact->getNeedsFollowUp(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function company(Company $company): array
    {
        return [
            'id' => $company->getId(),
            'name' => $company->getName(),
            'jobCount' => $company->getJobCount(),
            'personCount' => $company->getPeople()->count(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function job(Job $job): array
    {
        $application = $job->getApplication();

        return [
            'id' => $job->getId(),
            'title' => $job->getTitle(),
            'company' => $job->getCompany(),
            'status' => $job->getStatus()?->value,
            'jobSearchId' => $job->getJobSearchId(),
            'createdAt' => Dates::dateTime($job->getCreatedAt()),
            'application' => null === $application ? null : [
                'id' => $application->getId(),
                'actionDate' => Dates::date($application->getActionDate()),
                'notes' => $application->getNotes(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function jobNote(JobNote $note): array
    {
        return [
            'id' => $note->getId(),
            'jobId' => $note->getJob()?->getId(),
            'content' => $note->getContent(),
            'createdAt' => Dates::dateTime($note->getCreatedAt()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function activity(JobActivity $activity): array
    {
        return [
            'id' => $activity->getId(),
            'description' => $activity->getDescription(),
            'details' => $activity->getDetails(),
            'date' => Dates::date($activity->getDate()),
            'hoursSpent' => $activity->getHoursSpent(),
        ];
    }
}
