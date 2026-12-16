<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Request\Proposal\ConfirmProposalDto;
use App\Service\Proposal\ProposalService;
use App\Validator\RequestValidator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

final class ProposalController extends AbstractController
{
    #[Route('/api/proposals/{id}/confirm', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function confirm(
        int $id,
        ProposalService $proposals,
        #[MapRequestPayload(resolver: RequestValidator::class, serializationContext: ['allow_extra_attributes' => false])] ConfirmProposalDto $input,
    ): JsonResponse {
        return $this->json(['workId' => $proposals->confirm($id, $input)], 201);
    }

    #[Route('/api/proposals/{id}/reject', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function reject(int $id, ProposalService $proposals): JsonResponse
    {
        $proposals->reject($id);

        return $this->json(['rejected' => true]);
    }
}
