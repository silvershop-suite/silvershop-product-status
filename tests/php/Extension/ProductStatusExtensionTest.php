<?php

declare(strict_types=1);

namespace SilverShop\ProductStatus\Tests\Extension;

use SilverShop\Model\Variation\Variation;
use SilverShop\Page\Product;
use SilverShop\ProductStatus\Extension\ProductStatusExtension;
use SilverStripe\Core\Config\Config;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Forms\FormField;
use SilverStripe\Forms\Tab;
use SilverStripe\Model\ArrayData;

/**
 * Field scaffolding, the badge accessor output, the behaviour map and the variation -> product delegation.
 */
class ProductStatusExtensionTest extends SapphireTest
{
    protected $usesDatabase = true;

    private function makeProduct(bool $madeToOrder, string $leadTime = ''): Product
    {
        $product = Product::create();
        $product->Title = $madeToOrder ? 'Made-to-order product' : 'In-stock product';
        $product->BasePrice = 19.95;
        $product->MadeToOrder = $madeToOrder;
        $product->LeadTime = $leadTime;
        $product->write();

        return $product;
    }

    public function testFieldsScaffoldIntoAvailabilityTab(): void
    {
        $product = $this->makeProduct(true, 'ships in 2-3 weeks');
        $fields = $product->getCMSFields();

        $this->assertInstanceOf(FormField::class, $fields->dataFieldByName('MadeToOrder'));
        $this->assertInstanceOf(FormField::class, $fields->dataFieldByName('LeadTime'));
        $this->assertInstanceOf(FormField::class, $fields->dataFieldByName('ExpectedDate'));

        $tab = $fields->fieldByName('Root.Availability');
        $this->assertInstanceOf(Tab::class, $tab, 'A dedicated "Availability" tab is created');
        $this->assertInstanceOf(
            FormField::class,
            $fields->fieldByName('Root.Availability.LeadTime'),
            'The lead-time field is moved into the Availability tab'
        );
    }

    public function testMadeToOrderBadge(): void
    {
        $product = $this->makeProduct(true, 'ships in 2-3 weeks');

        $badge = $product->getProductStatusBadge();
        $this->assertInstanceOf(ArrayData::class, $badge);
        $this->assertSame('made-to-order', $badge->Code);
        $this->assertSame('Made to order', (string) $badge->Label);
        $this->assertSame('ships in 2-3 weeks', (string) $badge->LeadTime);

        $this->assertSame('ships in 2-3 weeks', $product->getProductStatusLeadTime());
        $this->assertSame('OrderableWithDelay', $product->getProductStatusBehaviour());
        $this->assertNull($product->getProductStatusNotify(), 'v1 made-to-order carries no notify gate');
    }

    public function testDefaultLeadTimeFallback(): void
    {
        // SapphireTest resets config after each test, so this modification is scoped to this test.
        Config::modify()->set(
            ProductStatusExtension::class,
            'made_to_order_default_lead_time',
            'made on demand'
        );

        $product = $this->makeProduct(true, '');
        $this->assertSame('made on demand', $product->getProductStatusLeadTime());

        $badge = $product->getProductStatusBadge();
        $this->assertInstanceOf(ArrayData::class, $badge);
        $this->assertSame('made on demand', (string) $badge->LeadTime);
    }

    public function testPlainProductHasNoStatus(): void
    {
        $product = $this->makeProduct(false);

        $this->assertNull($product->getProductStatusBadge());
        $this->assertSame('', $product->getProductStatusLeadTime());
        $this->assertSame('OrderableNow', $product->getProductStatusBehaviour());
    }

    public function testVariationDelegatesToProduct(): void
    {
        $product = $this->makeProduct(true, 'ships in 2-3 weeks');

        $variation = Variation::create();
        $variation->ProductID = $product->ID;
        $variation->InternalItemID = 'MTO-V1';
        $variation->Price = 20;
        $variation->write();

        $badge = $variation->getProductStatusBadge();
        $this->assertInstanceOf(ArrayData::class, $badge, 'A variation reports its product status');
        $this->assertSame('ships in 2-3 weeks', (string) $badge->LeadTime);
        $this->assertSame('OrderableWithDelay', $variation->getProductStatusBehaviour());
        $this->assertTrue($variation->isMadeToOrder());
    }

    public function testVariationOfPlainProductHasNoStatus(): void
    {
        $product = $this->makeProduct(false);

        $variation = Variation::create();
        $variation->ProductID = $product->ID;
        $variation->InternalItemID = 'PLAIN-V1';
        $variation->Price = 20;
        $variation->write();

        $this->assertNull($variation->getProductStatusBadge());
        $this->assertFalse($variation->isMadeToOrder());
        $this->assertSame('OrderableNow', $variation->getProductStatusBehaviour());
    }
}
