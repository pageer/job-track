<?php

namespace App\Repository;

use App\Entity\AiMessage;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AiMessage>
 */
class AiMessageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AiMessage::class);
    }

    /**
     * @return AiMessage[]
     */
    public function findForConversation(int $conversationId, int $limit = 200): array
    {
        return $this->createQueryBuilder('m')
            ->where('m.conversation = :conversationId')
            ->setParameter('conversationId', $conversationId)
            ->orderBy('m.id', 'ASC')
            ->setMaxResults(max(1, min(500, $limit)))
            ->getQuery()
            ->getResult();
    }

    /**
     * @return AiMessage[]
     */
    public function findForTurn(string $turnId): array
    {
        return $this->createQueryBuilder('m')
            ->where('m.turnId = :turnId')
            ->setParameter('turnId', $turnId)
            ->orderBy('m.id', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
