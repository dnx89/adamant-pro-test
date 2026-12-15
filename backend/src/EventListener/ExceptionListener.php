<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Dto\Result\Api\ApiErrorDto;
use App\Exception\BusinessRuleViolation;
use App\Exception\InvalidRequest;
use App\Formatter\ViolationMessages;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Answers API errors as JSON: a request that does not fit its DTO with 422 and the text under each
 * wrong value, a refusal of ours with its code, text and HTTP status, an address or method the API
 * does not have with the status Symfony gave it, anything else with 500. An error about a value of
 * the request sits in `details.fields` by the path of that value, as its text and, for a refusal of
 * ours, its code and parameters; a request refused for several values gets the code
 * `rules_violated`. Only the 500 case is logged.
 */
#[AsEventListener(event: KernelEvents::EXCEPTION)]
final class ExceptionListener
{
    public function __construct(private readonly LoggerInterface $logger)
    {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        if (!str_starts_with($event->getRequest()->getPathInfo(), '/api')) {
            return;
        }

        $exception = $event->getThrowable();
        if ($exception instanceof InvalidRequest) {
            $event->setResponse(new JsonResponse(new ApiErrorDto(
                'validation_failed',
                ViolationMessages::SEE_FIELDS,
                ['fields' => array_map(static fn (string $text): array => ['message' => $text], $exception->fields)],
            ), 422));

            return;
        }

        if ($exception instanceof BusinessRuleViolation) {
            $errors = $exception->errors();
            $fields = [];
            foreach ($errors as $error) {
                if ($error['field'] !== null) {
                    $fields[$error['field']] ??= [
                        'message' => ViolationMessages::message($error['code'], $error['parameters']),
                        'code' => $error['code'],
                    ] + $error['parameters'];
                }
            }
            if ($fields === []) {
                $error = $errors[0];
                $body = new ApiErrorDto($error['code'], ViolationMessages::message($error['code'], $error['parameters']), $error['parameters']);
            } else {
                $body = new ApiErrorDto(count($errors) > 1 ? 'rules_violated' : $errors[0]['code'], ViolationMessages::SEE_FIELDS, ['fields' => $fields]);
            }
            $event->setResponse(new JsonResponse($body, $exception->status));

            return;
        }

        if ($exception instanceof HttpExceptionInterface) {
            $event->setResponse(new JsonResponse(new ApiErrorDto(
                'unknown_endpoint',
                ViolationMessages::UNKNOWN_ENDPOINT,
            ), $exception->getStatusCode()));

            return;
        }

        // Setting the response stops the event, so Symfony's own listener never gets to log it.
        $this->logger->error(sprintf('Uncaught PHP Exception %s: "%s" at %s line %d', $exception::class, $exception->getMessage(), $exception->getFile(), $exception->getLine()), ['exception' => $exception]);
        $event->setResponse(new JsonResponse(new ApiErrorDto(
            'internal_error',
            ViolationMessages::SERVER_ERROR,
        ), 500));
    }
}
