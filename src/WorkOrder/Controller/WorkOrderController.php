<?php

declare(strict_types=1);

namespace App\WorkOrder\Controller;

use App\Dashboard\Service\ClientDashboardService;
use App\Identity\Entity\User;
use App\WorkOrder\Dto\Filter\WorkOrderFilterDto;
use App\WorkOrder\Exception\WorkObject\WorkObjectNotFoundException;
use App\WorkOrder\Exception\WorkOrder\WorkOrderNotFoundException;
use App\WorkOrder\Form\Filter\WorkOrderFilterType;
use App\WorkOrder\Service\WorkObjectService;
use App\WorkOrder\Service\WorkOrderService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class WorkOrderController extends AbstractController
{
    public function __construct(
        private readonly WorkOrderService $service,
        private readonly WorkObjectService $workObjectService,
        #[Autowire(lazy: true)]
        private readonly ClientDashboardService $dashboard,
    ) {
    }

    /**
     * @throws WorkOrderNotFoundException
     */
    #[Route(path: '/work-order/{id}', name: 'work-order_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id, #[CurrentUser] User $user): Response
    {
        $order = $this->service->getByIdForUser($id, $user);

        return $this->render('work_order/show.html.twig', [
            'details' => $this->service->getDetails($order),
            'object' => $this->service->getClientObject($order),
            'manage' => false,
        ]);
    }

    #[Route(path: '/work-order/objects', name: 'work-object_mine', methods: ['GET'])]
    public function objects(#[CurrentUser] User $user): Response
    {
        return $this->render('work_order/my_objects.html.twig', $this->dashboard->getObjects($user));
    }

    /** @throws WorkObjectNotFoundException */
    #[Route(path: '/work-order/mine', name: 'work-order_mine', methods: ['GET'])]
    #[Route(
        path: '/work-order/objects/{objectId}/history',
        name: 'work-object_history',
        requirements: ['objectId' => '\d+'],
        methods: ['GET'],
    )]
    public function mine(Request $request, #[CurrentUser] User $user, ?int $objectId = null): Response
    {
        $object = $objectId === null ? null : $this->workObjectService->getByIdForUser($objectId, $user);
        $filters = new WorkOrderFilterDto();
        $form = $this->createForm(WorkOrderFilterType::class, $filters);
        $form->handleRequest($request);

        $parameters = ['form' => $form, 'object' => $object];
        if (!$form->isSubmitted() || $form->isValid()) {
            $parameters['page'] = $this->service->getPageByUser(
                $user,
                $request->query->getInt('page', 1),
                $filters,
                $object,
            );
            $parameters['summaries'] = $this->service->getOpenSummaries($parameters['page']->getItems());
            $parameters['objects'] = array_map($this->service->getClientObject(...), $parameters['page']->getItems());
        }

        return $this->render('work_order/my_orders.html.twig', $parameters);
    }
}
