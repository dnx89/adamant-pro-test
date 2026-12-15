<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Request\Act\CreateActDto;
use App\Dto\Request\Act\SaveDraftDto;
use App\Exception\BusinessRuleViolation;
use App\Service\Act\ActService;
use App\Validator\RequestValidator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

final class ActController extends AbstractController
{
    #[Route('/api/acts', methods: ['GET'])]
    public function list(ActService $acts): JsonResponse
    {
        return $this->json($acts->list());
    }

    #[Route('/api/acts/{id}', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function details(int $id, ActService $acts): JsonResponse
    {
        return $this->json($acts->details($id) ?? throw new BusinessRuleViolation('act_not_found', ['actId' => $id], status: 404));
    }

    #[Route('/api/acts', methods: ['POST'])]
    public function create(
        ActService $acts,
        #[MapRequestPayload(resolver: RequestValidator::class, serializationContext: ['allow_extra_attributes' => false])] CreateActDto $input,
    ): JsonResponse {
        return $this->json(['actId' => $acts->create($input)], 201);
    }

    #[Route('/api/acts/{id}', methods: ['PUT'], requirements: ['id' => '\d+'])]
    public function saveDraft(
        int $id,
        ActService $acts,
        #[MapRequestPayload(resolver: RequestValidator::class, serializationContext: ['allow_extra_attributes' => false])] SaveDraftDto $input,
    ): JsonResponse {
        $acts->saveDraft($id, $input);

        return $this->json(['actId' => $id]);
    }
}
