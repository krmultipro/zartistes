<?php

declare(strict_types=1);

namespace App\Commande\Command;

use App\Commande\Entity\Commande;
use App\Notification\Service\NotifierCommande;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:expirer-commandes', description: 'Enregistre les expirations et prévient les participants.')]
final class ExpirerCommandes extends Command
{
    public function __construct(private EntityManagerInterface $em, private NotifierCommande $notifier)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $total = 0;
        do {
            $nombre = $this->em->wrapInTransaction(function (): int {
                $ids = $this->em->getConnection()->fetchFirstColumn(<<<'SQL'
                    SELECT id FROM commande
                    WHERE statut IN ('DEMANDE', 'PROPOSITION') AND expire_le <= ?
                    ORDER BY expire_le, id LIMIT 100 FOR UPDATE SKIP LOCKED
                    SQL, [Clock::get()->now()->format('Y-m-d H:i:s')]);
                foreach ($ids as $id) {
                    $commande = $this->em->find(Commande::class, $id);
                    $this->em->refresh($commande);
                    $commande->enregistrerExpiration();
                    $texte = 'La commande a expiré après sept jours.';
                    $this->notifier->envoyer($commande, $commande->getClient(), $texte);
                    $this->notifier->envoyer($commande, $commande->getPrestation()->getArtiste(), $texte);
                }
                return count($ids);
            });
            $total += $nombre;
            $this->em->clear();
        } while ($nombre === 100);

        $output->writeln(sprintf('%d commande(s) expirée(s).', $total));

        return Command::SUCCESS;
    }
}
