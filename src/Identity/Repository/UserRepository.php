<?php

declare(strict_types=1);

namespace App\Identity\Repository;

use App\Common\Doctrine\Repository\QueryLock;
use App\Common\Trait\Repository\PaginationTrait;
use App\Identity\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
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

    public function loadUserByIdentifier(string $identifier): ?User
    {
        return $this->findOneBy(['email' => mb_strtolower(trim($identifier))]);
    }

    public function findByEmail(string $email, ?LockMode $lockMode = null): ?User
    {
        $query = $this->createQueryBuilder('u')
            ->where('u.email = :email')
            ->setParameter('email', mb_strtolower(trim($email)))
            ->getQuery();

        QueryLock::apply($query, $lockMode);

        return $query->getOneOrNullResult();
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

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws ForeignKeyConstraintViolationException
     * @throws UniqueConstraintViolationException
     */
    public function flush(): void
    {
        $this->getEntityManager()->flush();
    }

    //todo добавить фильтрацию
    public function findPage(int $page): WindowPage
    {
        $query = $this->createQueryBuilder('u')
            ->orderBy('u.lastName', 'ASC')
            ->addOrderBy('u.id', 'ASC');

        return $this->paginate($query, $page);
    }
}
