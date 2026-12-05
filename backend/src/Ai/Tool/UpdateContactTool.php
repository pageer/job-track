<?php

declare(strict_types=1);

namespace App\Ai\Tool;

use App\Entity\User;
use App\Enum\AiActionOperation;
use App\Repository\ContactRepository;
use App\Repository\PersonRepository;
use App\Service\ContactService;
use Doctrine\ORM\EntityManagerInterface;

final class UpdateContactTool implements Tool
{
    public function __construct(
        private ContactService $contactService,
        private PersonRepository $personRepository,
        private ContactRepository $contactRepository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function name(): string
    {
        return 'update_contact';
    }

    public function description(): string
    {
        return 'Update an existing contact. Only supplied fields change.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'personId' => ['type' => 'integer', 'minimum' => 1],
                'contactId' => ['type' => 'integer', 'minimum' => 1],
                'date' => ['type' => 'string', 'description' => 'New date (YYYY-MM-DD).'],
                'description' => ['type' => 'string'],
                'needsFollowUp' => ['type' => 'boolean'],
            ],
            'required' => ['personId', 'contactId'],
            'additionalProperties' => false,
        ];
    }

    public function __invoke(User $user, array $args): ToolResult
    {
        $personId = Arguments::requiredInt($args, 'personId');
        $person = $this->personRepository->findOneForUser((int) $user->getId(), $personId);
        if (null === $person) {
            throw new \InvalidArgumentException('Person not found.');
        }

        $contact = $this->contactRepository->findOneForPerson($personId, Arguments::requiredInt($args, 'contactId'));
        if (null === $contact) {
            throw new \InvalidArgumentException('Contact not found.');
        }

        $updates = Arguments::allowlist($args, ['date', 'description', 'needsFollowUp']);
        if ([] === $updates) {
            throw new \InvalidArgumentException('At least one field must be supplied.');
        }

        $changes = [];
        if (array_key_exists('date', $updates)) {
            $before = Dates::date($contact->getDate());
            $after = Arguments::requiredDate($updates, 'date')->format('Y-m-d');
            if ($before !== $after) {
                $changes[] = ['field' => 'date', 'before' => $before, 'after' => $after];
            }
        }
        if (array_key_exists('description', $updates)) {
            $before = $contact->getDescription();
            $after = Arguments::optionalString($updates, 'description');
            if ($before !== $after) {
                $changes[] = ['field' => 'description', 'before' => $before, 'after' => $after];
            }
        }
        if (array_key_exists('needsFollowUp', $updates)) {
            $before = $contact->getNeedsFollowUp();
            $after = Arguments::optionalBool($updates, 'needsFollowUp') ?? false;
            if ($before !== $after) {
                $changes[] = ['field' => 'needsFollowUp', 'before' => $before, 'after' => $after];
            }
        }

        $this->contactService->update($contact, $updates);
        $this->entityManager->flush();

        $summary = sprintf('Updated a contact with %s on %s', $person->getName(), Dates::date($contact->getDate()));

        return new ToolResult(
            ['contact' => Payloads::contact($contact)],
            [new ActionDraft($this->name(), AiActionOperation::Update, 'contact', $contact->getId(), $summary, $changes)],
        );
    }
}
