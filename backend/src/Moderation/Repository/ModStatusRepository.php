<?php

declare(strict_types=1);

namespace App\Moderation\Repository;

use App\Authentification\Entity\Utilisateur;
use App\Moderation\Entity\ModStatus;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Requêtes sur les sanctions (ModStatus).
 * Le modèle ModStatus n'est pas modifié : ce repository est injecté directement là où on en a besoin.
 *
 * @extends ServiceEntityRepository<ModStatus>
 */
class ModStatusRepository extends ServiceEntityRepository
{
    /**
     * Valeurs de ModStatus::$type (texte libre dans le modèle) qui interdisent la connexion.
     * Les autres types (ex. AVERTISSEMENT, SUSPENSION_DEMANDES) ne bloquent pas.
     */
    public const TYPES_BLOQUANTS = ['SUSPENSION', 'BANNISSEMENT'];

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ModStatus::class);
    }

    /**
     * Sanction en cours d'un type donné (ex. 'SUSPENSION_DEMANDES'), ou null.
     * Si plusieurs : la définitive d'abord, sinon celle qui finit le plus tard.
     */
    public function trouverSanctionActive(Utilisateur $utilisateur, string $type): ?ModStatus
    {
        return $this->createQueryBuilder('s')
            ->addSelect('CASE WHEN s.finSanction IS NULL THEN 0 ELSE 1 END AS HIDDEN avecFin')
            ->andWhere('s.utilisateur = :utilisateur')
            ->andWhere('UPPER(s.type) = :type')
            ->andWhere('s.finSanction IS NULL OR s.finSanction > :maintenant')
            ->setParameter('utilisateur', $utilisateur)
            ->setParameter('type', strtoupper($type))
            ->setParameter('maintenant', new DateTimeImmutable())
            ->addOrderBy('avecFin', 'ASC')
            ->addOrderBy('s.finSanction', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Sanction en cours qui interdit la connexion, ou null.
     * En cours = pas de date de fin (définitive) ou date de fin dans le futur.
     * S'il y en a plusieurs, renvoie la plus contraignante : définitive d'abord, sinon celle qui finit le plus tard.
     */
    public function trouverSanctionBloquante(Utilisateur $utilisateur): ?ModStatus
    {
        return $this->createQueryBuilder('s')
            // Colonne calculée non renvoyée (HIDDEN) : 0 = sanction définitive, 1 = avec date de fin.
            ->addSelect('CASE WHEN s.finSanction IS NULL THEN 0 ELSE 1 END AS HIDDEN avecFin')
            ->andWhere('s.utilisateur = :utilisateur')
            ->andWhere('UPPER(s.type) IN (:types)')
            ->andWhere('s.finSanction IS NULL OR s.finSanction > :maintenant')
            ->setParameter('utilisateur', $utilisateur)
            ->setParameter('types', self::TYPES_BLOQUANTS)
            ->setParameter('maintenant', new DateTimeImmutable())
            ->addOrderBy('avecFin', 'ASC')
            ->addOrderBy('s.finSanction', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
