<?php

namespace App\Repository;

use App\Entity\AiAction;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AiAction>
 */
class AiActionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AiAction::class);
    }

    /**
     * @return AiAction[]
     */
    public function findForConversation(int $conversationId): array
    {
        return $this->createQueryBuilder('a')
            ->where('a.conversation = :conversationId')
            ->setParameter('conversationId', $conversationId)
            ->orderBy('a.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return AiAction[]
     */
    public function findForTurn(string $turnId): array
    {
        return $this->createQueryBuilder('a')
            ->where('a.turnId = :turnId')
            ->setParameter('turnId', $turnId)
            ->orderBy('a.id', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
