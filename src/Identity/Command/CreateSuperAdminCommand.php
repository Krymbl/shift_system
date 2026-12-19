<?php

declare(strict_types=1);

namespace App\Identity\Command;

use App\Identity\Dto\UserSaveDto;
use App\Identity\Exception\FirstLoginCodeUnavailableException;
use App\Identity\Exception\UserEmailAlreadyTakenException;
use App\Identity\Exception\UserNotFoundException;
use App\Identity\Exception\UserPhoneAlreadyTakenException;
use App\Identity\Service\UserService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[AsCommand(name: 'app:create-super-admin', description: 'Создать суперадминистратора и выдать код первого входа')]
final class CreateSuperAdminCommand extends Command
{
    public function __construct(private readonly UserService $users, private readonly ValidatorInterface $validator)
    {
        parent::__construct();
    }

    /**
     * @throws UserNotFoundException
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $dto = new UserSaveDto();
        $dto->email = $io->ask('Почта');
        $dto->phone = $io->ask('Телефон');
        $dto->firstName = $io->ask('Имя');
        $dto->lastName = $io->ask('Фамилия');

        $errors = $this->validator->validate($dto, groups: ['Default', 'create']);
        if (count($errors) > 0) {
            foreach ($errors as $error) {
                $io->error((string) $error->getMessage());
            }

            return Command::INVALID;
        }

        try {
            $code = $this->users->createSuperAdmin($dto);
        } catch (FirstLoginCodeUnavailableException | UserEmailAlreadyTakenException | UserPhoneAlreadyTakenException $e) {
            $io->error($e->getMessage());

            return Command::INVALID;
        }

        $io->writeln('Код для /first-login действует сутки: ' . $code);

        return Command::SUCCESS;
    }
}
