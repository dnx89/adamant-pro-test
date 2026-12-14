<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Dto\Result\Api\ApiErrorDto;
use App\Exception\ApiException;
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
 * does not have with the status Symfony gave it, anything else with 500. The texts under values sit
 * in `details.fields`, by the path of the value in the request. Only the 500 case is logged.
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
                ['fields' => $exception->fields],
            ), 422));

            return;
        }

        if ($exception instanceof ApiException) {
            $fields = ViolationMessages::fields($exception->errorCode, $exception->parameters, $exception->field);
            $message = $fields === []
                ? ViolationMessages::message($exception->errorCode, $exception->parameters)
                : ViolationMessages::SEE_FIELDS;
            $event->setResponse(new JsonResponse(new ApiErrorDto(
                $exception->errorCode,
                $message,
                $fields === [] ? $exception->parameters : [...$exception->parameters, 'fields' => $fields],
            ), $exception->status));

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
