<?php

declare(strict_types=1);

namespace BeautyBop\CustomerReviews\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;

class ServiceReviewWriter
{
    public function __construct(
        private readonly ResourceConnection $resourceConnection
    ) {
    }

    public function save(
        int $requestId,
        array $data
    ): int {
        $connection = $this->resourceConnection->getConnection();

        if ($connection->getTransactionLevel() < 1) {
            throw new \LogicException(
                'Service reviews require an active transaction.'
            );
        }

        if ($requestId <= 0) {
            throw new LocalizedException(
                __('Invalid review invitation.')
            );
        }

        $table = $this->resourceConnection->getTableName(
            'beautybop_service_review'
        );

        $existingReview = $connection->fetchOne(
            $connection->select()
                ->from($table, ['service_review_id'])
                ->where('request_id = ?', $requestId)
                ->limit(1)
        );

        if ($existingReview) {
            throw new LocalizedException(
                __('You have already submitted your service review.')
            );
        }

        $ratings = [];

        foreach ([
            'overall_rating',
            'service_rating',
            'delivery_rating'
        ] as $field) {
            $value = $data[$field] ?? null;

            if (!is_int($value) || $value < 1 || $value > 5) {
                throw new LocalizedException(
                    __('Invalid service rating.')
                );
            }

            $ratings[$field] = $value;
        }

        $comment = $data['comment'] ?? '';

        if (
            !is_string($comment)
            || !mb_check_encoding($comment, 'UTF-8')
            || mb_strlen($comment, 'UTF-8') > 5000
        ) {
            throw new LocalizedException(
                __('Invalid service review comment.')
            );
        }

        $connection->insert($table, [
            'request_id' => $requestId,
            'overall_rating' => $ratings['overall_rating'],
            'service_rating' => $ratings['service_rating'],
            'delivery_rating' => $ratings['delivery_rating'],
            'comment' => $comment !== '' ? $comment : null,
            'status' => ServiceReview::STATUS_PENDING
        ]);

        $serviceReviewId = (int) $connection->lastInsertId(
            $table
        );

        if ($serviceReviewId <= 0) {
            throw new \RuntimeException(
                'Service review could not be saved.'
            );
        }

        return $serviceReviewId;
    }
}
