<?php

declare(strict_types=1);

namespace App\Ai\Tool;

use App\Entity\User;
use App\Enum\AiActionOperation;
use App\Repository\PersonRepository;
use App\Service\PersonService;
use Doctrine\ORM\EntityManagerInterface;

final class UpdatePersonTool implements Tool
{
    public function __construct(
        private PersonService $personService,
        private PersonRepository $personRepository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function name(): string
    {
        return 'update_person';
    }

    public function description(): string
    {
        return 'Update an existing person. Only supplied fields change; an empty companyName clears the company.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'personId' => ['type' => 'integer', 'minimum' => 1],
                'name' => ['type' => 'string'],
                'email' => ['type' => 'string'],
                'linkedInUrl' => ['type' => 'string'],
                'notes' => ['type' => 'string'],
                'companyName' => ['type' => 'string', 'description' => 'New company name; use an empty string to clear it.'],
            ],
            'required' => ['personId'],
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

        $updates = Arguments::allowlist($args, ['name', 'email', 'linkedInUrl', 'notes', 'companyName']);
        if ([] === $updates) {
            throw new \InvalidArgumentException('At least one field must be supplied.');
        }

        $changes = [];
        foreach (['name', 'email', 'linkedInUrl', 'notes'] as $field) {
            if (array_key_exists($field, $updates)) {
                $before = match ($field) {
                    'name' => $person->getName(),
                    'email' => $person->getEmail(),
                    'linkedInUrl' => $person->getLinkedInUrl(),
                    default => $person->getNotes(),
                };
                $after = Arguments::optionalString($updates, $field);
                if ($before !== $after) {
                    $changes[] = ['field' => $field, 'before' => $before, 'after' => $after];
                }
            }
        }

        if (array_key_exists('companyName', $updates)) {
            $before = $person->getCompany()?->getName();
            $after = Arguments::optionalString($updates, 'companyName');
            if ($before !== $after) {
                $changes[] = ['field' => 'companyName', 'before' => $before, 'after' => $after];
            }
        }

        $this->personService->update($person, $user, $updates);
        $this->entityManager->flush();

        return new ToolResult(
            ['person' => Payloads::person($person)],
            [new ActionDraft($this->name(), AiActionOperation::Update, 'person', $person->getId(), 'Updated person ' . $person->getName(), $changes)],
        );
    }
}
