<?php

declare(strict_types=1);

namespace App\Payroll\Controller\Admin;

use App\Identity\Entity\User;
use App\Payroll\Dto\LedgerEntrySaveDto;
use App\Payroll\Enum\LedgerEntryType;
use App\Payroll\Exception\LedgerEntry\LedgerEntryCreationNotAllowedException;
use App\Payroll\Exception\LedgerEntry\LedgerEntryInvalidException;
use Symfony\Component\Form\FormError;
use App\Payroll\Form\LedgerEntrySaveType;
use App\Payroll\Service\LedgerEntryService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route(path: '/admin/ledger-entry', name: 'admin_ledger-entry_')]
final class LedgerEntryController extends AbstractController
{
    public function __construct(private readonly LedgerEntryService $service)
    {
    }

    /**
     * @throws LedgerEntryCreationNotAllowedException
     */

    #[Route(
        path: '/create/{mode}',
        name: 'create_correction',
        requirements: ['mode' => 'correction|bonus|penalty'],
        methods: ['GET', 'POST']
    )]
    public function create(string $mode, Request $request, #[CurrentUser] User $user): Response
    {
        $dto = new LedgerEntrySaveDto();
        $dto->type = match ($mode) {
            'bonus' => LedgerEntryType::BONUS,
            'penalty' => LedgerEntryType::PENALTY,
        };

        $form = $this->createForm(LedgerEntrySaveType::class, $dto, ['mode' => $mode]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->service->create($dto, $user);
                $this->addFlash('success', 'Запись создана');

                return $this->redirectToRoute($request->attributes->getString('_route'));
            } catch (LedgerEntryInvalidException $e) {
                $form->addError(new FormError($e->getMessage()));
            }
        }

        return $this->render('payroll/admin/ledger_entry/create.html.twig', ['form' => $form]);
    }
}
