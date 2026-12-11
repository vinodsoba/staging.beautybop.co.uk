<?php

declare(strict_types=1);

namespace BeautyBop\CustomerReviews\Block;

use BeautyBop\CustomerReviews\Model\CustomerDisplayName;
use BeautyBop\CustomerReviews\Model\ReviewSession;
use BeautyBop\CustomerReviews\Model\ServiceReviewStatus;
use BeautyBop\CustomerReviews\Model\OrderEligibility;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use BeautyBop\CustomerReviews\Model\ReviewProducts;
use BeautyBop\CustomerReviews\Model\ReviewRatings;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Helper\Image;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\Element\Template;
use Magento\Store\Model\StoreManagerInterface;

class Review extends Template
{
    private ReviewProducts $reviewProducts;
    private ReviewRatings $reviewRatings;
    private ProductRepositoryInterface $productRepository;
    private Image $imageHelper;
    private StoreManagerInterface $storeManager;

    private ?array $products = null;
    private ?array $ratings = null;

    public function __construct(
        Template\Context $context,
        ReviewProducts $reviewProducts,
        ReviewRatings $reviewRatings,
        ProductRepositoryInterface $productRepository,
        Image $imageHelper,
        StoreManagerInterface $storeManager,
        private readonly ReviewSession $reviewSession,
        private readonly CustomerDisplayName $customerDisplayName,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly OrderEligibility $orderEligibility,
        private readonly ServiceReviewStatus $serviceReviewStatus,
        array $data = []
    ) {
        parent::__construct($context, $data);

        $this->reviewProducts = $reviewProducts;
        $this->reviewRatings = $reviewRatings;
        $this->productRepository = $productRepository;
        $this->imageHelper = $imageHelper;
        $this->storeManager = $storeManager;
    }

    public function getCustomerReviewDisplayName(): string
    {
        $anonymousName = CustomerDisplayName::ANONYMOUS_NAME;

        $storeId = (int) $this->storeManager
            ->getStore()
            ->getId();

        if ($storeId <= 0) {
            return $anonymousName;
        }

        $request = $this->reviewSession
            ->getAuthorisedRequest($storeId);

        if ($request === null) {
            return $anonymousName;
        }

        $orderId = (int) ($request['order_id'] ?? 0);

        if ($orderId <= 0) {
            return $anonymousName;
        }

        try {
            $order = $this->orderRepository->get($orderId);

            if (
                !$order instanceof Order
                || (int) $order->getStoreId() !== $storeId
                || !$this->orderEligibility->isEligible($order)
            ) {
                return $anonymousName;
            }

            return $this->customerDisplayName
                ->getDisplayName($order, false);

        } catch (NoSuchEntityException $exception) {
            return $anonymousName;
        }
    }

    public function getServiceReviewStatus(): string
    {
        return $this->serviceReviewStatus->getStatus();
    }

    public function getReviewRatings(): array
    {
        if ($this->ratings === null) {
            $this->ratings = $this->reviewRatings->getRatings();
        }

        return $this->ratings;
    }

    public function getReviewProducts(): array
    {
        if ($this->products !== null) {
            return $this->products;
        }

        $this->products = [];

        $storeId = (int) $this->storeManager
            ->getStore()
            ->getId();

        foreach ($this->reviewProducts->getProducts() as $item) {
            $item['image_url'] = $this->imageHelper
                ->getDefaultPlaceholderUrl('small_image');

            $item['catalogue_available'] = false;

            try {
                $product = $this->productRepository->getById(
                    (int) $item['product_id'],
                    false,
                    $storeId
                );

                $item['image_url'] = $this->imageHelper
                    ->init($product, 'category_page_grid')
                    ->resize(160, 160)
                    ->getUrl();

                $item['catalogue_available'] = true;

            } catch (NoSuchEntityException $exception) {
                // Retain the original purchased product name
                // and use the default placeholder image.
            }

            $this->products[] = $item;
        }

        return $this->products;
    }
}
