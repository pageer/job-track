<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\User;
use App\Security\ApiTokenAuthenticator;
use App\Security\McpAuthLimiter;
use App\Security\McpAuthLockedException;
use App\Service\ApiTokenService;
use App\Tests\EntityFactoryTrait;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

final class ApiTokenAuthenticatorTest extends TestCase
{
    use EntityFactoryTrait;

    public function testSupportsOnlyTheMcpPath(): void
    {
        $authenticator = $this->authenticator();

        $this->assertTrue($authenticator->supports(Request::create('/mcp')));
        $this->assertTrue($authenticator->supports(Request::create('/mcp', 'POST')));
        $this->assertFalse($authenticator->supports(Request::create('/api/tokens')));
        $this->assertFalse($authenticator->supports(Request::create('/')));
    }

    public function testAuthenticateRejectsAMissingHeader(): void
    {
        $limiter = $this->createMock(McpAuthLimiter::class);
        $limiter->expects($this->once())->method('recordFailure')->with('127.0.0.1');

        $authenticator = new ApiTokenAuthenticator($this->createMock(ApiTokenService::class), $limiter);

        try {
            $authenticator->authenticate(Request::create('/mcp'));
            $this->fail('Expected an AuthenticationException.');
        } catch (CustomUserMessageAuthenticationException $exception) {
            $this->assertSame('Invalid credentials.', $exception->getMessage());
        }
    }

    public function testAuthenticateRejectsAnUnknownTokenAndRecordsTheFailure(): void
    {
        $tokenService = $this->createMock(ApiTokenService::class);
        $tokenService->method('verify')->willReturn(null);

        $limiter = $this->createMock(McpAuthLimiter::class);
        $limiter->expects($this->once())->method('assertAllowed')->with('127.0.0.1');
        $limiter->expects($this->once())->method('recordFailure')->with('127.0.0.1');

        $authenticator = new ApiTokenAuthenticator($tokenService, $limiter);

        try {
            $authenticator->authenticate($this->mcpRequest('Bearer jtk_unknown'));
            $this->fail('Expected an AuthenticationException.');
        } catch (CustomUserMessageAuthenticationException $exception) {
            $this->assertSame('Invalid credentials.', $exception->getMessage());
        }
    }

    public function testAuthenticateAcceptsAValidToken(): void
    {
        $user = $this->makeUser(1);
        $apiToken = $this->makeApiToken(user: $user);

        $tokenService = $this->createMock(ApiTokenService::class);
        $tokenService->method('verify')->willReturn($apiToken);

        $limiter = $this->createMock(McpAuthLimiter::class);
        $limiter->expects($this->never())->method('recordFailure');

        $authenticator = new ApiTokenAuthenticator($tokenService, $limiter);

        $passport = $authenticator->authenticate($this->mcpRequest('Bearer jtk_valid'));

        $this->assertInstanceOf(SelfValidatingPassport::class, $passport);
        $this->assertSame($user, $passport->getUser());
    }

    public function testALockedOutIpFailsWithTheRightException(): void
    {
        $limiter = $this->createMock(McpAuthLimiter::class);
        $limiter->method('assertAllowed')->willThrowException(McpAuthLockedException::forRetryAfter(120));

        $authenticator = new ApiTokenAuthenticator($this->createMock(ApiTokenService::class), $limiter);

        try {
            $authenticator->authenticate($this->mcpRequest('Bearer jtk_whatever'));
            $this->fail('Expected a McpAuthLockedException.');
        } catch (McpAuthLockedException $exception) {
            $this->assertSame(120, $exception->getRetryAfter());
        }
    }

    public function testFailureReturnsTheSame401BodyForEveryCredentialProblem(): void
    {
        $authenticator = $this->authenticator();

        $responses = [
            $authenticator->onAuthenticationFailure(Request::create('/mcp'), new AuthenticationException()),
            $authenticator->onAuthenticationFailure(Request::create('/mcp'), new CustomUserMessageAuthenticationException('Invalid credentials.')),
        ];

        foreach ($responses as $response) {
            $this->assertInstanceOf(JsonResponse::class, $response);
            $this->assertSame(Response::HTTP_UNAUTHORIZED, $response->getStatusCode());
            $this->assertSame(['error' => 'Invalid credentials.'], json_decode((string) $response->getContent(), true));
        }
    }

    public function testALockoutFailureAnswers429WithRetryAfter(): void
    {
        $authenticator = $this->authenticator();

        $response = $authenticator->onAuthenticationFailure(
            Request::create('/mcp'),
            McpAuthLockedException::forRetryAfter(120),
        );

        $this->assertSame(Response::HTTP_TOO_MANY_REQUESTS, $response->getStatusCode());
        $this->assertSame('120', $response->headers->get('Retry-After'));
    }

    public function testAuthenticationSuccessLetsTheMcpControllerBuildTheResponse(): void
    {
        $this->assertNull(
            $this->authenticator()->onAuthenticationSuccess(
                Request::create('/mcp'),
                $this->createMock(TokenInterface::class),
                'mcp',
            ),
        );
    }

    public function testStartAnswersTheSame401ShapeWhenAuthenticationIsRequired(): void
    {
        $response = $this->authenticator()->start(Request::create('/mcp'));

        $this->assertSame(Response::HTTP_UNAUTHORIZED, $response->getStatusCode());
        $this->assertSame(['error' => 'Authentication required.'], json_decode((string) $response->getContent(), true));
    }

    private function authenticator(): ApiTokenAuthenticator
    {
        return new ApiTokenAuthenticator(
            $this->createMock(ApiTokenService::class),
            $this->createMock(McpAuthLimiter::class),
        );
    }

    private function mcpRequest(string $authorization): Request
    {
        $request = Request::create('/mcp');
        $request->headers->set('Authorization', $authorization);

        return $request;
    }
}
