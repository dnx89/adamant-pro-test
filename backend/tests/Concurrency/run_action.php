<?php

declare(strict_types=1);

/*
 * Runs one volume-changing action in its own process for the concurrency tests: boots the test
 * kernel, waits until the parent releases the start barrier (advisory lock 4242), runs the action
 * and prints "ok" or the code of the first refused rule.
 *
 * Usage: php tests/Concurrency/run_action.php <create-act|save-draft> <json arguments>
 */

use App\Dto\Request\Act\CreateActDto;
use App\Dto\Request\Act\DraftItemDto;
use App\Dto\Request\Act\DraftTotalsDto;
use App\Dto\Request\Act\DraftTotalsLineDto;
use App\Dto\Request\Act\SaveDraftDto;
use App\Exception\BusinessRuleViolation;
use App\Kernel;
use App\Service\Act\ActService;
use Doctrine\DBAL\Connection;
use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

(new Dotenv())->bootEnv(dirname(__DIR__, 2) . '/.env');

$kernel = new Kernel('test', true);
$kernel->boot();
$container = $kernel->getContainer()->get('test.service_container');

[, $action, $json] = $argv;
$arguments = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
$items = array_map(static fn (array $item): DraftItemDto => new DraftItemDto($item['workId'], $item['quantity']), $arguments['items']);

$connection = $container->get(Connection::class);
$connection->executeQuery('SELECT pg_advisory_lock_shared(4242)');
$connection->executeQuery('SELECT pg_advisory_unlock_shared(4242)');

try {
    match ($action) {
        'create-act' => $container->get(ActService::class)->create(new CreateActDto($arguments['periodFrom'], $arguments['periodTo'], $items)),
        'save-draft' => $container->get(ActService::class)->saveDraft($arguments['actId'], new SaveDraftDto(
            $arguments['periodFrom'],
            $arguments['periodTo'],
            $items,
            new DraftTotalsDto(
                array_map(static fn (array $line): DraftTotalsLineDto => new DraftTotalsLineDto(
                    $line['estimateLineId'] ?? null,
                    $line['price'],
                    $line['sum'],
                    $line['additionalWorkId'] ?? null,
                ), $arguments['totals']['lines']),
                $arguments['totals']['sumWithoutVat'],
                $arguments['totals']['vat'],
                $arguments['totals']['total'],
            ),
        )),
    };
    echo 'ok';
} catch (BusinessRuleViolation $violation) {
    echo $violation->errors()[0]['code'];
}
