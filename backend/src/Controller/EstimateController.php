<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Request\Estimate\AddLineDto;
use App\Dto\Request\Estimate\ChangePriceDto;
use App\Dto\Request\Estimate\RenameLineDto;
use App\Service\Estimate\EstimateService;
use App\Validator\RequestValidator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

final class EstimateController extends AbstractController
{
    #[Route('/api/estimate', methods: ['GET'])]
    public function estimate(EstimateService $estimate): JsonResponse
    {
        return $this->json($estimate->lines());
    }

    #[Route('/api/estimate-lines/{id}', methods: ['PATCH'], requirements: ['id' => '\d+'])]
    public function changePrice(
        int $id,
        EstimateService $service,
        #[MapRequestPayload(resolver: RequestValidator::class, serializationContext: ['allow_extra_attributes' => false])] ChangePriceDto $input,
    ): JsonResponse {
        $service->changePrice($id, $input);

        return $this->json(['estimateLineId' => $id]);
    }

    #[Route('/api/estimate-lines', methods: ['POST'])]
    public function addLine(
        EstimateService $service,
        #[MapRequestPayload(resolver: RequestValidator::class, serializationContext: ['allow_extra_attributes' => false])] AddLineDto $input,
    ): JsonResponse {
        return $this->json(['estimateLineId' => $service->addLine($input)], 201);
    }

    #[Route('/api/estimate-lines/{id}/name', methods: ['PATCH'], requirements: ['id' => '\d+'])]
    public function rename(
        int $id,
        EstimateService $service,
        #[MapRequestPayload(resolver: RequestValidator::class, serializationContext: ['allow_extra_attributes' => false])] RenameLineDto $input,
    ): JsonResponse {
        $service->rename($id, $input);

        return $this->json(['estimateLineId' => $id]);
    }

    #[Route('/api/estimate-lines/{id}', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function delete(int $id, EstimateService $service): JsonResponse
    {
        $service->delete($id);

        return $this->json(['estimateLineId' => $id]);
    }
}
