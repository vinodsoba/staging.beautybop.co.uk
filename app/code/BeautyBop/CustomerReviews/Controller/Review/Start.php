<?php

declare(strict_types=1);

namespace BeautyBop\CustomerReviews\Controller\Review;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Escaper;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Asset\Repository;

class Start implements HttpGetActionInterface
{
    private RawFactory $rawFactory;
    private FormKey $formKey;
    private Escaper $escaper;
    private UrlInterface $urlBuilder;
    private Repository $assetRepository;

    public function __construct(
        RawFactory $rawFactory,
        FormKey $formKey,
        Escaper $escaper,
        UrlInterface $urlBuilder,
        Repository $assetRepository
    ) {
        $this->rawFactory = $rawFactory;
        $this->formKey = $formKey;
        $this->escaper = $escaper;
        $this->urlBuilder = $urlBuilder;
        $this->assetRepository = $assetRepository;
    }

    public function execute()
    {
        $result = $this->rawFactory->create();

        $formKey = $this->escaper->escapeHtmlAttr(
            $this->formKey->getFormKey()
        );

        $actionUrl = $this->escaper->escapeHtmlAttr(
            $this->urlBuilder->getUrl(
                'customerreviews/review/authorise',
                [
                    '_secure' => true,
                    '_nosid' => true
                ]
            )
        );

        $scriptUrl = $this->escaper->escapeHtmlAttr(
            $this->assetRepository->getUrl(
                'BeautyBop_CustomerReviews::js/authorise.js'
            )
        );

        $styleUrl = $this->escaper->escapeHtmlAttr(
            $this->assetRepository->getUrl(
                'BeautyBop_CustomerReviews::css/authorise.css'
            )
        );

        $logoUrl = $this->escaper->escapeHtmlAttr(
            $this->assetRepository->getUrl(
                'images/logo.png'
            )
        );

        $headers = [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' =>
                'no-store, no-cache, must-revalidate, private, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Content-Security-Policy' =>
                "default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self'; form-action 'self'; " .
                "base-uri 'none'; frame-ancestors 'none'"
        ];

        foreach ($headers as $name => $value) {
            $result->setHeader($name, $value, true);
        }

        $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Customer Reviews | BeautyBop</title>
    <link rel="stylesheet" href="{$styleUrl}">
</head>
<body>

    <main class="review-wrapper">

        <header class="review-brand">
            <img src="{$logoUrl}"
                 alt="BeautyBop"
                 width="594"
                 height="117"
                 class="review-logo">

            <p class="review-brand-label">
                Customer Reviews
            </p>
        </header>

        <section id="review-card" class="review-card">

            <div class="review-spinner"
                 aria-hidden="true"></div>

            <h1 id="review-heading">
                Opening your review invitation
            </h1>

            <p id="review-status"
               class="review-status"
               role="status">
                Please wait while we securely verify your invitation.
            </p>

        <form id="review-authorisation"
              method="post"
              action="{$actionUrl}"
              autocomplete="off">

            <input type="hidden"
                   name="form_key"
                   value="{$formKey}">

            <input type="hidden"
                   name="token"
                   id="review-token"
                   value="">

        </form>

        <noscript>
            <p class="review-help">
                Please enable JavaScript to open
                your secure review invitation.
            </p>
        </noscript>

            <p class="review-footer">
                Secure customer review. No login required.
            </p>

        </section>
    </main>

    <script src="{$scriptUrl}" defer></script>

</body>
</html>
HTML;

        $result->setContents($html);

        return $result;
    }
}
