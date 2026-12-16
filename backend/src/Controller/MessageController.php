<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Request\Message\MessageFilterDto;
use App\Service\Message\MessageService;
use App\Validator\RequestValidator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;

final class MessageController extends AbstractController
{
    #[Route('/api/messages', methods: ['GET'])]
    public function list(MessageService $messages, #[MapQueryString(resolver: RequestValidator::class)] MessageFilterDto $filter = new MessageFilterDto()): JsonResponse
    {
        return $this->json($messages->list($filter));
    }
}
