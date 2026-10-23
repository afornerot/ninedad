<?php

namespace App\Cache;

use Bnine\FilesBundle\Cache\CachePolicyInterface;

/**
 * Tous les domaines de fichiers de cette application sont privés : le FileVoter
 * n'autorise la lecture qu'aux utilisateurs authentifiés (administrateurs, ou
 * membres du projet / du groupe propriétaire).
 *
 * Le bundle applique par défaut un cache public de 30 jours, ce qui laisserait
 * un cache partagé (reverse proxy, CDN) resservir ces fichiers à des tiers : on
 * force donc explicitement "private" pour tous les domaines. La durée reste
 * celle par défaut du bundle.
 */
class FileCachePolicy implements CachePolicyInterface
{
    public function getCacheMaxAge(string $domain, string $id, string $filePath): ?int
    {
        return null;
    }

    public function isPublicCacheable(string $domain, string $id, string $filePath): ?bool
    {
        return false;
    }
}
