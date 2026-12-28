<?php

declare(strict_types=1);

namespace App\Organization\Controller\Admin;

use App\Organization\Dto\Filter\PositionFilterDto;
use App\Organization\Dto\PositionSaveDto;
use App\Organization\Exception\Position\PositionAlreadyArchivedException;
use App\Organization\Exception\Position\PositionArchivedException;
use App\Organization\Exception\Position\PositionHasActiveAssignmentsException;
use App\Organization\Exception\Position\PositionHasRelatedDataException;
use App\Organization\Exception\Position\PositionNameAlreadyTakenException;
use App\Organization\Exception\Position\PositionNotArchivedException;
use App\Organization\Exception\Position\PositionNotFoundException;
use App\Organization\Form\Filter\PositionFilterType;
use App\Organization\Form\PositionSaveType;
use App\Organization\Service\PositionService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route(path: '/admin/position', name: 'admin_position_')]
final class PositionController extends AbstractController
{
    public function __construct(
        private readonly PositionService $service
    ) {
    }

    /**
     * @throws PositionNotFoundException
     */
    #[Route(path: '/{id}', name: 'show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id): Response
    {
        $position = $this->service->getById($id);

        return $this->render('organization/admin/position/show.html.twig', [
            'position' => $position,
        ]);
    }

    #[Route(path: '/', name: 'list', methods: ['GET'])]
    public function list(Request $request): Response
    {
        $filters = new PositionFilterDto();
        $form = $this->createForm(PositionFilterType::class, $filters);
        $form->handleRequest($request);

        $parameters = ['form' => $form];
        if (!$form->isSubmitted() || $form->isValid()) {
            $parameters['page'] = $this->service->getPage($request->query->getInt('page', 1), $filters);
        }

        return $this->render('organization/admin/position/list.html.twig', $parameters);
    }

    #[Route(path: '/create', name: 'create', methods: ['GET', 'POST'])]
    public function create(Request $request): Response
    {
        $dto = new PositionSaveDto();
        $form = $this->createForm(PositionSaveType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $position = $this->service->create($dto);
                $this->addFlash('success', 'Должность создана');

                return $this->redirectToRoute('admin_position_show', ['id' => $position->getId()]);
            } catch (PositionNameAlreadyTakenException $e) {
                $form->get('name')->addError(new FormError($e->getMessage()));
            }
        }

        return $this->render('organization/admin/position/create.html.twig', [
            'form' => $form,
        ]);
    }

    /** @throws PositionNotFoundException */
    #[Route(path: '/{id}/edit', name: 'edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request): Response
    {
        $position = $this->service->getById($id);
        if ($position->isArchived()) {
            return $this->redirectToRoute('admin_position_show', ['id' => $id]);
        }

        $dto = PositionSaveDto::fromPosition($position);

        $form = $this->createForm(PositionSaveType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->service->update($id, $dto);
                $this->addFlash('success', 'Данные должности обновлены');

                return $this->redirectToRoute('admin_position_show', ['id' => $position->getId()]);
            } catch (PositionNameAlreadyTakenException $e) {
                $form->get('name')->addError(new FormError($e->getMessage()));
            } catch (PositionArchivedException $e) {
                $this->addFlash('error', $e->getMessage());

                return $this->redirectToRoute('admin_position_show', ['id' => $id], Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('organization/admin/position/edit.html.twig', [
            'form' => $form,
        ]);
    }

    /**
     * @throws PositionNotFoundException
     */
    #[Route(path: '/{id}/delete', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid(id: 'position_delete')]
    public function delete(int $id): Response
    {
        try {
            $this->service->delete($id);
            $this->addFlash('success', "Успешно удалена Должность с id $id");

            return $this->redirectToRoute('admin_position_list');
        } catch (PositionHasRelatedDataException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('admin_position_show', ['id' => $id]);
    }

    /**
     * @throws AccessDeniedException
     * @throws PositionNotFoundException
     */
    #[Route(
        path: '/{id}/{action}',
        name: 'change_status',
        requirements: ['action' => 'archive|reinstate', 'id' => '\d+'],
        methods: ['POST'],
    )]
    public function changeStatus(int $id, string $action, Request $request): Response
    {
        $tokenId = 'position_' . $action;

        if (!$this->isCsrfTokenValid($tokenId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Недействительный CSRF-токен');
        }

        try {
            if ($action === 'reinstate') {
                $this->service->reinstate($id);
                $message = 'Должность открыта';
            } else {
                $this->service->archive($id);
                $message = 'Должность закрыта';
            }

            $this->addFlash('success', $message);
        } catch (
            PositionHasActiveAssignmentsException
            | PositionAlreadyArchivedException
            | PositionNotArchivedException $e
        ) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('admin_position_show', ['id' => $id]);
    }
}
