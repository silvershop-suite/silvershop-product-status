<?php

declare(strict_types=1);

namespace SilverShop\ProductStatus\Tests\Extension;

use SilverShop\Model\Product\OrderItem as ProductOrderItem;
use SilverShop\Page\Product;
use SilverStripe\Dev\SapphireTest;

/**
 * The made-to-order status/lead-time is snapshotted onto the order line at placement, and is immutable
 * afterwards (it must preserve what the customer was promised even if the product changes later).
 */
class OrderItemSnapshotTest extends SapphireTest
{
    protected $usesDatabase = true;

    private function publishedProduct(bool $madeToOrder, string $leadTime = ''): Product
    {
        $product = Product::create();
        $product->Title = 'Snapshot product';
        $product->BasePrice = 25;
        $product->MadeToOrder = $madeToOrder;
        $product->LeadTime = $leadTime;
        $product->write();
        $product->publishSingle(); // so OrderItem::Product() resolves the live buyable at placement

        return $product;
    }

    private function lineFor(Product $product): ProductOrderItem
    {
        $item = ProductOrderItem::create();
        $item->ProductID = $product->ID;
        $item->Quantity = 1;
        $item->write();

        return $item;
    }

    public function testSnapshotWrittenAtPlacement(): void
    {
        $product = $this->publishedProduct(true, 'ships in 2-3 weeks');
        $item = $this->lineFor($product);

        $item->onPlacement();
        $item->write();

        $this->assertSame('made-to-order', $item->StatusCode);
        $this->assertSame('ships in 2-3 weeks', $item->LeadTimeText);
        $this->assertSame('Made to order', $item->StatusLabel);
        $this->assertTrue($item->HasProductStatus());

        $badge = $item->getProductStatusBadge();
        $this->assertNotNull($badge);
        $this->assertSame('ships in 2-3 weeks', (string) $badge->LeadTime);
    }

    public function testPlainLineHasNoSnapshot(): void
    {
        $product = $this->publishedProduct(false);
        $item = $this->lineFor($product);

        $item->onPlacement();
        $item->write();

        $this->assertSame('', (string) $item->StatusCode);
        $this->assertSame('', (string) $item->LeadTimeText);
        $this->assertFalse($item->HasProductStatus());
        $this->assertNull($item->getProductStatusBadge());
    }

    public function testSnapshotImmutableAfterPlacement(): void
    {
        $product = $this->publishedProduct(true, 'ships in 2-3 weeks');
        $item = $this->lineFor($product);

        $item->onPlacement();
        $item->write();

        // The product's promise changes after the order was placed.
        $product->LeadTime = 'ships in 6 weeks';
        $product->write();
        $product->publishSingle();

        // Re-running placement must not overwrite the frozen snapshot...
        $item->onPlacement();
        $item->write();
        $this->assertSame('ships in 2-3 weeks', $item->LeadTimeText);

        // ...and a fresh read from the DB still shows the promised lead time.
        $reloaded = ProductOrderItem::get()->byID($item->ID);
        $this->assertNotNull($reloaded);
        $this->assertSame('ships in 2-3 weeks', $reloaded->LeadTimeText);
        $this->assertSame('made-to-order', $reloaded->StatusCode);
    }
}
