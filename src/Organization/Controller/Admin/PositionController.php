<?php

declare(strict_types=1);

namespace App\Organization\Controller\Admin;

use App\Organization\Dto\PositionSaveDto;
use App\Organization\Exception\PositionAlreadyArchivedException;
use App\Organization\Exception\PositionArchivedException;
use App\Organization\Exception\PositionHasRelatedDataException;
use App\Organization\Exception\PositionNameAlreadyTakenException;
use App\Organization\Exception\PositionNotArchivedException;
use App\Organization\Exception\PositionNotFoundException;
use App\Organization\Form\PositionSaveType;
use App\Organization\Service\PositionService;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route(path: '/admin/position', name: 'admin_position_')]
final class PositionController extends AbstractController
{
    public function __construct(
        private PositionService $positionService
    ){

    }

    /**
     * @throws PositionNotFoundException
     */
    #[Route(path: '/{id}', name: 'index', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function index(int $id): Response
    {
        $position = $this->positionService->getById($id);

        return $this->render('organization/admin/position/index.html.twig', [
            'position' => $position,
        ]);
    }

    #[Route(path: '/', name: 'list', methods: ['GET'])]
    public function list(): Response
    {
        $positions = $this->positionService->getAll();

        return $this->render('organization/admin/position/list.html.twig', [
            'positions' => $positions,
        ]);
    }

    /**
     * @throws UniqueConstraintViolationException
     */
    #[Route(path: '/create', name: 'create', methods: ['GET', 'POST'])]
    public function create(Request $request): Response
    {
        $dto = new PositionSaveDto();
        $form = $this->createForm(PositionSaveType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $position = $this->positionService->create($dto);
                $this->addFlash('success', 'Должность создана');

                return $this->redirectToRoute('admin_position_index', ['id' => $position->getId()]);
            } catch (PositionNameAlreadyTakenException $e) {
                $form->get('name')->addError(new FormError($e->getMessage()));
            }
        }

        return $this->render('organization/admin/position/create.html.twig', [
            'form' => $form,
        ]);
    }

    /**
     * @throws PositionNotFoundException
     * @throws UniqueConstraintViolationException
     */
    #[Route(path: '/edit/{id}', name: 'edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request): Response
    {
        $position = $this->positionService->getById($id);
        $dto = PositionSaveDto::fromPosition($position);

        $form = $this->createForm(PositionSaveType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->positionService->update($position, $dto);
                $this->addFlash('success', 'Данные должности обновлены');

                return $this->redirectToRoute('admin_position_index', ['id' => $position->getId()]);
            } catch (PositionNameAlreadyTakenException $e) {
                $form->get('name')->addError(new FormError($e->getMessage()));
            } catch (PositionArchivedException $e) {
                $this->addFlash('error', $e->getMessage());
            }
        }

        return $this->render('organization/admin/position/edit.html.twig', [
            'form' => $form,
        ]);
    }

    /**
     * @throws PositionNotFoundException
     */
    #[Route(path: '/delete/{id}', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid(id: 'position_delete')]
    public function delete(int $id): Response
    {
        $position = $this->positionService->getById($id);
        try {
            $this->positionService->delete($position);
            $this->addFlash('success', "Успешно удалена Должность с id $id");

            return $this->redirectToRoute('admin_position_list');
        } catch (PositionHasRelatedDataException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('admin_position_index', ['id' => $position->getId()]);
    }


    /**
     * @throws PositionNotFoundException
     */
    #[Route(
        path: '/{action}/{id}',
        name: 'change_status',
        requirements: ['action' => 'archive|unarchive', 'id' => '\d+'],
        methods: ['POST'],
    )]
    public function changeStatus(int $id, string $action, Request $request): Response
    {
        $tokenId = 'position_'.$action;

        if (!$this->isCsrfTokenValid($tokenId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Недействительный CSRF-токен.');
        }

        $position = $this->positionService->getById($id);

        try {
            if ($action === 'unarchive') {
                $this->positionService->unarchive($position);
                $message = 'Должность открыта';
            } else {
                $this->positionService->archive($position);
                $message = 'Должность закрыта';
            }

            $this->addFlash('success', $message);
        } catch (PositionAlreadyArchivedException|PositionNotArchivedException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('admin_position_index', ['id' => $id]);
    }
}
