<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Team\TeamLoader;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:team:load', description: 'Loads the chat team from the task JSON file')]
final class LoadTeamCommand
{
    public function __construct(
        private readonly TeamLoader $loader,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'Path to komanda.json')] string $team,
    ): int {
        $contents = @file_get_contents($team);
        if ($contents === false) {
            throw new \RuntimeException(sprintf('Cannot read %s.', $team));
        }
        $created = $this->loader->load($contents);
        $io->writeln($created ? 'Team loaded.' : 'Team already exists; nothing changed.');

        return 0;
    }
}
