<?php

declare(strict_types=1);

namespace App\Tests\Unit\Http;

use App\EventListener\ExceptionListener;
use App\Exception\InvalidRequest;
use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\Exception\DeadlockException;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class ExceptionListenerTest extends TestCase
{
    public function testLockConflictOfTheDatabaseIsAServerError(): void
    {
        $driverException = new class('deadlock detected') extends \RuntimeException implements DriverException {
            public function getSQLState(): string
            {
                return '40P01';
            }
        };

        [$status, $body] = $this->handle(new DeadlockException($driverException, null), '/api/anything');

        self::assertSame(500, $status);
        self::assertSame('internal_error', $body['error']['code']);
        self::assertSame('Помилка сервера. Повторіть дію, а якщо помилка повториться — зверніться до адміністратора.', $body['error']['message']);
    }

    public function testWrongValuesOfTheRequestAreAnsweredUnderTheirFields(): void
    {
        [$status, $body] = $this->handle(new InvalidRequest(['quantiy' => 'Невідоме поле.']), '/api/anything');

        self::assertSame(422, $status);
        self::assertSame(
            ['validation_failed', 'Дію не виконано — перевірте позначені поля.', ['quantiy' => ['message' => 'Невідоме поле.']]],
            [$body['error']['code'], $body['error']['message'], $body['error']['details']['fields']],
        );
    }

    public function testAnyOtherErrorIsJsonWithoutDetails(): void
    {
        [$status, $body] = $this->handle(new \RuntimeException('SQLSTATE secret'), '/api/anything');

        self::assertSame(500, $status);
        self::assertSame('internal_error', $body['error']['code']);
        self::assertSame([], $body['error']['details']);
        self::assertStringNotContainsString('SQLSTATE', $body['error']['message']);
    }

    public function testServerErrorIsLogged(): void
    {
        $logger = new class extends AbstractLogger {
            /** @var list<string> */
            public array $messages = [];

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $this->messages[] = (string) $message;
            }
        };

        (new ExceptionListener($logger))($this->event(new \RuntimeException('SQLSTATE secret'), '/api/anything'));

        self::assertCount(1, $logger->messages);
        self::assertStringContainsString('SQLSTATE secret', $logger->messages[0]);
    }

    public function testAddressTheApiDoesNotHaveKeepsItsStatus(): void
    {
        [$status, $body] = $this->handle(new NotFoundHttpException('No route found'), '/api/nope');

        self::assertSame(404, $status);
        self::assertSame(['unknown_endpoint', 'Такої адреси або методу в API немає.'], [$body['error']['code'], $body['error']['message']]);
    }

    public function testPagesOutsideTheApiAreLeftAlone(): void
    {
        $event = $this->event(new \RuntimeException('x'), '/anything');

        (new ExceptionListener(new NullLogger()))($event);

        self::assertNull($event->getResponse());
    }

    /**
     * @return array{int, array<mixed>}
     */
    private function handle(\Throwable $exception, string $path): array
    {
        $event = $this->event($exception, $path);
        (new ExceptionListener(new NullLogger()))($event);
        $response = $event->getResponse();
        self::assertNotNull($response);

        return [$response->getStatusCode(), json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR)];
    }

    private function event(\Throwable $exception, string $path): ExceptionEvent
    {
        return new ExceptionEvent($this->createStub(HttpKernelInterface::class), Request::create($path), HttpKernelInterface::MAIN_REQUEST, $exception);
    }
}
