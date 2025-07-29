<?php

namespace App\Controller;

use App\Service\FileService;
use Oneup\UploaderBundle\Uploader\Response\ResponseInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class FileController extends AbstractController
{
    private FileService $fileService;

    public function __construct(FileService $fileService)
    {
        $this->fileService = $fileService;
    }

    #[Route('/user/file/{domain}/{id}/{editable}', name: 'app_files', methods: ['GET'])]
    public function browse(string $domain, int $id, int $editable, Request $request): Response
    {
        $relativePath = $request->query->get('path', '');

        try {
            $files = $this->fileService->list($domain, (string) $id, $relativePath);

            return $this->render('file/browse.html.twig', [
                'domain' => $domain,
                'id' => $id,
                'files' => $files,
                'path' => $relativePath,
                'editable' => $editable,
            ]);
        } catch (\Exception $e) {
            $this->addFlash('danger', $e->getMessage());
            dd($e->getMessage());

            return $this->redirectToRoute('app_files', [
                'domain' => $domain,
                'id' => $id,
                'editable' => $editable,
            ]);
        }
    }

    #[Route('/user/uploadmodal/{domain}/{id}', name: 'app_files_uploadmodal', methods: ['GET'])]
    public function uploadmodal(string $domain, int $id, Request $request): Response
    {
        $relativePath = $request->query->get('path', '');

        return $this->render('file\upload.html.twig', [
            'useheader' => false,
            'usemenu' => false,
            'usesidebar' => false,
            'endpoint' => 'file',
            'domain' => $domain,
            'id' => $id,
            'path' => $relativePath,
        ]);
    }

    #[Route('/user/uploadfile', name: 'app_files_uploadfile', methods: ['POST'])]
    public function upload(Request $request): Response|ResponseInterface
    {
        /** @var UploadedFile $file */
        $file = $request->files->get('file');
        $domain = $request->query->get('domain');
        $id = $request->query->get('id');
        $relativePath = $request->query->get('path', '');

        if (!$file || !$domain || !$id) {
            return new Response('Invalid parameters', 400);
        }

        $baseDir = $this->getParameter('kernel.project_dir').'/uploads/'.$domain.'/'.$id.'/'.ltrim($relativePath, '/');

        if (!is_dir($baseDir)) {
            mkdir($baseDir, 0775, true);
        }

        $originalName = $file->getClientOriginalName();
        $file->move($baseDir, $originalName);

        return new JsonResponse(['success' => true]);
    }

    #[Route('/user/file/{domain}/{id}/delete', name: 'app_files_delete', methods: ['POST'])]
    public function delete(string $domain, int $id, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $relativePath = $data['path'] ?? null;

        if (!$relativePath) {
            return $this->json(['error' => 'Chemin non fourni.'], 400);
        }

        try {
            $this->fileService->delete($domain, (string) $id, $relativePath);

            return $this->json(['success' => true]);
        } catch (\Exception $e) {
            return $this->json(['error' => $e->getMessage()], 400);
        }
    }
}
