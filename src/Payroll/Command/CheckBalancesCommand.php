<?php

declare(strict_types=1);

namespace App\Payroll\Command;

use App\Payroll\Service\LedgerEntryService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:payroll:check-balances', description: 'Сверить балансы сотрудников с журналом начислений')]
final readonly class CheckBalancesCommand
{
    public function __construct(
        private LedgerEntryService $ledgerEntryService
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $rows = $this->ledgerEntryService->getBalanceDiscrepancies();

        if ($rows === []) {
            $io->success('Балансы совпадают с журналом.');

            return Command::SUCCESS;
        }

        $io->table(['Сотрудник', 'Баланс, коп.', 'По журналу, коп.'], $rows);

        return Command::FAILURE;
    }
}
