<?php

declare(strict_types=1);

namespace App\Catalog\Controller\Admin;

use App\Catalog\Dto\ServiceChecklistItemSaveDto;
use App\Catalog\Exception\ServiceChecklistItem\ServiceChecklistItemHasRelatedDataException;
use App\Catalog\Exception\ServiceChecklistItem\ServiceChecklistItemNotFoundException;
use App\Catalog\Form\ServiceChecklistItemSaveType;
use App\Catalog\Service\ServiceChecklistItemService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route('/admin/service-checklist-item', name: 'admin_service-checklist-item_')]
final class ServiceChecklistItemController extends AbstractController
{
    public function __construct(private readonly ServiceChecklistItemService $service)
    {
    }

    #[Route('/create', name: 'create', methods: ['GET', 'POST'])]
    public function create(Request $request): Response
    {
        $dto = new ServiceChecklistItemSaveDto();
        $form = $this->createForm(ServiceChecklistItemSaveType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $serviceChecklistItem = $this->service->create($dto);
            $this->addFlash('success', 'Пункт чек-листа услуги создан');

            return $this->redirectToRoute('admin_service-checklist-item_edit', [
                'id' => $serviceChecklistItem->getId()
            ]);
        }

        return $this->render('catalog/admin/service-checklist-item/create.html.twig', [
            'form' => $form
        ]);
    }

    /**
     * @throws ServiceChecklistItemNotFoundException
     */
    #[Route('/edit/{id}', name: 'edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request): Response
    {
        $item = $this->service->getById($id);
        $dto = ServiceChecklistItemSaveDto::fromServiceChecklistItem($item);
        $form = $this->createForm(ServiceChecklistItemSaveType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->service->update($item, $dto);
            $this->addFlash('success', 'Пункт чек-листа услуги изменён');

            return $this->redirectToRoute('admin_service-checklist-item_edit', ['id' => $id]);
        }

        return $this->render('catalog/admin/service-checklist-item/edit.html.twig', [
            'form' => $form
        ]);
    }

    /**
     * @throws ServiceChecklistItemNotFoundException
     */
    #[Route('/delete/{id}', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid('service-checklist-item_delete')]
    public function delete(int $id): Response
    {
        try {
            $this->service->delete($id);
            $this->addFlash('success', 'Пункт чек-листа услуги удалён');

            return $this->redirectToRoute('admin_service-checklist-item_create');
        } catch (ServiceChecklistItemHasRelatedDataException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('admin_service-checklist-item_edit', ['id' => $id]);
        }
    }
}
