<?php

declare(strict_types=1);

namespace App\Identity\Repository;

use App\Common\Trait\Repository\PaginationTrait;
use App\Common\Trait\Repository\RepositoryQueryTrait;
use App\Identity\Dto\UserFilterDto;
use App\Identity\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\WindowPage;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Security\User\UserLoaderInterface;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * @extends ServiceEntityRepository<User>
 */
final class UserRepository extends ServiceEntityRepository implements UserLoaderInterface, PasswordUpgraderInterface
{
    use PaginationTrait;
    use RepositoryQueryTrait;

    private const array AUTOCOMPLETE_FIELDS = [
        'u.id',
        'u.lastName',
        'u.firstName',
        'u.patronymic',
        'u.email',
    ];

    private const array SORT_FIELDS = [
        'lastName' => 'u.lastName',
        'firstName' => 'u.firstName',
        'email' => 'u.email',
        'phone' => 'u.phone',
        'createdAt' => 'u.createdAt',
        'deactivatedAt' => 'u.deactivatedAt',
    ];

    private const array DEFAULT_SORT = ['lastName' => 'ASC', 'firstName' => 'ASC'];

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws UniqueConstraintViolationException
     */
    public function save(User $user, bool $flush = true): void
    {
        $this->getEntityManager()->persist($user);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws ForeignKeyConstraintViolationException
     */
    public function remove(User $user, bool $flush = true): void
    {
        $this->getEntityManager()->remove($user);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws ForeignKeyConstraintViolationException
     * @throws UniqueConstraintViolationException
     */
    public function flush(): void
    {
        $this->getEntityManager()->flush();
    }

    public function findByEmail(string $email, ?LockMode $lockMode = null): ?User
    {
        $query = $this->createQueryBuilder('u')
            ->where('u.email = :email')
            ->setParameter('email', mb_strtolower(trim($email)))
            ->getQuery();

        $this->applyLock($query, $lockMode);

        return $query->getOneOrNullResult();
    }


    public function findPage(int $page, ?UserFilterDto $filters = null): WindowPage
    {
        $query = $this->createFilteredQueryBuilder($filters ?? new UserFilterDto());

        return $this->paginate($query, $page);
    }

    /** @return list<array{id: int, lastName: string, firstName: string, patronymic: ?string, email: string}> */
    public function findForAutocomplete(UserFilterDto $filters): array
    {
        return $this->createFilteredQueryBuilder($filters)
            ->select(...self::AUTOCOMPLETE_FIELDS)
            ->setMaxResults(15)
            ->getQuery()
            ->getArrayResult();
    }

    /** @return array{id: int, lastName: string, firstName: string, patronymic: ?string, email: string}|null */
    public function findForAutocompleteById(int $id): ?array
    {
        return $this->createQueryBuilder('u')
            ->select(...self::AUTOCOMPLETE_FIELDS)
            ->where('u.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    private function createFilteredQueryBuilder(UserFilterDto $filters): QueryBuilder
    {
        $query = $this->createQueryBuilder('u');

        if ($filters->userId !== null) {
            $query->andWhere('u.id = :userId')
                ->setParameter('userId', $filters->userId);
        }

        if ($filters->active !== null) {
            $query->andWhere($filters->active ? 'u.deactivatedAt IS NULL' : 'u.deactivatedAt IS NOT NULL');
        }

        $search = trim($filters->search ?? '');
        if ($search !== '') {
            $this->applySearch($query, $search);
        }

        $this->applySort($query, $filters->sort ?: self::DEFAULT_SORT, self::SORT_FIELDS);

        return $query;
    }

    private function applySearch(QueryBuilder $query, string $search): void
    {
        foreach (preg_split('/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY) as $index => $word) {
            $parameter = 'word' . $index;
            $value = $this->escapeLike(mb_strtolower($word));
            $query->andWhere($query->expr()->orX(
                "LOWER(u.lastName) LIKE :$parameter ESCAPE '!'",
                "LOWER(u.firstName) LIKE :$parameter ESCAPE '!'",
                "LOWER(u.patronymic) LIKE :$parameter ESCAPE '!'",
            ))->setParameter($parameter, '%' . $value . '%');
        }
    }

    public function loadUserByIdentifier(string $identifier): ?User
    {
        return $this->findOneBy(['email' => mb_strtolower(trim($identifier))]);
    }

    /**
     * @throws BadCredentialsException
     * @throws UnsupportedUserException
     */
    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(
                sprintf('Тип пользователя %s не поддерживается', get_debug_type($user)),
            );
        }
        $originalHash = $user->getPassword();
        $this->getEntityManager()->wrapInTransaction(function () use ($user, $originalHash, $newHashedPassword): void {
            $lockedUser = $this->find($user->getId(), LockMode::PESSIMISTIC_WRITE);
            if (
                $lockedUser === null
                || $lockedUser->isDeactivated()
                || !hash_equals($originalHash, $lockedUser->getPassword())
            ) {
                throw new BadCredentialsException();
            }
            $lockedUser->setPassword($newHashedPassword);
        });
    }
}
