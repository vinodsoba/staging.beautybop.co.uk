<?php

declare(strict_types=1);

namespace BeautyBop\CustomerReviews\Block;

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
        array $data = []
    ) {
        parent::__construct($context, $data);

        $this->reviewProducts = $reviewProducts;
        $this->reviewRatings = $reviewRatings;
        $this->productRepository = $productRepository;
        $this->imageHelper = $imageHelper;
        $this->storeManager = $storeManager;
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
