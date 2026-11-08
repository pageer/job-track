<?php

namespace App\Repository;

use App\Entity\JobActivity;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<JobActivity>
 */
class JobActivityRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, JobActivity::class);
    }

    /**
     * @return JobActivity[]
     */
    public function findByUser(int $userId): array
    {
        return $this->createQueryBuilder('a')
            ->where('a.user = :userId')
            ->setParameter('userId', $userId)
            ->orderBy('a.date', 'DESC')
            ->addOrderBy('a.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findOneForUser(int $userId, int $id): ?JobActivity
    {
        return $this->createQueryBuilder('a')
            ->where('a.id = :id')
            ->andWhere('a.user = :userId')
            ->setParameter('id', $id)
            ->setParameter('userId', $userId)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return JobActivity[]
     */
    public function searchForUser(int $userId, ?\DateTimeImmutable $from, ?\DateTimeImmutable $to, int $limit): array
    {
        $qb = $this->createQueryBuilder('a')
            ->where('a.user = :userId')
            ->setParameter('userId', $userId)
            ->orderBy('a.date', 'DESC')
            ->addOrderBy('a.createdAt', 'DESC')
            ->setMaxResults(max(1, min(50, $limit)));

        if (null !== $from) {
            // `date` is a DATE column; bind as a date so the inclusive range
            // does not depend on the database coercing datetimes to dates.
            $qb->andWhere('a.date >= :from')
                ->setParameter('from', $from, Types::DATE_IMMUTABLE);
        }

        if (null !== $to) {
            $qb->andWhere('a.date <= :to')
                ->setParameter('to', $to, Types::DATE_IMMUTABLE);
        }

        return $qb->getQuery()->getResult();
    }
}
