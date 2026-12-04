<?php

declare(strict_types=1);

namespace BeautyBop\CustomerReviews\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;

class ReviewInvitation
{
    private OrderRepositoryInterface $orderRepository;
    private ResourceConnection $resourceConnection;
    private OrderEligibility $orderEligibility;
    private Token $token;

    public function __construct(
        OrderRepositoryInterface $orderRepository,
        ResourceConnection $resourceConnection,
        OrderEligibility $orderEligibility,
        Token $token
    ) {
        $this->orderRepository = $orderRepository;
        $this->resourceConnection = $resourceConnection;
        $this->orderEligibility = $orderEligibility;
        $this->token = $token;
    }

    public function create(int $orderId): array
    {
        $order = $this->orderRepository->get($orderId);

        if (!$order instanceof Order ||
            !$this->orderEligibility->isEligible($order)) {
            throw new LocalizedException(
                __('This order is not eligible for a review invitation.')
            );
        }

        if (!(int) $order->getStoreId()) {
            throw new LocalizedException(
                __('The order does not have a valid store.')
            );
        }

        if (!filter_var(
            $order->getCustomerEmail(),
            FILTER_VALIDATE_EMAIL
        )) {
            throw new LocalizedException(
                __('The order does not have a valid customer email.')
            );
        }

        $items = $this->getEligibleItems($order);

        if (!$items) {
            throw new LocalizedException(
                __('No eligible products were found for this order.')
            );
        }

        $connection = $this->resourceConnection->getConnection();

        $requestTable = $this->resourceConnection->getTableName(
            'beautybop_review_request'
        );

        $itemTable = $this->resourceConnection->getTableName(
            'beautybop_review_item'
        );

        $connection->beginTransaction();

        try {
            $existingRequest = $connection->fetchOne(
                $connection->select()
                    ->from($requestTable, ['request_id'])
                    ->where('order_id = ?', $orderId)
            );

            if ($existingRequest) {
                throw new LocalizedException(
                    __('A review invitation already exists for this order.')
                );
            }

            $rawToken = $this->token->generate();
            $expiresAt = $this->token->getExpiryDate();

            $connection->insert($requestTable, [
                'order_id' => $orderId,
                'store_id' => (int) $order->getStoreId(),
                'token_hash' => $this->token->hash($rawToken),
                'status' => ReviewRequest::STATUS_PENDING,
                'expires_at' => $expiresAt
            ]);

            $requestId = (int) $connection->lastInsertId(
                $requestTable
            );

            foreach ($items as $item) {
                $connection->insert($itemTable, [
                    'request_id' => $requestId,
                    'order_item_id' => $item['order_item_id'],
                    'product_id' => $item['product_id']
                ]);
            }

            $connection->commit();

            return [
                'request_id' => $requestId,
                'order_id' => $orderId,
                'token' => $rawToken,
                'expires_at' => $expiresAt,
                'item_count' => count($items)
            ];
        } catch (\Throwable $exception) {
            $connection->rollBack();
            throw $exception;
        }
    }

    private function getEligibleItems(Order $order): array
    {
        $items = [];

        foreach ($order->getAllVisibleItems() as $item) {
            if ($item->getIsVirtual() ||
                $item->getProductType() !== 'simple') {
                continue;
            }

            $productId = (int) $item->getProductId();
            $orderItemId = (int) $item->getItemId();

            $remainingQty = (float) $item->getQtyOrdered()
                - (float) $item->getQtyCanceled()
                - (float) $item->getQtyRefunded();

            if ($productId <= 0 ||
                $orderItemId <= 0 ||
                $remainingQty <= 0 ||
                (float) $item->getQtyShipped() < $remainingQty) {
                continue;
            }

            if (isset($items[$productId])) {
                continue;
            }

            $items[$productId] = [
                'order_item_id' => $orderItemId,
                'product_id' => $productId
            ];
        }

        return array_values($items);
    }
}
