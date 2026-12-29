<?php

declare(strict_types=1);

namespace App\WorkOrder\Service;

use App\Catalog\Entity\Product;
use App\Catalog\Exception\Product\ProductArchivedException;
use App\Catalog\Exception\Product\ProductNotFoundException;
use App\Catalog\Service\ProductService;
use App\Common\Util\UniqueViolationMapper;
use App\WorkOrder\Dto\WorkOrderProductSaveDto;
use App\WorkOrder\Entity\WorkOrder;
use App\WorkOrder\Entity\WorkOrderProduct;
use App\WorkOrder\Exception\WorkOrderProduct\WorkOrderProductConflictException;
use App\WorkOrder\Exception\WorkOrderProduct\WorkOrderProductNotFoundException;
use App\WorkOrder\Exception\WorkOrder\ProductPriceChangedException;
use App\WorkOrder\Exception\WorkOrder\WorkOrderConflictException;
use App\WorkOrder\Exception\WorkOrder\WorkOrderNotFoundException;
use App\WorkOrder\Repository\WorkOrderProductRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final readonly class WorkOrderProductService
{
    private const array UNIQUE_EXCEPTIONS = [
        'work_order_product_uniq' => WorkOrderProductConflictException::class,
    ];

    public function __construct(
        private ProductService $productService,
        private WorkOrderProductRepository $repository,
        private WorkOrderService $workOrderService,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @throws ProductArchivedException
     * @throws ProductNotFoundException
     * @throws WorkOrderConflictException
     * @throws WorkOrderNotFoundException
     * @throws WorkOrderProductConflictException
     */
    public function create(WorkOrderProductSaveDto $dto): WorkOrderProduct
    {
        try {
            return $this->entityManager->wrapInTransaction(function () use ($dto): WorkOrderProduct {
                $order = $this->workOrderService->getById($dto->workOrderId, LockMode::PESSIMISTIC_WRITE);
                $this->workOrderService->ensureOpen($order);

                $product = $this->productService->getById($dto->productId, LockMode::PESSIMISTIC_READ);
                $this->productService->ensureNotArchived($product);

                $quantity = $dto->quantity;
                $line = $this->repository->findByWorkOrderAndProduct($order, $product);

                if ($line !== null) {
                    $total = $this->toThousandths($line->getQuantity()) + $this->toThousandths($quantity);
                    if ($total > 9999999999) {
                        throw new WorkOrderConflictException('Итоговое количество превышает 9 999 999,999');
                    }
                    $line->setQuantity(sprintf('%d.%03d', intdiv($total, 1000), $total % 1000));

                    return $line;
                }

                return $this->persistLine($order, $product, $quantity);
            });
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }

    /**
     * @param WorkOrderProductSaveDto[] $lines
     * @throws ProductPriceChangedException
     * @throws ProductArchivedException
     * @throws ProductNotFoundException
     */
    public function createForNewOrder(WorkOrder $order, array $lines): void
    {
        $products = $this->productService->getActiveByIdsForRead(array_column($lines, 'productId'));
        foreach ($lines as $dto) {
            $product = $products[$dto->productId];
            if ($dto->expectedPrice !== (string) $product->getPrice()) {
                throw new ProductPriceChangedException(sprintf(
                    'Цена товара «%s» изменилась. Проверьте обновлённый расчёт и подтвердите сохранение.',
                    $product->getName(),
                ));
            }
            $this->persistLine($order, $product, $dto->quantity);
        }
    }

    private function persistLine(WorkOrder $order, Product $product, string $quantity): WorkOrderProduct
    {
        $line = new WorkOrderProduct($quantity, $product->getPrice(), $order, $product);
        $this->repository->save($line, false);

        return $line;
    }

    /**
     * @throws WorkOrderConflictException
     * @throws WorkOrderNotFoundException
     * @throws WorkOrderProductNotFoundException
     */
    public function update(int $id, WorkOrderProductSaveDto $dto): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id, $dto): void {
            $line = $this->getLineForUpdate($id, $dto->originalQuantity);
            $line->setQuantity($dto->quantity);
        });
    }

    /**
     * @throws WorkOrderConflictException
     * @throws WorkOrderNotFoundException
     * @throws WorkOrderProductNotFoundException
     */
    public function delete(int $id, string $quantity): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id, $quantity): void {
            $this->repository->remove($this->getLineForUpdate($id, $quantity), false);
        });
    }

    private function toThousandths(string $quantity): int
    {
        [$whole, $fraction] = array_pad(explode('.', $quantity, 2), 2, '');

        return (int) $whole * 1000 + (int) str_pad($fraction, 3, '0');
    }

    /**
     * @throws WorkOrderProductNotFoundException
     * @throws WorkOrderNotFoundException
     * @throws WorkOrderConflictException
     */
    private function getLineForUpdate(int $id, ?string $quantity): WorkOrderProduct
    {
        $orderId = $this->getById($id)->getWorkOrder()->getId();
        $order = $this->workOrderService->getById($orderId, LockMode::PESSIMISTIC_WRITE);
        $this->workOrderService->ensureOpen($order);

        $line = $this->repository->findByIdForWorkOrder($id, $order, LockMode::PESSIMISTIC_WRITE)
            ?? throw new WorkOrderProductNotFoundException();
        if ($line->getQuantity() !== $quantity) {
            throw new WorkOrderConflictException(
                'Количество товара изменилось. Обновите страницу и повторите действие.'
            );
        }

        return $line;
    }

    /** @throws WorkOrderProductNotFoundException */
    public function getById(int $id): WorkOrderProduct
    {
        return $this->repository->find($id) ?? throw new WorkOrderProductNotFoundException();
    }

    /**
     * @param list<int> $orderIds
     * @return array<int, int>
     */
    public function getTotalsByWorkOrderIds(array $orderIds): array
    {
        return $this->repository->findTotalsByWorkOrderIds($orderIds);
    }

    /**
     * @param list<WorkOrder> $orders
     * @return array<int, list<array{line: WorkOrderProduct, amount: int}>>
     */
    public function getGroupedByWorkOrder(array $orders): array
    {
        $groups = [];
        foreach ($this->repository->findByWorkOrders($orders) as $line) {
            $quantity = $this->toThousandths($line->getQuantity());
            $groups[$line->getWorkOrder()->getId()][] = [
                'line' => $line,
                'amount' => intdiv($quantity * $line->getUnitPrice() + 500, 1000),
            ];
        }

        return $groups;
    }

    private function mapUniqueViolation(
        UniqueConstraintViolationException $e,
    ): WorkOrderProductConflictException {
        /** @var WorkOrderProductConflictException $exception */
        $exception = UniqueViolationMapper::map($e, self::UNIQUE_EXCEPTIONS);

        return $exception;
    }
}
