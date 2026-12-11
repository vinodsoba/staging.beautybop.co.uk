<?php

declare(strict_types=1);

namespace BeautyBop\CustomerReviews\Controller\Review;

use BeautyBop\CustomerReviews\Model\ReviewCompletionSession;
use BeautyBop\CustomerReviews\Model\ReviewSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;

class Authorise implements HttpPostActionInterface
{
    private Http $request;
    private RedirectFactory $redirectFactory;
    private RawFactory $rawFactory;
    private Validator $formKeyValidator;
    private UrlInterface $urlBuilder;
    private StoreManagerInterface $storeManager;
    private ReviewSession $reviewSession;
    private ReviewCompletionSession $reviewCompletionSession;

    public function __construct(
        Http $request,
        RedirectFactory $redirectFactory,
        RawFactory $rawFactory,
        Validator $formKeyValidator,
        UrlInterface $urlBuilder,
        StoreManagerInterface $storeManager,
        ReviewSession $reviewSession,
        ReviewCompletionSession $reviewCompletionSession
    ) {
        $this->request = $request;
        $this->redirectFactory = $redirectFactory;
        $this->rawFactory = $rawFactory;
        $this->formKeyValidator = $formKeyValidator;
        $this->urlBuilder = $urlBuilder;
        $this->storeManager = $storeManager;
        $this->reviewSession = $reviewSession;
        $this->reviewCompletionSession = $reviewCompletionSession;
    }

    public function execute()
    {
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

        $this->applySecurityHeaders($result);

        $postedFormKey = $this->request->getPostValue(
            'form_key'
        );

        if (
            !is_string($postedFormKey) ||
            $postedFormKey === '' ||
            $postedFormKey !== $this->request->getParam('form_key') ||
            !$this->formKeyValidator->validate($this->request)
        ) {
            return $this->forbidden();
        }

        $token = $this->request->getPostValue('token');

        if (!is_string($token)) {
            $this->reviewSession->clear();
            return $this->forbidden();
        }

        $storeId = (int) $this->storeManager
            ->getStore()
            ->getId();

        if (!$this->reviewSession->authorise(
            $token,
            $storeId
        )) {
            return $this->forbidden();
        }

        // A new valid invitation starts a fresh review journey.
        $this->reviewCompletionSession->clear();

        return $result;
    }

    private function forbidden()
    {
        $result = $this->rawFactory->create();

        $result->setHttpResponseCode(403);

        $result->setHeader(
            'Content-Type',
            'text/plain; charset=UTF-8',
            true
        );

        $result->setContents(
            'Your review invitation is invalid or has expired.'
        );

        $this->applySecurityHeaders($result);

        return $result;
    }

    private function applySecurityHeaders($result): void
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
    }
}
