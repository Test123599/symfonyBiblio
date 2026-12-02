<?php

namespace App\Command;

use App\Service\ReservationExpirationService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:reservations:expire',
    description: 'Marque comme expirées les réservations confirmées arrivées à échéance.',
)]
final class ReservationsExpireCommand extends Command
{
    public function __construct(
        private readonly ReservationExpirationService $expirationService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setHelp(
            "Cette commande recherche toutes les réservations encore au statut \"Confirmée\"\n"
            ."dont la date d'expiration est atteinte ou dépassée, puis les passe au statut \"Expirée\".\n"
            ."Les réservations honorées, annulées ou déjà expirées ne sont jamais modifiées.\n\n"
            ."Elle est idempotente et peut donc être exécutée toutes les minutes sans effet de bord."
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        try {
            $expiredCount = $this->expirationService->expireDueReservations();
        } catch (\Throwable $exception) {
            $io->error(sprintf(
                'L’expiration automatique des réservations a échoué : %s',
                $exception->getMessage()
            ));

            return Command::FAILURE;
        }

        $io->success(sprintf(
            '%d réservation(s) confirmée(s) expirée(s).',
            $expiredCount
        ));

        return Command::SUCCESS;
    }
}
