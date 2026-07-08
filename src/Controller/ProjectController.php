<?php

namespace App\Controller;

use App\Entity\Project;
use App\Entity\ProjectOption;
use App\Form\ProjectType;
use App\Form\ProjectVotedType;
use App\Repository\ProjectRepository;
use App\Security\ProjectVoter;
use Bnine\FilesBundle\Service\FileService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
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
    public function move(int $id, string $status, Request $request, ProjectRepository $projectRepository, EntityManagerInterface $em): Response
    {
        $project = $projectRepository->find($id);
        if (!$project) {
            throw new NotFoundHttpException('La ressource demandée est introuvable.');
        }

        $attribute = constant(ProjectVoter::class.'::MOVE'.$status);
        $this->denyAccessUnlessGranted($attribute, $project);

        if ('VOTED' == $status && Project::ARCHIVED != $project->getStatus()) {
            if (!$project->getVoteDate()) {
                $project->setVoteDate(new \DateTime());
            }

            $form = $this->createForm(ProjectVotedType::class, $project);
            $form->handleRequest($request);

            if (!$form->isSubmitted() || !$form->isValid()) {
                return $this->render('project/vote.html.twig', [
                    'usemenu' => true,
                    'usesidebar' => false,
                    'title' => 'Vote Projet = '.$project->getTitle(),
                    'routecancel' => 'app_user_project_view',
                    'form' => $form,
                    'project' => $project,
                ]);
            }
        }

        $project->setStatus(constant(Project::class.'::'.$status));
        $em->flush();

        $isAdmin = str_starts_with($request->attributes->get('_route'), 'app_admin');

        return $this->redirectToRoute($isAdmin ? 'app_admin_project' : 'app_user_project_view', ['id' => $project->getId()]);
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
    public function delete(int $id, Request $request, ProjectRepository $projectRepository, EntityManagerInterface $em): Response
    {
        $project = $projectRepository->find($id);
        if (!$project) {
            throw new NotFoundHttpException('La ressource demandée est introuvable.');
        }

        $this->denyAccessUnlessGranted(ProjectVoter::DELETE, $project);

        $isAdmin = str_starts_with($request->attributes->get('_route'), 'app_admin');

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
    public function view(int $id, Request $request, ProjectRepository $projectRepository, EntityManagerInterface $em): Response
    {
        $project = $projectRepository->find($id);
        if (!$project) {
            throw new NotFoundHttpException('La ressource demandée est introuvable.');
        }

        $this->denyAccessUnlessGranted(ProjectVoter::VIEW, $project);
        $this->fileService->init('project', $project->getId());

        $isAdmin = str_starts_with($request->attributes->get('_route'), 'app_admin');

        return $this->render('project/view.html.twig', [
            'usemenu' => true,
            'usesidebar' => false,
            'title' => 'Projet = '.$project->getTitle(),
            'routeupdate' => $isAdmin ? 'app_admin_project_update' : 'app_user_project_update',
            'routecancel' => $isAdmin ? 'app_admin_project' : 'app_home',
            'routedelete' => $isAdmin ? 'app_admin_project_delete' : 'app_user_project_delete',
            'routemove' => $isAdmin ? 'app_admin_project_move' : 'app_user_project_move',
            'routesubscribe' => $isAdmin ? 'app_admin_project_subscribe' : 'app_user_project_subscribe',
            'project' => $project,
        ]);
    }
}
