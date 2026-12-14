<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Estimate\EstimateLoader;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:estimate:load', description: 'Loads the estimate lines from the task JSON file')]
final class LoadEstimateCommand
{
    public function __construct(
        private readonly EstimateLoader $loader,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'Path to koshtorys.json')] string $estimate,
    ): int {
        $created = $this->loader->load(self::read($estimate));
        $io->writeln($created ? 'Estimate loaded.' : 'Estimate already exists; nothing changed.');

        return 0;
    }

    private static function read(string $path): string
    {
        $contents = @file_get_contents($path);
        if ($contents === false) {
            throw new \RuntimeException(sprintf('Cannot read %s.', $path));
        }

        return $contents;
    }
}
