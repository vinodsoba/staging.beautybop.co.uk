<?php

declare(strict_types=1);

namespace BeautyBop\CustomerReviews\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Store\Model\StoreManagerInterface;

class ReviewProducts
{
    private ReviewSession $reviewSession;
    private ResourceConnection $resourceConnection;
    private OrderRepositoryInterface $orderRepository;
    private StoreManagerInterface $storeManager;
    private OrderEligibility $orderEligibility;

    public function __construct(
        ReviewSession $reviewSession,
        ResourceConnection $resourceConnection,
        OrderRepositoryInterface $orderRepository,
        StoreManagerInterface $storeManager,
        OrderEligibility $orderEligibility
    ) {
        $this->reviewSession = $reviewSession;
        $this->resourceConnection = $resourceConnection;
        $this->orderRepository = $orderRepository;
        $this->storeManager = $storeManager;
        $this->orderEligibility = $orderEligibility;
    }

    public function getProducts(): array
    {
        $storeId = (int) $this->storeManager
            ->getStore()
            ->getId();

        $request = $this->reviewSession
            ->getAuthorisedRequest($storeId);

        if ($request === null ||
            $storeId <= 0 ||
            (int) ($request['request_id'] ?? 0) <= 0 ||
            (int) ($request['order_id'] ?? 0) <= 0 ||
            (int) ($request['store_id'] ?? 0) !== $storeId) {
            return [];
        }

        try {
            $order = $this->orderRepository->get(
                (int) $request['order_id']
            );
        } catch (NoSuchEntityException $exception) {
            return [];
        }

        if (!$order instanceof Order ||
            (int) $order->getStoreId() !== $storeId ||
            !$this->orderEligibility->isEligible($order)) {
            return [];
        }

        $connection = $this->resourceConnection->getConnection();

        $table = $this->resourceConnection->getTableName(
            'beautybop_review_item'
        );

        $reviewItems = $connection->fetchAll(
            $connection->select()
                ->from($table, [
                    'item_id',
                    'order_item_id',
                    'product_id'
                ])
                ->where(
                    'request_id = ?',
                    (int) $request['request_id']
                )
                ->where('submitted_at IS NULL')
                ->where('review_id IS NULL')
                ->order('item_id ASC')
        );

        $orderItems = [];

        foreach ($order->getAllVisibleItems() as $orderItem) {
            $orderItems[(int) $orderItem->getItemId()] = $orderItem;
        }

        $products = [];

        foreach ($reviewItems as $reviewItem) {
            $orderItemId = (int) $reviewItem['order_item_id'];
            $productId = (int) $reviewItem['product_id'];

            $orderItem = $orderItems[$orderItemId] ?? null;

            if ($orderItem === null ||
                $productId <= 0 ||
                (int) $orderItem->getProductId() !== $productId ||
                $orderItem->getIsVirtual() ||
                $orderItem->getProductType() !== 'simple') {
                continue;
            }

            $requiredQty = (float) $orderItem->getQtyOrdered()
                - (float) $orderItem->getQtyCanceled();

            if ($requiredQty <= 0 ||
                (float) $orderItem->getQtyRefunded() > 0 ||
                (float) $orderItem->getQtyShipped() < $requiredQty) {
                continue;
            }

            $products[] = [
                'review_item_id' => (int) $reviewItem['item_id'],
                'product_id' => $productId,
                'name' => (string) $orderItem->getName()
            ];
        }

        return $products;
    }
}
