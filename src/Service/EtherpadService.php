<?php

namespace App\Service;

use App\Entity\User;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class EtherpadService
{
    private HttpClientInterface $client;
    private string $etherpadUrl;
    private string $etherpadInternalUrl;
    private string $etherpadApiKey;

    public function __construct(HttpClientInterface $client, ParameterBagInterface $parameter)
    {
        $this->client = $client;
        $this->etherpadUrl = $parameter->get('etherpadUrl');
        $this->etherpadInternalUrl = $parameter->get('etherpadInternalUrl');
        $this->etherpadApiKey = $parameter->get('etherpadApiKey');
    }

    public function preparePadAccess(User $user, string $padName): array
    {
        // 1. Vérifier/créer l'auteur
        $authorId = $this->createAuthorIfNeeded($user);

        // 2. Vérifier/créer le groupe lié à ce pad
        $groupId = $this->createGroupIfNeeded($padName);

        // 3. Créer le pad si pas encore créé
        $this->createGroupPadIfNeeded($groupId, $padName);

        // 4. Créer une session temporaire (ex: 1h)
        $validUntil = time() + 3600;
        $sessionId = $this->createSession($groupId, $authorId, $validUntil);

        // 5. Construire le cookie à ajouter à la réponse
        $cookie = Cookie::create('sessionID', $sessionId)
            ->withDomain(parse_url($this->etherpadInternalUrl, PHP_URL_HOST))
            ->withPath('/')
            ->withSecure(true)
            ->withHttpOnly(false)
            ->withExpires($validUntil);

        // 6. Construire l’URL iframe
        $iframeUrl = sprintf(
            '%s/p/%s?showControls=true&showChat=false&userName=%s',
            rtrim($this->etherpadUrl, '/'),
            $padName,
            urlencode($user->getUsername())
        );

        return [
            'iframeUrl' => $iframeUrl,
            'cookie' => $cookie,
        ];
    }

    private function createAuthorIfNeeded(User $user): string
    {
        // Idéalement, stocker $authorId en base pour éviter de le recréer
        $response = $this->client->request('GET', $this->etherpadInternalUrl.'/api/1.2.15/createAuthor', [
            'query' => [
                'apikey' => $this->etherpadApiKey,
                'name' => $user->getUsername(),
            ],
        ]);

        $data = $response->toArray(false);

        return $data['data']['authorID'] ?? throw new \RuntimeException('Impossible de créer l\'author');
    }

    private function createGroupIfNeeded(string $padName): string
    {
        // Ici tu peux lier un groupID en base à ton padName
        $response = $this->client->request('GET', $this->etherpadInternalUrl.'/api/1.2.15/createGroup', [
            'query' => [
                'apikey' => $this->etherpadApiKey,
            ],
        ]);

        $data = $response->toArray(false);

        return $data['data']['groupID'] ?? throw new \RuntimeException('Impossible de créer le group');
    }

    private function createGroupPadIfNeeded(string $groupId, string $padName): void
    {
        $this->client->request('GET', $this->etherpadInternalUrl.'/api/1.2.15/createGroupPad', [
            'query' => [
                'apikey' => $this->etherpadApiKey,
                'groupID' => $groupId,
                'padName' => $padName,
            ],
        ]);
    }

    private function createSession(string $groupId, string $authorId, int $validUntil): string
    {
        $response = $this->client->request('GET', $this->etherpadInternalUrl.'/api/1.2.15/createSession', [
            'query' => [
                'apikey' => $this->etherpadApiKey,
                'groupID' => $groupId,
                'authorID' => $authorId,
                'validUntil' => $validUntil,
            ],
        ]);

        $data = $response->toArray(false);

        return $data['data']['sessionID'] ?? throw new \RuntimeException('Impossible de créer la session');
    }
}
