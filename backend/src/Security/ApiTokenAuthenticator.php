<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use App\Service\ApiTokenService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * Bearer-token authentication for the MCP endpoint (/mcp).
 *
 * Every rejection — missing header, malformed token, unknown token, expired
 * token — produces the same 401 body so the endpoint leaks no oracle. The
 * only exception is a brute-force lockout, which answers 429 with Retry-After.
 */
class ApiTokenAuthenticator extends AbstractAuthenticator implements AuthenticationEntryPointInterface
{
    private const BEARER_PATTERN = '/^Bearer\s+(\S+)\z/i';

    public function __construct(
        private ApiTokenService $tokenService,
        private McpAuthLimiter $authLimiter,
    ) {
    }

    public function supports(Request $request): ?bool
    {
        return str_starts_with($request->getPathInfo(), '/mcp');
    }

    public function authenticate(Request $request): Passport
    {
        $clientIp = (string) $request->getClientIp();
        $this->authLimiter->assertAllowed($clientIp);

        // Missing and malformed headers count against the failure window too,
        // so junk requests cannot dodge the brute-force limiter.
        if (0 === preg_match(self::BEARER_PATTERN, (string) $request->headers->get('Authorization', ''), $matches)) {
            $this->authLimiter->recordFailure($clientIp);

            throw new CustomUserMessageAuthenticationException('Invalid credentials.');
        }

        $token = $this->tokenService->verify($matches[1]);
        if (null === $token) {
            $this->authLimiter->recordFailure($clientIp);

            throw new CustomUserMessageAuthenticationException('Invalid credentials.');
        }

        /** @var User $user */
        $user = $token->getUser();

        return new SelfValidatingPassport(new UserBadge(
            $user->getUserIdentifier(),
            static fn (): User => $user,
        ));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        // The MCP controller builds every response.
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        if ($exception instanceof McpAuthLockedException) {
            return new JsonResponse(
                ['error' => 'Too many failed authentication attempts. Try again later.'],
                Response::HTTP_TOO_MANY_REQUESTS,
                ['Retry-After' => $exception->getRetryAfter()],
            );
        }

        return new JsonResponse(['error' => 'Invalid credentials.'], Response::HTTP_UNAUTHORIZED);
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return new JsonResponse(['error' => 'Authentication required.'], Response::HTTP_UNAUTHORIZED);
    }
}
