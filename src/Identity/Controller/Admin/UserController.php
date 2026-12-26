<?php

declare(strict_types=1);

namespace App\Identity\Controller\Admin;

use App\Identity\Dto\Filter\UserFilterDto;
use App\Identity\Dto\UserDto;
use App\Identity\Dto\UserSaveDto;
use App\Identity\Entity\User;
use App\Identity\Exception\FirstLoginCodeUnavailableException;
use App\Identity\Exception\UserActivationNotAllowedException;
use App\Identity\Exception\UserDeactivationNotAllowedException;
use App\Identity\Exception\UserDeactivatedException;
use App\Identity\Exception\UserDeletionNotAllowedException;
use App\Identity\Exception\UserHasRelatedDataException;
use App\Identity\Exception\UserNotFoundException;
use App\Identity\Exception\UserPhoneAlreadyTakenException;
use App\Identity\Form\Filter\UserFilterType;
use App\Identity\Form\UserSaveType;
use App\Identity\Service\UserService;
use App\Identity\Voter\UserVoter;
use Doctrine\DBAL\Exception as DatabaseException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Messenger\Exception\ExceptionInterface as MessengerException;
use Symfony\Component\Mime\Exception\RfcComplianceException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route(path: '/admin/user', name: 'admin_user_')]
final class UserController extends AbstractController
{
    public function __construct(
        private readonly UserService $service,
    ) {
    }

    /**
     * @throws AccessDeniedException
     * @throws UserNotFoundException
     */
    #[Route(
        path: '/{id}/first-login-code',
        name: 'issue_first_login_code',
        requirements: ['id' => '\d+'],
        methods: ['POST'],
    )]
    public function issueFirstLoginCode(int $id, Request $request, #[CurrentUser] User $actor): Response
    {
        $tokenId = 'first_login_code_' . $id;

        if (!$this->isCsrfTokenValid($tokenId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Недействительный CSRF-токен');
        }
        $account = $this->service->getById($id);
        $this->denyAccessUnlessGranted(UserVoter::MANAGE, $account);

        try {
            $code = $this->service->issueFirstLoginCode($id, $actor);
            $this->addFlash('success', 'Код первого входа действует сутки: ' . $code);
            try {
                $this->service->sendFirstLoginCode($account, $code);
                $this->addFlash('success', 'Письмо с кодом поставлено в очередь');
            } catch (TransportExceptionInterface | MessengerException | DatabaseException | RfcComplianceException) {
                $this->addFlash('warning', 'Не удалось отправить письмо. Передайте код пользователю лично');
            }
        } catch (FirstLoginCodeUnavailableException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('admin_user_show', ['id' => $id]);
    }

    /**
     * @throws UserNotFoundException
     */
    #[Route(path: '/{id}', name: 'show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id): Response
    {
        $user = $this->service->getById($id);

        return $this->render('identity/admin/user/show.html.twig', [
            'user' => UserDto::fromUser($user),
            'canEdit' => !$user->isDeactivated() && $this->isGranted(UserVoter::EDIT, $user),
            'canDelete' => $this->isGranted(UserVoter::DELETE, $user),
            'canLinkEmployee' => $this->isGranted(UserVoter::LINK_EMPLOYEE, $user),
            'canLinkClient' => $this->isGranted(UserVoter::LINK_CLIENT, $user),
            'canIssueCode' => $this->isGranted(UserVoter::ISSUE_FIRST_LOGIN_CODE, $user),
            'canChangeStatus' => $this->isGranted(
                $user->isDeactivated() ? UserVoter::ACTIVATE : UserVoter::DEACTIVATE,
                $user,
            ),
        ]);
    }

    /**
     * @throws AccessDeniedException
     * @throws UserNotFoundException
     */
    #[Route(path: '/{id}/edit', name: 'edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request, #[CurrentUser] User $actor): Response
    {
        $account = $this->service->getById($id);
        $this->denyAccessUnlessGranted(UserVoter::EDIT, $account);

        try {
            $this->service->ensureActive($account);
            $dto = UserSaveDto::fromUser($account);
            $form = $this->createForm(UserSaveType::class, $dto);
            $form->handleRequest($request);

            if ($form->isSubmitted() && $form->isValid()) {
                $this->service->update($id, $dto, $actor);
                $this->addFlash('success', 'Данные пользователя обновлены');

                return $this->redirectToRoute('admin_user_show', ['id' => $id]);
            }
        } catch (UserPhoneAlreadyTakenException $e) {
            $form->get('phone')->addError(new FormError($e->getMessage()));
        } catch (UserDeactivatedException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('admin_user_show', ['id' => $id], Response::HTTP_SEE_OTHER);
        }

        return $this->render('identity/admin/user/edit.html.twig', ['form' => $form, 'id' => $id]);
    }

    #[Route(path: '/', name: 'list', methods: ['GET'])]
    public function list(Request $request): Response
    {
        $filters = new UserFilterDto();
        $form = $this->createForm(UserFilterType::class, $filters);
        $form->handleRequest($request);

        $parameters = ['form' => $form];
        if (!$form->isSubmitted() || $form->isValid()) {
            $parameters['page'] = $this->service->getPage($request->query->getInt('page', 1), $filters);
        }

        return $this->render('identity/admin/user/list.html.twig', $parameters);
    }

    /**
     * @throws AccessDeniedException
     * @throws UserNotFoundException
     */
    #[Route(
        path: '/{id}/{action}',
        name: 'change_status',
        requirements: ['action' => 'activate|deactivate', 'id' => '\d+'],
        methods: ['POST'],
    )]
    public function changeStatus(
        int $id,
        string $action,
        Request $request,
        #[CurrentUser] User $actor,
    ): Response {
        $tokenId = 'user_' . $action;

        if (!$this->isCsrfTokenValid($tokenId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Недействительный CSRF-токен');
        }

        $account = $this->service->getById($id);
        $this->denyAccessUnlessGranted(UserVoter::CHANGE_STATUS, $account);

        try {
            if ($action === 'activate') {
                $this->service->activate($id, $actor);
                $message = 'Пользователь активирован';
            } else {
                $this->service->deactivate($id, $actor);
                $message = 'Пользователь деактивирован';
            }

            $this->addFlash('success', $message);
        } catch (UserActivationNotAllowedException | UserDeactivationNotAllowedException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('admin_user_show', ['id' => $id]);
    }

    /**
     * @throws AccessDeniedException
     * @throws UserNotFoundException
     */
    #[Route(path: '/{id}/delete', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid(id: 'user_delete')]
    public function delete(int $id, #[CurrentUser] User $actor): Response
    {
        $account = $this->service->getById($id);
        $this->denyAccessUnlessGranted(UserVoter::MANAGE, $account);

        try {
            $this->service->delete($id, $actor);
            $this->addFlash('success', 'Учётная запись удалена');
        } catch (UserDeletionNotAllowedException | UserHasRelatedDataException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('admin_user_show', ['id' => $id]);
        }

        return $this->redirectToRoute('admin_user_list');
    }
}
