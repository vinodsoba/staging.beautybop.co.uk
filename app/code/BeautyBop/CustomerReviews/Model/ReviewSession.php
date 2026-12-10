<?php

declare(strict_types=1);

namespace BeautyBop\CustomerReviews\Model;

use Magento\Framework\App\ResourceConnection;

class ReviewSession
{
    private const SESSION_KEY = 'review_authorisation';
    private const SESSION_LIFETIME = 3600;

    private Session $session;
    private ReviewTokenValidator $validator;
    private Token $token;
    private ResourceConnection $resourceConnection;

    public function __construct(
        Session $session,
        ReviewTokenValidator $validator,
        Token $token,
        ResourceConnection $resourceConnection
    ) {
        $this->session = $session;
        $this->validator = $validator;
        $this->token = $token;
        $this->resourceConnection = $resourceConnection;
    }

    public function authorise(
        string $rawToken,
        int $storeId
    ): bool {
        $this->clear();

        $request = $this->validator->validate(
            $rawToken,
            $storeId
        );

        if ($request === null) {
            return false;
        }

        if (session_status() !== PHP_SESSION_ACTIVE) {
            return false;
        }

        $previousSessionId = session_id();

        $this->session->regenerateId();

        $currentSessionId = session_id();

        if (session_status() !== PHP_SESSION_ACTIVE ||
            $previousSessionId === '' ||
            $currentSessionId === '' ||
            $previousSessionId === $currentSessionId) {
            $this->clear();

            return false;
        }

        $this->session->setData(self::SESSION_KEY, [
            'request_id' => (int) $request['request_id'],
            'store_id' => $storeId,
            'token_fingerprint' => $this->token->hash($rawToken),
            'expires_at' => time() + self::SESSION_LIFETIME
        ]);

        return true;
    }

    public function getAuthorisedRequest(
        int $storeId,
        bool $forUpdate = false
    ): ?array {
        $authorisation = $this->session->getData(
            self::SESSION_KEY
        );

        if (!is_array($authorisation) ||
            empty($authorisation['request_id']) ||
            empty($authorisation['token_fingerprint']) ||
            (int) ($authorisation['store_id'] ?? 0) !== $storeId ||
            (int) ($authorisation['expires_at'] ?? 0) <= time()) {
            $this->clear();

            return null;
        }

        $connection = $this->resourceConnection->getConnection();

        if ($forUpdate && $connection->getTransactionLevel() < 1) {
            throw new \LogicException(
                'Review invitation locking requires an active transaction.'
            );
        }

        $table = $this->resourceConnection->getTableName(
            'beautybop_review_request'
        );

        $request = $connection->fetchRow(
            $connection->select()
                ->from($table)
                ->where(
                    'request_id = ?',
                    (int) $authorisation['request_id']
                )
                ->where('store_id = ?', $storeId)
                ->limit(1)
                ->forUpdate($forUpdate)
        );

        if (!$request ||
            (int) ($authorisation['expires_at'] ?? 0) <= time() ||
            $request['status'] !== ReviewRequest::STATUS_SENT ||
            empty($request['sent_at']) ||
            !empty($request['completed_at']) ||
            $request['expires_at'] <= gmdate('Y-m-d H:i:s') ||
            !hash_equals(
                $request['token_hash'],
                $authorisation['token_fingerprint']
            )) {
            $this->clear();

            return null;
        }

        unset($request['token_hash']);

        return $request;
    }

    public function clear(): void
    {
        $this->session->unsetData(self::SESSION_KEY);
    }
}
