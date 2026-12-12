<?php

declare(strict_types=1);

namespace App\Identity\Controller;

use App\Identity\Dto\UserFirstLoginDto;
use App\Identity\Exception\UserNotFoundException;
use App\Identity\Form\UserFirstLoginType;
use App\Identity\Service\UserService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class FirstLoginController extends AbstractController
{

    public function __construct(
        private readonly UserService $userService,
    ) {
    }

    /**
     * @throws UserNotFoundException
     */
    #[Route('/first-login', name: 'first_login', methods: ['GET', 'POST'])]
    public function activate(Request $request): Response
    {
        $dto = new UserFirstLoginDto();
        $form = $this->createForm(UserFirstLoginType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            try {
                $this->userService->activateInvitation($dto);
                $this->addFlash('success', 'Пароль установлен. Теперь можно войти');

                return $this->redirectToRoute('login');
            } catch (UserActivateInvitationException $e) {
                $this->addFlash('error', $e->getMessage());
            }
        }

        return $this->render('identity/user/profile/edit.html.twig', ['form' => $form, 'heading' => 'Первый вход']);
    }
}
