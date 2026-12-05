<?php

declare(strict_types=1);

namespace App\Ai\Tool;

use App\Entity\User;
use App\Enum\AiActionOperation;
use App\Repository\ContactRepository;
use App\Repository\PersonRepository;
use App\Service\ContactService;
use Doctrine\ORM\EntityManagerInterface;

final class CreateContactTool implements Tool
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
        return 'create_contact';
    }

    public function description(): string
    {
        return 'Record a contact (a call, email, meeting, etc.) with an existing person. The date it happened is required.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'personId' => ['type' => 'integer', 'minimum' => 1],
                'date' => ['type' => 'string', 'description' => 'Date the contact happened (YYYY-MM-DD).'],
                'description' => ['type' => 'string', 'description' => 'What happened.'],
                'needsFollowUp' => ['type' => 'boolean', 'default' => false],
            ],
            'required' => ['personId', 'date'],
            'additionalProperties' => false,
        ];
    }

    public function __invoke(User $user, array $args): ToolResult
    {
        $person = $this->personRepository->findOneForUser(
            (int) $user->getId(),
            Arguments::requiredInt($args, 'personId'),
        );
        if (null === $person) {
            throw new \InvalidArgumentException('Person not found.');
        }

        $date = Arguments::requiredDate($args, 'date');
        $description = Arguments::optionalString($args, 'description');
        $needsFollowUp = Arguments::optionalBool($args, 'needsFollowUp') ?? false;

        $existing = $this->contactRepository->findForPersonAndDate((int) $person->getId(), $date, $description);
        if (null !== $existing) {
            return new ToolResult([
                'contact' => Payloads::contact($existing),
                'alreadyExisted' => true,
            ]);
        }

        $contact = $this->contactService->create($person, [
            'date' => $date->format('Y-m-d'),
            'description' => $description,
            'needsFollowUp' => $needsFollowUp,
        ]);
        $this->entityManager->flush();

        $changes = [
            ['field' => 'date', 'before' => null, 'after' => $date->format('Y-m-d')],
            ['field' => 'description', 'before' => null, 'after' => $description],
        ];
        if ($needsFollowUp) {
            $changes[] = ['field' => 'needsFollowUp', 'before' => false, 'after' => true];
        }

        $summary = sprintf('Added a contact with %s on %s', $person->getName(), $date->format('Y-m-d'));

        return new ToolResult(
            ['contact' => Payloads::contact($contact)],
            [new ActionDraft($this->name(), AiActionOperation::Create, 'contact', $contact->getId(), $summary, $changes)],
        );
    }
}
