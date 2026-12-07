<?php

declare(strict_types=1);

namespace BeautyBop\CustomerReviews\Controller\Review;

use BeautyBop\CustomerReviews\Model\ReviewSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Result\PageFactory;
use Magento\Store\Model\StoreManagerInterface;

class Index implements HttpGetActionInterface
{
    private RequestInterface $request;
    private RawFactory $rawFactory;
    private PageFactory $pageFactory;
    private RedirectFactory $redirectFactory;
    private UrlInterface $urlBuilder;
    private StoreManagerInterface $storeManager;
    private ReviewSession $reviewSession;

    public function __construct(
        RequestInterface $request,
        RawFactory $rawFactory,
        PageFactory $pageFactory,
        RedirectFactory $redirectFactory,
        UrlInterface $urlBuilder,
        StoreManagerInterface $storeManager,
        ReviewSession $reviewSession
    ) {
        $this->request = $request;
        $this->rawFactory = $rawFactory;
        $this->pageFactory = $pageFactory;
        $this->redirectFactory = $redirectFactory;
        $this->urlBuilder = $urlBuilder;
        $this->storeManager = $storeManager;
        $this->reviewSession = $reviewSession;
    }

    public function execute()
    {
        $storeId = (int) $this->storeManager
            ->getStore()
            ->getId();

        $token = $this->request->getParam('token');

        if ($token !== null) {
            if (is_string($token)) {
                $this->reviewSession->authorise(
                    $token,
                    $storeId
                );
            } else {
                $this->reviewSession->clear();
            }

            $result = $this->redirectFactory->create();

            $result->setUrl(
                $this->urlBuilder->getUrl(
                    'customerreviews/review/index',
                    [
                        '_secure' => true,
                        '_nosid' => true
                    ]
                )
            );

            $result->setHttpResponseCode(303);

            return $this->applySecurityHeaders($result);
        }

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
