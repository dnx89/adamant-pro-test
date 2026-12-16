<?php

declare(strict_types=1);

namespace App\Controller;

use App\Exception\BusinessRuleViolation;
use App\Service\Upload\UploadService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class UploadController extends AbstractController
{
    #[Route('/api/uploads', methods: ['GET'])]
    public function list(UploadService $uploads): JsonResponse
    {
        return $this->json($uploads->list());
    }

    #[Route('/api/uploads', methods: ['POST'])]
    public function upload(Request $request, UploadService $uploads): JsonResponse
    {
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile || !$file->isValid()) {
            throw new BusinessRuleViolation('file_missing', [], 'file', 422);
        }

        $result = $uploads->import($file->getClientOriginalName(), (string) file_get_contents($file->getPathname()));

        return $this->json([
            'uploadId' => $result->uploadId,
            'fileName' => $result->fileName,
            'uploadedAt' => $result->uploadedAt->format(\DateTimeInterface::ATOM),
            'newCount' => $result->newCount,
            'duplicateCount' => $result->duplicateCount,
            'conflictCount' => count($result->conflictIds),
            'conflictIds' => $result->conflictIds,
        ], 201);
    }
}
