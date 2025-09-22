<?php

declare(strict_types=1);

namespace App\Command;

use Doctrine\ORM\EntityManagerInterface;
use Okvpn\Bundle\CronBundle\Attribute\AsCron;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCron('*/1 * * * *', messenger: true)]
#[AsCommand(
    name: 'app:report',
    description: 'Report projet in markdown format',
)]
class ReportCommand extends Command
{
    public function __construct(
        private LoggerInterface $logger,
        private EntityManagerInterface $em,
    ) {
        parent::__construct();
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

    // Le moteur d'exécution de la commande
    private function doRun(object $traceOutput): int
    {
        $this->doTrace($traceOutput, 'title', 'APP:REPORT');

        try {
            // Récupérer les données de tous les projets
            $projects = $this->em->getRepository("App\Entity\Project")->findAll();

            if (empty($projects)) {
                $this->doTrace($traceOutput, 'info', 'Aucun projet trouvé pour générer un rapport.');

                return Command::SUCCESS;
            }

            foreach ($projects as $project) {
                // Génération du contenu Markdown
                $markdownContent = $this->generateMarkdownReport($project);

                // Définir un chemin de fichier unique pour chaque projet
                $reportFilePath = "/tmp/report_{$project->getId()}.md";

                // Écriture du fichier Markdown
                file_put_contents($reportFilePath, $markdownContent);

                $this->doTrace($traceOutput, 'success', "Rapport généré avec succès pour le projet #{$project->getId()} dans le fichier ".$reportFilePath);
            }
        } catch (\Exception $e) {
            $this->doTrace($traceOutput, 'error', 'Une erreur est survenue lors de la génération du rapport.');
            $this->doTrace($traceOutput, 'error', $e->getMessage());

            return Command::FAILURE;
        }

        return Command::SUCCESS;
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
        $report = "# Rapport de Projet : {$project->getTitle()}\n\n";
        $report .= "## Statut\n\n";
        $report .= "- **Statut du projet** : {$project->getStatus()}\n";

        // Informations générales
        $report .= "\n---\n\n";
        $report .= "## Informations\n\n";
        $report .= "- **Titre** : {$project->getTitle()}\n";
        $report .= '- **Projet Ouvert** : '.($project->isOpen() ? 'Oui' : 'Non')."\n";
        $report .= "- **Nature** : {$project->getNature()}\n";
        $report .= '- **À Voter pour le** : '.($project->getDueDate() ? $project->getDueDate()->format('d/m/Y') : 'Non spécifié')."\n";

        // Résumé
        $report .= "\n---\n\n";
        $report .= "## Résumé\n\n";
        $report .= "{$project->getSummary()}\n";

        // Participants
        $report .= "\n---\n\n";
        $report .= "## Participants\n\n";
        $users = array_map(fn ($user) => $user->getUsername(), $project->getUsers()->toArray());
        $report .= '- '.implode(' - ', $users)."\n";

        // Description
        $report .= "\n---\n\n";
        $report .= "## Description du Projet\n\n";
        $report .= $project->getDescription();

        // Vote (si le statut est Voté ou Archivé)
        if (in_array($project->getStatus(), ['Voté', 'Archivé'])) {
            $report .= "\n---\n\n";
            $report .= "## Résultat du Vote\n\n";
            foreach ($project->getOptions() as $option) {
                $report .= "- **{$option->getTitle()}** : {$option->getNbVote()} votes\n";
            }
            $report .= "- **Votes Blancs** : {$project->getNbVoteWhite()}\n";
            $report .= "- **Votes Nuls** : {$project->getNbVoteNull()}\n\n";
            $report .= "**Résultat** : {$project->getResultVote()}\n";
        }

        // Options (si elles existent)
        if (!empty($project->getOptions())) {
            $report .= "\n---\n\n";
            $report .= "## Options proposées\n\n";
            foreach ($project->getOptions() as $option) {
                $report .= "### {$option->getTitle()}\n\n";
                $report .= "**Pour** :\n\n{$option->getWhyYes()}\n\n";
                $report .= "**Contre** :\n\n{$option->getWhyNot()}\n\n";
            }
        }

        return $report;
    }

    private function shiftMarkdownHeadings(string $content, int $shift): string
    {
        // Crée une chaîne de '##' pour le décalage.
        $shiftString = str_repeat('#', $shift);

        // Utilise une regex pour trouver les titres en début de ligne et ajouter le décalage.
        // La regex capture le signe '#', l'espace et le texte du titre.
        return preg_replace('/^(#+)(.*)/m', '$1'.$shiftString.'$2', $content);
    }
}
