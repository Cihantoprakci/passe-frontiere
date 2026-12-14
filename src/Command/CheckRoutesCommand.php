<?php

namespace App\Command;

use App\Entity\BorderReading;
use App\Repository\BorderRepository;
use App\Service\TomTomClient;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Demande à TomTom le trajet mesuré de chaque douane, dans les 2 sens, sans rien enregistrer.
 * Sert à vérifier les trajets après un changement. Chaque lancement coûte 12 appels TomTom.
 */
#[AsCommand(name: 'app:check-routes', description: 'Essaie les trajets mesurés de chaque douane, sans rien enregistrer')]
class CheckRoutesCommand extends Command
{
    public function __construct(
        private BorderRepository $borderRepository,
        private TomTomClient $tomTomClient,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if (!$this->tomTomClient->hasKey()) {
            $io->error('Aucune clé TomTom configurée.');

            return Command::FAILURE;
        }

        $rows = [];
        foreach ($this->borderRepository->findActive() as $border) {
            foreach (BorderReading::DIRECTIONS as $direction => $label) {
                $times = $this->tomTomClient->getTravelTimes($border, $direction);
                $from = $direction === BorderReading::TO_GENEVA ? $border->getFrenchPointName() : $border->getSwissPointName();
                $to = $direction === BorderReading::TO_GENEVA ? $border->getSwissPointName() : $border->getFrenchPointName();

                $rows[] = $times ? [
                    $border->getName(),
                    $label,
                    $from . ' > ' . $to,
                    number_format($times['length'] / 1000, 1, ',', ''),
                    round($times['travel'] / 60),
                    round($times['freeFlow'] / 60),
                    '+' . round(max(0, $times['travel'] - $times['freeFlow']) / 60),
                ] : [$border->getName(), $label, $from . ' > ' . $to, 'échec (' . $this->tomTomClient->getLastError() . ')', '', '', ''];

                usleep(300000);
            }
        }

        $io->table(['Douane', 'Sens', 'Trajet', 'km', 'min', 'min sans trafic', 'retard'], $rows);

        return Command::SUCCESS;
    }
}
