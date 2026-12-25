<?php

declare(strict_types=1);

namespace App\WorkOrder\Controller\Admin;

use App\Catalog\Exception\Product\ProductArchivedException;
use App\Catalog\Exception\Product\ProductNotFoundException;
use App\Identity\Entity\User;
use App\Organization\Service\EmployeeAssignmentService;
use App\Organization\Voter\LocationVoter;
use App\WorkOrder\Dto\WorkOrderProductSaveDto;
use App\WorkOrder\Exception\WorkOrderProduct\WorkOrderProductConflictException;
use App\WorkOrder\Exception\WorkOrderProduct\WorkOrderProductNotFoundException;
use App\WorkOrder\Exception\WorkOrder\WorkOrderConflictException;
use App\WorkOrder\Exception\WorkOrder\WorkOrderNotFoundException;
use App\WorkOrder\Form\WorkOrderProductSaveType;
use App\WorkOrder\Service\WorkOrderProductService;
use App\WorkOrder\Service\WorkOrderService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route(path: '/admin/work-order-product', name: 'admin_work-order-product_')]
final class WorkOrderProductController extends AbstractController
{
    public function __construct(private readonly WorkOrderProductService $service)
    {
    }

    /**
     * @throws AccessDeniedException
     * @throws ProductNotFoundException
     * @throws WorkOrderNotFoundException
     */
    #[Route(path: '/create', name: 'create', methods: ['GET', 'POST'])]
    public function create(
        Request $request,
        #[CurrentUser] User $user,
        EmployeeAssignmentService $employeeAssignmentService,
        WorkOrderService $workOrderService,
    ): Response {
        $dto = new WorkOrderProductSaveDto();
        $form = $this->createForm(WorkOrderProductSaveType::class, $dto, [
            'location_ids' => $employeeAssignmentService->getAccessibleLocationIds($user),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $order = $workOrderService->getById($dto->workOrderId);
            $this->denyAccessUnlessGranted(LocationVoter::MANAGE, $order->getLocation());
            try {
                $workOrderProduct = $this->service->create($dto);
                $this->addFlash('success', 'Товар добавлен в заказ-наряд');

                return $this->redirectToRoute('admin_work-order-product_edit', ['id' => $workOrderProduct->getId()]);
            } catch (ProductArchivedException | WorkOrderConflictException | WorkOrderProductConflictException $e) {
                $form->addError(new FormError($e->getMessage()));
            }
        }

        return $this->render('work_order/admin/work_order_product/create.html.twig', ['form' => $form]);
    }

    /**
     * @throws AccessDeniedException
     * @throws WorkOrderNotFoundException
     * @throws WorkOrderProductNotFoundException
     */
    #[Route(path: '/{id}/edit', name: 'edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request): Response
    {
        $line = $this->service->getById($id);
        $this->denyAccessUnlessGranted(LocationVoter::MANAGE, $line->getWorkOrder()->getLocation());
        $dto = WorkOrderProductSaveDto::fromWorkOrderProduct($line);
        $form = $this->createForm(WorkOrderProductSaveType::class, $dto, ['mode' => 'edit']);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->service->update($id, $dto);
                $this->addFlash('success', 'Строка товара изменена');

                return $this->redirectToRoute('admin_work-order-product_edit', ['id' => $id]);
            } catch (WorkOrderConflictException $e) {
                $form->addError(new FormError($e->getMessage()));
            }
        }

        return $this->render('work_order/admin/work_order_product/edit.html.twig', ['form' => $form]);
    }

    /**
     * @throws AccessDeniedException
     * @throws WorkOrderNotFoundException
     * @throws WorkOrderProductNotFoundException
     */
    #[Route(path: '/{id}/delete', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid(id: 'work-order-product_delete')]
    public function delete(int $id): Response
    {
        $order = $this->service->getById($id)->getWorkOrder();
        $this->denyAccessUnlessGranted(LocationVoter::MANAGE, $order->getLocation());

        try {
            $this->service->delete($id);
            $this->addFlash('success', 'Строка товара удалена');
        } catch (WorkOrderConflictException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('admin_work-order_show', ['id' => $order->getId()]);
    }
}
