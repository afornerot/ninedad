<?php

namespace App\Controller;

use App\Repository\ProjectRepository;
use App\Service\EtherpadService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home')]
    public function home(ProjectRepository $projectRepository): Response
    {
        $projects = $projectRepository->findAll();

        return $this->render('home/home.html.twig', [
            'usemenu' => true,
            'usesidebar' => false,
            'projects' => $projects,
        ]);
    }

    #[Route('/admin', name: 'app_admin')]
    public function admin(): Response
    {
        return $this->render('home/blank.html.twig', [
            'usemenu' => true,
            'usesidebar' => true,
        ]);
    }

    #[Route('/user/etherpad/{id}', name: 'app_ehterpad')]
    public function etherpad(string $id, EtherpadService $etherpadService): Response
    {
        $padAccess = $etherpadService->preparePadAccess($this->getUser(), $id);
        dump(vars: $padAccess);

        $response = $this->render('etherpad/show.html.twig', [
            'iframeUrl' => $padAccess['iframeUrl'],
        ]);

        $response->headers->setCookie($padAccess['cookie']);

        return $response;
    }
}
