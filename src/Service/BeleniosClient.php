<?php

namespace App\Service;

use App\Entity\Project;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Client de la REST API Belenios (urne de vote électronique anonyme, mode threshold).
 *
 * API réelle (doc/API.md de Belenios 3.3.0) :
 *  - racine : /api/
 *  - auth : POST /api/login/$service  {username,password} -> {token,expiration} (24h),
 *    puis header « Authorization: Bearer $token » sur les endpoints admin.
 *  - création : POST /api/elections (objet draft) -> uuid
 *  - votants : PUT /api/elections/$uuid/draft/voters (liste d'emails)
 *  - ouverture/clôture : POST /api/elections/$uuid  (admin_request "Open"/"Close")
 *  - clôture auto : PUT /api/elections/$uuid/automatic-dates  {close: <timestamp unix>}
 *  - résultat : GET /api/elections/$uuid  (state == "Tallied")
 *
 * NOTE threshold : après createDraft, la cérémonie (autorité de credentials + clés des
 * trustees + ValidateElection) se fait dans l'UI admin Belenios (multi-parties, non
 * automatisable). open() suppose l'élection validée. fetchResult() suppose le dépouillement
 * publié par le quorum de trustees. Les payloads createDraft/voters sont à revalider si
 * l'instance Belenios diffère.
 */
class BeleniosClient
{
    private Client $http;
    private ?string $token = null;
    private float $tokenExpiration = 0.0;
    /** @var array<string,mixed>|null */
    private ?array $configuration = null;
    private ?int $accountId = null;

    public function __construct(
        // URL interne (appels serveur -> urne), ex http://belenios:8001 dans le réseau docker.
        #[Autowire('%env(BELENIOS_API_URL)%')]
        private readonly string $apiUrl,
        // URL publique (redirection du navigateur du votant), ex http://localhost:8001.
        #[Autowire('%env(BELENIOS_PUBLIC_URL)%')]
        private readonly string $publicUrl,
        // Compte de service pour l'auth API programmatique.
        #[Autowire('%env(BELENIOS_AUTH_SERVICE)%')]
        private readonly string $authService,
        #[Autowire('%env(BELENIOS_API_USER)%')]
        private readonly string $apiUser,
        #[Autowire('%env(BELENIOS_API_PASSWORD)%')]
        private readonly string $apiPassword,
        // N (nombre de trustees) et k (quorum) sont définis par électorat (nature).
        private readonly LoggerInterface $logger,
    ) {
        $this->http = new Client([
            'base_uri' => rtrim($this->apiUrl, '/').'/',
            'timeout' => 15,
            'http_errors' => false,
        ]);
    }

    /**
     * Jeton bearer via POST /api/login/$service {username,password} -> {token,expiration}.
     * Mis en cache jusqu'à expiration.
     */
    public function getToken(): string
    {
        if ($this->token && $this->tokenExpiration > time() + 30) {
            return $this->token;
        }

        $res = $this->rawRequest('POST', 'api/login/'.rawurlencode($this->authService), [
            'json' => ['username' => $this->apiUser, 'password' => $this->apiPassword],
        ]);
        $this->assertOk($res, 'login');
        $data = json_decode((string) $res->getBody(), true);
        if (!is_array($data) || !isset($data['token'])) {
            throw new BeleniosException('login: réponse inattendue (token absent).');
        }
        $this->token = (string) $data['token'];
        $this->tokenExpiration = (float) ($data['expiration'] ?? (time() + 3600));

        return $this->token;
    }

    /**
     * Crée un brouillon d'élection depuis un Project et retourne l'UUID.
     *
     * @param int    $ownerAccountId compte Belenios de l'utilisateur ninedad, ajouté aux
     *                               propriétaires pour qu'il gère l'élection dans l'UI Belenios
     * @param string $administrator  libellé d'administrateur (non vide, requis à la validation)
     */
    public function createDraft(Project $project, int $ownerAccountId, string $administrator): string
    {
        $config = $this->configuration();

        $answers = [];
        foreach ($project->getOptions() as $option) {
            $answers[] = $option->getTitle();
        }

        $question = [
            'type' => 'Homomorphic',
            'value' => [
                'answers' => $answers,
                'blank' => true,
                'min' => 1,
                'max' => 1,
                'question' => $project->getTitle(),
            ],
        ];

        // Le créateur (compte de service) doit figurer dans owners (contrainte API) ;
        // on ajoute le compte de l'utilisateur pour qu'il soit co-propriétaire.
        $owners = array_values(array_unique([$this->accountId(), $ownerAccountId]));

        $draft = [
            'version' => max($config['supported_crypto_versions'] ?? [1]),
            'owners' => $owners,
            'questions' => [
                'name' => $project->getTitle(),
                'description' => $project->getSummary(),
                // administrator non vide (sinon NoAdministrator) ; credential_authority
                // "server" => le serveur génère les credentials automatiquement.
                'administrator' => '' !== $administrator ? $administrator : 'ninedad',
                'credential_authority' => 'server',
                'questions' => [$question],
            ],
            'languages' => ['fr'],
            'booth' => max($config['supported_booth_versions'] ?? [2]),
            'group' => $config['default_group'] ?? 'Ed25519',
            // Authentification des votants : méthode "oidc" configurée côté serveur
            // (<auth-export name="oidc">) ; sinon le booth n'a pas d'étape de login (page blanche).
            'authentication' => ['Configured', 'oidc'],
        ];

        $res = $this->request('POST', 'api/elections', ['json' => $draft]);
        $uuid = trim((string) $res->getBody(), "\" \n\r\t");
        if ('' === $uuid) {
            throw new BeleniosException('createDraft: UUID absent de la réponse Belenios.');
        }

        return $uuid;
    }

    /**
     * Renseigne la liste électorale (emails des participants).
     *
     * @param string[] $emails
     */
    public function setVoters(string $uuid, array $emails): void
    {
        $this->request('PUT', sprintf('api/elections/%s/draft/voters', $uuid), [
            'json' => array_values(array_filter($emails)),
        ]);
    }

    /**
     * Configure les trustees en mode threshold (SetThreshold 0 -> Add chaque associé ->
     * SetThreshold k). Déclenche la cérémonie de clés (état step 1) ; les liens DKG sont
     * ensuite à distribuer via setupTrusteeLinks().
     */
    /**
     * @param string[] $emails emails des trustees (volontaires) pour ce vote
     * @param int      $quorum nombre de trustees requis pour déchiffrer (1 <= quorum < N)
     */
    public function setThreshold(string $uuid, array $emails, int $quorum): void
    {
        $emails = array_values(array_unique(array_filter($emails)));
        $n = count($emails);
        if ($n < 2) {
            throw new BeleniosException('Threshold : au moins 2 trustees requis.');
        }
        if ($quorum < 1 || $quorum >= $n) {
            throw new BeleniosException(sprintf('Threshold : quorum invalide (%d) ; doit être 1..%d.', $quorum, $n - 1));
        }

        $t = sprintf('api/elections/%s/draft/trustees', $uuid);
        $this->request('POST', $t, ['json' => ['SetThreshold', 0]]);
        foreach ($emails as $email) {
            $this->request('POST', $t, ['json' => ['Add', ['name' => $email, 'address' => $email]]]);
        }
        $this->request('POST', $t, ['json' => ['SetThreshold', $quorum]]);
    }

    /**
     * Génère les credentials côté serveur (credential_authority=server), envoyés aux votants.
     */
    public function generateCredentials(string $uuid): void
    {
        $this->request('POST', sprintf('api/elections/%s/draft/credentials/public', $uuid), ['json' => []]);
        for ($i = 0; $i < 20; ++$i) {
            if ($this->isCredentialsReady($uuid)) {
                return;
            }
            usleep(300000);
        }
        throw new BeleniosException('Génération des credentials non terminée.');
    }

    private function isCredentialsReady(string $uuid): bool
    {
        $data = $this->draftStatus($uuid);

        return true === ($data['credentials_ready'] ?? false);
    }

    /**
     * Vrai quand la cérémonie DKG des trustees est terminée (clé publique prête).
     */
    public function trusteesReady(string $uuid): bool
    {
        return true === ($this->draftStatus($uuid)['trustees_ready'] ?? false);
    }

    /**
     * @return array<string,mixed>
     */
    private function draftStatus(string $uuid): array
    {
        $res = $this->request('GET', sprintf('api/elections/%s/draft/status', $uuid));

        return json_decode((string) $res->getBody(), true) ?: [];
    }

    /**
     * Liens de cérémonie de clés (DKG) à envoyer à chaque trustee.
     *
     * @return list<array{name:string, address:string, link:string, done:bool}>
     */
    public function setupTrusteeLinks(string $uuid): array
    {
        $res = $this->request('GET', sprintf('api/elections/%s/draft/trustees', $uuid));
        $data = json_decode((string) $res->getBody(), true);
        $trustees = (is_array($data) && isset($data[1]['trustees'])) ? $data[1]['trustees'] : [];

        $links = [];
        foreach ($trustees as $t) {
            if (!isset($t['token'])) {
                continue;
            }
            $links[] = [
                'name' => (string) ($t['name'] ?? $t['address'] ?? ''),
                'address' => (string) ($t['address'] ?? ''),
                'link' => $this->trusteeLink('generate', $uuid, (string) $t['token']),
                'done' => ((int) ($t['state'] ?? 0)) >= 3,
            ];
        }

        return $links;
    }

    /**
     * Valide l'élection (draft -> élection). Exige trustees + credentials prêts.
     */
    public function validateElection(string $uuid): void
    {
        $this->request('POST', sprintf('api/elections/%s/draft', $uuid), ['json' => 'ValidateElection']);
    }

    /**
     * Ouvre l'urne (admin_request "Open") et pose la clôture automatique (= fin du vote).
     * Exige que la cérémonie des trustees soit terminée ; valide puis ouvre.
     */
    public function open(string $uuid, \DateTimeInterface $closeAt): void
    {
        if (!$this->trusteesReady($uuid)) {
            throw new BeleniosException('Cérémonie des trustees non terminée : tous les associés doivent avoir généré leur clé.');
        }
        $this->validateElection($uuid);
        $this->request('POST', sprintf('api/elections/%s', $uuid), ['json' => 'Open']);
        $this->request('PUT', sprintf('api/elections/%s/automatic-dates', $uuid), [
            'json' => ['close' => (float) $closeAt->getTimestamp()],
        ]);
    }

    /**
     * Clôture manuelle de secours (admin_request "Close").
     */
    public function close(string $uuid): void
    {
        $this->request('POST', sprintf('api/elections/%s', $uuid), ['json' => 'Close']);
    }

    /**
     * Supprime une élection (brouillon ou ouverte/dépouillée — réservé à l'administrateur).
     */
    public function deleteElection(string $uuid): void
    {
        $this->request('DELETE', sprintf('api/elections/%s', $uuid));
    }

    /**
     * Machine à états du dépouillement threshold. Retourne :
     *  - 'tallied'   : résultat publié, prêt à importer
     *  - 'computing' : urne close, tally chiffré calculé (les trustees doivent déchiffrer)
     *  - 'waiting'   : en attente du quorum de trustees
     *  - 'notclosed' : urne pas encore close
     *
     *  Closed --ComputeEncryptedTally--> EncryptedTally --(k trustees déchiffrent)-->
     *  --ReleaseTally--> Tallied
     */
    public function tryReleaseResult(string $uuid, int $quorum): string
    {
        $state = $this->electionState($uuid);
        switch ($state) {
            case 'Tallied':
                return 'tallied';
            case 'Closed':
                // Calcule le tally chiffré ; les trustees peuvent ensuite déchiffrer.
                $this->request('POST', sprintf('api/elections/%s', $uuid), ['json' => 'ComputeEncryptedTally']);

                return 'computing';
            case 'EncryptedTally':
                if ($this->partialDecryptionsDone($uuid) >= $quorum) {
                    $this->request('POST', sprintf('api/elections/%s', $uuid), ['json' => 'ReleaseTally']);

                    return 'tallied';
                }

                return 'waiting';
            default:
                return 'notclosed';
        }
    }

    /**
     * Liens de déchiffrement à envoyer aux trustees une fois l'urne close et le tally calculé.
     *
     * @return list<array{name:string, address:string, link:string, done:bool}>
     */
    public function decryptTrusteeLinks(string $uuid): array
    {
        try {
            $res = $this->request('GET', sprintf('api/elections/%s/partial-decryptions', $uuid));
        } catch (BeleniosException) {
            return [];
        }
        $data = json_decode((string) $res->getBody(), true);
        $trustees = (is_array($data) && isset($data['trustees'])) ? $data['trustees'] : [];

        $links = [];
        foreach ($trustees as $t) {
            if (!isset($t['token'])) {
                continue;
            }
            $links[] = [
                'name' => (string) ($t['address'] ?? ''),
                'address' => (string) ($t['address'] ?? ''),
                'link' => $this->trusteeLink('decrypt', $uuid, (string) $t['token']),
                'done' => true === ($t['done'] ?? false),
            ];
        }

        return $links;
    }

    private function partialDecryptionsDone(string $uuid): int
    {
        $done = 0;
        foreach ($this->decryptTrusteeLinks($uuid) as $t) {
            if ($t['done']) {
                ++$done;
            }
        }

        return $done;
    }

    private function electionState(string $uuid): string
    {
        return (string) ($this->electionStatus($uuid)['state'] ?? '');
    }

    /**
     * Récupère le résultat déchiffré et le normalise.
     *
     * Le résultat n'est pas dans le statut : il faut suivre roots.result -> objects/{hash},
     * qui renvoie {"result": [[blank, opt1, opt2, ...]]} pour une question homomorphe (le
     * blanc est en index 0, puis les options dans l'ordre envoyé à createDraft).
     *
     * @return array{answers: list<int>, blank: int, invalid: int, raw: string}
     */
    public function fetchResult(string $uuid): array
    {
        $rootsRes = $this->request('GET', sprintf('api/elections/%s/roots', $uuid));
        $roots = json_decode((string) $rootsRes->getBody(), true) ?: [];
        $hash = $roots['result'] ?? null;
        if (!is_string($hash) || '' === $hash) {
            throw new BeleniosException('fetchResult: objet résultat introuvable (roots.result absent).');
        }

        $res = $this->request('GET', sprintf('api/elections/%s/objects/%s', $uuid, $hash));
        $raw = (string) $res->getBody();
        $data = json_decode($raw, true) ?: [];

        $counts = (isset($data['result'][0]) && is_array($data['result'][0])) ? $data['result'][0] : [];
        $counts = array_map('intval', array_values($counts));

        // Index 0 = votes blancs ; le reste = options dans l'ordre de la question.
        $blank = $counts[0] ?? 0;
        $answers = array_slice($counts, 1);

        return [
            'answers' => $answers,
            'blank' => $blank,
            'invalid' => 0, // pas de vote nul en homomorphe Belenios
            'raw' => $raw,
        ];
    }

    /**
     * URL publique de l'urne pour rediriger le votant.
     */
    public function electionUrl(string $uuid): string
    {
        return rtrim($this->publicUrl, '/').'/elections/'.$uuid.'/';
    }

    /**
     * Construit le lien d'une action trustee (generate = cérémonie DKG, decrypt = dépouillement).
     */
    private function trusteeLink(string $kind, string $uuid, string $token): string
    {
        return rtrim($this->publicUrl, '/').'/trustee#'.$kind.'/'.$uuid.'/'.$token;
    }

    /**
     * @return array<string,mixed>
     */
    private function electionStatus(string $uuid): array
    {
        $res = $this->request('GET', sprintf('api/elections/%s', $uuid));

        return json_decode((string) $res->getBody(), true) ?: [];
    }

    /**
     * @return array<string,mixed>
     */
    private function configuration(): array
    {
        if (null === $this->configuration) {
            $res = $this->request('GET', 'api/configuration');
            $this->configuration = json_decode((string) $res->getBody(), true) ?: [];
        }

        return $this->configuration;
    }

    private function accountId(): int
    {
        if (null === $this->accountId) {
            $res = $this->request('GET', 'api/account');
            $data = json_decode((string) $res->getBody(), true);
            if (!is_array($data) || !isset($data['id'])) {
                throw new BeleniosException('account: id absent de la réponse Belenios.');
            }
            $this->accountId = (int) $data['id'];
        }

        return $this->accountId;
    }

    /**
     * Requête authentifiée (Bearer) vers l'API.
     *
     * @param array<string,mixed> $options
     */
    private function request(string $method, string $path, array $options = []): ResponseInterface
    {
        $options['headers'] = ($options['headers'] ?? []) + [
            'Authorization' => 'Bearer '.$this->getToken(),
            'Accept' => 'application/json',
        ];
        $res = $this->rawRequest($method, $path, $options);
        $this->assertOk($res, $method.' '.$path);

        return $res;
    }

    /**
     * @param array<string,mixed> $options
     */
    private function rawRequest(string $method, string $path, array $options = []): ResponseInterface
    {
        try {
            return $this->http->request($method, $path, $options);
        } catch (GuzzleException $e) {
            $this->logger->error('Belenios request failed', ['method' => $method, 'path' => $path, 'error' => $e->getMessage()]);
            throw new BeleniosException(sprintf('Belenios %s %s: %s', $method, $path, $e->getMessage()), 0, $e);
        }
    }

    private function assertOk(ResponseInterface $res, string $ctx): void
    {
        $code = $res->getStatusCode();
        if ($code < 200 || $code >= 300) {
            $body = mb_substr((string) $res->getBody(), 0, 500);
            $this->logger->error('Belenios HTTP error', ['ctx' => $ctx, 'code' => $code, 'body' => $body]);
            throw new BeleniosException(sprintf('Belenios %s: HTTP %d %s', $ctx, $code, $body));
        }
    }
}
