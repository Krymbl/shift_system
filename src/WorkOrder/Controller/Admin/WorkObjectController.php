<?php

declare(strict_types=1);

namespace App\WorkOrder\Controller\Admin;

use App\Customer\Exception\ClientNotFoundException;
use App\Customer\Service\ClientService;
use App\Identity\Entity\User;
use App\Organization\Service\EmployeeAssignmentService;
use App\WorkOrder\Dto\Filter\WorkObjectFilterDto;
use App\WorkOrder\Dto\WorkObjectSaveDto;
use App\WorkOrder\Entity\WorkObject;
use App\WorkOrder\Exception\WorkObject\WorkObjectIdentifierAlreadyTakenException;
use App\WorkOrder\Exception\WorkObject\WorkObjectNotFoundException;
use App\WorkOrder\Exception\WorkOrder\WorkOrderConflictException;
use App\WorkOrder\Form\Filter\WorkObjectFilterType;
use App\WorkOrder\Form\WorkObjectSaveType;
use App\WorkOrder\Service\WorkObjectService;
use App\WorkOrder\Service\WorkOrderService;
use App\WorkOrder\Voter\WorkObjectVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route(path: '/admin/work-object', name: 'admin_work-object_')]
final class WorkObjectController extends AbstractController
{
    public function __construct(
        private readonly WorkObjectService $service,
        private readonly ClientService $clientService,
        #[Autowire(lazy: true)]
        private readonly EmployeeAssignmentService $assignmentService,
        #[Autowire(lazy: true)]
        private readonly WorkOrderService $orderService,
    ) {
    }

    /** @throws WorkObjectNotFoundException */
    #[Route(path: '/{id}', name: 'show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id, #[CurrentUser] User $user): Response
    {
        $object = $this->service->getById($id);
        $locationIds = $this->assignmentService->getAccessibleLocationIds($user);

        return $this->render('work_order/work_object_show.html.twig', [
            'history' => $this->orderService->getRecentBySubject($object, $locationIds, open: false),
            'object' => $object,
            'orders' => $this->orderService->getRecentBySubject($object, $locationIds, open: true),
            'hasLocations' => $locationIds !== [],
        ]);
    }

    #[Route(path: '/', name: 'list', methods: ['GET'])]
    public function list(Request $request): Response
    {
        $filters = new WorkObjectFilterDto();
        $form = $this->createForm(WorkObjectFilterType::class, $filters);
        $form->handleRequest($request);

        $parameters = ['form' => $form];
        if (!$form->isSubmitted() || $form->isValid()) {
            $parameters['page'] = $this->service->getPage($request->query->getInt('page', 1), $filters);
        }

        return $this->render('work_order/work_object_list.html.twig', $parameters);
    }

    /**
     * @throws ClientNotFoundException
     */
    #[Route(path: '/create', name: 'create', methods: ['GET', 'POST'])]
    public function create(Request $request): Response
    {
        /** @noinspection PhpUnhandledExceptionInspection */
        return $this->handleForm($request, null);
    }

    /**
     * @throws ClientNotFoundException
     * @throws WorkObjectNotFoundException
     */
    #[Route(path: '/{id}/edit', name: 'edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request): Response
    {
        $object = $this->service->getById($id);

        return $this->handleForm($request, $object);
    }

    /**
     * @throws ClientNotFoundException
     * @throws WorkObjectNotFoundException
     */
    private function handleForm(Request $request, ?WorkObject $object): Response
    {
        $dto = $object === null ? new WorkObjectSaveDto() : WorkObjectSaveDto::fromWorkObject($object);
        $clientId = $request->query->getInt('clientId');
        if ($object === null && $request->isMethod('GET') && $clientId > 0) {
            $dto->clientId = $this->clientService->getById($clientId)->getId();
        }

        $form = $this->createForm(WorkObjectSaveType::class, $dto, [
            'can_select_owner' => $object === null || $this->isGranted(WorkObjectVoter::CHANGE_OWNER, $object),
        ]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                if ($object === null) {
                    $object = $this->service->create($dto);
                    if ($clientId === $object->getClient()->getId()) {
                        return $this->redirectToRoute('admin_client_show', ['id' => $object->getClient()->getId()]);
                    }
                } else {
                    $this->service->update($object, $dto);
                }

                if ($request->query->getString('from') === 'object') {
                    return $this->redirectToRoute('admin_work-object_show', ['id' => $object->getId()]);
                }

                return $this->redirectToRoute('admin_work-object_list');
            } catch (WorkObjectIdentifierAlreadyTakenException $e) {
                $form->get('identifier')->addError(new FormError($e->getMessage()));
            } catch (WorkOrderConflictException $e) {
                $form->addError(new FormError($e->getMessage()));
            }
        }

        return $this->render('work_order/work_object_form.html.twig', ['form' => $form]);
    }

    /**
     * @throws AccessDeniedException
     * @throws WorkObjectNotFoundException
     */
    #[Route(
        path: '/{id}/{action}',
        name: 'change_status',
        requirements: ['id' => '\d+', 'action' => 'archive|reinstate|delete'],
        methods: ['POST'],
    )]
    public function changeStatus(int $id, string $action, Request $request): Response
    {
        $page = max(1, $request->query->getInt('page', 1));
        $filters = $request->query->all('work_object_filter');
        $tokenId = 'work-object_' . $action;

        if (!$this->isCsrfTokenValid($tokenId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Недействительный CSRF-токен');
        }

        $object = $this->service->getById($id);
        if ($action === 'delete') {
            $this->denyAccessUnlessGranted(WorkObjectVoter::DELETE, $object);
        }

        try {
            match ($action) {
                'delete' => $this->service->delete($object),
                'archive' => $this->service->archive($object),
                'reinstate' => $this->service->reinstate($object),
            };
            $deleted = $action === 'delete';
        } catch (WorkObjectIdentifierAlreadyTakenException | WorkOrderConflictException $e) {
            $this->addFlash('error', $e->getMessage());
            $deleted = false;
        }

        if (!$deleted && $request->query->getString('from') === 'object') {
            return $this->redirectToRoute('admin_work-object_show', ['id' => $id]);
        }

        return $this->redirectToRoute('admin_work-object_list', [
            'page' => $page,
            'work_object_filter' => $filters,
        ]);
    }
}
