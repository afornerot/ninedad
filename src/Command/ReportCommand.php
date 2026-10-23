<?php

namespace App\Command;

use App\Entity\Project;
use App\Service\WebdavService; // Import du service
use Doctrine\ORM\EntityManagerInterface;
use Okvpn\Bundle\CronBundle\Attribute\AsCron;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;
use Symfony\Component\HttpKernel\KernelInterface; // Import du Finder

// Import pour les objets FileInfo

#[AsCron('0 3 * * *', messenger: true)]
#[AsCommand(
    name: 'app:report',
    description: 'Report projet in markdown format',
)]
class ReportCommand extends Command
{
    private readonly string $projectDir;
    // Chemin cible sur Nextcloud
    private const REMOTE_REPORT_DIR = '/Cadoles%20Commun/DAD';

    private bool $webdavDirectory;

    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly EntityManagerInterface $em,
        private readonly KernelInterface $kernel,
        private readonly ParameterBagInterface $parameterBag,
        private readonly WebdavService $webdavService, // Injection du service WebDAV
    ) {
        $this->projectDir = $kernel->getProjectDir();
        parent::__construct();
    }

    // Le moteur d'exécution de la commande
    private function doRun(object $traceOutput): int
    {
        $fs = new Filesystem();
        $reportDirectory = $this->projectDir.'/uploads/report';
        $fs->mkdir($reportDirectory);
        $this->doTrace($traceOutput, 'title', 'APP:REPORT');

        try {
            // Creation du repertoire d'archivage Nextcloud
            $this->createWebDAVDirectory($traceOutput);

            // Generation des rapports md
            $projects = $this->em->getRepository(\App\Entity\Project::class)->findBy(['status' => Project::VOTED]);

            if (empty($projects)) {
                $this->doTrace($traceOutput, 'info', 'Aucun projet trouvé pour générer un rapport.');

                return Command::SUCCESS;
            }
            foreach ($projects as $project) {
                // Génération du ficher
                $markdownContent = $this->generateMarkdownReport($project);
                $reportName = $project->getVoteDate()->format('Ymd').'-DAD-'.sprintf('%04d', $project->getId()).'.md';
                $reportFilePath = $reportDirectory.'/'.$reportName;
                file_put_contents($reportFilePath, $markdownContent);
                $this->doTrace($traceOutput, 'success', "Rapport généré avec succès pour le projet #{$project->getId()} dans le fichier ".$reportFilePath);

                // Archivage
                if ($this->sendReportsToWebDAV($traceOutput, $reportFilePath, $reportName)) {
                    $project->setStatus(Project::ARCHIVED);
                    $this->em->flush();
                }
            }
        } catch (\Exception $e) {
            $this->doTrace($traceOutput, 'error', 'Une erreur est survenue lors de la génération ou de l\'envoi du rapport.');
            $this->doTrace($traceOutput, 'error', $e->getMessage());

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    private function createWebDAVDirectory(object $traceOutput)
    {
        if (!$this->parameterBag->get('webdavActivate')) {
            return true;
        }

        // Le chemin cible doit être sans le slash final (le service s'en charge)
        $remoteBasePath = trim(self::REMOTE_REPORT_DIR, '/');

        if (!$this->webdavService->createDirectory($remoteBasePath)) {
            $this->doTrace($traceOutput, 'error', "Échec création repertoire {$remoteBasePath}.");

            $this->webdavDirectory = false;
        }
        $this->webdavDirectory = true;
    }

    private function sendReportsToWebDAV(object $traceOutput, string $reportFilePath, $reportName): bool
    {
        if (!$this->parameterBag->get('webdavActivate')) {
            return true;
        }

        if (!$this->webdavDirectory) {
            return false;
        }

        // Le chemin cible doit être sans le slash final (le service s'en charge)
        $remoteBasePath = trim(self::REMOTE_REPORT_DIR, '/');

        $success = $this->webdavService->uploadFile($reportFilePath, $remoteBasePath.'/'.$reportName);

        if ($success) {
            $this->doTrace($traceOutput, 'success', "Upload réussi vers {$reportFilePath}.");
        } else {
            $this->doTrace($traceOutput, 'error', "Échec de l'upload vers {$reportFilePath}.");
        }

        return $success;
    }

    // Fonction de façade pour le traçage
    private function doTrace(object $traceOutput, string $type, string $message): void
    {
        if ($traceOutput instanceof LoggerInterface) {
            switch ($type) {
                case 'info':
                case 'success':
                case 'title':
                    $traceOutput->info($message);
                    break;
                case 'error':
                    $traceOutput->error($message);
                    break;
            }
        } elseif ($traceOutput instanceof SymfonyStyle) {
            switch ($type) {
                case 'title':
                    $traceOutput->title($message);
                    break;
                case 'info':
                    $traceOutput->text($message);
                    break;
                case 'success':
                    $traceOutput->success($message);
                    break;
                case 'error':
                    $traceOutput->error($message);
                    break;
            }
        }
    }

    // Génère le rapport au format Markdown
    private function generateMarkdownReport(object $project): string
    {
        $report = "# Projet = {$project->getTitle()}  \n\n";

        $summary = $project->getSummary() ?? '';
        // Utilise deux espaces + saut de ligne pour un retour à la ligne forcé en Markdown
        $summary = preg_replace("/\r\n|\n|\r/", "  \n", $summary);
        $report .= '>'.$summary."\n\n";

        $report .= "**Statut du projet** = {$project->getStatus()}  \n";
        $report .= '**Projet Ouvert** : '.($project->isOpen() ? 'Oui' : 'Non')."  \n";
        $report .= "**Nature** = {$project->getNature()}  \n";
        $report .= '**À Voter pour le** = '.($project->getDueDate() ? $project->getDueDate()->format('d/m/Y') : 'Non spécifié')."  \n";
        $report .= '**Participants =**';
        $users = array_map(fn ($user) => $user->getUsername(), $project->getUsers()->toArray());
        $report .= ' '.implode(' - ', $users)."  \n";

        // Description
        $report .= "## Description du Projet\n\n";
        $report .= $this->shiftMarkdownHeadings($project->getDescription() ?? '', 2);

        // Options (si elles existent)
        if (!empty($project->getOptions())) {
            $report .= "\n## Options proposées\n\n";
            foreach ($project->getOptions() as $option) {
                $report .= "### {$option->getTitle()}\n\n";
                $report .= $option->getDescription() ?? "**Description** :\n\n{$option->getDescription()}\n\n";
                $report .= "**Pour** :\n\n{$option->getWhyYes()}\n\n";
                $report .= "**Contre** :\n\n{$option->getWhyNot()}\n\n";
            }
        }

        // Vote (si le statut est Voté ou Archivé)
        if (in_array($project->getStatus(), ['Voté', 'Archivé'])) {
            $report .= "\n## Résultat du Vote\n\n";
            $report .= '**Voté le** = '.($project->getVoteDate() ? $project->getVoteDate()->format('d/m/Y') : 'Non spécifié')."  \n";
            foreach ($project->getOptions() as $option) {
                $report .= "- **{$option->getTitle()}** = {$option->getNbVote()} votes\n";
            }
            $report .= "- **Votes Blancs** = {$project->getNbVoteWhite()}\n";
            $report .= "- **Votes Nuls** = {$project->getNbVoteNull()}\n\n";
            $report .= "**Résultat** = {$project->getResultVote()}\n";
        }

        return $report;
    }

    /**
     * Décale les titres Markdown d'un certain nombre de niveaux.
     *
     * @param string $content le contenu Markdown
     * @param int    $shift   le nombre de '#' à ajouter à chaque titre
     *
     * @return string le contenu avec les titres décalés
     */
    private function shiftMarkdownHeadings(string $content, int $shift): string
    {
        // Crée une chaîne de '##' pour le décalage.
        $shiftString = str_repeat('#', $shift);

        // Utilise une regex pour trouver les titres en début de ligne et ajouter le décalage.
        // La regex capture le signe '#', l'espace et le texte du titre.
        return preg_replace('/^(#+)(.*)/m', '$1'.$shiftString.'$2', $content);
    }

    public function __invoke(): int
    {
        return $this->doRun($this->logger);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        return $this->doRun($io);
    }
}
