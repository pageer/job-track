<?php

namespace App\Repository;

use App\Entity\Company;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Company>
 */
class CompanyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Company::class);
    }

    /**
     * @return Company[]
     */
    public function findByUser(int $userId): array
    {
        return $this->createQueryBuilder('c')
            ->where('c.user = :userId')
            ->setParameter('userId', $userId)
            ->orderBy('c.name', 'ASC')
            ->addOrderBy('c.createdAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findOneForUser(int $userId, int $id): ?Company
    {
        return $this->createQueryBuilder('c')
            ->where('c.id = :id')
            ->andWhere('c.user = :userId')
            ->setParameter('id', $id)
            ->setParameter('userId', $userId)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return Company[]
     */
    public function searchForUser(int $userId, ?string $query, int $limit): array
    {
        $qb = $this->createQueryBuilder('c')
            ->where('c.user = :userId')
            ->setParameter('userId', $userId)
            ->orderBy('c.name', 'ASC')
            ->addOrderBy('c.id', 'ASC')
            ->setMaxResults(max(1, min(50, $limit)));

        if (null !== $query && '' !== trim($query)) {
            $qb->andWhere('LOWER(c.name) LIKE :query')
                ->setParameter('query', '%' . mb_strtolower(trim($query)) . '%');
        }

        return $qb->getQuery()->getResult();
    }

    public function findByNameForUser(string $name, int $userId): ?Company
    {
        return $this->createQueryBuilder('c')
            ->where('c.user = :userId')
            ->andWhere('LOWER(c.name) = :name')
            ->setParameter('userId', $userId)
            ->setParameter('name', strtolower($name))
            ->getQuery()
            ->getOneOrNullResult();
    }
}
