<?php

namespace App\Repository;

use App\Entity\Contact;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Contact>
 */
class ContactRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Contact::class);
    }

    /**
     * @return Contact[]
     */
    public function findByInterview(int $interviewId): array
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.interview = :interviewId')
            ->setParameter('interviewId', $interviewId)
            ->getQuery()
            ->getResult();
    }

    public function findOneForPerson(int $personId, int $id): ?Contact
    {
        return $this->createQueryBuilder('c')
            ->where('c.id = :id')
            ->andWhere('c.person = :personId')
            ->setParameter('id', $id)
            ->setParameter('personId', $personId)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findForPersonAndDate(int $personId, \DateTimeImmutable $date, ?string $description): ?Contact
    {
        $queryBuilder = $this->createQueryBuilder('c')
            ->andWhere('c.person = :personId')
            ->andWhere('c.date = :date')
            ->setParameter('personId', $personId)
            // `date` is a DATE column, so bind the parameter as a date rather
            // than a datetime; otherwise the comparison depends on the
            // database coercing a midnight datetime to a date.
            ->setParameter('date', $date, Types::DATE_IMMUTABLE);

        if (null === $description) {
            $queryBuilder->andWhere('c.description IS NULL');
        } else {
            $queryBuilder->andWhere('c.description = :description')
                ->setParameter('description', $description);
        }

        return $queryBuilder->setMaxResults(1)->getQuery()->getOneOrNullResult();
    }
}
