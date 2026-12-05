<?php

declare(strict_types=1);

namespace App\Ai\Tool;

use App\Entity\Contact;
use App\Entity\User;
use App\Repository\PersonRepository;

final class GetPersonTool implements Tool
{
    public function __construct(
        private PersonRepository $personRepository,
    ) {
    }

    public function name(): string
    {
        return 'get_person';
    }

    public function description(): string
    {
        return 'Load one person and their most recent contacts.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'personId' => ['type' => 'integer', 'minimum' => 1],
                'contactLimit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 20],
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

        $limit = max(1, min(50, Arguments::optionalInt($args, 'contactLimit') ?? 20));

        // The Doctrine mapping orders contacts by date, but the collection is
        // not re-sorted in memory; sort here so the "most recent" contract holds.
        $contacts = $person->getContacts()->toArray();
        usort(
            $contacts,
            static fn (Contact $left, Contact $right): int => [$right->getDate(), $right->getId()]
                <=> [$left->getDate(), $left->getId()],
        );

        return new ToolResult([
            'person' => Payloads::person($person),
            'contacts' => array_map(Payloads::contact(...), array_slice($contacts, 0, $limit)),
        ]);
    }
}
