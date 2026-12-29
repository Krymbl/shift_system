<?php

declare(strict_types=1);

namespace App\WorkOrder\Controller\Admin;

use App\Common\Exception\AbstractBusinessException;
use App\Customer\Exception\ClientNotFoundException;
use App\Customer\Service\ClientService;
use App\Identity\Entity\User;
use App\Organization\Exception\Location\LocationClosedException;
use App\Organization\Exception\Location\LocationNotFoundException;
use App\Organization\Service\EmployeeAssignmentService;
use App\Organization\Service\LocationService;
use App\Organization\Voter\LocationVoter;
use App\Task\Security\TaskPolicy;
use App\WorkOrder\Dto\Filter\WorkOrderFilterDto;
use App\WorkOrder\Dto\WorkOrderSaveDto;
use App\WorkOrder\Entity\WorkOrder;
use App\WorkOrder\Enum\PaymentMethod;
use App\WorkOrder\Enum\WorkOrderStatus;
use App\WorkOrder\Exception\WorkObject\WorkObjectNotFoundException;
use App\WorkOrder\Exception\WorkOrder\ProductPriceChangedException;
use App\WorkOrder\Exception\WorkOrder\WorkOrderConflictException;
use App\WorkOrder\Exception\WorkOrder\WorkOrderNotFoundException;
use App\WorkOrder\Form\Filter\WorkOrderFilterType;
use App\WorkOrder\Form\WorkOrderSaveType;
use App\WorkOrder\Service\WorkObjectService;
use App\WorkOrder\Service\WorkOrderService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route(path: '/admin/work-order', name: 'admin_work-order_')]
final class WorkOrderController extends AbstractController
{
    public function __construct(
        private readonly WorkOrderService $service,
        private readonly EmployeeAssignmentService $employeeAssignmentService,
        #[Autowire(lazy: true)]
        private readonly TaskPolicy $policy,
        #[Autowire(lazy: true)]
        private readonly LocationService $locationService,
        #[Autowire(lazy: true)]
        private readonly ClientService $clientService,
        #[Autowire(lazy: true)]
        private readonly WorkObjectService $objectService,
    ) {
    }

    /**
     * @throws AccessDeniedException
     * @throws WorkOrderNotFoundException
     */
    #[Route(path: '/{id}', name: 'show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id): Response
    {
        $order = $this->getAccessibleWorkOrder($id, withRelations: true);

        $details = $this->service->getDetails($order, withEmployee: true);

        return $this->render('work_order/show.html.twig', [
            'details' => $details,
            'removals' => $order->getStatus() === WorkOrderStatus::OPEN
                ? $this->policy->getRemovalActions($details->tasks)
                : [],
            'manage' => true,
            'paymentMethods' => PaymentMethod::cases(),
        ]);
    }

    #[Route(path: '/', name: 'list', methods: ['GET'])]
    public function list(Request $request, #[CurrentUser] User $user): Response
    {
        $locationIds = $this->employeeAssignmentService->getAccessibleLocationIds($user);

        $filters = new WorkOrderFilterDto();
        $form = $this->createForm(WorkOrderFilterType::class, $filters, [
            'admin' => true,
            'location_ids' => $locationIds,
        ]);
        $form->handleRequest($request);

        $parameters = [
            'form' => $form,
            'hasLocations' => $locationIds !== [],
        ];
        if (!$form->isSubmitted() || $form->isValid()) {
            $parameters['page'] = $this->service->getPageByLocationIds(
                $locationIds,
                $request->query->getInt('page', 1),
                $filters,
            );
            $parameters['summaries'] = $this->service->getOpenSummaries($parameters['page']->getItems());
        }

        return $this->render('work_order/admin/work_order/list.html.twig', $parameters);
    }

    /**
     * @throws AccessDeniedException
     * @throws WorkOrderNotFoundException
     */
    #[Route(path: '/{id}/pay', name: 'pay', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid(id: 'work-order_pay')]
    public function pay(int $id, Request $request): Response
    {
        $this->getAccessibleWorkOrder($id);
        $method = PaymentMethod::tryFrom($request->request->getString('method'));
        if ($method === null) {
            $this->addFlash('error', 'Выберите способ оплаты');

            return $this->redirectAfterAction($request, $id, true);
        }

        try {
            $this->service->pay($id, $method);
            $this->addFlash('success', 'Оплата зафиксирована');
        } catch (WorkOrderConflictException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectAfterAction($request, $id);
    }

    /**
     * @throws AccessDeniedException
     * @throws ClientNotFoundException
     * @throws LocationNotFoundException
     * @throws WorkObjectNotFoundException
     */
    #[Route(path: '/create', name: 'create', methods: ['GET', 'POST'])]
    public function create(Request $request, #[CurrentUser] User $user): Response
    {
        $dto = new WorkOrderSaveDto();
        $locationIds = $this->employeeAssignmentService->getAccessibleLocationIds($user);
        if ($request->isMethod('GET')) {
            $locations = $this->locationService->getOpenNamesByLocationIds($locationIds);
            if ($request->query->has('locationId')) {
                $dto->locationId = $request->query->getInt('locationId');
                if (!isset($locations[$dto->locationId])) {
                    throw $this->createAccessDeniedException('Точка недоступна');
                }
            } elseif (count($locations) === 1) {
                $dto->locationId = array_key_first($locations);
            }

            if ($request->query->has('workObjectId')) {
                $object = $this->objectService->getById($request->query->getInt('workObjectId'));
                if ($object->isArchived()) {
                    $this->addFlash('error', 'Объект архивирован');

                    return $this->redirectToRoute('admin_work-object_show', ['id' => $object->getId()]);
                }
                $dto->workObjectId = $object->getId();
                $dto->clientId = $object->getClient()->getId();
            } elseif ($request->query->has('clientId')) {
                $dto->clientId = $this->clientService->getById($request->query->getInt('clientId'))->getId();
            }
        }

        $form = $this->createForm(WorkOrderSaveType::class, $dto, [
            'location_ids' => $locationIds,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->denyAccessUnlessGranted(LocationVoter::MANAGE, $this->locationService->getById($dto->locationId));
            try {
                $workOrder = $this->service->create($dto, $user);
                $this->addFlash('success', 'Заказ-наряд создан');

                return $this->redirectToRoute('admin_work-order_show', ['id' => $workOrder->getId()]);
            } catch (LocationClosedException $e) {
                $form->get('locationId')->addError(new FormError($e->getMessage()));
            } catch (WorkOrderConflictException $e) {
                $form->get('workObjectId')->addError(new FormError($e->getMessage()));
            } catch (ProductPriceChangedException $e) {
                $form->addError(new FormError($e->getMessage()));
                $priceChanged = true;
            } catch (AbstractBusinessException $e) {
                $form->addError(new FormError($e->getMessage()));
            }
        }

        return $this->render('work_order/admin/work_order/create.html.twig', [
            'form' => $form,
            'priceChanged' => $priceChanged ?? false,
        ]);
    }

    /**
     * @throws AccessDeniedException
     * @throws WorkOrderNotFoundException
     */
    #[Route(path: '/{id}/edit', name: 'edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request): Response
    {
        $order = $this->getAccessibleWorkOrder($id);
        $dto = WorkOrderSaveDto::fromWorkOrder($order);
        $form = $this->createForm(WorkOrderSaveType::class, $dto, ['mode' => 'edit']);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->service->update($id, $dto);
                $this->addFlash('success', 'Заказ-наряд изменён');

                return $this->redirectToRoute('admin_work-order_show', [
                    'id' => $id,
                    'origin' => $request->query->all('origin'),
                ]);
            } catch (WorkOrderConflictException $e) {
                $form->addError(new FormError($e->getMessage()));
            }
        }

        return $this->render('work_order/admin/work_order/edit.html.twig', ['form' => $form, 'returnOrderId' => $id]);
    }

    /**
     * @throws AccessDeniedException
     * @throws WorkOrderNotFoundException
     */
    #[Route(
        path: '/{id}/{action}',
        name: 'change_status',
        requirements: ['action' => 'close|cancel', 'id' => '\d+'],
        methods: ['POST'],
    )]
    public function changeStatus(int $id, string $action, #[CurrentUser] User $user, Request $request): Response
    {
        $tokenId = 'work-order_' . $action;

        if (!$this->isCsrfTokenValid($tokenId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Недействительный CSRF-токен');
        }

        $this->getAccessibleWorkOrder($id);

        try {
            if ($action === 'close') {
                $this->service->close($id, $user);
                $this->addFlash('success', 'Заказ-наряд закрыт и ожидает оплаты');

                return $this->redirectAfterAction($request, $id, $request->request->getBoolean('toPayment'));
            } else {
                $this->service->cancel($id, $user);
                $this->addFlash('success', 'Заказ-наряд отменён');
            }
        } catch (WorkOrderConflictException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectAfterAction($request, $id);
    }

    private function redirectAfterAction(Request $request, int $id, bool $payment = false): Response
    {
        if ($payment || $request->query->getString('from') === 'order') {
            return $this->redirectToRoute('admin_work-order_show', [
                'id' => $id,
                'origin' => $request->query->all('origin'),
                '_fragment' => $payment ? 'payment' : null,
            ]);
        }

        return $this->redirectToRoute('admin_work-order_list', [
            'page' => max(1, $request->query->getInt('page', 1)),
            'work_order_filter' => $request->query->all('work_order_filter'),
        ]);
    }

    /**
     * @throws AccessDeniedException
     * @throws WorkOrderNotFoundException
     */
    private function getAccessibleWorkOrder(int $id, bool $withRelations = false): WorkOrder
    {
        $order = $this->service->getById($id, withRelations: $withRelations);
        $this->denyAccessUnlessGranted(LocationVoter::MANAGE, $order->getLocation());

        return $order;
    }
}
