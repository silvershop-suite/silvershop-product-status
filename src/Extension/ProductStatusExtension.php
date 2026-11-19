<?php

declare(strict_types=1);

namespace SilverShop\ProductStatus\Extension;

use SilverStripe\Core\Config\Config;
use SilverStripe\Core\Extension;
use SilverStripe\Forms\FieldList;
use SilverStripe\Model\ArrayData;
use SilverStripe\ORM\FieldType\DBDate;

/**
 * Made-to-order / lead-time status for a {@link \SilverShop\Page\Product} (v1 quick win).
 *
 * Adds a fixed {@link $db} MadeToOrder flag + LeadTime text (+ optional ExpectedDate) in a dedicated CMS
 * "Availability" tab, and the template accessors the storefront reads:
 *
 *  - {@see getProductStatusBadge()}    ArrayData{Code,Label,Colour,LeadTime,ExpectedDate} | null (the badge atom)
 *  - {@see getProductStatusLeadTime()} string (the "ships in 2-3 weeks" sentence)
 *  - {@see getProductStatusBehaviour()} 'OrderableNow' | 'OrderableWithDelay' | 'NotYetOrderable'
 *  - {@see getProductStatusNotify()}   null | 'BackInStock' | 'Launch' (the v2 notify-gate seam)
 *
 * v1 is DISPLAY + carry-to-order only: it AUGMENTS core+stock availability and never vetoes a purchase
 * (made-to-order is "orderable with delay"). The canPurchase gate, the editable ProductStatus list and
 * stock derivation are v2.
 *
 * @extends Extension<\SilverShop\Page\Product>
 */
class ProductStatusExtension extends Extension
{
    private static array $db = [
        'MadeToOrder' => 'Boolean',
        'LeadTime' => 'Varchar',
        'ExpectedDate' => 'Date',
    ];

    /**
     * Badge colour (token or hex) handed to the theme as the merchant override for `.badge--status`.
     *
     * @config
     */
    private static string $made_to_order_colour = '#8a5a2b';

    /**
     * Fallback lead-time text shown when a product is made-to-order but has no per-product LeadTime.
     * Empty = show the label only (no "ships in ..." sentence).
     *
     * @config
     */
    private static string $made_to_order_default_lead_time = '';

    /**
     * Label the status fields via i18n before Fluent decorates (so a translatable LeadTime keeps its
     * localisation icon — we must never setTitle() it in getCMSFields).
     *
     * @param array<string,string> $labels
     */
    public function updateFieldLabels(array &$labels): void
    {
        $labels['MadeToOrder'] = _t(self::class . '.MadeToOrder', 'Made to order');
        $labels['LeadTime'] = _t(self::class . '.LeadTime', 'Lead time');
        $labels['ExpectedDate'] = _t(self::class . '.ExpectedDate', 'Expected availability date');
    }

    public function updateCMSFields(FieldList $fields): void
    {
        // Pull the auto-scaffolded fields out of the Content tab and regroup them in "Availability".
        // Moving the existing field objects (never recreating them) preserves Fluent's localisation icon.
        $moved = [];
        foreach (['MadeToOrder', 'LeadTime', 'ExpectedDate'] as $name) {
            $field = $fields->dataFieldByName($name);
            if ($field !== null) {
                $fields->removeByName($name);
                $moved[] = $field;
            }
        }

        if ($moved === []) {
            return;
        }

        foreach ($moved as $field) {
            // NB: descriptions only — never setTitle() on the translatable LeadTime (strips the Fluent icon).
            switch ($field->getName()) {
                case 'MadeToOrder':
                    $field->setDescription(_t(
                        self::class . '.MadeToOrderDesc',
                        'Tick when this product is produced on demand. It stays orderable (no stock veto); '
                        . 'the lead time below is shown as a badge and carried onto the order.'
                    ));
                    break;
                case 'LeadTime':
                    $field->setDescription(_t(
                        self::class . '.LeadTimeDesc',
                        'Customer-facing lead time, e.g. "ships in 2-3 weeks". Shown on the product card and PDP, '
                        . 'and snapshotted onto the order line so the maker sees what was promised.'
                    ));
                    break;
                case 'ExpectedDate':
                    $field->setDescription(_t(
                        self::class . '.ExpectedDateDesc',
                        'Optional expected availability date. Leave empty for a text-only lead time.'
                    ));
                    break;
            }
        }

        $fields->findOrMakeTab('Root.Availability', _t(self::class . '.AvailabilityTab', 'Availability'));
        $fields->addFieldsToTab('Root.Availability', $moved);
    }

    /**
     * Whether this product is flagged made-to-order.
     */
    public function isMadeToOrder(): bool
    {
        return (bool) $this->getOwner()->MadeToOrder;
    }

    /**
     * The status badge for templates, or null for a plain (in-stock, not made-to-order) product.
     * ArrayData{Code, Label, Colour, LeadTime, ExpectedDate}.
     */
    public function getProductStatusBadge(): ?ArrayData
    {
        if (!$this->isMadeToOrder()) {
            return null;
        }

        return ArrayData::create([
            'Code' => 'made-to-order',
            'Label' => _t(self::class . '.BadgeLabel', 'Made to order'),
            'Colour' => (string) Config::inst()->get(static::class, 'made_to_order_colour'),
            'LeadTime' => $this->getProductStatusLeadTime(),
            'ExpectedDate' => $this->productStatusExpectedDate(),
        ]);
    }

    /**
     * The customer-facing lead-time sentence, or '' when none applies.
     */
    public function getProductStatusLeadTime(): string
    {
        if (!$this->isMadeToOrder()) {
            return '';
        }

        $lead = trim((string) $this->getOwner()->LeadTime);
        if ($lead === '') {
            $lead = trim((string) Config::inst()->get(static::class, 'made_to_order_default_lead_time'));
        }

        return $lead;
    }

    /**
     * The 3-way availability behaviour the v2 purchasability gate will read.
     * v1 only ever returns OrderableNow or OrderableWithDelay (made-to-order never vetoes).
     */
    public function getProductStatusBehaviour(): string
    {
        return $this->isMadeToOrder() ? 'OrderableWithDelay' : 'OrderableNow';
    }

    /**
     * The notify-me gate for silvershop-suite/stock-alerts and the notifications layer to consume (v2 seam).
     *
     * This module DRIVES the gate; the notification layer SENDS. v1 made-to-order stays orderable and
     * carries no notify, so this returns null today; v2's editable status list will return
     * 'BackInStock' (back-order) or 'Launch' (coming-soon) from the status's ShowNotify / NotifyKind.
     */
    public function getProductStatusNotify(): ?string
    {
        return null;
    }

    /**
     * The expected-availability date as a DBDate for templates (.Nice), or null.
     */
    private function productStatusExpectedDate(): ?DBDate
    {
        $owner = $this->getOwner();
        if (!$owner->ExpectedDate) {
            return null;
        }

        $date = $owner->dbObject('ExpectedDate');
        return $date instanceof DBDate ? $date : null;
    }
}
