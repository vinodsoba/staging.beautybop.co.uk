<?php

declare(strict_types=1);

namespace BeautyBop\CustomerReviews\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Store\Model\StoreManagerInterface;

class ReviewSubmission
{
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly ReviewSession $reviewSession,
        private readonly ReviewSubmissionValidator $validator,
        private readonly ProductReviewWriter $productReviewWriter,
        private readonly ServiceReviewWriter $serviceReviewWriter,
        private readonly StoreManagerInterface $storeManager,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly OrderEligibility $orderEligibility,
        private readonly CustomerDisplayName $customerDisplayName
    ) {
    }

    public function submit(array $data): array
    {
        $storeId = (int) $this->storeManager
            ->getStore()
            ->getId();

        if ($storeId <= 0) {
            throw new LocalizedException(
                __('Invalid review store.')
            );
        }

        $connection = $this->resourceConnection->getConnection();

        if ($connection->getTransactionLevel() !== 0) {
            throw new \LogicException(
                'Review submission requires its own transaction.'
            );
        }

        $requestTable = $this->resourceConnection->getTableName(
            'beautybop_review_request'
        );

        $itemTable = $this->resourceConnection->getTableName(
            'beautybop_review_item'
        );

        $connection->beginTransaction();

        try {
            // Lock the invitation before reading submission data.
            $request = $this->reviewSession
                ->getAuthorisedRequest($storeId, true);

            if ($request === null) {
                throw new LocalizedException(
                    __('Your review invitation is invalid or has expired.')
                );
            }

            $requestId = (int) $request['request_id'];
            $orderId = (int) $request['order_id'];

            if ($requestId <= 0 || $orderId <= 0) {
                throw new LocalizedException(
                    __('Invalid review invitation.')
                );
            }

            // Recheck eligibility for product and service submissions.
            $order = $this->orderRepository->get($orderId);

            if (
                !$order instanceof Order
                || (int) $order->getStoreId() !== $storeId
                || !$this->orderEligibility->isEligible($order)
            ) {
                throw new LocalizedException(
                    __('This order is not eligible for reviews.')
                );
            }

            $validated = $this->validator->validate($data);

            $displayName = CustomerDisplayName::ANONYMOUS_NAME;

            if (!empty($validated['products'])) {
                $displayName = $this->customerDisplayName
                    ->getDisplayName(
                        $order,
                        $validated['display_preference'] !== 'named'
                    );
            }

            $productReviewIds = [];
            $serviceReviewId = null;

            foreach ($validated['products'] as $product) {
                $reviewItemId = (int) $product['review_item_id'];
                $productId = (int) $product['product_id'];

                // Confirm this item still belongs to the invitation.
                $item = $connection->fetchRow(
                    $connection->select()
                        ->from($itemTable)
                        ->where('item_id = ?', $reviewItemId)
                        ->where('request_id = ?', $requestId)
                        ->where('product_id = ?', $productId)
                        ->where('submitted_at IS NULL')
                        ->where('review_id IS NULL')
                        ->limit(1)
                        ->forUpdate(true)
                );

                if (!$item) {
                    throw new LocalizedException(
                        __('This product has already been reviewed or is unavailable.')
                    );
                }

                $reviewId = $this->productReviewWriter->save(
                    $product,
                    $storeId,
                    $displayName
                );

                $updated = $connection->update(
                    $itemTable,
                    [
                        'review_id' => $reviewId,
                        'submitted_at' => gmdate('Y-m-d H:i:s')
                    ],
                    [
                        'item_id = ?' => $reviewItemId,
                        'request_id = ?' => $requestId,
                        'product_id = ?' => $productId,
                        'submitted_at IS NULL',
                        'review_id IS NULL'
                    ]
                );

                if ($updated !== 1) {
                    throw new \RuntimeException(
                        'Unable to record product review submission.'
                    );
                }

                $productReviewIds[] = $reviewId;
            }

            if ($validated['service'] !== null) {
                $serviceReviewId = $this->serviceReviewWriter->save(
                    $requestId,
                    $validated['service']
                );
            }

            // Optional service feedback does not affect completion.
            $remainingProducts = (int) $connection->fetchOne(
                $connection->select()
                    ->from(
                        $itemTable,
                        ['total' => new \Zend_Db_Expr('COUNT(*)')]
                    )
                    ->where('request_id = ?', $requestId)
                    ->where('submitted_at IS NULL')
            );

            $completed = $remainingProducts === 0;

            if ($completed) {
                $updated = $connection->update(
                    $requestTable,
                    [
                        'status' => ReviewRequest::STATUS_COMPLETED,
                        'completed_at' => gmdate('Y-m-d H:i:s')
                    ],
                    [
                        'request_id = ?' => $requestId,
                        'status = ?' => ReviewRequest::STATUS_SENT,
                        'completed_at IS NULL'
                    ]
                );

                if ($updated !== 1) {
                    throw new \RuntimeException(
                        'Unable to complete review invitation.'
                    );
                }
            }

            if ($connection->getTransactionLevel() !== 1) {
                throw new \RuntimeException(
                    'Unexpected review submission transaction level.'
                );
            }

            $connection->commit();

        } catch (\Throwable $exception) {
            while ($connection->getTransactionLevel() > 0) {
                $connection->rollBack();
            }

            throw $exception;
        }

        return [
            'request_id' => $requestId,
            'product_review_ids' => $productReviewIds,
            'product_reviews_saved' => count($productReviewIds),
            'service_review_id' => $serviceReviewId,
            'remaining_products' => $remainingProducts,
            'completed' => $completed
        ];
    }
}
