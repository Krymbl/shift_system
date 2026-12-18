<?php

declare(strict_types=1);

namespace App\Customer\Controller\Admin;

use App\Customer\Dto\ClientDto;
use App\Customer\Dto\ClientLinkDto;
use App\Customer\Dto\ClientSaveDto;
use App\Customer\Exception\ClientAlreadyExistsException;
use App\Customer\Exception\ClientDeletionNotAllowedException;
use App\Customer\Exception\ClientHasRelatedDataException;
use App\Customer\Exception\ClientNotFoundException;
use App\Customer\Form\ClientLinkType;
use App\Customer\Form\ClientSaveType;
use App\Customer\Voter\ClientVoter;
use App\Customer\Service\ClientService;
use App\Identity\Dto\UserDto;
use App\Identity\Entity\User;
use App\Identity\Exception\UserDeactivatedException;
use App\Identity\Exception\UserEmailAlreadyTakenException;
use App\Identity\Exception\UserNotFoundException;
use App\Identity\Exception\UserPhoneAlreadyTakenException;
use App\Identity\Service\UserService;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route(path: '/admin/client', name: 'admin_client_')]
final class ClientController extends AbstractController
{
    public function __construct(
        private readonly ClientService $clientService,
        private readonly UserService $userService,
    ) {
    }

    /**
     * @throws ClientNotFoundException
     */
    #[Route(path: '/{id}', name: 'index', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function index(int $id): Response
    {
        $client = $this->clientService->getById($id);

        return $this->render('customer/admin/client/index.html.twig', [
            'client' => ClientDto::fromClient($client),
            'canDelete' => $this->isGranted(ClientVoter::DELETE, $client)
                && !$this->clientService->hasRelatedData($client),
        ]);
    }

    #[Route(path: '/', name: 'list', methods: ['GET'])]
    public function list(): Response
    {
        return $this->render('customer/admin/client/list.html.twig', [
            'clients' => $this->clientService->getAll(),
        ]);
    }

    /** @throws UniqueConstraintViolationException */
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
                $client = $this->clientService->create($dto);
                $this->addFlash('success', 'Клиент создан');

                return $this->redirectToRoute('admin_client_index', ['id' => $client->getId()]);
            } catch (UserPhoneAlreadyTakenException $e) {
                $form->get('user')->get('phone')->addError(new FormError($e->getMessage()));
            } catch (UserEmailAlreadyTakenException) {
                $form->get('user')->get('email')->addError(new FormError(
                    'Учётная запись с такой почтой уже есть. Обратитесь к суперадминистратору для привязки клиента'
                ));
                //todo может лучше json отправлять и подтверждалку через модалку
            }
        }

        return $this->render('customer/admin/client/create.html.twig', [
            'form' => $form,
        ]);
    }

    /**
     * @throws ClientNotFoundException
     * @throws UniqueConstraintViolationException
     * @throws UserNotFoundException
     * @throws UserEmailAlreadyTakenException
     */
    #[Route(path: '/{id}/edit', name: 'edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request): Response
    {
        $client = $this->clientService->getById($id);
        $dto = ClientSaveDto::fromClient($client);

        $form = $this->createForm(ClientSaveType::class, $dto, [
            'mode' => 'edit',
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->clientService->update($client, $dto);
                $this->addFlash('success', 'Данные клиента обновлены');

                return $this->redirectToRoute('admin_client_index', ['id' => $client->getId()]);
            } catch (UserPhoneAlreadyTakenException $e) {
                $form->get('user')->get('phone')->addError(new FormError($e->getMessage()));
            } catch (UserDeactivatedException $e) {
                $this->addFlash('error', $e->getMessage());
            }
        }

        return $this->render('customer/admin/client/edit.html.twig', [
            'form' => $form,
        ]);
    }

    /**
     * @throws UserNotFoundException
     * @throws UniqueConstraintViolationException
     */
    #[Route(path: '/link/{userId}', name: 'link', requirements: ['userId' => '\d+'], methods: ['GET', 'POST'])]
    public function link(int $userId, Request $request): Response
    {
        $dto = new ClientLinkDto();
        $form = $this->createForm(ClientLinkType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $client = $this->clientService->link($dto, $userId);
                $this->addFlash('success', 'Клиент создан');

                return $this->redirectToRoute('admin_client_index', ['id' => $client->getId()]);
            } catch (ClientAlreadyExistsException | UserDeactivatedException $e) {
                $this->addFlash('error', $e->getMessage());
            }
        }

        return $this->render('customer/admin/client/link.html.twig', [
            'form' => $form,
            'user' => UserDto::fromUser($this->userService->getById($userId)),
        ]);
    }

    /**
     * @throws ClientNotFoundException
     */
    #[Route(path: '/{id}/delete', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid(id: 'client_delete')]
    public function delete(int $id, #[CurrentUser] User $user): Response
    {
        $this->denyAccessUnlessGranted(ClientVoter::DELETE, $this->clientService->getById($id));

        try {
            $this->clientService->delete($id, $user);
            $this->addFlash('success', "Успешно удален клиент с id $id");

            return $this->redirectToRoute('admin_client_list');
        } catch (ClientDeletionNotAllowedException | ClientHasRelatedDataException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('admin_client_index', ['id' => $id]);
    }
}
