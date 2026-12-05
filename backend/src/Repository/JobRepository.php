<?php

namespace App\Repository;

use App\Entity\Job;
use App\Enum\JobStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Job>
 */
class JobRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Job::class);
    }

    /**
     * @return Job[]
     */
    public function findByJobSearch(int $jobSearchId): array
    {
        return $this->createQueryBuilder('j')
            ->where('j.jobSearch = :jobSearchId')
            ->setParameter('jobSearchId', $jobSearchId)
            ->orderBy('j.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return Job[]
     */
    public function findAllWithSearch(): array
    {
        return $this->createQueryBuilder('j')
            ->addSelect('js')
            ->join('j.jobSearch', 'js')
            ->orderBy('j.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findOneForUser(int $userId, int $id): ?Job
    {
        return $this->createQueryBuilder('j')
            ->addSelect('js')
            ->join('j.jobSearch', 'js')
            ->where('j.id = :id')
            ->andWhere('js.user = :userId')
            ->setParameter('id', $id)
            ->setParameter('userId', $userId)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return Job[]
     */
    public function searchForUser(int $userId, ?string $query, ?string $company, ?JobStatus $status, int $limit): array
    {
        $qb = $this->createQueryBuilder('j')
            ->addSelect('js')
            ->join('j.jobSearch', 'js')
            ->where('js.user = :userId')
            ->setParameter('userId', $userId)
            ->orderBy('j.createdAt', 'DESC')
            ->addOrderBy('j.id', 'DESC')
            ->setMaxResults(max(1, min(50, $limit)));

        if (null !== $query && '' !== trim($query)) {
            $qb->andWhere('LOWER(j.title) LIKE :query')
                ->setParameter('query', '%' . mb_strtolower(trim($query)) . '%');
        }

        if (null !== $company && '' !== trim($company)) {
            $qb->andWhere('LOWER(j.company) LIKE :company')
                ->setParameter('company', '%' . mb_strtolower(trim($company)) . '%');
        }

        if (null !== $status) {
            $qb->andWhere('j.status = :status')
                ->setParameter('status', $status);
        }

        return $qb->getQuery()->getResult();
    }
}
