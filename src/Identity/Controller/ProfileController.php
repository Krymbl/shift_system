<?php

declare(strict_types=1);

namespace App\Identity\Controller;

use App\Identity\Dto\UserDto;
use App\Identity\Dto\UserSaveDto;
use App\Identity\Dto\UserUpdateEmailDto;
use App\Identity\Dto\UserUpdatePasswordDto;
use App\Identity\Entity\User;
use App\Identity\Exception\UserCredentialsChangedException;
use App\Identity\Exception\UserDeactivatedException;
use App\Identity\Exception\UserEmailAlreadyTakenException;
use App\Identity\Exception\UserNotFoundException;
use App\Identity\Exception\UserPhoneAlreadyTakenException;
use App\Identity\Form\UserSaveType;
use App\Identity\Form\UserUpdateEmailType;
use App\Identity\Form\UserUpdatePasswordType;
use App\Identity\Service\UserService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route(path: '/profile', name: 'profile_')]
final class ProfileController extends AbstractController
{
    public function __construct(
        private readonly UserService $service,
    ) {
    }

    #[Route(path: '/', name: 'show', methods: ['GET'])]
    public function show(#[CurrentUser] User $user): Response
    {
        $dto = UserDto::fromUser($user);

        return $this->render('identity/user/profile/show.html.twig', [
            'user' => $dto,
        ]);
    }

    /**
     * @throws AccessDeniedException
     * @throws UserNotFoundException
     */
    #[Route(path: '/edit', name: 'edit', methods: ['GET', 'POST'])]
    public function edit(#[CurrentUser] User $user, Request $request): Response
    {
        $dto = UserSaveDto::fromUser($user);
        $form = $this->createForm(UserSaveType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->service->update($user->getId(), $dto, $user);
                $this->addFlash('success', 'Данные учетной записи обновлены');

                return $this->redirectToRoute('profile_show');
            } catch (UserPhoneAlreadyTakenException $e) {
                $form->get('phone')->addError(new FormError($e->getMessage()));
            } catch (UserDeactivatedException $e) {
                $this->addFlash('error', $e->getMessage());

                return $this->redirectToRoute('profile_show', [], Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('identity/user/profile/edit.html.twig', [
            'form' => $form,
        ]);
    }

    /**
     * @throws UserNotFoundException
     */
    #[Route(path: '/password', name: 'change_password', methods: ['GET', 'POST'])]
    public function changePassword(#[CurrentUser] User $user, Request $request): Response
    {
        $dto = new UserUpdatePasswordDto();
        $form = $this->createForm(UserUpdatePasswordType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->service->updatePassword($user, $dto);

                $this->addFlash('success', 'Пароль успешно обновлен');

                return $this->redirectToRoute('profile_show');
            } catch (UserCredentialsChangedException $e) {
                $form->get('currentPassword')->addError(new FormError($e->getMessage()));
            } catch (UserDeactivatedException $e) {
                $this->addFlash('error', $e->getMessage());

                return $this->redirectToRoute('profile_show', [], Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('identity/user/profile/edit.html.twig', [
            'heading' => 'Сменить пароль',
            'form' => $form,
        ]);
    }

    /** @throws UserNotFoundException */
    #[Route(path: '/email', name: 'change_email', methods: ['GET', 'POST'])]
    public function changeEmail(#[CurrentUser] User $user, Request $request): Response
    {
        $dto = UserUpdateEmailDto::fromUser($user);
        $form = $this->createForm(UserUpdateEmailType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->service->updateEmail($user, $dto);

                $this->addFlash('success', 'Почта успешно обновлена');

                return $this->redirectToRoute('profile_show');
            } catch (UserCredentialsChangedException $e) {
                $form->get('currentPassword')->addError(new FormError($e->getMessage()));
            } catch (UserEmailAlreadyTakenException $e) {
                $form->get('email')->addError(new FormError($e->getMessage()));
            } catch (UserDeactivatedException $e) {
                $this->addFlash('error', $e->getMessage());

                return $this->redirectToRoute('profile_show', [], Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('identity/user/profile/edit.html.twig', [
            'heading' => 'Изменить почту',
            'form' => $form,
        ]);
    }
}
