<?php

declare(strict_types=1);

namespace BeautyBop\CustomerReviews\Model;

class ReviewCompletionSession
{
    private const SESSION_KEY = 'review_completion';
    private const SESSION_LIFETIME = 1800;

    public function __construct(
        private readonly Session $session
    ) {
    }

    public function authorise(int $storeId): bool
    {
        $this->clear();

        if (
            $storeId <= 0 ||
            session_status() !== PHP_SESSION_ACTIVE
        ) {
            return false;
        }

        $this->session->setData(
            self::SESSION_KEY,
            [
                'store_id' => $storeId,
                'expires_at' =>
                    time() + self::SESSION_LIFETIME
            ]
        );

        return true;
    }

    public function isAuthorised(int $storeId): bool
    {
        $authorisation = $this->session->getData(
            self::SESSION_KEY
        );

        if (
            $storeId <= 0 ||
            session_status() !== PHP_SESSION_ACTIVE ||
            !is_array($authorisation) ||
            (int) ($authorisation['store_id'] ?? 0)
                !== $storeId ||
            (int) ($authorisation['expires_at'] ?? 0)
                <= time()
        ) {
            $this->clear();

            return false;
        }

        return true;
    }

    public function clear(): void
    {
        $this->session->unsetData(
            self::SESSION_KEY
        );
    }
}
