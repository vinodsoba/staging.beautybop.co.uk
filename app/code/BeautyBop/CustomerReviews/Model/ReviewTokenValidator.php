<?php

declare(strict_types=1);

namespace BeautyBop\CustomerReviews\Model;

use Magento\Framework\App\ResourceConnection;

class ReviewTokenValidator
{
    private ResourceConnection $resourceConnection;
    private Token $token;

    public function __construct(
        ResourceConnection $resourceConnection,
        Token $token
    ) {
        $this->resourceConnection = $resourceConnection;
        $this->token = $token;
    }

    public function validate(
        string $rawToken,
        int $storeId
    ): ?array {
        if (!$this->token->isValidFormat($rawToken) ||
            $storeId <= 0) {
            return null;
        }

        $connection = $this->resourceConnection->getConnection();

        $table = $this->resourceConnection->getTableName(
            'beautybop_review_request'
        );

        $request = $connection->fetchRow(
            $connection->select()
                ->from($table)
                ->where(
                    'token_hash = ?',
                    $this->token->hash($rawToken)
                )
                ->where('store_id = ?', $storeId)
                ->limit(1)
        );

        if (!$request) {
            return null;
        }

        if (!$this->token->verify(
            $rawToken,
            $request['token_hash']
        )) {
            return null;
        }

        if ($request['status'] !== ReviewRequest::STATUS_SENT ||
            empty($request['sent_at']) ||
            !empty($request['completed_at'])) {
            return null;
        }

        $now = new \DateTimeImmutable(
            'now',
            new \DateTimeZone('UTC')
        );

        $expiresAt = new \DateTimeImmutable(
            $request['expires_at'],
            new \DateTimeZone('UTC')
        );

        if ($expiresAt <= $now) {
            return null;
        }

        unset($request['token_hash']);

        return $request;
    }
}
