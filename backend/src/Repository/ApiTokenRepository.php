<?php

namespace App\Repository;

use App\Entity\ApiToken;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ApiToken>
 */
class ApiTokenRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ApiToken::class);
    }

    /**
     * Looks a token up by the hash of its plaintext. The hash of a random
     * 256-bit secret is its own constant-time key — there is nothing to
     * compare against, so no timing side channel exists.
     */
    public function findByHash(string $tokenHash): ?ApiToken
    {
        return $this->findOneBy(['tokenHash' => $tokenHash]);
    }

    /**
     * @return ApiToken[]
     */
    public function findForUser(User $user): array
    {
        return $this->findBy(
            ['user' => $user],
            ['createdAt' => 'DESC', 'id' => 'DESC'],
        );
    }

    public function findOneForUser(User $user, int $id): ?ApiToken
    {
        return $this->findOneBy(['user' => $user, 'id' => $id]);
    }
}
