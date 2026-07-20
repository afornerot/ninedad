<?php

namespace App\Controller;

use App\Entity\Project;
use App\Entity\ProjectOption;
use App\Entity\User;
use App\Form\ProjectType;
use App\Repository\ElectorateRepository;
use App\Repository\ProjectRepository;
use App\Security\ProjectVoter;
use App\Service\BeleniosClient;
use App\Service\BeleniosException;
use Bnine\FilesBundle\Service\FileService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

class ProjectController extends AbstractController
{
    private FileService $fileService;

    public function __construct(FileService $fileService)
    {
        $this->fileService = $fileService;
    }

    #[Route('/admin/project', name: 'app_admin_project')]
    public function list(ProjectRepository $projectRepository): Response
    {
        $projects = $projectRepository->findAll();

        return $this->render('project/list.html.twig', [
            'usemenu' => true,
            'usesidebar' => true,
            'title' => 'Liste des Projets',
            'routesubmit' => 'app_admin_project_submit',
            'routeupdate' => 'app_admin_project_update',
            'projects' => $projects,
        ]);
    }

    #[Route('/admin/project/submit', name: 'app_admin_project_submit')]
    #[Route('/user/project/submit', name: 'app_user_project_submit')]
    public function submit(Request $request, EntityManagerInterface $em): Response
    {
        $project = new Project();
        $project->addUser($this->getUser());
        $project->setStatus(Project::DRAFT);
        $project->setOpen(false);

        $this->denyAccessUnlessGranted(ProjectVoter::SUBMIT, $project);

        $isAdmin = str_starts_with($request->attributes->get('_route'), 'app_admin');
        $form = $this->createForm(ProjectType::class, $project, ['mode' => 'submit']);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $em->persist($project);
            $em->flush();

            // Création d'option par défaut
            $option = new ProjectOption();
            $option->setProject($project);
            $option->setTitle('Pour');
            $em->persist($option);
            $em->flush();

            $option = new ProjectOption();
            $option->setProject($project);
            $option->setTitle('Contre');
            $em->persist($option);
            $em->flush();

            $this->fileService->init('project', $project->getId());

            return $this->redirectToRoute($isAdmin ? 'app_admin_project_update' : 'app_user_project_update', ['id' => $project->getId()]);
        }

        return $this->render('project/edit.html.twig', [
            'usemenu' => true,
            'usesidebar' => $isAdmin,
            'title' => 'Création Projet',
            'routecancel' => $isAdmin ? 'app_admin_project' : 'app_home',
            'routedelete' => $isAdmin ? 'app_admin_project_delete' : 'app_user_project_delete',
            'mode' => 'submit',
            'form' => $form,
        ]);
    }

    #[Route('/admin/project/update/{id}', name: 'app_admin_project_update')]
    #[Route('/user/project/update/{id}', name: 'app_user_project_update')]
    public function update(int $id, Request $request, ProjectRepository $projectRepository, EntityManagerInterface $em): Response
    {
        $project = $projectRepository->find($id);
        if (!$project) {
            throw new NotFoundHttpException('La ressource demandée est introuvable.');
        }

        $this->denyAccessUnlessGranted(ProjectVoter::UPDATE, $project);

        $isAdmin = str_starts_with($request->attributes->get('_route'), 'app_admin');
        $form = $this->createForm(ProjectType::class, $project, ['mode' => 'update']);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $em->flush();

            if ($isAdmin) {
                return $this->redirectToRoute('app_admin_project');
            } else {
                return $this->redirectToRoute('app_user_project_view', ['id' => $project->getId()]);
            }
        }

        return $this->render('project/edit.html.twig', [
            'usemenu' => true,
            'usesidebar' => $isAdmin,
            'title' => 'Modification Projet = '.$project->getTitle(),
            'routecancel' => $isAdmin ? 'app_admin_project' : 'app_home',
            'routemove' => $isAdmin ? 'app_admin_project_move' : 'app_user_project_move',
            'routedelete' => $isAdmin ? 'app_admin_project_delete' : 'app_user_project_delete',
            'routesubmitoption' => $isAdmin ? 'app_admin_option_submit' : 'app_user_option_submit',
            'routeupdateoption' => $isAdmin ? 'app_admin_option_update' : 'app_user_option_update',
            'mode' => 'update',
            'form' => $form,
            'project' => $project,
        ]);
    }

    #[Route('/admin/project/moveto/{id}/{status}', name: 'app_admin_project_move')]
    #[Route('/user/project/moveto/{id}/{status}', name: 'app_user_project_move')]
    public function move(int $id, string $status, Request $request, ProjectRepository $projectRepository, EntityManagerInterface $em, BeleniosClient $belenios, MailerInterface $mailer, ElectorateRepository $electorateRepository): Response
    {
        $project = $projectRepository->find($id);
        if (!$project) {
            throw new NotFoundHttpException('La ressource demandée est introuvable.');
        }

        $attribute = constant(ProjectVoter::class.'::MOVE'.$status);
        $this->denyAccessUnlessGranted($attribute, $project);

        $isAdmin = str_starts_with($request->attributes->get('_route'), 'app_admin');
        $backRoute = $isAdmin ? 'app_admin_project' : 'app_user_project_view';

        try {
            switch ($status) {
                case 'READY':
                    // Brouillon -> Prêt : crée l'élection Belenios en draft et envoie les credentials.
                    // L'utilisateur doit avoir renseigné son compte Belenios (propriétaire du vote).
                    $currentUser = $this->getUser();
                    $ownerAccountId = $currentUser instanceof \App\Entity\User ? $currentUser->getBeleniosAccountId() : null;
                    if (null === $ownerAccountId) {
                        $this->addFlash('error', 'Renseignez d’abord votre identifiant de compte Belenios dans votre profil pour être propriétaire du vote.');

                        return $this->redirectToRoute('app_user_profil');
                    }
                    // La liste électorale = utilisateurs de l'électorat de la nature du vote.
                    $electorate = $electorateRepository->findOneBy(['nature' => $project->getNature()]);
                    if (!$electorate || $electorate->getUsers()->isEmpty()) {
                        $this->addFlash('error', 'Aucun électeur défini pour la nature « '.$project->getNature().' ». Configurez l’électorat dans Admin → Électorats.');

                        return $this->redirectToRoute($backRoute, ['id' => $project->getId()]);
                    }

                    // Ne crée l'élection qu'à défaut (évite les doublons Prêt->Brouillon->Prêt).
                    // Création = draft + votants (électorat) + credentials. PAS de trustees ici :
                    // ils sont recrutés par volontariat pendant le statut Prêt.
                    if (!$project->getBeleniosUuid()) {
                        $adminName = (string) $currentUser->getUserIdentifier();
                        $uuid = $belenios->createDraft($project, $ownerAccountId, $adminName);
                        $emails = [];
                        foreach ($electorate->getUsers() as $user) {
                            $emails[] = $user->getEmail();
                        }
                        $belenios->setVoters($uuid, $emails);
                        $belenios->generateCredentials($uuid);
                        $project->setBeleniosUuid($uuid);
                        $project->setBeleniosUrl($belenios->electionUrl($uuid));
                    }
                    $project->setStatus(Project::READY);
                    break;

                case 'DRAFT':
                    // Prêt -> Brouillon : supprime le brouillon Belenios (best-effort) pour ne
                    // pas laisser d'élection orpheline ; un futur passage à Prêt en recrée une.
                    if ($project->getBeleniosUuid()) {
                        try {
                            $belenios->deleteElection($project->getBeleniosUuid());
                        } catch (BeleniosException $e) {
                            $this->addFlash('error', 'Brouillon Belenios non supprimé : '.$e->getMessage());
                        }
                        $project->setBeleniosUuid(null);
                        $project->setBeleniosUrl(null);
                    }
                    $project->setStatus(Project::DRAFT);
                    break;

                case 'VOTING':
                    // Prêt -> Vote en cours : exige le recrutement des trustees (volontaires) et
                    // leur cérémonie de clés terminée, puis ouvre l'urne avec clôture auto.
                    if (!$project->isTrusteesLocked()) {
                        $votingElectorate = $electorateRepository->findOneBy(['nature' => $project->getNature()]);
                        $need = $votingElectorate ? $votingElectorate->getTrusteeCount() : 0;
                        $this->addFlash('error', 'Recrutement des trustees non terminé : il faut '.$need.' volontaires avant d’ouvrir le vote.');

                        return $this->redirectToRoute($backRoute, ['id' => $project->getId()]);
                    }
                    $closeAt = $project->getVoteEndDate() ?? new \DateTime('+1 week');
                    $belenios->open((string) $project->getBeleniosUuid(), $closeAt);
                    $project->setStatus(Project::VOTING);
                    break;

                case 'VOTED':
                    // Vote en cours -> Voté : fait avancer le dépouillement (calcul du tally puis
                    // publication une fois le quorum de trustees atteint). Tant que ce n'est pas
                    // prêt, on reste en Vote en cours et on invite à réessayer.
                    $uuid = (string) $project->getBeleniosUuid();
                    $voteElectorate = $electorateRepository->findOneBy(['nature' => $project->getNature()]);
                    $tally = $belenios->tryReleaseResult($uuid, $voteElectorate ? $voteElectorate->getQuorum() : 2);
                    if ('tallied' !== $tally) {
                        if ('computing' === $tally) {
                            // Urne close + tally chiffré calculé : envoi individuel du lien de
                            // déchiffrement à chaque trustee.
                            $this->mailTrusteeLinks(
                                $mailer,
                                $belenios->decryptTrusteeLinks($uuid),
                                'Déchiffrement du vote « '.$project->getTitle().' »',
                                "Le vote « ".$project->getTitle()."» est clos. Ouvrez ce lien personnel pour soumettre votre déchiffrement partiel :"
                            );
                            $this->addFlash('error', 'Urne close : liens de déchiffrement envoyés aux trustees. Le résultat sera disponible une fois le quorum atteint.');
                        } elseif ('waiting' === $tally) {
                            $this->addFlash('error', 'Dépouillement en attente du quorum de trustees. Réessayez ensuite.');
                        } else {
                            $this->addFlash('error', 'Le vote n’est pas encore clos.');
                        }

                        return $this->redirectToRoute($backRoute, ['id' => $project->getId()]);
                    }
                    $this->importResult($project, $belenios->fetchResult($uuid));
                    $project->setVoteDate(new \DateTime());
                    $project->setStatus(Project::VOTED);
                    break;

                default:
                    // DRAFT (retour arrière), ARCHIVED : simple changement de statut.
                    $project->setStatus(constant(Project::class.'::'.$status));
                    break;
            }
        } catch (BeleniosException $e) {
            $this->addFlash('error', 'Erreur Belenios : '.$e->getMessage());

            return $this->redirectToRoute($backRoute, ['id' => $project->getId()]);
        }

        $em->flush();

        return $this->redirectToRoute($isAdmin ? 'app_admin_project' : 'app_user_project_view', ['id' => $project->getId()]);
    }

    /**
     * Redirige le votant vers l'urne Belenios (auth CAS partagée).
     *
     * @param array{answers: list<int>, blank: int, invalid: int, raw: string} $result
     */
    private function importResult(Project $project, array $result): void
    {
        // answers[i] correspond à la i-ème option (même ordre que celui envoyé à createDraft).
        $answers = $result['answers'];
        $lines = [];
        $i = 0;
        foreach ($project->getOptions() as $option) {
            $count = $answers[$i] ?? 0;
            $option->setNbVote($count);
            $lines[] = $option->getTitle().' = '.$count;
            ++$i;
        }
        $project->setNbVoteWhite($result['blank']);
        $project->setNbVoteNull($result['invalid']);
        $lines[] = 'Votes blancs = '.$result['blank'];
        $project->setResultVote(implode("\n", $lines));
    }

    /**
     * Envoie à chaque trustee son lien personnel (le token est secret : un lien par email,
     * jamais exposé à d'autres).
     *
     * @param list<array{name:string, address:string, link:string, done:bool}> $links
     */
    private function mailTrusteeLinks(MailerInterface $mailer, array $links, string $subject, string $intro): void
    {
        $from = (string) $this->getParameter('appNoreply');
        foreach ($links as $t) {
            if ('' === $t['address']) {
                continue;
            }
            $email = (new Email())
                ->from($from)
                ->to($t['address'])
                ->subject($subject)
                ->text($intro."\n\n".$t['link']."\n");
            try {
                $mailer->send($email);
            } catch (\Throwable $e) {
                $this->addFlash('error', 'Email trustee non envoyé ('.$t['address'].') : '.$e->getMessage());
            }
        }
    }

    #[Route('/admin/project/vote/{id}', name: 'app_admin_project_vote')]
    #[Route('/user/project/vote/{id}', name: 'app_user_project_vote')]
    public function vote(int $id, ProjectRepository $projectRepository): Response
    {
        $project = $projectRepository->find($id);
        if (!$project) {
            throw new NotFoundHttpException('La ressource demandée est introuvable.');
        }

        $this->denyAccessUnlessGranted(ProjectVoter::CANVOTE, $project);

        if (!$project->getBeleniosUrl()) {
            throw new NotFoundHttpException('Urne indisponible pour ce projet.');
        }

        return $this->redirect($project->getBeleniosUrl());
    }

    /**
     * Un votant se déclare volontaire comme trustee. Quand le nombre requis (N) est atteint,
     * les trustees sont configurés dans Belenios et reçoivent leur lien de cérémonie.
     */
    #[Route('/admin/project/trustee/{id}', name: 'app_admin_project_trustee')]
    #[Route('/user/project/trustee/{id}', name: 'app_user_project_trustee')]
    public function volunteerTrustee(int $id, ProjectRepository $projectRepository, EntityManagerInterface $em): Response
    {
        $project = $projectRepository->find($id);
        if (!$project) {
            throw new NotFoundHttpException('La ressource demandée est introuvable.');
        }

        $this->denyAccessUnlessGranted(ProjectVoter::CANVOLUNTEER, $project);

        $user = $this->getUser();
        if ($user instanceof User) {
            $project->addTrusteeVolunteer($user);
        }
        $em->flush();

        $this->addFlash('success', 'Vous êtes enregistré comme trustee volontaire. Un administrateur validera la liste.');

        return $this->redirectToRoute('app_user_project_view', ['id' => $project->getId()]);
    }

    /**
     * Un admin valide manuellement la liste des trustees volontaires : configure l'ensemble des
     * volontaires comme trustees threshold (quorum k de l'électorat) et envoie les liens DKG.
     * Avoir plus de trustees que le quorum permet de tolérer une perte de clé.
     */
    #[Route('/admin/project/trustee-validate/{id}', name: 'app_admin_project_trustee_validate')]
    #[Route('/user/project/trustee-validate/{id}', name: 'app_user_project_trustee_validate')]
    public function validateTrustees(int $id, ProjectRepository $projectRepository, EntityManagerInterface $em, BeleniosClient $belenios, MailerInterface $mailer, ElectorateRepository $electorateRepository): Response
    {
        $project = $projectRepository->find($id);
        if (!$project) {
            throw new NotFoundHttpException('La ressource demandée est introuvable.');
        }

        $this->denyAccessUnlessGranted(ProjectVoter::VALIDATETRUSTEES, $project);

        $electorate = $electorateRepository->findOneBy(['nature' => $project->getNature()]);
        $quorum = $electorate ? $electorate->getQuorum() : 2;

        $emails = [];
        foreach ($project->getTrusteeVolunteers() as $v) {
            $emails[] = $v->getEmail();
        }

        try {
            $belenios->setThreshold((string) $project->getBeleniosUuid(), $emails, $quorum);
            $project->setTrusteesLocked(true);
            $this->mailTrusteeLinks(
                $mailer,
                $belenios->setupTrusteeLinks((string) $project->getBeleniosUuid()),
                'Génération de votre clé - vote « '.$project->getTitle().' »',
                "Vous êtes trustee du vote « ".$project->getTitle()."».\n".
                "Ouvrez ce lien personnel pour générer votre part de clé (ne le partagez pas) :"
            );
            $em->flush();
            $this->addFlash('success', 'Liste des trustees validée : les liens de cérémonie ont été envoyés.');
        } catch (BeleniosException $e) {
            $this->addFlash('error', 'Configuration des trustees échouée : '.$e->getMessage());
        }

        return $this->redirectToRoute('app_user_project_view', ['id' => $project->getId()]);
    }

    #[Route('/admin/project/subscribe/{id}', name: 'app_admin_project_subscribe')]
    #[Route('/user/project/subscribe/{id}', name: 'app_user_project_subscribe')]
    public function subscribe(int $id, Request $request, ProjectRepository $projectRepository, EntityManagerInterface $em): Response
    {
        $project = $projectRepository->find($id);
        if (!$project) {
            throw new NotFoundHttpException('La ressource demandée est introuvable.');
        }

        $this->denyAccessUnlessGranted(ProjectVoter::CANSUBSCRIBE, $project);

        $project->addUser($this->getUser());
        $em->flush();

        $isAdmin = str_starts_with($request->attributes->get('_route'), 'app_admin');

        return $this->redirectToRoute($isAdmin ? 'app_admin_project' : 'app_user_project_view', ['id' => $project->getId()]);
    }

    #[Route('/admin/project/delete/{id}', name: 'app_admin_project_delete')]
    #[Route('/user/project/delete/{id}', name: 'app_user_project_delete')]
    public function delete(int $id, Request $request, ProjectRepository $projectRepository, EntityManagerInterface $em, BeleniosClient $belenios): Response
    {
        $project = $projectRepository->find($id);
        if (!$project) {
            throw new NotFoundHttpException('La ressource demandée est introuvable.');
        }

        $this->denyAccessUnlessGranted(ProjectVoter::DELETE, $project);

        $isAdmin = str_starts_with($request->attributes->get('_route'), 'app_admin');

        // Supprime l'élection Belenios associée (best-effort) avant de retirer le projet.
        if ($project->getBeleniosUuid()) {
            try {
                $belenios->deleteElection($project->getBeleniosUuid());
            } catch (BeleniosException $e) {
                $this->addFlash('error', 'Urne Belenios non supprimée : '.$e->getMessage());
            }
        }

        // Tentative de suppression
        try {
            $em->remove($project);
            $em->flush();
        } catch (\Exception $e) {
            $this->addflash('error', $e->getMessage());
        }

        return $this->redirectToRoute($isAdmin ? 'app_admin_project' : 'app_home');
    }

    #[Route('/user/project/view/{id}', name: 'app_user_project_view')]
    public function view(int $id, Request $request, ProjectRepository $projectRepository, EntityManagerInterface $em, BeleniosClient $belenios, ElectorateRepository $electorateRepository): Response
    {
        $project = $projectRepository->find($id);
        if (!$project) {
            throw new NotFoundHttpException('La ressource demandée est introuvable.');
        }

        $this->denyAccessUnlessGranted(ProjectVoter::VIEW, $project);
        $this->fileService->init('project', $project->getId());

        $isAdmin = str_starts_with($request->attributes->get('_route'), 'app_admin');

        // Cérémonie / dépouillement des trustees selon le statut (best-effort).
        $trusteeLinks = [];
        $trusteesReady = false;
        if ($project->getBeleniosUuid()) {
            try {
                if (Project::READY === $project->getStatus()) {
                    $trusteeLinks = $belenios->setupTrusteeLinks($project->getBeleniosUuid());
                    $trusteesReady = $belenios->trusteesReady($project->getBeleniosUuid());
                } elseif (Project::VOTING === $project->getStatus()) {
                    $trusteeLinks = $belenios->decryptTrusteeLinks($project->getBeleniosUuid());
                }
            } catch (BeleniosException) {
                // urne indisponible : on n'affiche pas les liens
            }
        }

        return $this->render('project/view.html.twig', [
            'trusteeLinks' => $trusteeLinks,
            'trusteesReady' => $trusteesReady,
            'trusteeCount' => ($viewElectorate = $electorateRepository->findOneBy(['nature' => $project->getNature()])) ? $viewElectorate->getTrusteeCount() : 0,
            'routetrustee' => $isAdmin ? 'app_admin_project_trustee' : 'app_user_project_trustee',
            'routetrusteevalidate' => $isAdmin ? 'app_admin_project_trustee_validate' : 'app_user_project_trustee_validate',
            'usemenu' => true,
            'usesidebar' => false,
            'title' => 'Projet = '.$project->getTitle(),
            'routeupdate' => $isAdmin ? 'app_admin_project_update' : 'app_user_project_update',
            'routecancel' => $isAdmin ? 'app_admin_project' : 'app_home',
            'routedelete' => $isAdmin ? 'app_admin_project_delete' : 'app_user_project_delete',
            'routemove' => $isAdmin ? 'app_admin_project_move' : 'app_user_project_move',
            'routevote' => $isAdmin ? 'app_admin_project_vote' : 'app_user_project_vote',
            'routesubscribe' => $isAdmin ? 'app_admin_project_subscribe' : 'app_user_project_subscribe',
            'project' => $project,
        ]);
    }
}
