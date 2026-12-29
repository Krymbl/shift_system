<?php

declare(strict_types=1);

namespace App\Customer\Controller\Admin;

use App\Customer\Dto\ClientDto;
use App\Customer\Dto\ClientLinkDto;
use App\Customer\Dto\ClientSaveDto;
use App\Customer\Dto\Filter\ClientFilterDto;
use App\Customer\Exception\ClientAlreadyExistsException;
use App\Customer\Exception\ClientDeletionNotAllowedException;
use App\Customer\Exception\ClientHasRelatedDataException;
use App\Customer\Exception\ClientLinkNotAllowedException;
use App\Customer\Exception\ClientNotFoundException;
use App\Customer\Form\ClientLinkType;
use App\Customer\Form\ClientSaveType;
use App\Customer\Form\Filter\ClientFilterType;
use App\Customer\Service\ClientService;
use App\Customer\Voter\ClientVoter;
use App\Identity\Dto\UserDto;
use App\Identity\Entity\User;
use App\Identity\Exception\UserDeactivatedException;
use App\Identity\Exception\UserEmailAlreadyTakenException;
use App\Identity\Exception\UserNotFoundException;
use App\Identity\Exception\UserPhoneAlreadyTakenException;
use App\Identity\Service\UserService;
use App\Identity\Voter\UserVoter;
use App\Organization\Service\EmployeeAssignmentService;
use App\WorkOrder\Dto\Filter\WorkObjectFilterDto;
use App\WorkOrder\Service\WorkObjectService;
use App\WorkOrder\Service\WorkOrderService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route(path: '/admin/client', name: 'admin_client_')]
final class ClientController extends AbstractController
{
    public function __construct(
        private readonly ClientService $service,
        private readonly Security $security,
        private readonly UserService $userService,
        #[Autowire(lazy: true)]
        private readonly EmployeeAssignmentService $assignmentService,
        #[Autowire(lazy: true)]
        private readonly WorkObjectService $objectService,
        #[Autowire(lazy: true)]
        private readonly WorkOrderService $orderService,
    ) {
    }

    /**
     * @throws ClientNotFoundException
     */
    #[Route(path: '/{id}', name: 'show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(
        int $id,
        #[CurrentUser] User $user,
    ): Response {
        $client = $this->service->getById($id, withUser: true);

        $locationIds = $this->assignmentService->getAccessibleLocationIds($user);
        $filters = new WorkObjectFilterDto();
        $filters->clientId = $id;
        $filters->active = true;

        return $this->render('customer/admin/client/show.html.twig', [
            'objects' => $this->objectService->getPage(1, $filters)->getItems(),
            'orders' => $this->orderService->getRecentBySubject($client, $locationIds, open: true),
            'hasLocations' => $locationIds !== [],
            'client' => ClientDto::fromClient($client),
            'userId' => $client->getUser()->getId(),
            'canDelete' => $this->isGranted(ClientVoter::DELETE, $client)
                && !$this->service->hasRelatedData($client),
        ]);
    }

    #[Route(path: '/', name: 'list', methods: ['GET'])]
    public function list(Request $request): Response
    {
        $filters = new ClientFilterDto();
        $form = $this->createForm(ClientFilterType::class, $filters);
        $form->handleRequest($request);

        $parameters = ['form' => $form];
        if (!$form->isSubmitted() || $form->isValid()) {
            $parameters['page'] = $this->service->getPage($request->query->getInt('page', 1), $filters);
        }

        return $this->render('customer/admin/client/list.html.twig', $parameters);
    }

    #[Route(path: '/create', name: 'create', methods: ['GET', 'POST'])]
    public function create(Request $request): Response
    {
        $dto = new ClientSaveDto();
        $form = $this->createForm(ClientSaveType::class, $dto, [
            'mode' => 'create',
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $client = $this->service->create($dto);
                $this->addFlash('success', 'Клиент создан');

                return $this->redirectToRoute('admin_client_show', ['id' => $client->getId()]);
            } catch (UserPhoneAlreadyTakenException $e) {
                $form->get('user')->get('phone')->addError(new FormError($e->getMessage()));
            } catch (UserEmailAlreadyTakenException) {
                $form->get('user')->get('email')->addError(new FormError(
                    'Учётная запись с такой почтой уже есть. Привяжите клиента из карточки пользователя'
                ));
            }
        }

        return $this->render('customer/admin/client/create.html.twig', [
            'form' => $form,
        ]);
    }

    /**
     * @throws AccessDeniedException
     * @throws ClientNotFoundException
     */
    #[Route(path: '/{id}/edit', name: 'edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request, #[CurrentUser] User $user): Response
    {
        $client = $this->service->getById($id, withUser: true);
        $account = $client->getUser();
        $canEditUser = !$account->isDeactivated() && $this->isGranted(UserVoter::EDIT, $account);
        $dto = ClientSaveDto::fromClient($client, $canEditUser);

        $form = $this->createForm(ClientSaveType::class, $dto, [
            'mode' => 'edit',
            'edit_user' => $canEditUser,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->service->update($id, $dto, $user);
                $this->addFlash('success', 'Данные клиента обновлены');

                return $this->redirectToRoute('admin_client_show', ['id' => $client->getId()]);
            } catch (UserPhoneAlreadyTakenException $e) {
                $form->get('user')->get('phone')->addError(new FormError($e->getMessage()));
            } catch (UserDeactivatedException $e) {
                $this->addFlash('error', $e->getMessage());

                return $this->redirectToRoute('admin_client_show', ['id' => $id]);
            }
        }

        return $this->render('customer/admin/client/edit.html.twig', [
            'form' => $form,
        ]);
    }

    /**
     * @throws ClientLinkNotAllowedException
     * @throws UserNotFoundException
     */
    #[Route(path: '/link/{userId}', name: 'link', requirements: ['userId' => '\d+'], methods: ['GET', 'POST'])]
    public function link(int $userId, Request $request, #[CurrentUser] User $actor): Response
    {
        $user = $this->userService->getById($userId);

        if (!$this->isGranted(UserVoter::LINK_CLIENT, $user)) {
            if (!$user->isDeactivated() && !$user->isClient()) {
                throw new ClientLinkNotAllowedException();
            }

            $this->addFlash(
                'error',
                $user->isDeactivated() ? 'Пользователь деактивирован' : 'Профиль клиента уже привязан'
            );

            return $this->redirectToRoute('admin_user_show', ['id' => $userId]);
        }

        $dto = new ClientLinkDto();
        $form = $this->createForm(ClientLinkType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $client = $this->service->link($dto, $userId, $actor);
                if ($actor->getId() === $userId) {
                    $this->security->login($client->getUser());
                }

                $this->addFlash('success', 'Клиент создан');

                return $this->redirectToRoute('admin_client_show', ['id' => $client->getId()]);
            } catch (ClientAlreadyExistsException | ClientLinkNotAllowedException $e) {
                $this->addFlash('error', $e->getMessage());

                return $this->redirectToRoute('admin_user_show', ['id' => $userId]);
            }
        }

        return $this->render('customer/admin/client/link.html.twig', [
            'form' => $form,
            'user' => UserDto::fromUser($user),
        ]);
    }

    /**
     * @throws AccessDeniedException
     * @throws ClientNotFoundException
     */
    #[Route(path: '/{id}/delete', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid(id: 'client_delete')]
    public function delete(int $id, #[CurrentUser] User $user): Response
    {
        $client = $this->service->getById($id, withUser: true);
        $this->denyAccessUnlessGranted(UserVoter::MANAGE, $client->getUser());

        try {
            $this->service->delete($id, $user);
            $this->addFlash('success', "Успешно удален клиент с id $id");

            return $this->redirectToRoute('admin_client_list');
        } catch (ClientDeletionNotAllowedException | ClientHasRelatedDataException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('admin_client_show', ['id' => $id]);
    }
}
