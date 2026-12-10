<?php

namespace App\Controller;

use App\Entity\JobActivity;
use App\Entity\User;
use App\Exception\DomainValidationException;
use App\Repository\JobActivityRepository;
use App\Service\JobActivityService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/job-activities', name: 'api_job_activities_')]
class JobActivityController extends AbstractController
{
    public function __construct(
        private JobActivityRepository $jobActivityRepository,
        private JobActivityService $jobActivityService,
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();

        return $this->json($this->jobActivityRepository->findByUser($user->getId()), 200, [], ['groups' => ['jobActivity.read']]);
    }

    #[Route('', name: 'create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();

        try {
            $activity = $this->jobActivityService->create($user, $request->toArray());
        } catch (DomainValidationException $exception) {
            return $this->json(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->entityManager->flush();

        return $this->json($activity, Response::HTTP_CREATED, [], ['groups' => ['jobActivity.read']]);
    }

    #[Route('/{id}', name: 'show', methods: ['GET'])]
    public function show(int $id): JsonResponse
    {
        $activity = $this->findOwnedActivity($id);
        if (null === $activity) {
            return $this->json(['error' => 'Job activity not found.'], Response::HTTP_NOT_FOUND);
        }

        return $this->json($activity, 200, [], ['groups' => ['jobActivity.read']]);
    }

    #[Route('/{id}', name: 'update', methods: ['PATCH'])]
    public function update(int $id, Request $request): JsonResponse
    {
        $activity = $this->findOwnedActivity($id);
        if (null === $activity) {
            return $this->json(['error' => 'Job activity not found.'], Response::HTTP_NOT_FOUND);
        }

        try {
            $activity = $this->jobActivityService->update($activity, $request->toArray());
        } catch (DomainValidationException $exception) {
            return $this->json(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->entityManager->flush();

        return $this->json($activity, 200, [], ['groups' => ['jobActivity.read']]);
    }

    #[Route('/{id}', name: 'delete', methods: ['DELETE'])]
    public function delete(int $id): JsonResponse
    {
        $activity = $this->findOwnedActivity($id);
        if (null === $activity) {
            return $this->json(['error' => 'Job activity not found.'], Response::HTTP_NOT_FOUND);
        }

        $this->entityManager->remove($activity);
        $this->entityManager->flush();

        return $this->json(['success' => true]);
    }

    private function findOwnedActivity(int $id): ?JobActivity
    {
        /** @var User $user */
        $user = $this->getUser();
        $activity = $this->jobActivityRepository->find($id);

        return null !== $activity && $activity->getUser()?->getId() === $user->getId() ? $activity : null;
    }
}
