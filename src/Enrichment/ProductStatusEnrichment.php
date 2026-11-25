<?php

declare(strict_types=1);

namespace SilverShop\ProductStatus\Enrichment;

use SilverShop\Api\Enrichment\ProductEnrichmentExtension;
use SilverShop\Page\Product;
use SilverStripe\Model\ArrayData;
use SilverStripe\ORM\FieldType\DBDate;

// silvershop-suite/api is optional: without it this class stays undeclared,
// because a flush loads every class and would fail on the missing parent.
if (!class_exists(ProductEnrichmentExtension::class)) {
    return;
}

/**
 * Adds a `status` object to the serialised product when silvershop-suite/product-status is installed and the product
 * has a made-to-order / lead-time status; null for a plain in-stock product.
 *
 * The shape mirrors the extension's own badge accessor ({@see \SilverShop\ProductStatus\Extension\
 * ProductStatusExtension::getProductStatusBadge()} — ArrayData{Code,Label,Colour,LeadTime,ExpectedDate}) plus the
 * 3-way availability behaviour ({@see getProductStatusBehaviour()}). The badge is null unless the product is
 * made-to-order, so `status` is null for ordinary products.
 *
 * Registered onto {@see \SilverShop\Api\Serializer\ProductSerializer} only when silvershop-suite/api is installed
 * (see _config/api.yml).
 */
class ProductStatusEnrichment extends ProductEnrichmentExtension
{
    /**
     * @param array<string, mixed> $data
     */
    public function updateSerialisedProduct(array &$data, Product $product): void
    {
        $badge = $this->accessor($product, 'getProductStatusBadge');
        if (!$badge instanceof ArrayData) {
            $data['status'] = null;
            return;
        }

        $expected = $badge->ExpectedDate;
        $expectedDate = ($expected instanceof DBDate && $expected->getValue())
            ? (string) $expected->getValue()
            : null;

        $data['status'] = [
            'code' => (string) $badge->Code,
            'label' => (string) $badge->Label,
            'colour' => (string) $badge->Colour,
            'leadTime' => (string) $badge->LeadTime,
            'expectedDate' => $expectedDate,
            'behaviour' => (string) $this->accessor($product, 'getProductStatusBehaviour'),
        ];
    }
}
