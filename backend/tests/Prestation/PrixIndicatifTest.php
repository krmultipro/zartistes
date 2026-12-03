<?php

declare(strict_types=1);

namespace App\Tests\Prestation;

use App\Prestation\Service\PrixIndicatif;
use PHPUnit\Framework\TestCase;

final class PrixIndicatifTest extends TestCase
{
    public function testSrv09AdditionneLaBaseEtLesSupplementsRetenus(): void
    {
        self::assertSame('170.00', PrixIndicatif::calculer('100.00', ['20.00', '50.00']));
        self::assertSame('120.00', PrixIndicatif::calculer('100.00', ['20.00']));
        self::assertSame('100.00', PrixIndicatif::calculer('100.00', []));
        self::assertSame('0.30', PrixIndicatif::calculer('0.1', ['0.20']));
        self::assertSame('0.00', PrixIndicatif::calculer('0', []));
        self::assertNull(PrixIndicatif::calculer(null, ['20.00']));
    }
}
