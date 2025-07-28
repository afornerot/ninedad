<?php

namespace App\Service;

use Symfony\Component\Finder\Finder;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class FileService
{
    private string $basePath;

    public function __construct()
    {
        // Répertoire en dur dans le projet, pas dans /public
        $this->basePath = realpath(__DIR__.'/../../uploads');
        if (!$this->basePath) {
            throw new \RuntimeException('Répertoire /uploads introuvable.');
        }
    }

    /**
     * Liste les fichiers/dossiers pour un projet donné
     */
    public function list(string $projectId, string $relativePath = ''): array
    {
        $targetPath = $this->basePath.'/'.$projectId.'/'.ltrim($relativePath, '/');
        $realPath = realpath($targetPath);

        // Sécurité : protection contre les accès hors du dossier projet
        if (!$realPath || !str_starts_with($realPath, $this->basePath.'/'.$projectId)) {
            throw new NotFoundHttpException('Répertoire non autorisé ou inexistant.');
        }

        $finder = new Finder();
        $finder->depth('== 0')->in($realPath);

        $results = [];
        foreach ($finder as $file) {
            $results[] = [
                'name' => $file->getFilename(),
                'isDirectory' => $file->isDir(),
                'path' => ltrim(str_replace($this->basePath.'/'.$projectId, '', $file->getRealPath()), '/'),
            ];
        }

        return $results;
    }
}
