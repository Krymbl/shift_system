<?php

declare(strict_types=1);

namespace App\Catalog\Controller\Admin;

use App\Catalog\Dto\ProductSaveDto;
use App\Catalog\Exception\Product\ProductAlreadyArchivedException;
use App\Catalog\Exception\Product\ProductArchivedException;
use App\Catalog\Exception\Product\ProductArticleAlreadyTakenException;
use App\Catalog\Exception\Product\ProductHasRelatedDataException;
use App\Catalog\Exception\Product\ProductNotArchivedException;
use App\Catalog\Exception\Product\ProductNotFoundException;
use App\Catalog\Exception\Product\ProductUnitChangeNotAllowedException;
use App\Catalog\Form\ProductSaveType;
use App\Catalog\Service\ProductService;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route(path: '/admin/product', name: 'admin_product_')]
final class ProductController extends AbstractController
{
    public function __construct(
        private readonly ProductService $service,
    ) {
    }

    /**
     * @throws ProductNotFoundException
     */
    #[Route(path: '/{id}', name: 'index', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function index(int $id): Response
    {
        $product = $this->service->getById($id);

        return $this->render('catalog/admin/product/index.html.twig', [
            'product' => $product,
        ]);
    }

    #[Route(path: '/', name: 'list', methods: ['GET'])]
    public function list(): Response
    {
        $products = $this->service->getAll();

        return $this->render('catalog/admin/product/list.html.twig', [
            'products' => $products,
        ]);
    }

    /**
     * @throws UniqueConstraintViolationException
     */
    #[Route(path: '/create', name: 'create', methods: ['GET', 'POST'])]
    public function create(Request $request): Response
    {
        $dto = new ProductSaveDto();
        $form = $this->createForm(ProductSaveType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $product = $this->service->create($dto);
                $this->addFlash('success', 'Товар создан');

                return $this->redirectToRoute('admin_product_index', ['id' => $product->getId()]);
            } catch (ProductArticleAlreadyTakenException $e) {
                $form->get('article')->addError(new FormError($e->getMessage()));
            }
        }

        return $this->render('catalog/admin/product/create.html.twig', [
            'form' => $form,
        ]);
    }

    /**
     * @throws ProductNotFoundException
     * @throws UniqueConstraintViolationException
     */
    #[Route(path: '/{id}/edit', name: 'edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request): Response
    {
        $product = $this->service->getById($id);
        if ($product->isArchived()) {
            $this->addFlash('error', new ProductArchivedException()->getMessage());

            return $this->redirectToRoute('admin_product_index', ['id' => $id]);
        }

        $dto = ProductSaveDto::fromProduct($product);

        $form = $this->createForm(ProductSaveType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->service->update($product, $dto);
                $this->addFlash('success', 'Товар изменен');

                return $this->redirectToRoute('admin_product_index', ['id' => $id]);
            } catch (ProductArticleAlreadyTakenException $e) {
                $form->get('article')->addError(new FormError($e->getMessage()));
            } catch (ProductUnitChangeNotAllowedException $e) {
                $form->get('unit')->addError(new FormError($e->getMessage()));
            } catch (ProductArchivedException $e) {
                $this->addFlash('error', $e->getMessage());

                return $this->redirectToRoute('admin_product_index', ['id' => $id]);
            }
        }

        return $this->render('catalog/admin/product/edit.html.twig', [
            'form' => $form,
        ]);
    }

    /**
     * @throws ProductNotFoundException
     */
    #[Route(path: '/{id}/delete', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid(id: 'product_delete')]
    public function delete(int $id): Response
    {
        try {
            $this->service->delete($id);
            $this->addFlash('success', 'Товар удален');

            return $this->redirectToRoute('admin_product_list');
        } catch (ProductHasRelatedDataException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('admin_product_index', ['id' => $id]);
    }

    /**
     * @throws ProductNotFoundException
     */
    #[Route(
        path: '/{id}/{action}',
        name: 'change_status',
        requirements: ['action' => 'archive|reinstate', 'id' => '\d+'],
        methods: ['POST'],
    )]
    public function changeStatus(int $id, string $action, Request $request): Response
    {
        $tokenId = 'product_' . $action;

        if (!$this->isCsrfTokenValid($tokenId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Недействительный CSRF-токен');
        }

        try {
            if ($action === 'reinstate') {
                $this->service->reinstate($id);
                $message = 'Товар восстановлен из архива';
            } else {
                $this->service->archive($id);
                $message = 'Товар перенесен в архив';
            }

            $this->addFlash('success', $message);
        } catch (ProductNotArchivedException | ProductAlreadyArchivedException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('admin_product_index', ['id' => $id]);
    }
}
