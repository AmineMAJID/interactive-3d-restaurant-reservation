<?php

namespace App\Command;

use App\Entity\Reservation;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:reservations', description: 'Affiche les réservations enregistrées')]
final class ListReservationsCommand extends Command
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $reservations = $this->em->getRepository(Reservation::class)
            ->findBy([], ['reservationDate' => 'ASC', 'startMinutes' => 'ASC']);

        (new SymfonyStyle($input, $output))->table(
            ['Référence', 'Statut', 'Date', 'Heure', 'Table', 'Pers.', 'Nom', 'Téléphone', 'E-mail', 'Note'],
            array_map(static fn (Reservation $r) => $r->toRow(), $reservations),
        );

        return Command::SUCCESS;
    }
}
