<?php

namespace App\Tests\Controller;

use App\Controller\PriceExportController;
use App\Service\{PriceExport, PriceResolver};
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** APP_EXPORT=0 (présentation) : l’export n’existe pas, même en tapant son adresse. */
class PriceExportDisabledTest extends TestCase
{
    public function testExportPagesAreNotFoundWhenDisabled(): void
    {
        $controller = new PriceExportController(false, new PriceResolver());
        $export = $this->createStub(PriceExport::class);
        foreach (['index', 'xlsx'] as $action) {
            try {
                'index' === $action
                    ? $controller->index(new Request(), $export, $this->createStub(\Doctrine\ORM\EntityManagerInterface::class))
                    : $controller->xlsx(new Request(), $export);
                self::fail($action.' accessible alors que l’export est désactivé.');
            } catch (NotFoundHttpException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
