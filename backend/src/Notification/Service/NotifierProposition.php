<?php

declare(strict_types=1);

namespace App\Notification\Service;

use App\Commande\Entity\Commande;
use App\Notification\Entity\Notification;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

final readonly class NotifierProposition
{
    public function __construct(
        private EntityManagerInterface $em,
        private MailerInterface $mailer,
        #[Autowire('%env(MAILER_FROM)%')] private string $expediteur,
    ) {
    }

    public function envoyer(Commande $commande): void
    {
        $client = $commande->getClient() ?? throw new \LogicException('Une proposition interne requiert un client.');
        $message = sprintf('Votre artiste propose %s € pour la commande n°%d, avec une livraison prévue le %s.',
            $commande->getPrixPropose(), $commande->getId(), $commande->getDateLimite()->format('d/m/Y'));
        $this->em->persist(new Notification($client, $commande, $message));

        // Messenger écrit dans la même transaction PostgreSQL que la notification.
        $this->mailer->send((new Email())->from($this->expediteur)->to($client->getUserIdentifier())
            ->subject(sprintf('Zartist · Proposition pour votre commande n°%d', $commande->getId()))
            ->text($message."\n\n".$commande->getMessageProposition()));
    }
}
