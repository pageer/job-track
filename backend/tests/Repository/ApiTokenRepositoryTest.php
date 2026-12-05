<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Entity\ApiToken;
use App\Entity\User;
use App\Repository\ApiTokenRepository;

final class ApiTokenRepositoryTest extends RepositoryTestCase
{
    public function testFindByHashResolvesTheRightToken(): void
    {
        $user = $this->createUser();
        $this->createToken($user, 'aaa');

        $repository = new ApiTokenRepository($this->registry);

        $found = $repository->findByHash('aaa');
        $this->assertNotNull($found);
        $this->assertSame($user->getId(), $found->getUser()?->getId());
        $this->assertNull($repository->findByHash('bbb'));
    }

    public function testFindForUserOnlyReturnsThatUsersTokensNewestFirst(): void
    {
        $user = $this->createUser();
        $other = $this->createUser('other@example.com', 'Other');
        $first = $this->createToken($user, 'aaa');
        $second = $this->createToken($user, 'bbb');
        $this->createToken($other, 'ccc');

        $repository = new ApiTokenRepository($this->registry);

        $tokens = $repository->findForUser($user);
        $this->assertCount(2, $tokens);
        $this->assertSame($second->getTokenHash(), $tokens[0]->getTokenHash());
        $this->assertSame($first->getTokenHash(), $tokens[1]->getTokenHash());
    }

    public function testFindOneForUserRejectsForeignTokens(): void
    {
        $user = $this->createUser();
        $other = $this->createUser('other@example.com', 'Other');
        $foreign = $this->createToken($other, 'ccc');

        $repository = new ApiTokenRepository($this->registry);

        $this->assertNull($repository->findOneForUser($user, (int) $foreign->getId()));
        $own = $this->createToken($user, 'aaa');
        $this->assertNotNull($repository->findOneForUser($user, (int) $own->getId()));
    }

    private function createToken(User $user, string $hash): ApiToken
    {
        $token = new ApiToken();
        $token->setUser($user)
            ->setLabel($user->getEmail() . ' ' . $hash)
            ->setTokenHash($hash)
            ->setTokenPrefix('jtk_' . $hash);
        $this->persistAndFlush($token);

        return $token;
    }
}
