<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Request\Work\ChangeWorkDto;
use App\Dto\Request\Work\RestoreWorkDto;
use App\Dto\Request\Work\AddWorkDto;
use App\Service\Work\WorkService;
use App\Validator\RequestValidator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

final class WorkController extends AbstractController
{
    #[Route('/api/works', methods: ['GET'])]
    public function list(WorkService $works): JsonResponse
    {
        return $this->json($works->list());
    }

    #[Route('/api/works/selectable', methods: ['GET'])]
    public function listSelectable(WorkService $works): JsonResponse
    {
        return $this->json($works->listSelectable());
    }

    #[Route('/api/works', methods: ['POST'])]
    public function addWork(
        WorkService $works,
        #[MapRequestPayload(resolver: RequestValidator::class, serializationContext: ['allow_extra_attributes' => false])] AddWorkDto $input,
    ): JsonResponse {
        return $this->json(['workId' => $works->addWork($input)], 201);
    }

    #[Route('/api/works/{id}', methods: ['PATCH'], requirements: ['id' => '\d+'])]
    public function changeWork(
        int $id,
        WorkService $works,
        #[MapRequestPayload(resolver: RequestValidator::class, serializationContext: ['allow_extra_attributes' => false])] ChangeWorkDto $input,
    ): JsonResponse {
        $works->changeWork($id, $input);

        return $this->json(['workId' => $id]);
    }

    #[Route('/api/works/{id}/reject', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function reject(int $id, WorkService $works): JsonResponse
    {
        $works->reject($id);

        return $this->json(['rejected' => true]);
    }

    #[Route('/api/works/{id}/restore', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function restore(
        int $id,
        WorkService $works,
        #[MapRequestPayload(resolver: RequestValidator::class, serializationContext: ['allow_extra_attributes' => false])] RestoreWorkDto $input,
    ): JsonResponse {
        $works->restore($id, $input);

        return $this->json(['rejected' => false]);
    }
}
