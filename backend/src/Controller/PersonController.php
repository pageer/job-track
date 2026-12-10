<?php

namespace App\Controller;

use App\Entity\Person;
use App\Entity\User;
use App\Exception\DomainValidationException;
use App\Repository\PersonRepository;
use App\Service\PersonService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/people', name: 'api_people_')]
class PersonController extends AbstractController
{
    public function __construct(
        private PersonRepository $personRepository,
        private PersonService $personService,
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();

        return $this->json($this->personRepository->findByUser($user->getId()), 200, [], ['groups' => ['person.list', 'contact.read']]);
    }

    #[Route('/{id}', name: 'show', methods: ['GET'])]
    public function show(int $id): JsonResponse
    {
        $person = $this->findOwnedPerson($id);
        if (null === $person) {
            return $this->json(['error' => 'Person not found.'], Response::HTTP_NOT_FOUND);
        }

        return $this->json($person, 200, [], ['groups' => ['person.read', 'contact.read']]);
    }

    #[Route('', name: 'create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        $data = $request->toArray();

        try {
            $person = $this->personService->create($user, $data);
        } catch (DomainValidationException $exception) {
            return $this->json(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->entityManager->flush();

        return $this->json($person, Response::HTTP_CREATED, [], ['groups' => ['person.list', 'contact.read']]);
    }

    #[Route('/{id}', name: 'update', methods: ['PATCH'])]
    public function update(int $id, Request $request): JsonResponse
    {
        $person = $this->findOwnedPerson($id);
        if (null === $person) {
            return $this->json(['error' => 'Person not found.'], Response::HTTP_NOT_FOUND);
        }

        /** @var User $user */
        $user = $this->getUser();
        $data = $request->toArray();

        try {
            $person = $this->personService->update($person, $user, $data);
        } catch (DomainValidationException $exception) {
            return $this->json(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->entityManager->flush();

        return $this->json($person, 200, [], ['groups' => ['person.read', 'contact.read']]);
    }

    #[Route('/{id}', name: 'delete', methods: ['DELETE'])]
    public function delete(int $id): JsonResponse
    {
        $person = $this->findOwnedPerson($id);
        if (null === $person) {
            return $this->json(['error' => 'Person not found.'], Response::HTTP_NOT_FOUND);
        }

        $this->entityManager->remove($person);
        $this->entityManager->flush();

        return $this->json(['success' => true]);
    }

    private function findOwnedPerson(int $id): ?Person
    {
        /** @var User $user */
        $user = $this->getUser();
        $person = $this->personRepository->find($id);

        return null !== $person && $person->getUser()?->getId() === $user->getId() ? $person : null;
    }
}
