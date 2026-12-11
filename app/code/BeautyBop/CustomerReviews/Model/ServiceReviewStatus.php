<?php

declare(strict_types=1);

namespace BeautyBop\CustomerReviews\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Store\Model\StoreManagerInterface;

class ServiceReviewStatus
{
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly ReviewSession $reviewSession,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    public const STATUS_AVAILABLE = 'available';
    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_UNAVAILABLE = 'unavailable';

    public function canSubmit(): bool
    {
        return $this->getStatus() === self::STATUS_AVAILABLE;
    }

    public function getStatus(): string
    {
        $storeId = (int) $this->storeManager
            ->getStore()
            ->getId();

        if ($storeId <= 0) {
            return self::STATUS_UNAVAILABLE;
        }

        $request = $this->reviewSession
            ->getAuthorisedRequest($storeId);

        if ($request === null) {
            return self::STATUS_UNAVAILABLE;
        }

        $requestId = (int) ($request['request_id'] ?? 0);

        if ($requestId <= 0) {
            return self::STATUS_UNAVAILABLE;
        }

        $connection = $this->resourceConnection
            ->getConnection();

        $table = $this->resourceConnection
            ->getTableName('beautybop_service_review');

        $existingReview = $connection->fetchOne(
            $connection->select()
                ->from($table, ['service_review_id'])
                ->where('request_id = ?', $requestId)
                ->limit(1)
        );

        return $existingReview === false
            ? self::STATUS_AVAILABLE
            : self::STATUS_SUBMITTED;
    }
}
