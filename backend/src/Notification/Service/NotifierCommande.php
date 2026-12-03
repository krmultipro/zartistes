<?php

declare(strict_types=1);

namespace App\Notification\Service;

use App\Commande\Entity\Commande;
use App\Authentification\Entity\Utilisateur;
use App\Notification\Entity\Notification;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

final readonly class NotifierCommande
{
    public function __construct(
        private EntityManagerInterface $em,
        private MailerInterface $mailer,
        #[Autowire('%env(MAILER_FROM)%')] private string $expediteur,
    ) {
    }

    public function proposition(Commande $commande): void
    {
        $client = $commande->getClient() ?? throw new \LogicException('Une proposition interne requiert un client.');
        $message = sprintf('Votre artiste propose %s € pour la commande n°%d, avec une livraison prévue le %s.',
            $commande->getPrixPropose(), $commande->getId(), $commande->getDateLimite()->format('d/m/Y'));
        $this->envoyer($commande, $client, $message."\n\n".$commande->getMessageProposition());
    }

    public function envoyer(Commande $commande, Utilisateur $destinataire, string $texte): void
    {
        $sujet = sprintf('Zartist · Commande n°%d', $commande->getId());
        $this->em->persist(new Notification($destinataire, $commande, $texte));
        $this->mailer->send((new Email())->from($this->expediteur)->to($destinataire->getEmail())
            ->subject($sujet)->text($sujet."\n\n".$texte));
    }
}
