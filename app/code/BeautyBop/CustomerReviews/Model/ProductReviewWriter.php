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
        private readonly ResourceConnection $resourceConnection,
        private readonly ReviewRatings $reviewRatings
    ) {
    }

    public function save(
        array $data,
        int $storeId,
        string $displayName = CustomerDisplayName::ANONYMOUS_NAME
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

        // Invitation reviews support ratings without written feedback.
        $comment = $data['detail'] ?? '';

        if (
            !is_string($comment)
            || !mb_check_encoding($comment, 'UTF-8')
            || mb_strlen($comment, 'UTF-8') > 5000
        ) {
            throw new LocalizedException(
                __('Invalid product review comment.')
            );
        }

        if (
            !isset($data['ratings'])
            || !is_array($data['ratings'])
            || empty($data['ratings'])
        ) {
            throw new LocalizedException(
                __('Please select a product rating.')
            );
        }

        $allowedRatings = [];
        $requiredRatings = [];

        foreach ($this->reviewRatings->getRatings() as $rating) {
            $ratingId = (int) $rating['rating_id'];

            $allowedRatings[$ratingId] = array_column(
                $rating['options'],
                'option_id'
            );

            if ($rating['required']) {
                $requiredRatings[] = $ratingId;
            }
        }

        if (count($requiredRatings) !== 1) {
            throw new LocalizedException(
                __('Product ratings are currently unavailable.')
            );
        }

        foreach ($requiredRatings as $ratingId) {
            if (!array_key_exists($ratingId, $data['ratings'])) {
                throw new LocalizedException(
                    __('Please select an overall product rating.')
                );
            }
        }

        foreach ($data['ratings'] as $ratingId => $optionId) {
            if (
                !isset($allowedRatings[$ratingId])
                || !is_int($optionId)
                || !in_array(
                    $optionId,
                    $allowedRatings[$ratingId],
                    true
                )
            ) {
                throw new LocalizedException(
                    __('Invalid product rating option.')
                );
            }
        }

        if (
            !mb_check_encoding($displayName, 'UTF-8')
            || trim($displayName) === ''
            || mb_strlen($displayName, 'UTF-8') > 100
            || preg_match('/\p{L}/u', $displayName) !== 1
            || preg_match(
                "/[^\p{L}\p{M} .'’\-]/u",
                $displayName
            ) !== 0
        ) {
            throw new LocalizedException(
                __('Invalid review display name.')
            );
        }

        $review->setNickname($displayName);
        $review->setTitle('Product rating');
        $review->setDetail(trim($comment));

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
