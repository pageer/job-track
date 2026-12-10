<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Controller\ApiTokenController;
use App\Entity\ApiToken;
use App\Repository\ApiTokenRepository;
use App\Service\ApiTokenService;
use App\Service\ApiTokenWithSecret;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Component\HttpFoundation\Response;

final class ApiTokenControllerTest extends ControllerTestCase
{
    private ApiTokenService&MockObject $tokenService;

    private ApiTokenRepository&MockObject $tokenRepository;

    private EntityManagerInterface&MockObject $entityManager;

    private ApiTokenController $controller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tokenService = $this->createMock(ApiTokenService::class);
        $this->tokenRepository = $this->createMock(ApiTokenRepository::class);
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->controller = new ApiTokenController(
            $this->tokenService,
            $this->tokenRepository,
            $this->entityManager,
        );
        $this->bindController($this->controller);
    }

    public function testListReturnsPrefixesOnlyNeverSecrets(): void
    {
        $token = $this->token();
        $this->tokenRepository->method('findForUser')->willReturn([$token]);

        $response = $this->controller->list();

        $this->assertSame(Response::HTTP_OK, $response->getStatusCode());
        $data = $this->decodeJson($response);
        $this->assertCount(1, $data['tokens']);
        $row = $data['tokens'][0];
        $this->assertSame(3, $row['id']);
        $this->assertSame('Laptop', $row['label']);
        $this->assertSame('jtk_Ab3dEf', $row['prefix']);
        $this->assertFalse($row['expired']);
        $raw = $response->getContent() ?: '';
        $this->assertStringNotContainsString('hash', strtolower($raw));
    }

    public function testCreateReturnsThePlaintextExactlyOnce(): void
    {
        $token = $this->token();
        $this->tokenService->expects($this->once())
            ->method('generate')
            ->with($this->user, 'Work laptop')
            ->willReturn(new ApiTokenWithSecret($token, 'jtk_plaintext-secret-value'));

        $response = $this->controller->create($this->jsonRequest('POST', '/api/tokens', [
            'label' => '  Work laptop  ',
        ]));

        $this->assertSame(Response::HTTP_CREATED, $response->getStatusCode());
        $data = $this->decodeJson($response);
        $this->assertSame('jtk_plaintext-secret-value', $data['plaintext']);
        $this->assertStringContainsString('shown only once', (string) $data['notice']);
    }

    public function testCreateAcceptsAnOptionalExpiry(): void
    {
        $token = $this->token();
        $this->tokenService->expects($this->once())
            ->method('generate')
            ->with($this->user, 'Laptop', $this->callback(
                fn (?\DateTimeImmutable $e): bool => $e !== null && $e->format('Y-m-d') === '2030-05-01',
            ))
            ->willReturn(new ApiTokenWithSecret($token, 'jtk_x'));

        $response = $this->controller->create($this->jsonRequest('POST', '/api/tokens', [
            'label' => 'Laptop',
            'expiresAt' => '2030-05-01',
        ]));

        $this->assertSame(Response::HTTP_CREATED, $response->getStatusCode());
    }

    public function testCreateRejectsABlankLabel(): void
    {
        $this->tokenService->expects($this->never())->method('generate');

        $response = $this->controller->create($this->jsonRequest('POST', '/api/tokens', ['label' => '   ']));

        $this->assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        $this->assertSame('A label of 1-64 characters is required.', $this->decodeJson($response)['error']);
    }

    public function testCreateRejectsAnInvalidExpiry(): void
    {
        $this->tokenService->expects($this->never())->method('generate');

        $response = $this->controller->create($this->jsonRequest('POST', '/api/tokens', [
            'label' => 'Laptop',
            'expiresAt' => 'yesterday',
        ]));

        $this->assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        $this->assertSame(
            'The expiry must be a date (YYYY-MM-DD) in the future.',
            $this->decodeJson($response)['error'],
        );
    }

    public function testRegenerateReturnsTheNewPlaintextOnce(): void
    {
        $token = $this->token();
        $this->tokenRepository->method('findOneForUser')->with($this->user, 3)->willReturn($token);
        $this->tokenService->expects($this->once())
            ->method('regenerate')
            ->with($token)
            ->willReturn(new ApiTokenWithSecret($token, 'jtk_new-secret-value'));

        $response = $this->controller->regenerate(3, $this->jsonRequest('POST', '/api/tokens/3/regenerate', []));

        $this->assertSame(Response::HTTP_OK, $response->getStatusCode());
        $this->assertSame('jtk_new-secret-value', $this->decodeJson($response)['plaintext']);
    }

    public function testRegenerateRejectsAnInvalidExpiry(): void
    {
        $this->tokenRepository->method('findOneForUser')->willReturn($this->token());
        $this->tokenService->expects($this->never())->method('regenerate');

        $response = $this->controller->regenerate(3, $this->jsonRequest('POST', '/api/tokens/3/regenerate', [
            'expiresAt' => 'yesterday',
        ]));

        $this->assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        $this->assertSame(
            'The expiry must be a date (YYYY-MM-DD) in the future.',
            $this->decodeJson($response)['error'],
        );
    }

    public function testRegenerateAndDeleteRejectATokenTheUserDoesNotOwn(): void
    {
        $this->tokenRepository->method('findOneForUser')->willReturn(null);
        $this->tokenService->expects($this->never())->method('regenerate');
        $this->entityManager->expects($this->never())->method('remove');

        $regenerated = $this->controller->regenerate(3, $this->jsonRequest('POST', '/api/tokens/3/regenerate', []));
        $deleted = $this->controller->delete(3);

        $this->assertSame(Response::HTTP_NOT_FOUND, $regenerated->getStatusCode());
        $this->assertSame(Response::HTTP_NOT_FOUND, $deleted->getStatusCode());
    }

    public function testDeleteRemovesAToken(): void
    {
        $token = $this->token();
        $this->tokenRepository->method('findOneForUser')->willReturn($token);
        $this->entityManager->expects($this->once())->method('remove')->with($token);
        $this->entityManager->expects($this->once())->method('flush');

        $response = $this->controller->delete(3);

        $this->assertSame(Response::HTTP_OK, $response->getStatusCode());
        $this->assertTrue($this->decodeJson($response)['success']);
    }

    private function token(): ApiToken
    {
        $token = new ApiToken();
        $this->setId($token, 3);
        $token->setUser($this->user)
            ->setLabel('Laptop')
            ->setTokenHash(str_repeat('a', 64))
            ->setTokenPrefix('jtk_Ab3dEf');
        $token->setExpiresAt(new \DateTimeImmutable('+30 days'));

        return $token;
    }
}
