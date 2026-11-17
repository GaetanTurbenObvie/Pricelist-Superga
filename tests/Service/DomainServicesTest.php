<?php

namespace App\Tests\Service;

use App\Entity\{Client, Produit, ProduitAmalgame, PriceList, TypeOf};
use App\Repository\{PriceListRepository, ProduitAmalgameRepository, ConfigurationProductionRepository};
use App\Service\{PriceResolver, ProductAmalgameManager, ReferenceManager};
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

    public function testFutureStatusDoesNotConsultApplicablePrice(): void
    {
        $future = (new PriceList())->setDateDebutValidite(new \DateTimeImmutable('2026-11-01'));
        $repo = $this->createMock(PriceListRepository::class);
        $repo->expects(self::never())->method('applicable');
        self::assertSame('À venir', (new PriceResolver($repo))->getStatus($future, new \DateTimeImmutable('2026-10-07')));
    }

    public function testExactStartDateCanBeActiveAndPreviousHistorical(): void
    {
        $old = (new PriceList())->setDateDebutValidite(new \DateTimeImmutable('2026-06-01'));
        $new = (new PriceList())->setDateDebutValidite(new \DateTimeImmutable('2026-11-01'));
        $date = new \DateTimeImmutable('2026-11-01 00:00:00');
        $repo = $this->createMock(PriceListRepository::class);
        $repo->expects(self::exactly(2))->method('applicable')->with(self::anything(), $date)->willReturn($new);
        $resolver = new PriceResolver($repo);
        self::assertSame('Actif', $resolver->getStatus($new, $date));
        self::assertSame('Historique', $resolver->getStatus($old, $date));
    }

    public function testNextPriceUsesRequestedDate(): void
    {
        $current = new PriceList(); $next = new PriceList(); $date = new \DateTimeImmutable('2026-10-07');
        $repo = $this->createMock(PriceListRepository::class);
        $repo->expects(self::once())->method('next')->with($current, $date)->willReturn($next);
        self::assertSame($next, (new PriceResolver($repo))->getNextPrice($current, $date));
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
