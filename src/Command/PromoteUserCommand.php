<?php

namespace App\Command;

use App\Domain\Account\PromoteToAdmin;
use App\Domain\Account\UserNotFound;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:user:promote', description: 'Donne le rôle administrateur (accès au back-office) à un compte existant')]
final readonly class PromoteUserCommand
{
    public function __construct(private PromoteToAdmin $promoteToAdmin)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('Email du compte à promouvoir')] string $email): int
    {
        try {
            $user = ($this->promoteToAdmin)($email);
        } catch (UserNotFound $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        $io->success(\sprintf('%s est administrateur : il a accès au back-office.', $user->getEmail()));

        return Command::SUCCESS;
    }
}
