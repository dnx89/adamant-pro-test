<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Request\Parsing\ParseDto;
use App\Service\Parsing\ParsingService;
use App\Validator\RequestValidator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

final class ParseController extends AbstractController
{
    #[Route('/api/parse', methods: ['POST'])]
    public function parse(
        ParsingService $parsing,
        #[MapRequestPayload(resolver: RequestValidator::class, serializationContext: ['allow_extra_attributes' => false])] ?ParseDto $input = null,
    ): JsonResponse {
        return $this->json($parsing->parse($input?->run, $input?->uploadId));
    }
}
