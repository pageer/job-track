<?php

declare(strict_types=1);

namespace App\Controller;

use App\Ai\Tool\Dates;
use App\Entity\ApiToken;
use App\Entity\User;
use App\Exception\DomainValidationException;
use App\Repository\ApiTokenRepository;
use App\Service\ApiTokenService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Personal-access-token management for the MCP endpoint. Tokens are shown to
 * the user exactly once — in the response of create or regenerate — and the
 * list endpoint only ever returns the display prefix, never the plaintext or
 * the hash.
 */
#[Route('/api/tokens', name: 'api_tokens_')]
class ApiTokenController extends AbstractController
{
    public function __construct(
        private ApiTokenService $tokenService,
        private ApiTokenRepository $tokenRepository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Route('', name: 'list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();

        return $this->json(['tokens' => array_map(
            self::tokenPayload(...),
            $this->tokenRepository->findForUser($user),
        )]);
    }

    #[Route('', name: 'create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        $data = $request->toArray();

        $label = trim((string) ($data['label'] ?? ''));
        if ('' === $label || mb_strlen($label) > 64) {
            return $this->json(['error' => 'A label of 1-64 characters is required.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $expiresAt = ApiTokenService::parseExpiry($data['expiresAt'] ?? null);
        } catch (DomainValidationException $exception) {
            return $this->json(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $created = $this->tokenService->generate($user, $label, $expiresAt);

        return $this->json(
            [
                'token' => self::tokenPayload($created->token),
                'plaintext' => $created->plaintext,
                'notice' => 'Copy this token now. It is shown only once and cannot be recovered.',
            ],
            Response::HTTP_CREATED,
        );
    }

    #[Route('/{id}/regenerate', name: 'regenerate', methods: ['POST'])]
    public function regenerate(int $id, Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        $token = $this->tokenRepository->findOneForUser($user, $id);
        if (null === $token) {
            return $this->json(['error' => 'Token not found.'], Response::HTTP_NOT_FOUND);
        }

        $data = $request->toArray();

        try {
            $expiresAt = ApiTokenService::parseExpiry($data['expiresAt'] ?? null);
        } catch (DomainValidationException $exception) {
            return $this->json(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $regenerated = $this->tokenService->regenerate($token, $expiresAt);

        return $this->json([
            'token' => self::tokenPayload($regenerated->token),
            'plaintext' => $regenerated->plaintext,
            'notice' => 'Copy this token now. It is shown only once and cannot be recovered.',
        ]);
    }

    #[Route('/{id}', name: 'delete', methods: ['DELETE'])]
    public function delete(int $id): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        $token = $this->tokenRepository->findOneForUser($user, $id);
        if (null === $token) {
            return $this->json(['error' => 'Token not found.'], Response::HTTP_NOT_FOUND);
        }

        $this->entityManager->remove($token);
        $this->entityManager->flush();

        return $this->json(['success' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function tokenPayload(ApiToken $token): array
    {
        return [
            'id' => $token->getId(),
            'label' => $token->getLabel(),
            'prefix' => $token->getTokenPrefix(),
            'createdAt' => Dates::dateTime($token->getCreatedAt()),
            'lastUsedAt' => Dates::dateTime($token->getLastUsedAt()),
            'expiresAt' => Dates::dateTime($token->getExpiresAt()),
            'expired' => $token->isExpired(new \DateTimeImmutable()),
        ];
    }
}
