<?php

declare(strict_types=1);

namespace App\Identity\Controller;

use App\Identity\Dto\UserFirstLoginDto;
use App\Identity\Exception\InvalidFirstLoginCodeException;
use App\Identity\Form\UserFirstLoginType;
use App\Identity\Service\UserService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class FirstLoginController extends AbstractController
{
    public function __construct(
        private readonly UserService $service,
    ) {
    }

    #[Route(path: '/first-login', name: 'first_login', methods: ['GET', 'POST'])]
    public function setInitialPassword(Request $request): Response
    {
        $dto = new UserFirstLoginDto();
        $form = $this->createForm(UserFirstLoginType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->service->setInitialPassword($dto);
                $this->addFlash('success', 'Пароль установлен. Теперь можно войти');

                return $this->redirectToRoute('login');
            } catch (InvalidFirstLoginCodeException $e) {
                $this->addFlash('error', $e->getMessage());
            }
        }

        return $this->render('identity/first_login.html.twig', ['form' => $form]);
    }
}
