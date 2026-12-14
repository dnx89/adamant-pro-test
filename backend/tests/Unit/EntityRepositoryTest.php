<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use Doctrine\ORM\Mapping\Entity;
use PHPUnit\Framework\TestCase;

/**
 * Every entity names its own repository, and only repositories build queries.
 */
final class EntityRepositoryTest extends TestCase
{
    private const SRC = __DIR__ . '/../../src';

    public function testEveryEntityDeclaresItsOwnRepository(): void
    {
        $entities = 0;
        foreach (glob(self::SRC . '/Entity/*.php') ?: [] as $file) {
            $name = basename($file, '.php');
            $class = 'App\\Entity\\' . $name;
            $attributes = (new \ReflectionClass($class))->getAttributes(Entity::class);
            if ($attributes === []) {
                continue;
            }
            ++$entities;

            $repositoryClass = $attributes[0]->newInstance()->repositoryClass;
            self::assertSame('App\\Repository\\' . $name . 'Repository', $repositoryClass, sprintf('%s must declare its own repository.', $class));
            self::assertTrue(class_exists($repositoryClass), sprintf('The repository %s of %s does not exist.', $repositoryClass, $class));
        }

        self::assertGreaterThan(0, $entities, 'No entity found in src/Entity.');
    }

    /**
     * Deptrac sees only the classes a file names, not what a method of the entity manager returns,
     * so a query built through those methods is caught here.
     */
    public function testOnlyRepositoriesBuildQueries(): void
    {
        $found = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::SRC, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = substr($file->getPathname(), strlen(self::SRC) + 1);
            if ($file->getExtension() !== 'php' || str_starts_with($path, 'Repository/')) {
                continue;
            }
            foreach (file($file->getPathname()) ?: [] as $number => $line) {
                if (preg_match('/->(createQuery|createQueryBuilder|createNativeQuery|getConnection|getRepository)\(/', $line) === 1) {
                    $found[] = sprintf('src/%s:%d', $path, $number + 1);
                }
            }
        }

        self::assertSame([], $found, 'Queries are built only in src/Repository.');
    }
}
