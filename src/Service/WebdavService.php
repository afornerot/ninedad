<?php

namespace App\Service;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\Process\Process;

class WebdavService
{
    private bool $webdavActivate;
    private string $webdavUrl;
    private string $webdavUser;
    private string $webdavPass;

    public function __construct(
        private LoggerInterface $logger,
        ParameterBagInterface $parameterBag,
    ) {
        $this->webdavActivate = $parameterBag->get('webdavActivate');
        $this->webdavUrl = $parameterBag->get('webdavUrl');
        $this->webdavUser = $parameterBag->get('webdavUser');
        $this->webdavPass = $parameterBag->get('webdavPassword');
    }

    public function uploadFile(string $localFilePath, string $remoteTargetPath): bool
    {
        if (!$this->webdavActivate) {
            return true;
        }

        $webdavTarget = $this->webdavUrl.'/'.ltrim($remoteTargetPath, '/');
        $filename = basename($localFilePath);
        echo $webdavTarget."\n";

        $this->logger->info(sprintf("Tentative d'envoi WebDAV de %s vers %s", $filename, $webdavTarget));

        $command = [
            'curl',
            '-T', $localFilePath,
            '-u', $this->webdavUser.':'.$this->webdavPass,
            $webdavTarget,
        ];

        $process = new Process($command);
        $process->run();

        if ($process->isSuccessful()) {
            $this->logger->info(sprintf('Fichier %s envoyé avec succès.', $filename));

            return true;
        }

        $errorOutput = $process->getErrorOutput();
        echo '=================='.$errorOutput;
        // Gestion de l'erreur 404 courante : le répertoire cible n'existe pas.
        if (str_contains($errorOutput, '404 Not Found')) {
            $this->logger->warning('Répertoire cible WebDAV non trouvé. Tentative de création...');

            $remoteDirectory = dirname($remoteTargetPath).'/';
            if ($this->createDirectory($remoteDirectory)) {
                $process->run();
                if ($process->isSuccessful()) {
                    $this->logger->info(sprintf('Fichier %s envoyé avec succès après la création du répertoire.', $filename));

                    return true;
                }
            }
        }

        $this->logger->error(sprintf("Échec de l'envoi WebDAV pour %s. Erreur: %s", $filename, $errorOutput));

        return false;
    }

    public function createDirectory(string $directoryName): bool
    {
        if (!$this->webdavActivate) {
            return true;
        }

        $webdavTarget = $this->webdavUrl.ltrim($directoryName, '/');

        $command = [
            'curl',
            '-X', 'MKCOL',
            '-u', $this->webdavUser.':'.$this->webdavPass,
            $webdavTarget,
        ];

        $process = new Process($command);
        $process->run();

        $isSuccessful = $process->isSuccessful();
        $errorOutput = $process->getErrorOutput();

        if ($isSuccessful || str_contains($errorOutput, '405 Method Not Allowed')) {
            $this->logger->info(sprintf("Répertoire '%s' créé ou existant.", $directoryName));

            return true;
        }

        $this->logger->error(sprintf("Échec de la création du répertoire WebDAV '%s'. Erreur: %s", $directoryName, $errorOutput));

        return false;
    }
}
