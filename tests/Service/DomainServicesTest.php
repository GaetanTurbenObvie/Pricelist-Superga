<?php

namespace App\Tests\Service;

use App\Entity\{Client, Produit, ProduitAmalgame, PriceList, TypeOf};
use App\Repository\{PriceListRepository, ProduitAmalgameRepository, ConfigurationProductionRepository};
use App\Service\{ProductAmalgameManager, ReferenceManager};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Teste les décisions métier avec des dépendances simulées, sans base de données réelle.
 */
class DomainServicesTest extends KernelTestCase
{
    private function product(int $id): Produit
    {
        $product = new Produit();
        (new \ReflectionProperty($product, 'id'))->setValue($product, $id);
        return $product;
    }

    private function manager(EntityManagerInterface $em, ?ProduitAmalgameRepository $repo = null): ProductAmalgameManager
    {
        return new ProductAmalgameManager($em, $repo ?? $this->createStub(ProduitAmalgameRepository::class));
    }

    public function testSelfAmalgameIsRejected(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::never())->method('persist');
        $this->expectException(\DomainException::class);
        $a = $this->product(1);
        $this->manager($em)->add($a, $a);
    }

    public function testAmalgameWithAnotherClientIsRejected(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('contains')->willReturn(true);
        $em->expects(self::never())->method('persist');
        $a = $this->product(1)->setClient(new Client()); $b = $this->product(2)->setClient(new Client());
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('même client');
        $this->manager($em)->add($a, $b);
    }

    public function testExistingAmalgameIsRejected(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('contains')->willReturn(true);
        $em->expects(self::never())->method('persist');
        $client = new Client(); $a = $this->product(1)->setClient($client); $b = $this->product(2)->setClient($client);
        $repo = $this->createMock(ProduitAmalgameRepository::class);
        $repo->expects(self::once())->method('pair')->with($b, $a)->willReturn((new ProduitAmalgame())->setProduit($b)->setProduitAmalgame($a));
        $this->expectException(\DomainException::class);
        $this->manager($em, $repo)->add($b, $a);
    }

    public function testUnsavedProductCannotBeAmalgamated(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('contains')->willReturn(false);
        $client = new Client();
        $this->expectException(\DomainException::class);
        $this->manager($em)->add((new Produit())->setClient($client), $this->product(2)->setClient($client));
    }

    public function testAmalgamableProductWithoutSelectionIsRejected(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('contains')->willReturn(true);
        $em->expects(self::never())->method('wrapInTransaction');
        $this->expectException(\DomainException::class);
        $this->manager($em)->replace($this->product(1)->setAmalgamable(true), []);
    }

    public function testUsedReferenceCannotBeDeleted(): void
    {
        $reference = new TypeOf();
        $repo = $this->createMock(ConfigurationProductionRepository::class);
        $repo->expects(self::once())->method('count')->with(['typeOf' => $reference])->willReturn(1);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repo);
        $em->expects(self::never())->method('remove');
        $this->expectException(\DomainException::class);
        (new ReferenceManager($em))->delete($reference);
    }
}
