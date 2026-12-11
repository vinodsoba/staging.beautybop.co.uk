<?php

declare(strict_types=1);

namespace BeautyBop\CustomerReviews\Controller\Review;

use BeautyBop\CustomerReviews\Model\ReviewCompletionSession;
use BeautyBop\CustomerReviews\Model\ReviewSession;
use BeautyBop\CustomerReviews\Model\ReviewSubmission;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class Submit implements HttpPostActionInterface
{
    public function __construct(
        private readonly Http $request,
        private readonly JsonFactory $jsonFactory,
        private readonly Validator $formKeyValidator,
        private readonly StoreManagerInterface $storeManager,
        private readonly ReviewSession $reviewSession,
        private readonly ReviewCompletionSession $reviewCompletionSession,
        private readonly ReviewSubmission $reviewSubmission,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute()
    {
        $postedFormKey = $this->request->getPostValue(
            'form_key'
        );

        // Explicit CSRF validation, including AJAX requests.
        if (
            !is_string($postedFormKey)
            || $postedFormKey === ''
            || $postedFormKey !==
                $this->request->getParam('form_key')
            || !$this->formKeyValidator->validate(
                $this->request
            )
        ) {
            return $this->respond(
                403,
                [
                    'success' => false,
                    'message' =>
                        'Your session could not be verified.'
                ]
            );
        }

        try {
            $storeId = (int) $this->storeManager
                ->getStore()
                ->getId();

            if (
                $storeId <= 0
                || $this->reviewSession
                    ->getAuthorisedRequest($storeId) === null
            ) {
                return $this->respond(
                    403,
                    [
                        'success' => false,
                        'message' =>
                            'Your review invitation is invalid or has expired.'
                    ]
                );
            }

            $post = $this->request->getPostValue();

            if (!is_array($post)) {
                return $this->respond(
                    400,
                    [
                        'success' => false,
                        'message' => 'Invalid review submission.'
                    ]
                );
            }

            // Only accept recognised review fields.
            $data = array_intersect_key(
                $post,
                array_flip([
                    'reviews',
                    'service',
                    'display_preference'
                ])
            );

            $submission = $this->reviewSubmission
                ->submit($data);

        } catch (LocalizedException $exception) {
            return $this->respond(
                422,
                [
                    'success' => false,
                    'message' =>
                        'Your feedback could not be submitted. Please check your review and invitation.'
                ]
            );

        } catch (\Throwable $exception) {
            // Do not log customer feedback or invitation tokens.
            $this->logger->error(
                'BeautyBop customer review submission failed.',
                [
                    'exception_type' => get_class($exception)
                ]
            );

            return $this->respond(
                500,
                [
                    'success' => false,
                    'message' =>
                        'We could not save your feedback at this time. Please try again later.'
                ]
            );
        }

        // The review transaction has already completed.
        $confirmationAvailable = false;
        $confirmationUrl = null;

        if ($submission['completed'] === true) {
            try {
                $confirmationAvailable = $this
                    ->reviewCompletionSession
                    ->authorise($storeId);

                if ($confirmationAvailable) {
                    $confirmationUrl = $this->storeManager
                        ->getStore()
                        ->getUrl(
                            'customerreviews/review/success',
                            [
                                '_secure' => true,
                                '_nosid' => true
                            ]
                        );
                }

                $this->reviewSession->clear();

            } catch (\Throwable $exception) {
                $this->logger->warning(
                    'BeautyBop review confirmation authorisation failed.',
                    [
                        'exception_type' => get_class($exception)
                    ]
                );
            }
        }

        return $this->respond(
            200,
            [
                'success' => true,
                'message' =>
                    'Thank you for sharing your feedback.',
                'product_reviews_saved' =>
                    $submission['product_reviews_saved'],
                'service_review_saved' =>
                    $submission['service_review_id'] !== null,
                'remaining_products' =>
                    $submission['remaining_products'],
                'completed' =>
                    $submission['completed'],
                'confirmation_available' =>
                    $confirmationAvailable && $confirmationUrl !== null,
                'confirmation_url' =>
                    $confirmationUrl
            ]
        );
    }

    private function respond(int $status, array $data)
    {
        $result = $this->jsonFactory->create();

        $result->setHttpResponseCode($status);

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

        return $result->setData($data);
    }
}
