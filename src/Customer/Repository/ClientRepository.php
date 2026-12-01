<?php

declare(strict_types=1);

namespace App\Customer\Repository;

use App\Customer\Entity\Client;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Client>
 */
final class ClientRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Client::class);
    }

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws UniqueConstraintViolationException
     */
    public function save(Client $client, bool $flush = true): void
    {
        $this->getEntityManager()->persist($client);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * Вызывается только суперадмином в крайних случаях
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws ForeignKeyConstraintViolationException При нарушении внешнего ключа
     */
    public function remove(Client $client, bool $flush = true): void
    {
        $this->getEntityManager()->remove($client);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * С жадной подгрузкой юзера
     */
    public function findByIdWithUser(int $id, ?LockMode $lockMode = null): ?Client
    {
        $query = $this->createQueryBuilder('c')
            ->innerJoin('c.user', 'u')
            ->addSelect('u')
            ->where('c.id = :id')
            ->setParameter('id', $id)
            ->getQuery();

        if ($lockMode !== null) {
            $query->setLockMode($lockMode)
                ->setHint(Query::HINT_REFRESH, true); //обновить поля объектов значениями из результата запроса
        }

        return $query->getOneOrNullResult();
    }

    /**
     * С жадной подгрузкой юзера
     * @return list<Client>
     */
    public function findAllWithUser(): array
    {
        return $this->createQueryBuilder('c')
            ->innerJoin('c.user', 'u')
            ->addSelect('u')
            ->orderBy('u.lastName', 'ASC')
            ->addOrderBy('u.firstName', 'ASC')
            ->addOrderBy('c.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function flush(): void
    {
        $this->getEntityManager()->flush();
    }
}
