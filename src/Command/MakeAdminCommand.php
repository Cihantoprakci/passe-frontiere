<?php

namespace App\Command;

use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Ouvre la page des visites à un compte. La personne doit ensuite se reconnecter.
 */
#[AsCommand(name: 'app:make-admin', description: 'Donne à un compte l\'accès à la page des visites')]
class MakeAdminCommand
{
    public function __construct(
        private UserRepository $userRepository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('L\'adresse e-mail du compte')] string $email): int
    {
        $user = $this->userRepository->findOneBy(['email' => $email]);
        if (!$user) {
            $io->error('Aucun compte avec cette adresse.');

            return Command::FAILURE;
        }

        // Sans adresse confirmée, le compte a pu être créé par quelqu'un d'autre.
        if (!$user->isVerified()) {
            $io->error('L\'adresse de ce compte n\'est pas confirmée. Connectez-vous d\'abord avec le lien reçu par e-mail.');

            return Command::FAILURE;
        }

        $user->setRoles(['ROLE_ADMIN']);
        $this->entityManager->flush();

        $io->success('C\'est fait. Reconnectez-vous, puis ouvrez Mon compte.');

        return Command::SUCCESS;
    }
}
