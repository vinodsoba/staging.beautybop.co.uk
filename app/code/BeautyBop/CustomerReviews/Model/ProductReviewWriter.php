<?php

declare(strict_types=1);

namespace BeautyBop\CustomerReviews\Model;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Review\Model\Review;
use Magento\Review\Model\ReviewFactory;
use Magento\Review\Model\RatingFactory;

class ProductReviewWriter
{
    public function __construct(
        private readonly ReviewFactory $reviewFactory,
        private readonly RatingFactory $ratingFactory,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly ResourceConnection $resourceConnection
    ) {
    }

    public function save(
        array $data,
        int $storeId
    ): int {
        $connection = $this->resourceConnection->getConnection();

        if ($connection->getTransactionLevel() < 1) {
            throw new \LogicException(
                'Product reviews require an active transaction.'
            );
        }

        $productId = (int) ($data['product_id'] ?? 0);

        if ($productId <= 0 || $storeId <= 0) {
            throw new LocalizedException(
                __('Invalid product review.')
            );
        }

        $this->productRepository->getById(
            $productId,
            false,
            $storeId
        );

        $review = $this->reviewFactory->create();

        $review->setEntityId(
            $review->getEntityIdByCode(
                Review::ENTITY_PRODUCT_CODE
            )
        );

        $review->setEntityPkValue($productId);
        $review->setStatusId(Review::STATUS_PENDING);
        $review->setStoreId($storeId);
        $review->setStores([$storeId]);
        $review->setCustomerId(null);

        $review->setNickname($data['nickname']);
        $review->setTitle($data['title']);
        $review->setDetail($data['detail']);

        if ($review->validate() !== true) {
            throw new LocalizedException(
                __('Please complete all product review fields.')
            );
        }

        $review->save();

        $reviewId = (int) $review->getId();

        if ($reviewId <= 0) {
            throw new \RuntimeException(
                'Product review could not be saved.'
            );
        }

        $voteTable = $this->resourceConnection->getTableName(
            'rating_option_vote'
        );

        foreach ($data['ratings'] as $ratingId => $optionId) {
            $this->ratingFactory->create()
                ->setRatingId((int) $ratingId)
                ->setReviewId($reviewId)
                ->addOptionVote(
                    (int) $optionId,
                    $productId
                );
        }

        // Invitation reviews are independent of customer login.
        $connection->update(
            $voteTable,
            ['customer_id' => null],
            ['review_id = ?' => $reviewId]
        );

        $review->aggregate();

        return $reviewId;
    }
}
