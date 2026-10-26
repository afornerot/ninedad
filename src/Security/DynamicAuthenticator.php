<?php

namespace App\Security;

use App\Repository\UserRepository;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

class DynamicAuthenticator extends AbstractAuthenticator
{
    private const SESSION_STATE_KEY = 'openid_connect_state';

    public function __construct(private readonly string $modeAuth, private readonly UserRepository $userRepository, private readonly CasUserProvider $casUserProvider, private readonly ParameterBagInterface $parameterBag, private readonly OidcClient $oidcClient)
    {
    }

    public function supports(Request $request): ?bool
    {
        // Vérifie si l'utilisateur est déjà connecté
        if ($request->getSession()->get('_security_main')) {
            return false; // L'utilisateur est déjà authentifié
        }

        // Exclure les routes de login et logout pour éviter les boucles
        $currentPath = $request->getPathInfo();
        if (in_array($currentPath, ['/login', '/logout'])) {
            return false;
        }

        return true;
    }

    public function authenticate(Request $request): Passport
    {
        return match ($this->modeAuth) {
            'SQL' => $this->authenticateWithSql($request),
            'CAS' => $this->authenticateWithCas($request),
            'OIDC' => $this->authenticateWithOidc($request),
            default => throw new \InvalidArgumentException('Invalid authentication method'),
        };
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        if ($exception instanceof OidcRedirectException) {
            return new RedirectResponse($exception->getAuthorizationUrl());
        }

        // Sans cette réponse, l'exception remonte au firewall, l'entry point
        // régénère une URL d'autorisation et l'utilisateur boucle sans jamais
        // connaître la cause réelle (client refusé, redirect_uri non enregistré,
        // code expiré...).
        return new Response(
            '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8">'
            .'<title>Échec de l\'authentification OIDC</title></head><body>'
            .'<h1>Échec de l\'authentification OIDC</h1>'
            .'<p>'.htmlspecialchars($exception->getMessage(), ENT_QUOTES, 'UTF-8').'</p>'
            .'<p><a href="/login">Réessayer</a></p>'
            .'</body></html>',
            Response::HTTP_UNAUTHORIZED,
            ['Content-Type' => 'text/html; charset=utf-8']
        );
    }

    private function authenticateWithSql(Request $request): Passport
    {
        $username = $request->request->get('_username', '');
        $password = $request->request->get('_password', '');

        if (!$username || !$password) {
            throw new AuthenticationException('Username and password are required.');
        }

        // Charger l'utilisateur via Doctrine
        $user = $this->userRepository->findOneBy(['username' => $username]);

        if (!$user) {
            throw new AuthenticationException('User not found.');
        }

        return new Passport(
            new UserBadge($username, fn($userIdentifier) => $this->userRepository->findOneBy(['username' => $userIdentifier])),
            new PasswordCredentials($password)
        );
    }

    private function authenticateWithCas(Request $request): Passport
    {
        // Récupérer l'hôte d'origine derrière le reverse proxy
        $host = $request->headers->get('host');
        $scheme = $request->headers->get('X-Forwarded-Proto') ?? $request->getScheme();

        // Construire l'URL
        $url = $scheme.'://'.$host;

        // \phpCAS::setDebug('/tmp/logcas.log');
        \phpCAS::client(
            CAS_VERSION_2_0,
            $this->parameterBag->get('casHost'),
            (int) $this->parameterBag->get('casPort'),
            $this->parameterBag->get('casPath'),
            $url,
            false);

        \phpCAS::setNoCasServerValidation();
        \phpCAS::forceAuthentication();

        $username = \phpCAS::getUser();
        $attributes = \phpCAS::getAttributes();

        if (!$username) {
            throw new AuthenticationException('CAS authentication failed.');
        }

        $userBadge = new UserBadge($username, fn($userIdentifier) => $this->casUserProvider->loadUserByIdentifierAndCASAttributes($userIdentifier, $attributes));

        return new SelfValidatingPassport($userBadge);
    }

    private function authenticateWithOidc(Request $request): Passport
    {
        $session = $request->getSession();
        $code = $request->query->get('code');

        // Pas encore de code : on redirige vers le fournisseur d'identité.
        if (!\is_string($code) || '' === $code) {
            throw new OidcRedirectException($this->oidcClient->createAuthorizationUrlSymfonySession($session));
        }

        $sessionState = $session->get(self::SESSION_STATE_KEY);
        $requestState = $request->query->get('state');

        if (!\is_string($sessionState) || '' === $sessionState
            || !\is_string($requestState) || !\hash_equals($sessionState, $requestState)) {
            throw new AuthenticationException('OIDC authentication failed: invalid state.');
        }

        $session->remove(self::SESSION_STATE_KEY);

        // Échange le code contre les claims (vérification JWT/JWKS incluse).
        $attributes = $this->oidcClient->exchangeCode($code);

        $usernameAttribute = $this->parameterBag->get('oidcUsernameAttribute');
        $username = $attributes[$usernameAttribute] ?? null;

        if (!\is_string($username) || '' === $username) {
            throw new AuthenticationException(sprintf('OIDC authentication failed: "%s" claim is missing or empty.', $usernameAttribute));
        }

        $userBadge = new UserBadge($username, fn ($userIdentifier) => $this->casUserProvider->loadUserByIdentifierAndOIDCAttributes($userIdentifier, $attributes));

        return new SelfValidatingPassport($userBadge);
    }
}
