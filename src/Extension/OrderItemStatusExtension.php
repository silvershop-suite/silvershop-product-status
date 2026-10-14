<?php

declare(strict_types=1);

namespace SilverShop\ProductStatus\Extension;

use SilverStripe\Core\Extension;
use SilverStripe\Model\ArrayData;
use SilverStripe\ORM\FieldType\DBDate;

/**
 * Immutable per-line snapshot of the buyable's made-to-order status, frozen at placement.
 *
 * Applied to the base {@link \SilverShop\Model\OrderItem}, so Product and Variation order lines both
 * inherit the five fields (on SilverShop_OrderItem) and the snapshot. The maker/packer (order-admin) and
 * the customer (confirmation / receipt email) always see what was promised, even if the product's
 * lead-time is edited later — mirroring how core freezes ProductVersion / UnitPrice in onPlacement().
 *
 * @extends Extension<\SilverShop\Model\OrderItem>
 */
class OrderItemStatusExtension extends Extension
{
    private static array $db = [
        'StatusCode' => 'Varchar(50)',
        'StatusLabel' => 'Varchar(100)',
        'StatusColour' => 'Varchar(20)',
        'LeadTimeText' => 'Varchar(255)',
        'ExpectedDate' => 'Date',
    ];

    /**
     * Freeze the buyable's status onto the line as the order is placed (Cart -> placed).
     *
     * Runs from OrderItem::onPlacement()'s extend('onPlacement') — the same hook where core's
     * Product\OrderItem freezes ProductVersion. At that point ProductVersion is not yet set, so
     * Buyable() resolves the LIVE product/variation, which is exactly the status we want to capture.
     */
    public function onPlacement(): void
    {
        $item = $this->getOwner();

        // Idempotent / immutable: never overwrite a line that already carries a snapshot.
        if ((string) $item->StatusCode !== '' || (string) $item->LeadTimeText !== '') {
            return;
        }

        $badge = $this->liveBadge();
        if (!$badge instanceof ArrayData) {
            return; // a normal line (not made-to-order) carries no snapshot
        }

        $item->StatusCode = (string) $badge->Code;
        $item->StatusLabel = (string) $badge->Label;
        $item->StatusColour = (string) $badge->Colour;
        $item->LeadTimeText = (string) $badge->LeadTime;

        $expected = $badge->ExpectedDate;
        if ($expected instanceof DBDate && $expected->getValue()) {
            $item->ExpectedDate = $expected->getValue();
        }
        // No write() here: the OrderProcessor writes each line after onPlacement (as it does for
        // ProductVersion), so the fields persist with the rest of the placement.
    }

    /**
     * The frozen snapshot as a badge for templates (order line, confirmation, receipt, order-admin),
     * or null for a plain line. Same shape as the live buyable badge, so one partial renders both.
     */
    public function getProductStatusBadge(): ?ArrayData
    {
        $item = $this->getOwner();
        if ((string) $item->StatusCode === '' && (string) $item->LeadTimeText === '') {
            return null;
        }

        $expected = null;
        if ($item->ExpectedDate) {
            $date = $item->dbObject('ExpectedDate');
            $expected = $date instanceof DBDate ? $date : null;
        }

        return ArrayData::create([
            'Code' => (string) $item->StatusCode,
            'Label' => (string) $item->StatusLabel,
            'Colour' => (string) $item->StatusColour,
            'LeadTime' => (string) $item->LeadTimeText,
            'ExpectedDate' => $expected,
        ]);
    }

    /**
     * Convenience boolean for templates that only need to know whether this line carries a status.
     */
    public function HasProductStatus(): bool
    {
        return $this->getProductStatusBadge() instanceof ArrayData;
    }

    /**
     * The live buyable's status badge at placement time, or null. The buyable is laundered to mixed so
     * its optional status accessors (reached through hasMethod) analyse cleanly whether or not this
     * module's product extension is present on it.
     *
     * @return ArrayData|null
     */
    private function liveBadge(): ?ArrayData
    {
        $item = $this->getOwner();

        try {
            /** @var mixed $buyable */
            $buyable = $item->Buyable();
        } catch (\Throwable) {
            return null;
        }

        if (!is_object($buyable) || !$buyable->hasMethod('getProductStatusBadge')) {
            return null;
        }

        try {
            $badge = $buyable->getProductStatusBadge();
        } catch (\Throwable) {
            return null;
        }

        return $badge instanceof ArrayData ? $badge : null;
    }
}
