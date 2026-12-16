<?php

declare(strict_types=1);

namespace App\Controller;

use App\Formatter\ViolationMessages;
use App\Service\Parsing\ParsingService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class StatusController extends AbstractController
{
    #[Route('/api/status', methods: ['GET'])]
    public function status(ParsingService $parsing): JsonResponse
    {
        $available = $parsing->isAvailable();

        return $this->json([
            'parsingAvailable' => $available,
            'parsingUnavailableReason' => $available ? null : ViolationMessages::message('parsing_not_configured', []),
        ]);
    }
}
