<?php

declare(strict_types=1);

namespace BeautyBop\CustomerReviews\Model;

use Magento\Framework\Exception\LocalizedException;

class ReviewSubmissionValidator
{
    public function __construct(
        private readonly ReviewProducts $reviewProducts,
        private readonly ReviewRatings $reviewRatings
    ) {
    }

    public function validate(array $data): array
    {
        $reviews = $data['reviews'] ?? [];
        $service = $data['service'] ?? [];

        if (!is_array($reviews) || !is_array($service)) {
            throw new LocalizedException(
                __('Invalid review submission.')
            );
        }

        $products = $this->validateProducts($reviews);
        $serviceReview = $this->validateService($service);

        if (empty($products) && $serviceReview === null) {
            throw new LocalizedException(
                __('Please complete at least one review.')
            );
        }

        return [
            'products' => $products,
            'service' => $serviceReview
        ];
    }

    private function validateProducts(array $reviews): array
    {
        $allowedProducts = [];

        foreach ($this->reviewProducts->getProducts() as $product) {
            $allowedProducts[$product['review_item_id']] = $product;
        }

        $allowedRatings = [];

        foreach ($this->reviewRatings->getRatings() as $rating) {
            $allowedRatings[$rating['rating_id']] = array_column(
                $rating['options'],
                'option_id'
            );
        }

        $validated = [];

        foreach ($reviews as $itemId => $review) {
            if (
                !isset($allowedProducts[$itemId])
                || !is_array($review)
            ) {
                throw new LocalizedException(
                    __('Invalid product review.')
                );
            }

            $nickname = $this->getText($review, 'nickname', 100);
            $title = $this->getText($review, 'title', 255);
            $detail = $this->getText($review, 'detail', 5000);

            $ratings = $review['ratings'] ?? [];

            if (!is_array($ratings)) {
                throw new LocalizedException(
                    __('Invalid product ratings.')
                );
            }

            if (
                $nickname === ''
                && $title === ''
                && $detail === ''
                && empty($ratings)
            ) {
                continue;
            }

            if (
                $nickname === ''
                || $title === ''
                || $detail === ''
            ) {
                throw new LocalizedException(
                    __('Please complete all product review fields.')
                );
            }

            if (
                empty($allowedRatings)
                || count($ratings) !== count($allowedRatings)
            ) {
                throw new LocalizedException(
                    __('Please complete all product ratings.')
                );
            }

            $validatedRatings = [];

            foreach ($ratings as $ratingId => $optionId) {
                $optionId = $this->getPositiveInteger($optionId);

                if (
                    !isset($allowedRatings[$ratingId])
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

                $validatedRatings[(int) $ratingId] = $optionId;
            }

            $validated[] = [
                'review_item_id' => (int) $itemId,
                'product_id' => (int) $allowedProducts[$itemId]['product_id'],
                'nickname' => $nickname,
                'title' => $title,
                'detail' => $detail,
                'ratings' => $validatedRatings
            ];
        }

        return $validated;
    }

    private function validateService(array $service): ?array
    {
        $fields = [
            'overall_rating',
            'service_rating',
            'delivery_rating'
        ];

        $comment = $this->getText($service, 'comment', 5000);

        $hasFeedback = $comment !== '';

        foreach ($fields as $field) {
            if (array_key_exists($field, $service)) {
                $hasFeedback = true;
            }
        }

        if (!$hasFeedback) {
            return null;
        }

        $validated = [];

        foreach ($fields as $field) {
            $value = $this->getPositiveInteger(
                $service[$field] ?? null
            );

            if ($value < 1 || $value > 5) {
                throw new LocalizedException(
                    __('Please complete all three service ratings.')
                );
            }

            $validated[$field] = $value;
        }

        $validated['comment'] = $comment;

        return $validated;
    }

    private function getText(
        array $data,
        string $field,
        int $maxLength
    ): string {
        $value = $data[$field] ?? '';

        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            throw new LocalizedException(
                __('Invalid review text.')
            );
        }

        $value = trim($value);

        if (mb_strlen($value, 'UTF-8') > $maxLength) {
            throw new LocalizedException(
                __('A review field exceeds its maximum length.')
            );
        }

        return $value;
    }

    private function getPositiveInteger(mixed $value): int
    {
        if (!is_int($value) && !is_string($value)) {
            return 0;
        }

        $result = filter_var(
            $value,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        return $result === false ? 0 : $result;
    }
}
