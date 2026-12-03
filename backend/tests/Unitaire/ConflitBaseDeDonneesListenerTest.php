<?php

declare(strict_types=1);

namespace App\Tests\Unitaire;

use App\Authentification\EventListener\ConflitBaseDeDonneesListener;
use Doctrine\DBAL\Driver\AbstractException;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Tests unitaires de l'écouteur qui transforme les erreurs SQL d'accès simultanés en 409.
 * On fabrique l'erreur telle que PostgreSQL la renverrait (code SQLSTATE), sans base de données.
 */
final class ConflitBaseDeDonneesListenerTest extends TestCase
{
    /** Simule une erreur renvoyée par le pilote PostgreSQL avec le code SQL donné. */
    private function erreurPostgres(string $codeSql): AbstractException
    {
        return new class('ERREUR SQL interne : table utilisateur, index uniq_identifier_email', $codeSql) extends AbstractException {
        };
    }

    /** Fait passer l'erreur dans l'écouteur, comme Symfony le fait pendant une requête. */
    private function traiter(\Throwable $erreur): \Throwable
    {
        $noyau = $this->createStub(HttpKernelInterface::class);
        $event = new ExceptionEvent($noyau, new Request(), HttpKernelInterface::MAIN_REQUEST, $erreur);

        (new ConflitBaseDeDonneesListener())($event);

        return $event->getThrowable();
    }

    public function testUnDoublonDevientUn409SansDevoilerLeSql(): void
    {
        $resultat = $this->traiter(new UniqueConstraintViolationException($this->erreurPostgres('23505'), null));

        self::assertInstanceOf(ConflictHttpException::class, $resultat);
        self::assertSame(409, $resultat->getStatusCode());
        self::assertStringContainsString('déjà pris', $resultat->getMessage());
        self::assertStringNotContainsString('uniq_identifier_email', $resultat->getMessage());
    }

    public function testUnVerrouNonObtenuDevientUn409(): void
    {
        $resultat = $this->traiter(new DriverException($this->erreurPostgres('55P03'), null));

        self::assertInstanceOf(ConflictHttpException::class, $resultat);
        self::assertStringContainsString('en cours de modification', $resultat->getMessage());
    }

    public function testLesAutresErreursNeSontPasModifiees(): void
    {
        // Autre erreur SQL (ici : colonne NOT NULL manquante) et erreur PHP ordinaire : rien ne change.
        $autreErreurSql = new DriverException($this->erreurPostgres('23502'), null);
        $erreurPhp = new \RuntimeException('Autre problème');

        self::assertSame($autreErreurSql, $this->traiter($autreErreurSql));
        self::assertSame($erreurPhp, $this->traiter($erreurPhp));
    }
}
