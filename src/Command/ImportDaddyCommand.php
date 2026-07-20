<?php

namespace App\Command;

use App\Entity\Project;
use App\Entity\ProjectOption;
use App\Entity\ProjectTimeline;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:import:daddy',
    description: 'Importe les projets et leurs options à partir d\'un fichier CSV, supporte le mode simulation.',
)]
class ImportDaddyCommand extends Command
{
    private EntityManagerInterface $entityManager;

    public function __construct(EntityManagerInterface $entityManager)
    {
        $this->entityManager = $entityManager;
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('csv-file', InputArgument::REQUIRED, 'Chemin vers le fichier CSV à importer.')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Mode de simulation : ne persiste pas les données en base.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $csvFile = $input->getArgument('csv-file');
        $isDryRun = $input->getOption('dry-run');

        if ($isDryRun) {
            $io->note('Mode DRY RUN activé. Aucune donnée ne sera persistée en base. 📝');
        }

        if (!file_exists($csvFile)) {
            $io->error(sprintf('Le fichier CSV "%s" n\'existe pas.', $csvFile));

            return Command::FAILURE;
        }

        $projectsCache = [];
        $newProjectCount = 0;
        $newOptionCount = 0;

        // --- Changement : Utilisation de la virgule comme délimiteur (',') ---
        $delimiter = ',';

        if (($handle = fopen($csvFile, 'r')) === false) {
            $io->error('Impossible d\'ouvrir le fichier CSV.');

            return Command::FAILURE;
        }

        // Lecture de l'en-tête (pour l'ignorer, il contient maintenant 11 colonnes)
        fgetcsv($handle, 0, $delimiter);

        $io->title('Démarrage de l\'importation des Projets et Options');
        $io->progressStart();

        // La taille 0 dans fgetcsv permet de lire des lignes de toute longueur
        while (($data = fgetcsv($handle, 0, $delimiter)) !== false) {
            $io->progressAdvance();

            // --- VÉRIFICATION : Nous nous attendons à 11 colonnes ---
            if (count($data) < 11) {
                $io->warning(sprintf('Ligne ignorée : données incomplètes (seulement %d colonnes trouvées).', count($data)));
                continue;
            }

            // --- Changement : Réordonnancement selon le NOUVEAU CSV à 11 colonnes ---
            list(
                $decisionId,        // [0] dsf.id
                $projectTitle,      // [1] dsf.title
                $createdAt,         // [2] dsf.created_at
                $projectStatus,     // [3] dsf.status
                $votedAt,           // [4] dsf.voted_at
                $projectObjectives, // [5] objectives
                $voteResult,        // [6] vote_result
                $optionId,          // [7] option_id
                $optionLabel,       // [8] option_label
                $optionPros,        // [9] option_pros (sera whyYes)
                $optionCons,        // [10] option_cons (sera whyNot)
            ) = $data;

            // 1. Création ou récupération du Projet voté
            $projectTitleTrimmed = trim($projectTitle);
            if ('voted' != $projectStatus || !$votedAt) {
                continue;
            }

            if (!isset($projectsCache[$projectTitleTrimmed])) {
                $project = null;

                if (!$isDryRun) {
                    $project = $this->entityManager->getRepository(Project::class)->findOneBy(['title' => $projectTitleTrimmed]);
                }

                if (!$project) {
                    $fullObjectives = trim($projectObjectives) ?: 'Objectif non spécifié.';
                    $summaryText = mb_substr($fullObjectives, 0, 250);
                    if (mb_strlen($fullObjectives) > 250) {
                        $summaryText .= '...';
                    }

                    $project = new Project();
                    $project->setTitle($projectTitleTrimmed);
                    $project->setSummary($summaryText);
                    $project->setDescription($fullObjectives);
                    $project->setStatus($this->validateStatus($projectStatus));
                    $project->setNature(Project::NATURE_COLLECTIVE);
                    $project->setNbVoteWhite(0);
                    $project->setNbVoteNull(0);
                    $project->setResultVote(trim($voteResult) ?: null);
                    $project->setOpen(false);
                    $project->setStatus(Project::VOTED);
                    $project->setVoteDate(new \DateTime($votedAt));

                    if (!empty($votedAt)) {
                        try {
                        } catch (\Exception $e) {
                            $io->warning(sprintf('Date voted_at invalide pour le projet "%s": %s', $projectTitleTrimmed, $votedAt));
                        }
                    }

                    ++$newProjectCount;

                    if (!$isDryRun) {
                        $this->entityManager->persist($project);
                    }

                    $timeline = new ProjectTimeline();
                    $timeline->setProject($project);
                    $timeline->setUser($this->entityManager->getRepository(User::class)->findOneBy(['username' => 'admin']));
                    $timeline->setCreatedAt(new \DateTime($createdAt));
                    $timeline->setDescription(['created' => true]);

                    if (!$isDryRun) {
                        $this->entityManager->persist($timeline);
                    }
                }
                $projectsCache[$projectTitleTrimmed] = $project;
            } else {
                $project = $projectsCache[$projectTitleTrimmed];
            }

            // 2. Création de l'Option de Projet (une option par ligne)
            if (!empty($optionLabel)) {
                $option = null;
                $fullOptionLabel = trim($optionLabel);
                $firstLine = strstr($fullOptionLabel, "\n", true);
                $title = false !== $firstLine ? $firstLine : $fullOptionLabel;

                if (!$isDryRun) {
                    $option = $this->entityManager->getRepository(ProjectOption::class)->findOneBy(['project' => $project, 'title' => trim($title)]);
                }

                if (!$option) {
                    $option = new ProjectOption();
                    $option->setProject($project);
                    $option->setTitle(trim($title));
                    $option->setDescription($fullOptionLabel); // Utilise la totalité du label comme description
                    $option->setWhyYes(trim($optionPros) ?: null);
                    $option->setWhyNot(trim($optionCons) ?: null);
                    $option->setNbVote(0);
                    ++$newOptionCount;

                    if (!$isDryRun) {
                        $this->entityManager->persist($option);
                    }
                }
            }
        }

        fclose($handle);

        $io->progressFinish();

        // 3. Exécution ou simulation du FLUSH
        if (!$isDryRun) {
            try {
                $this->entityManager->flush();
                $io->success(sprintf(
                    'Importation R.É.U.S.S.I.E. %d nouveaux Projets et %d nouvelles Options ont été créés. ✅',
                    $newProjectCount,
                    $newOptionCount
                ));
            } catch (\Exception $e) {
                $io->error('Erreur lors de la persistance des données: '.$e->getMessage());

                return Command::FAILURE;
            }
        } else {
            $io->success(sprintf(
                'Simulation terminée. %d nouveaux Projets et %d nouvelles Options auraient été créés. Rien n\'a été écrit en base. 🕵️',
                $newProjectCount,
                $newOptionCount
            ));
            $this->entityManager->clear();
        }

        return Command::SUCCESS;
    }

    /**
     * Valide et retourne le statut du projet ou une valeur par défaut.
     */
    private function validateStatus(?string $status): string
    {
        $validStatuses = [Project::DRAFT, Project::READY, Project::VOTING, Project::VOTED, Project::ARCHIVED];
        $status = trim((string) $status);

        return in_array($status, $validStatuses) ? $status : Project::DRAFT;
    }
}
