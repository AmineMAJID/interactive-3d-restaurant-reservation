<?php

namespace App\Command;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Crée un compte employé. Le mot de passe est haché avant enregistrement :
 * il n'apparaît jamais en clair dans la base (cahier des charges).
 *
 *   php bin/console app:create-user accueil                  (mot de passe demandé)
 *   php bin/console app:create-user accueil --password '...'  (scripts / CI)
 */
#[AsCommand(name: 'app:create-user', description: 'Crée un compte employé (mot de passe haché)')]
final class CreateUserCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('identifiant', InputArgument::REQUIRED, 'Identifiant de connexion de l’employé')
            ->addOption('password', 'p', InputOption::VALUE_REQUIRED, 'Mot de passe (sinon demandé interactivement)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $identifiant = trim((string) $input->getArgument('identifiant'));
        $plain = (string) $input->getOption('password');

        if (!$input->isInteractive() && '' === $plain) {
            $io->error('Mode non interactif : fournissez le mot de passe avec --password.');

            return Command::FAILURE;
        }
        if ('' === $plain) {
            $plain = (string) $io->askHidden('Mot de passe de l’employé');
        }

        if (\strlen($identifiant) < 3 || \strlen($identifiant) > 60) {
            $io->error('L’identifiant doit contenir entre 3 et 60 caractères.');

            return Command::FAILURE;
        }
        if (\strlen($plain) < 8) {
            $io->error('Le mot de passe doit contenir au moins 8 caractères.');

            return Command::FAILURE;
        }
        if (null !== $this->em->getRepository(User::class)->findOneBy(['identifiant' => $identifiant])) {
            $io->error(sprintf('L’identifiant « %s » est déjà utilisé.', $identifiant));

            return Command::FAILURE;
        }

        $user = new User($identifiant, '', [User::ROLE_EMPLOYEE]);
        $user->setHashedPassword($this->hasher->hashPassword($user, $plain));

        $this->em->persist($user);
        $this->em->flush();

        $io->success(sprintf('Employé « %s » créé. Le mot de passe est haché, jamais stocké en clair.', $identifiant));

        return Command::SUCCESS;
    }
}
