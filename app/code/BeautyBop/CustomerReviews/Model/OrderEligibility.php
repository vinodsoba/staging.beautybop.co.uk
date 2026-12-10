<?php

declare(strict_types=1);

namespace BeautyBop\CustomerReviews\Model;

use Magento\Sales\Model\Order;

class OrderEligibility
{
    private const DISPATCH_DELAY_DAYS = 7;

    public function isFullyDispatched(Order $order): bool
    {
        if (!in_array(
            $order->getState(),
            [
                Order::STATE_PROCESSING,
                Order::STATE_COMPLETE
            ],
            true
        )) {
            return false;
        }

        if ($order->getIsVirtual() || !$order->hasShipments()) {
            return false;
        }

        $hasEligibleItems = false;

        foreach ($order->getAllVisibleItems() as $item) {
            if ($item->getIsVirtual()) {
                continue;
            }

            // Initially support simple physical products only.
            if ($item->getProductType() !== 'simple') {
                return false;
            }

            // Exclude refunded physical products for the initial release.
            if ((float) $item->getQtyRefunded() > 0) {
                return false;
            }

            $requiredQty = max(
                0.0,
                (float) $item->getQtyOrdered()
                - (float) $item->getQtyCanceled()
            );

            if ($requiredQty <= 0) {
                continue;
            }

            $hasEligibleItems = true;

            if ((float) $item->getQtyShipped() < $requiredQty) {
                return false;
            }
        }

        return $hasEligibleItems;
    }

    public function getFinalShipmentDate(Order $order): ?string
    {
        $latest = null;

        foreach ($order->getShipmentsCollection() as $shipment) {
            $createdAt = $shipment->getCreatedAt();

            if ($createdAt && ($latest === null || $createdAt > $latest)) {
                $latest = $createdAt;
            }
        }

        return $latest;
    }

    public function getInvitationDate(Order $order): ?string
    {
        if (!$this->isFullyDispatched($order)) {
            return null;
        }

        $shipmentDate = $this->getFinalShipmentDate($order);

        if ($shipmentDate === null) {
            return null;
        }

        return (new \DateTimeImmutable(
            $shipmentDate,
            new \DateTimeZone('UTC')
        ))
            ->modify('+' . self::DISPATCH_DELAY_DAYS . ' days')
            ->format('Y-m-d H:i:s');
    }

    public function isEligible(Order $order): bool
    {
        $invitationDate = $this->getInvitationDate($order);

        if ($invitationDate === null) {
            return false;
        }

        $now = new \DateTimeImmutable(
            'now',
            new \DateTimeZone('UTC')
        );

        return $invitationDate <= $now->format('Y-m-d H:i:s');
    }
}
