<?php

namespace App\Controller;

use App\Entity\Project;
use App\Form\ElectorateType;
use App\Repository\ElectorateRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Gestion par l'administrateur des catégories d'électeurs par nature de vote.
 */
#[IsGranted('ROLE_ADMIN')]
class ElectorateController extends AbstractController
{
    private const NATURES = [
        Project::NATURE_COLLECTIVE,
        Project::NATURE_STRATEGIC,
        Project::NATURE_TACTICAL,
    ];

    #[Route('/admin/electorate', name: 'app_admin_electorate')]
    public function list(ElectorateRepository $electorateRepository): Response
    {
        // Garantit un électorat par nature.
        $electorates = [];
        foreach (self::NATURES as $nature) {
            $electorates[] = $electorateRepository->getOrCreate($nature);
        }

        return $this->render('electorate/list.html.twig', [
            'usemenu' => true,
            'usesidebar' => true,
            'title' => 'Électorats par nature',
            'electorates' => $electorates,
        ]);
    }

    #[Route('/admin/electorate/{nature}', name: 'app_admin_electorate_edit')]
    public function edit(string $nature, Request $request, ElectorateRepository $electorateRepository, EntityManagerInterface $em): Response
    {
        if (!in_array($nature, self::NATURES, true)) {
            throw new NotFoundHttpException('Nature inconnue.');
        }
        $electorate = $electorateRepository->getOrCreate($nature);

        $form = $this->createForm(ElectorateType::class, $electorate);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $em->flush();

            return $this->redirectToRoute('app_admin_electorate');
        }

        return $this->render('electorate/edit.html.twig', [
            'usemenu' => true,
            'usesidebar' => true,
            'title' => 'Électorat = '.$nature,
            'routecancel' => 'app_admin_electorate',
            'form' => $form,
        ]);
    }
}
