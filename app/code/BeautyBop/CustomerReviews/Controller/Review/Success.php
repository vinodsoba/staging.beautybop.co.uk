<?php

declare(strict_types=1);

namespace BeautyBop\CustomerReviews\Controller\Review;

use BeautyBop\CustomerReviews\Model\ReviewCompletionSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\View\Result\PageFactory;
use Magento\Store\Model\StoreManagerInterface;

class Success implements HttpGetActionInterface
{
    public function __construct(
        private readonly RawFactory $rawFactory,
        private readonly PageFactory $pageFactory,
        private readonly StoreManagerInterface $storeManager,
        private readonly ReviewCompletionSession $reviewCompletionSession
    ) {
    }

    public function execute()
    {
        $storeId = (int) $this->storeManager
            ->getStore()
            ->getId();

        if (!$this->reviewCompletionSession->isAuthorised($storeId)) {
            $result = $this->rawFactory->create();

            $result->setHttpResponseCode(403);

            $result->setHeader(
                'Content-Type',
                'text/plain; charset=UTF-8',
                true
            );

            $result->setContents(
                'Your review confirmation session is invalid or has expired.'
            );
        } else {
            $result = $this->pageFactory->create();
        }

        return $this->applySecurityHeaders($result);
    }

    private function applySecurityHeaders($result)
    {
        $headers = [
            'Cache-Control' =>
                'no-store, no-cache, must-revalidate, private, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
            'X-Content-Type-Options' => 'nosniff'
        ];

        foreach ($headers as $name => $value) {
            $result->setHeader($name, $value, true);
        }

        return $result;
    }
}
