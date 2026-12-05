<?php

declare(strict_types=1);

namespace App\Ai\Tool;

use App\Entity\User;
use App\Enum\AiActionOperation;
use App\Repository\CompanyRepository;
use App\Repository\PersonRepository;
use App\Service\PersonService;
use Doctrine\ORM\EntityManagerInterface;

final class CreatePersonTool implements Tool
{
    public function __construct(
        private PersonService $personService,
        private PersonRepository $personRepository,
        private CompanyRepository $companyRepository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function name(): string
    {
        return 'create_person';
    }

    public function description(): string
    {
        return 'Create a person (a networking contact). If a company name is supplied it is linked, creating the company when needed.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'name' => ['type' => 'string', 'description' => 'Full name of the person.'],
                'email' => ['type' => 'string', 'description' => 'Optional email address.'],
                'linkedInUrl' => ['type' => 'string', 'description' => 'Optional LinkedIn profile URL.'],
                'notes' => ['type' => 'string', 'description' => 'Optional free-form notes.'],
                'companyName' => ['type' => 'string', 'description' => 'Optional company name; created if it does not exist.'],
            ],
            'required' => ['name'],
            'additionalProperties' => false,
        ];
    }

    public function __invoke(User $user, array $args): ToolResult
    {
        $name = Arguments::requiredString($args, 'name');
        $companyName = Arguments::optionalString($args, 'companyName');
        $userId = (int) $user->getId();

        $existingCompany = null === $companyName
            ? null
            : $this->companyRepository->findByNameForUser($companyName, $userId);

        // Only treat an existing person as a duplicate when the company is
        // known (or when no company was supplied at all).
        $existing = null;
        if (null === $companyName) {
            $existing = $this->personRepository->findByNameAndCompany($userId, $name, null);
        } elseif (null !== $existingCompany) {
            $existing = $this->personRepository->findByNameAndCompany($userId, $name, $existingCompany->getId());
        }

        if (null !== $existing) {
            return new ToolResult([
                'person' => Payloads::person($existing),
                'alreadyExisted' => true,
            ]);
        }

        $person = $this->personService->create($user, Arguments::allowlist($args, ['name', 'email', 'linkedInUrl', 'notes', 'companyName']));
        $this->entityManager->flush();

        $data = ['person' => Payloads::person($person)];
        if (null !== $companyName && null === $existingCompany) {
            $data['createdCompany'] = [
                'id' => $person->getCompany()?->getId(),
                'name' => $person->getCompany()?->getName(),
            ];
        }

        $changes = [];
        foreach (['name', 'email', 'linkedInUrl', 'notes'] as $field) {
            if (array_key_exists($field, $args)) {
                $changes[] = ['field' => $field, 'before' => null, 'after' => $args[$field]];
            }
        }
        if (null !== $companyName) {
            $changes[] = ['field' => 'companyName', 'before' => null, 'after' => $companyName];
        }

        $summary = 'Created person ' . $name . (null !== $companyName ? ' at ' . $companyName : '');

        return new ToolResult($data, [
            new ActionDraft($this->name(), AiActionOperation::Create, 'person', $person->getId(), $summary, $changes),
        ]);
    }
}
