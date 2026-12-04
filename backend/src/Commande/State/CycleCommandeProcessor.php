<?php

declare(strict_types=1);

namespace App\Commande\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Authentification\Entity\Utilisateur;
use App\Commande\Entity\Commande;
use App\Messagerie\Entity\Message;
use App\Notification\Service\NotifierCommande;
use App\Oeuvre\Entity\Oeuvre;
use App\Transaction\Dto\SessionPaiement;
use App\Transaction\Entity\Paiement;
use App\Transaction\Service\CheckoutStripe;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class CycleCommandeProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $em,
        private Security $security,
        private NotifierCommande $notifier,
        private CheckoutStripe $checkout,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Commande|SessionPaiement
    {
        $auteur = $this->security->getUser();
        if (!$auteur instanceof Utilisateur) {
            throw new AccessDeniedHttpException();
        }
        $id = (int) $uriVariables['id'];
        if ($id > 2147483647) {
            throw new NotFoundHttpException();
        }
        return $this->em->wrapInTransaction(function () use ($id, $auteur, $data, $operation) {
            $commande = $this->em->find(Commande::class, $id, LockMode::PESSIMISTIC_WRITE);
            if (!$commande || $commande->estExterne()) {
                throw new NotFoundHttpException();
            }
            $this->em->refresh($commande);
            $artiste = $commande->getPrestation()->getArtiste();
            $client = $commande->getClient();
            $action = $operation->getName();
            $destinataire = $artiste;
            $pourArtiste = in_array($action, ['api_commande_livrer', 'api_commande_demarrer'], true);
            if ($pourArtiste || ($action === 'api_commande_annuler' && $auteur === $artiste)) {
                if ($auteur !== $artiste) {
                    throw new NotFoundHttpException();
                }
                $destinataire = $client;
            } elseif ($auteur !== $client) {
                throw new AccessDeniedHttpException();
            }
            try {
                switch ($action) {
                    case 'api_commande_paiement':
                        return $this->checkout->ouvrir($this->paiement($commande));
                    case 'api_commande_contre_demande':
                        $commande->contreDemander();
                        $this->checkout->fermerAvantModification($this->paiement($commande));
                        $this->em->persist(new Message($client, $artiste, $data->message, $commande));
                        $texte = 'Votre client souhaite modifier sa demande. '.$data->message;
                        break;
                    case 'api_commande_demarrer':
                        $commande->demarrer();
                        $texte = 'Votre artiste a commencé la réalisation de votre commande.';
                        break;
                    case 'api_commande_livrer':
                        $commande->livrer();
                        $fiche = $commande->getPrestation();
                        foreach ($data->livrables as $url) {
                            $this->em->persist(new Oeuvre($artiste, $url, 'lien', $fiche->getTitre(), 'Livrable', $fiche->getDomaine() ?? '', commande: $commande));
                        }
                        $texte = 'Vos livrables sont disponibles pour validation.';
                        break;
                    case 'api_commande_valider':
                        $commande->valider();
                        $texte = 'Votre client a validé la livraison.';
                        break;
                    case 'api_commande_annuler':
                        $commande->annulerAvantPaiement($auteur, $data->motifAnnulation);
                        $this->checkout->fermerAvantModification($this->paiement($commande));
                        $texte = 'La commande a été annulée. '.$data->motifAnnulation;
                        break;
                    default:
                        throw new \LogicException('Action de commande inconnue.');
                }
            } catch (\DomainException $e) {
                throw new ConflictHttpException($e->getMessage(), $e);
            }
            $this->notifier->envoyer($commande, $destinataire, $texte);

            return $commande;
        });
    }

    private function paiement(Commande $commande): Paiement
    {
        return $this->em->getRepository(Paiement::class)->findOneBy(['commande' => $commande])
            ?? throw new ConflictHttpException('Aucun paiement interne associé.');
    }
}
