<?php

declare(strict_types=1);

namespace BeautyBop\CustomerReviews\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;

class ReviewUrl
{
    private StoreManagerInterface $storeManager;
    private Token $token;

    public function __construct(
        StoreManagerInterface $storeManager,
        Token $token
    ) {
        $this->storeManager = $storeManager;
        $this->token = $token;
    }

    public function generate(
        string $rawToken,
        int $storeId
    ): string {
        if (!$this->token->isValidFormat($rawToken)) {
            throw new LocalizedException(
                __('Invalid review token.')
            );
        }

        if ($storeId <= 0) {
            throw new LocalizedException(
                __('Invalid review store.')
            );
        }

        $store = $this->storeManager->getStore($storeId);

        return $store->getUrl(
            'customerreviews/review/index',
            [
                '_secure' => true,
                '_nosid' => true,
                '_query' => [
                    'token' => $rawToken
                ]
            ]
        );
    }
}
