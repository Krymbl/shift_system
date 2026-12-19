<?php

declare(strict_types=1);

namespace App\Catalog\Service;

use App\Catalog\Dto\ProductSaveDto;
use App\Catalog\Entity\Product;
use App\Catalog\Exception\Product\ProductAlreadyArchivedException;
use App\Catalog\Exception\Product\ProductArchivedException;
use App\Catalog\Exception\Product\ProductArticleAlreadyTakenException;
use App\Catalog\Exception\Product\ProductHasRelatedDataException;
use App\Catalog\Exception\Product\ProductNotArchivedException;
use App\Catalog\Exception\Product\ProductNotFoundException;
use App\Catalog\Exception\Product\ProductUnitChangeNotAllowedException;
use App\Catalog\Repository\ProductRepository;
use App\Common\Util\UniqueViolationMapper;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final readonly class ProductService
{
    private const array UNIQUE_EXCEPTIONS = [
        'product_article_unique' => ProductArticleAlreadyTakenException::class,
    ];

    public function __construct(
        private ProductRepository $repository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @throws ProductArticleAlreadyTakenException
     */
    public function create(ProductSaveDto $dto): Product
    {
        try {
            $product = new Product(
                $dto->name,
                $dto->price,
                $dto->unit,
                $dto->description,
                $dto->article,
            );

            $this->repository->save($product);

            return $product;
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }

    /**
     * @throws ProductArticleAlreadyTakenException
     * @throws ProductNotFoundException
     * @throws ProductArchivedException
     * @throws ProductUnitChangeNotAllowedException
     */
    public function update(Product $product, ProductSaveDto $dto): void
    {
        try {
            $this->entityManager->wrapInTransaction(function () use ($product, $dto): void {
                $product = $this->getById($product->getId(), lockMode: LockMode::PESSIMISTIC_WRITE);
                $this->ensureNotArchived($product);

                if ($dto->unit !== $product->getUnit() && $this->repository->isUsedInWorkOrders($product)) {
                    throw new ProductUnitChangeNotAllowedException();
                }

                $product->setName($dto->name);
                $product->setPrice($dto->price);
                $product->setUnit($dto->unit);
                $product->setDescription($dto->description);
                $product->setArticle($dto->article);
            });
        }
        /** @noinspection PhpRedundantCatchClauseInspection */
        catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws ProductHasRelatedDataException
     * @throws ProductNotFoundException
     */
    public function delete(int $id): void
    {
        try {
            $this->entityManager->wrapInTransaction(function () use ($id): void {
                $product = $this->getById($id, LockMode::PESSIMISTIC_WRITE);
                $this->repository->remove($product, flush: false);
            });
        }
        /** @noinspection PhpRedundantCatchClauseInspection */
        catch (ForeignKeyConstraintViolationException $e) {
            throw new ProductHasRelatedDataException($e);
        }
    }

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws ProductAlreadyArchivedException
     * @throws ProductNotFoundException
     */
    public function archive(int $id): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id): void {
            $product = $this->getById($id, LockMode::PESSIMISTIC_WRITE);

            if ($product->isArchived()) {
                throw new ProductAlreadyArchivedException();
            }

            // TODO: Уточнить, какие заказ-наряды должны препятствовать архивации товара.
            $product->setArchivedAt(new \DateTimeImmutable());
        });
    }

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws ProductNotArchivedException
     * @throws ProductNotFoundException
     */
    public function reinstate(int $id): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id): void {
            $product = $this->getById($id, LockMode::PESSIMISTIC_WRITE);

            if (!$product->isArchived()) {
                throw new ProductNotArchivedException();
            }

            $product->setArchivedAt(null);
        });
    }

    /**
     * @throws ProductNotFoundException
     */
    public function getById(int $id, ?LockMode $lockMode = null): Product
    {
        return $this->repository->find($id, $lockMode) ?? throw new ProductNotFoundException();
    }

    /** @return list<Product> */
    public function getAll(): array
    {
        return $this->repository->findBy([], ['name' => 'ASC', 'id' => 'ASC']);
    }

    /**
     * @throws ProductArchivedException
     */
    public function ensureNotArchived(Product $product): void
    {
        if ($product->isArchived()) {
            throw new ProductArchivedException();
        }
    }

    private function mapUniqueViolation(
        UniqueConstraintViolationException $e,
    ): ProductArticleAlreadyTakenException {
        /** @var ProductArticleAlreadyTakenException $exception */
        $exception = UniqueViolationMapper::map($e, self::UNIQUE_EXCEPTIONS);

        return $exception;
    }
}
