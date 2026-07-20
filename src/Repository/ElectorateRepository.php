<?php

namespace App\Repository;

use App\Entity\Electorate;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Electorate>
 */
class ElectorateRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Electorate::class);
    }

    /**
     * Retourne (en le créant si absent) l'électorat d'une nature donnée.
     */
    public function getOrCreate(string $nature): Electorate
    {
        $electorate = $this->findOneBy(['nature' => $nature]);
        if (null === $electorate) {
            $electorate = (new Electorate())->setNature($nature);
            $this->getEntityManager()->persist($electorate);
            $this->getEntityManager()->flush();
        }

        return $electorate;
    }
}
