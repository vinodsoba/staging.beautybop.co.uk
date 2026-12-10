<?php

declare(strict_types=1);

namespace BeautyBop\CustomerReviews\Model;

use Magento\Review\Model\ResourceModel\Rating\CollectionFactory;
use Magento\Store\Model\StoreManagerInterface;

class ReviewRatings
{
    public const OVERALL_RATING_CODE = 'Overall Product Rating';

    public function __construct(
        private readonly CollectionFactory $ratingCollectionFactory,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    public function getRatings(): array
    {
        $storeId = (int) $this->storeManager
            ->getStore()
            ->getId();

        if ($storeId <= 0) {
            return [];
        }

        $collection = $this->ratingCollectionFactory
            ->create();

        $collection
            ->addEntityFilter('product')
            ->setStoreFilter($storeId)
            ->setActiveFilter(true)
            ->setPositionOrder()
            ->addRatingPerStoreName($storeId)
            ->load()
            ->addOptionToItems();

        $ratings = [];

        foreach ($collection as $rating) {
            $ratingId = (int) $rating->getId();

            if ($ratingId <= 0) {
                continue;
            }

            $options = [];

            foreach ($rating->getOptions() as $option) {
                $optionId = (int) $option->getId();
                $value = (int) $option->getValue();

                if (
                    $optionId <= 0
                    || $value < 1
                    || $value > 5
                ) {
                    continue;
                }

                $options[] = [
                    'option_id' => $optionId,
                    'value' => $value
                ];
            }

            usort(
                $options,
                static fn (array $a, array $b): int =>
                    $a['value'] <=> $b['value']
            );

            if (array_column($options, 'value') !== [1, 2, 3, 4, 5]) {
                continue;
            }

            $ratings[] = [
                'rating_id' => $ratingId,
                'label' => (string) (
                    $rating->getRatingCode()
                ),
                'required' => (
                    (string) $rating->getRatingCode()
                    === self::OVERALL_RATING_CODE
                ),
                'options' => $options
            ];
        }

        return $ratings;
    }
}
