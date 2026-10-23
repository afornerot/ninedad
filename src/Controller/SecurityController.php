<?php

namespace App\Controller;

use App\Security\OidcClient;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

class SecurityController extends AbstractController
{
    public function __construct(
        private readonly OidcClient $oidcClient,
        private readonly ParameterBagInterface $parameterBag,
    ) {
    }

    #[Route(path: '/login', name: 'app_login')]
    public function login(Request $request, AuthenticationUtils $authenticationUtils): Response
    {
        // En mode OIDC, on redirige directement vers le fournisseur d'identité.
        if ('OIDC' === $this->parameterBag->get('modeAuth')) {
            return new RedirectResponse($this->oidcClient->createAuthorizationUrlSymfonySession($request->getSession()));
        }

        // get the login error if there is one
        $error = $authenticationUtils->getLastAuthenticationError();

        // last username entered by the user
        $lastUsername = $authenticationUtils->getLastUsername();

        return $this->render('security/login.html.twig', [
            'last_username' => $lastUsername,
            'error' => $error,
        ]);
    }

    #[Route(path: '/logout', name: 'app_logout')]
    public function logout(): void
    {
        throw new \LogicException('This method can be blank - it will be intercepted by the logout key on your firewall.');
    }

    /**
     * Retour du fournisseur OIDC (OIDC_REDIRECTURI).
     *
     * Le routeur s'exécute avant le firewall, donc la route est indispensable :
     * une URL sans route renverrait un 404 sans que DynamicAuthenticator ne
     * puisse traiter le code d'autorisation. L'authentification est assurée par
     * DynamicAuthenticator (code + state) ; cette action n'est atteinte qu'après
     * une authentification réussie et redirige alors vers l'accueil.
     */
    #[Route('/auth/callback', name: 'app_auth_callback')]
    public function callback(): Response
    {
        return $this->redirectToRoute('app_home');
    }
}
