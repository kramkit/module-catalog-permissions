<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Model\Api;

use Magento\Framework\App\ResourceConnection;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address\Total;
use Magento\Quote\Model\Quote\Address\TotalFactory;
use Magento\Quote\Model\Quote\QuantityCollector;
use Magento\Quote\Model\ShippingAssignmentFactory;
use Magento\Quote\Model\ShippingFactory;

/** Build the item view for a plain, unaddressed cart. Never finalize or persist checkout totals here. */
class CartSummary
{
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly QuantityCollector $quantities,
        private readonly TotalFactory $totals,
        private readonly ShippingFactory $shipping,
        private readonly ShippingAssignmentFactory $assignments,
        private readonly bool $enabled = true
    ) {
    }

    public function refresh(Quote $quote): bool
    {
        if (!$this->enabled || !$quote->getId() || $quote->getIsMultiShipping() || $quote->getCouponCode()
            || $quote->getAppliedRuleIds() || $quote->getTriggerRecollect()
            || $quote->getBaseCurrencyCode() !== $quote->getQuoteCurrencyCode()
            || !$this->unadjusted($quote) || $quote->getStore()->getConfig('tax/weee/enable')
        ) {
            return false;
        }
        $items = $quote->getAllVisibleItems();
        if (!$items) {
            return false;
        }
        foreach ($items as $item) {
            if (!$item->getId() || $item->getProductType() !== 'simple' || $item->getChildren()
                || $item->getCustomPrice() !== null || $item->getOriginalCustomPrice() !== null
                || $item->getAppliedRuleIds() || (float)$item->getDiscountAmount() || (float)$item->getTaxAmount()
                || $item->getProduct()->getIsVirtual() || $item->getHasError()
            ) {
                return false;
            }
        }
        $addresses = $quote->getAllAddresses();
        if (count($addresses) !== 2) {
            return false;
        }
        foreach ($addresses as $address) {
            if ($address->getCountryId() || $address->getPostcode() || $address->getShippingMethod()
                || $address->getPaymentMethod() || (float)$address->getShippingAmount()
                || (float)$address->getTaxAmount() || (float)$address->getDiscountAmount()
                || !$this->unadjusted($address)
            ) {
                return false;
            }
        }
        if ($quote->getPayment()->getMethod() || $this->hasAdjustments((int)$quote->getId())) {
            return false;
        }

        // Use Magento's actual product pricing, rounding and quantity logic for the remaining lines.
        $address = $quote->getShippingAddress();
        $shipping = $this->shipping->create()->setAddress($address);
        $assignment = $this->assignments->create()->setShipping($shipping)->setItems($items);
        $total = $this->totals->create();
        $this->totals->create(Total\Subtotal::class)->setCode('subtotal')->collect($quote, $assignment, $total);
        $this->totals->create(Total\Grand::class)->setCode('grand_total')->collect($quote, $assignment, $total);
        $this->quantities->collectItemsQtys($quote);
        foreach (['', 'base_'] as $prefix) {
            $subtotal = $total->getData($prefix . 'subtotal');
            $total->setData($prefix . 'subtotal_with_discount', $subtotal);
            $total->setData($prefix . 'subtotal_incl_tax', $subtotal);
        }
        $address->addData($total->getData());
        $quote->addData($total->getData());
        return true;
    }

    private function unadjusted(Quote|Quote\Address $entity): bool
    {
        foreach (['', 'base_'] as $prefix) {
            $subtotal = (float)$entity->getData($prefix . 'subtotal');
            if ($subtotal !== (float)$entity->getData($prefix . 'subtotal_with_discount')
                || $subtotal !== (float)$entity->getData($prefix . 'grand_total')
            ) {
                return false;
            }
        }
        return true;
    }

    private function hasAdjustments(int $quoteId): bool
    {
        // Removing a line can activate a previously unmatched rule. Recheck current configuration.
        $db = $this->resource->getConnection();
        $rules = $db->quoteIdentifier($this->resource->getTableName('salesrule'));
        $tax = $db->quoteIdentifier($this->resource->getTableName('tax_calculation_rule'));
        $items = $db->quoteIdentifier($this->resource->getTableName('quote_item'));
        // Include rows that the product collection omitted before the cart load handler ran.
        return (bool)$db->fetchOne("SELECT EXISTS(SELECT 1 FROM $rules WHERE is_active = 1)"
            . " OR EXISTS(SELECT 1 FROM $tax)"
            . " OR EXISTS(SELECT 1 FROM $items WHERE quote_id = ? AND (product_type <> 'simple'"
            . " OR parent_item_id IS NOT NULL OR custom_price IS NOT NULL OR original_custom_price IS NOT NULL"
            . " OR discount_amount <> 0 OR tax_amount <> 0))", [$quoteId]);
    }
}
