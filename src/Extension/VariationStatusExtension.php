<?php

declare(strict_types=1);

namespace SilverShop\ProductStatus\Extension;

use SilverStripe\Core\Extension;
use SilverStripe\Model\ArrayData;

/**
 * Delegates a {@link \SilverShop\Model\Variation\Variation}'s made-to-order status to its parent product.
 *
 * v1 is product-level (per-variation statuses are v2), so a variation has no status fields of its own —
 * it simply reports its product's. This keeps a variation purchase carrying the product's lead-time onto
 * the order line (the OrderItem snapshot resolves the buyable uniformly, product or variation).
 *
 * Every accessor is guarded so a variation with no product (or before a dev/build) can never fatal a card.
 *
 * @extends Extension<\SilverShop\Model\Variation\Variation>
 */
class VariationStatusExtension extends Extension
{
    public function isMadeToOrder(): bool
    {
        $product = $this->parentProduct();
        return is_object($product) && $product->hasMethod('isMadeToOrder')
            ? (bool) $product->isMadeToOrder()
            : false;
    }

    public function getProductStatusBadge(): ?ArrayData
    {
        $product = $this->parentProduct();
        if (!is_object($product) || !$product->hasMethod('getProductStatusBadge')) {
            return null;
        }

        $badge = $product->getProductStatusBadge();
        return $badge instanceof ArrayData ? $badge : null;
    }

    public function getProductStatusLeadTime(): string
    {
        $product = $this->parentProduct();
        return is_object($product) && $product->hasMethod('getProductStatusLeadTime')
            ? (string) $product->getProductStatusLeadTime()
            : '';
    }

    public function getProductStatusBehaviour(): string
    {
        $product = $this->parentProduct();
        return is_object($product) && $product->hasMethod('getProductStatusBehaviour')
            ? (string) $product->getProductStatusBehaviour()
            : 'OrderableNow';
    }

    public function getProductStatusNotify(): ?string
    {
        $product = $this->parentProduct();
        if (!is_object($product) || !$product->hasMethod('getProductStatusNotify')) {
            return null;
        }

        $notify = $product->getProductStatusNotify();
        return is_string($notify) && $notify !== '' ? $notify : null;
    }

    /**
     * The parent product, laundered to mixed so its status accessors (added by ProductStatusExtension,
     * reached through hasMethod) analyse cleanly here.
     *
     * @return mixed
     */
    private function parentProduct()
    {
        $owner = $this->getOwner();
        if (!$owner->hasMethod('Product')) {
            return null;
        }

        try {
            $product = $owner->Product();
        } catch (\Throwable) {
            return null;
        }

        return (is_object($product) && $product->hasMethod('exists') && $product->exists()) ? $product : null;
    }
}
