<?php

declare(strict_types=1);

namespace BeautyBop\CustomerReviews\Controller\Review;

use BeautyBop\CustomerReviews\Model\ReviewSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\View\Result\PageFactory;
use Magento\Store\Model\StoreManagerInterface;

class Index implements HttpGetActionInterface
{
    private RawFactory $rawFactory;
    private PageFactory $pageFactory;
    private StoreManagerInterface $storeManager;
    private ReviewSession $reviewSession;

    public function __construct(
        RawFactory $rawFactory,
        PageFactory $pageFactory,
        StoreManagerInterface $storeManager,
        ReviewSession $reviewSession
    ) {
        $this->rawFactory = $rawFactory;
        $this->pageFactory = $pageFactory;
        $this->storeManager = $storeManager;
        $this->reviewSession = $reviewSession;
    }

    public function execute()
    {
        $storeId = (int) $this->storeManager
            ->getStore()
            ->getId();

        $authorisedRequest = $this->reviewSession
            ->getAuthorisedRequest($storeId);

        $result = $this->rawFactory->create();

        $result->setHeader(
            'Content-Type',
            'text/plain; charset=UTF-8',
            true
        );

        if ($authorisedRequest === null) {
            $result->setHttpResponseCode(403);

            $result->setContents(
                'Your review invitation is invalid or has expired.'
            );
        } else {
            $result = $this->pageFactory->create();
        }

        return $this->applySecurityHeaders($result);
    }

    private function applySecurityHeaders($result)
    {
        $result->setHeader(
            'Cache-Control',
            'no-store, no-cache, must-revalidate, private, max-age=0',
            true
        );

        $result->setHeader(
            'Pragma',
            'no-cache',
            true
        );

        $result->setHeader(
            'Expires',
            '0',
            true
        );

        $result->setHeader(
            'Referrer-Policy',
            'no-referrer',
            true
        );

        $result->setHeader(
            'X-Robots-Tag',
            'noindex, nofollow, noarchive',
            true
        );

        $result->setHeader(
            'X-Content-Type-Options',
            'nosniff',
            true
        );

        return $result;
    }
}
