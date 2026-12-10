<?php

namespace App\Controller;

use App\Entity\Contact;
use App\Entity\Person;
use App\Entity\User;
use App\Exception\DomainValidationException;
use App\Repository\ContactRepository;
use App\Repository\PersonRepository;
use App\Service\ContactService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class ContactController extends AbstractController
{
    public function __construct(
        private ContactRepository $contactRepository,
        private PersonRepository $personRepository,
        private ContactService $contactService,
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Route('/api/people/{personId}/contacts', name: 'api_contacts_index', methods: ['GET'])]
    public function index(int $personId): JsonResponse
    {
        $person = $this->findOwnedPerson($personId);
        if (null === $person) {
            return $this->json(['error' => 'Person not found.'], Response::HTTP_NOT_FOUND);
        }

        return $this->json($person->getContacts(), 200, [], ['groups' => ['contact.read']]);
    }

    #[Route('/api/people/{personId}/contacts', name: 'api_contacts_create', methods: ['POST'])]
    public function create(int $personId, Request $request): JsonResponse
    {
        $person = $this->findOwnedPerson($personId);
        if (null === $person) {
            return $this->json(['error' => 'Person not found.'], Response::HTTP_NOT_FOUND);
        }

        try {
            $contact = $this->contactService->create($person, $request->toArray());
        } catch (DomainValidationException $exception) {
            return $this->json(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->entityManager->flush();

        return $this->json($contact, Response::HTTP_CREATED, [], ['groups' => ['contact.read']]);
    }

    #[Route('/api/people/{personId}/contacts/{id}', name: 'api_contacts_update', methods: ['PATCH'])]
    public function update(int $personId, int $id, Request $request): JsonResponse
    {
        $contact = $this->findOwnedContact($personId, $id);
        if (null === $contact) {
            return $this->json(['error' => 'Contact not found.'], Response::HTTP_NOT_FOUND);
        }

        try {
            $contact = $this->contactService->update($contact, $request->toArray());
        } catch (DomainValidationException $exception) {
            return $this->json(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->entityManager->flush();

        return $this->json($contact, 200, [], ['groups' => ['contact.read']]);
    }

    #[Route('/api/people/{personId}/contacts/{id}', name: 'api_contacts_delete', methods: ['DELETE'])]
    public function delete(int $personId, int $id): JsonResponse
    {
        $contact = $this->findOwnedContact($personId, $id);
        if (null === $contact) {
            return $this->json(['error' => 'Contact not found.'], Response::HTTP_NOT_FOUND);
        }

        $this->entityManager->remove($contact);
        $this->entityManager->flush();

        return $this->json(['success' => true]);
    }

    private function findOwnedPerson(int $personId): ?Person
    {
        /** @var User $user */
        $user = $this->getUser();
        $person = $this->personRepository->find($personId);

        return null !== $person && $person->getUser()?->getId() === $user->getId() ? $person : null;
    }

    private function findOwnedContact(int $personId, int $id): ?Contact
    {
        /** @var User $user */
        $user = $this->getUser();
        $contact = $this->contactRepository->find($id);

        return null !== $contact
            && $contact->getPerson()?->getId() === $personId
            && $contact->getPerson()?->getUser()?->getId() === $user->getId()
            ? $contact
            : null;
    }
}
