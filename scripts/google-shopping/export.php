<?php

declare(strict_types=1);

use Magento\Framework\App\Bootstrap;
use Magento\Catalog\Helper\Data as CatalogHelper;
use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\InventorySalesApi\Api\IsProductSalableInterface;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Store\Model\StoreManagerInterface;

// Prevent multiple Google Shopping exports running simultaneously.
$lockFile = dirname(__DIR__, 2) . '/var/google-shopping-export.lock';

$lockHandle = fopen($lockFile, 'c');

if ($lockHandle === false) {
    fwrite(STDERR, "Unable to open Google Shopping export lock file.\n");
    exit(1);
}

if (!flock($lockHandle, LOCK_EX | LOCK_NB)) {
    fwrite(STDERR, "Another Google Shopping export is already running.\n");
    fclose($lockHandle);
    exit(1);
}

// The lock remains held until this PHP process exits.

require dirname(__DIR__, 2) . '/app/bootstrap.php';

$bootstrap = Bootstrap::create(BP, $_SERVER);
$objectManager = $bootstrap->getObjectManager();

try {
    // Set the Magento area for frontend product data.
    $appState = $objectManager->get(
        \Magento\Framework\App\State::class
    );

    $appState->setAreaCode('frontend');

    $storeManager = $objectManager->get(StoreManagerInterface::class);

    // Use the default store view for this initial test.
    $store = $storeManager->getDefaultStoreView();

    if (!$store) {
        throw new \RuntimeException('No default store view found.');
    }

    $storeManager->setCurrentStore($store->getId());

    $collectionFactory = $objectManager->get(CollectionFactory::class);

    $catalogHelper = $objectManager->get(CatalogHelper::class);
    $imageHelper = $objectManager->get(ImageHelper::class);

    $isProductSalable = $objectManager->get(
        IsProductSalableInterface::class
    );

    $stockResolver = $objectManager->get(
        \Magento\InventorySalesApi\Api\StockResolverInterface::class
    );

    $stock = $stockResolver->execute(
        \Magento\InventorySalesApi\Api\Data\SalesChannelInterface::TYPE_WEBSITE,
        $store->getWebsite()->getCode()
    );

    $stockId = (int) $stock->getStockId();

    $products = $collectionFactory->create();

    $products->setStoreId((int) $store->getId())
        ->addStoreFilter((int) $store->getId())
        ->addAttributeToSelect([
            'name',
            'sku',
            'price',
            'image',
            'description',
            'status',
            'visibility',
            'brand',
            'manufacturer',
            'gtin'
        ])
        ->addAttributeToFilter('status', Status::STATUS_ENABLED)
        ->addAttributeToFilter(
            'visibility',
            ['in' => [2, 3, 4]]
        )
        ->setPageSize(100)
        ->setCurPage(1);

    
    $totalProducts = (int) $products->getSize();

    echo "Total enabled products: {$totalProducts}\n";

    echo "Beauty Bop Google Shopping Feed Exporter\n";
    echo "Store: " . $store->getCode() . "\n\n";


    $productRepository = $objectManager->get(
    \Magento\Catalog\Api\ProductRepositoryInterface::class
    );

    // Load Magento's configured brand options once.
    $brandAttribute = $objectManager->get(
        \Magento\Eav\Model\Config::class
    )->getAttribute('catalog_product', 'brand');

    $knownBrands = [];

    foreach ($brandAttribute->getSource()->getAllOptions(false) as $option) {
        $label = trim((string) $option['label']);

        if ($label !== '') {
            $knownBrands[] = $label;
        }
    }

    // Prefer longer brand names to avoid partial matches.
    usort(
        $knownBrands,
        static fn($a, $b) => strlen($b) <=> strlen($a)
    );

    // Additional brands verified from product titles.
    // These are feed-only labels; Magento product records are unchanged.
    $additionalBrands = [
        '100bon' => '100BON',
        'Butter London' => 'Butter London',
        'Aveeno' => 'Aveeno',
        'Laura Mercier' => 'Laura Mercier',
        'By Terry' => 'By Terry',
        'Dermalogica' => 'Dermalogica',
        'Ren' => 'REN',
        'Yardley' => 'Yardley',
        'Disney' => 'Disney',
        'Jennifer Aniston' => 'Jennifer Aniston',
        'Wahl' => 'Wahl',
        'Nivea' => 'Nivea',
        'Cartier' => 'Cartier',
        'Gatineau' => 'Gatineau',
        'This Works' => 'This Works',
        'EOS' => 'eos',
        'Uriage' => 'Uriage',
        'Omorovicza' => 'Omorovicza',
        'Shiseido' => 'Shiseido',
        'Yankee Candle' => 'Yankee Candle',
        'Bioderma' => 'Bioderma',
        'Cacharel' => 'Cacharel',
        'Ahava' => 'AHAVA',
        'La Chinata' => 'La Chinata',
        'Lipcote' => 'Lipcote',
        'Pongo' => 'Pongo',
        'Ciaté' => 'Ciaté',
        'Q-KI' => 'Q-KI',
        'Jasper Conran' => 'Jasper Conran',
        'Blood Concept' => 'Blood Concept',
        'Afnan Perfumes' => 'Afnan',
        'By Kilian' => 'Kilian',
        'By Killian' => 'Kilian',
        'Ahmed Al Maghribi' => 'Ahmed Al Maghribi',
        'Victoria Secret' => "Victoria's Secret",
        'Philsophy' => 'Philosophy',
    ];

    $feedDirectory = BP . '/var/google-shopping';

    if (!is_dir($feedDirectory)) {
        if (!mkdir($feedDirectory, 0755, true) && !is_dir($feedDirectory)) {
            throw new \RuntimeException('Unable to create feed directory.');
        }
    }

    $feedFile = $feedDirectory . '/products.xml';
    $tempFile = $feedDirectory . '/products.xml.tmp';

    $xml = new \XMLWriter();

    if (!$xml->openUri($tempFile)) {
        throw new \RuntimeException('Unable to open temporary XML file.');
    }

    $xml->startDocument('1.0', 'UTF-8');

    $xml->startElement('rss');
    $xml->writeAttribute('version', '2.0');
    $xml->writeAttribute(
        'xmlns:g',
        'http://base.google.com/ns/1.0'
    );

    $xml->startElement('channel');
    $xml->writeElement('title', 'BeautyBop Products');
    $xml->writeElement(
        'link',
        $store->getBaseUrl()
    );
    $xml->writeElement(
        'description',
        'BeautyBop Google Shopping Product Feed'
    );

    $totalPages = (int) ceil($totalProducts / 100);

    for ($page = 1; $page <= $totalPages; $page++) {

        $products->clear();
        $products->setCurPage($page);

        echo "Processing batch {$page} of {$totalPages}\n";

        foreach ($products as $product) {

            $customerPrice = (float) $catalogHelper->getTaxPrice(
                $product,
                (float) $product->getFinalPrice(),
                true
            );

            if (!is_finite($customerPrice) || $customerPrice <= 0) {
                echo "Skipping {$product->getSku()}: invalid price\n";
                continue;
            }

            $productUrl = $product->getProductUrl();

            $imageFile = $product->getData('image');

            $imageUrl = '';

            if (
                !is_string($imageFile) ||
                trim($imageFile) === '' ||
                $imageFile === 'no_selection'
            ) {
                echo "Skipping {$product->getSku()}: missing image\n";
                continue;
            }

            if (
                !empty($imageFile) &&
                $imageFile !== 'no_selection'
            ) {
                $imageUrl = rtrim(
                    $store->getBaseUrl(
                        \Magento\Framework\UrlInterface::URL_TYPE_MEDIA
                    ),
                    '/'
                ) . '/catalog/product/' . ltrim($imageFile, '/');
            }

            if (trim($imageUrl) === '') {
                echo "Skipping {$product->getSku()}: no valid image URL\n";
                continue;
            }

            $inStock = $isProductSalable->execute(
                (string) $product->getSku(),
                $stockId
            );

            $availability = $inStock ? 'in_stock' : 'out_of_stock';

           // Retrieve the readable brand label safely.
            $brandValue = $product->getAttributeText('brand');

            if (is_array($brandValue)) {
                $brandValue = implode(', ', array_filter(
                    $brandValue,
                    static fn($value) => is_scalar($value) && trim((string) $value) !== ''
                ));
            }

            $brand = is_scalar($brandValue)
                ? trim((string) $brandValue)
                : '';

            if ($brand === '') {
                $manufacturerValue = $product->getAttributeText('manufacturer');

                if (is_array($manufacturerValue)) {
                    $manufacturerValue = implode(', ', array_filter(
                        $manufacturerValue,
                        static fn($value) => is_scalar($value) && trim((string) $value) !== ''
                    ));
                }

                $brand = is_scalar($manufacturerValue)
                    ? trim((string) $manufacturerValue)
                    : '';
            }

            // Detect missing brands from the product title.
            if ($brand === '') {
                $productName = trim((string) $product->getName());

                foreach ($knownBrands as $knownBrand) {
                    $pattern = '/^' . preg_quote($knownBrand, '/') . '(?=$|[\s\p{P}])/iu';

                    if (preg_match($pattern, $productName) === 1) {
                        $brand = $knownBrand;
                        break;
                    }
                }
            }


            // Fallback for verified brands not configured in Magento.
            if ($brand === '') {
                $productName = trim((string) $product->getName());

                // Match longer brand names first.
                $brandNames = array_keys($additionalBrands);

                usort(
                    $brandNames,
                    static fn($a, $b) => strlen($b) <=> strlen($a)
                );

                foreach ($brandNames as $brandName) {
                    $pattern = '/^' . preg_quote($brandName, '/') . '(?=$|[\s\p{P}])/iu';

                    if (preg_match($pattern, $productName) === 1) {
                        $brand = $additionalBrands[$brandName];
                        break;
                    }
                }
            }

            // Retrieve the GTIN directly from the product
            $gtin = trim((string) $product->getData('gtin'));

            // Use the default store's GTIN if the current value is invalid.
            if (!preg_match('/^\d{8,14}$/', $gtin)) {
                $defaultProduct = $productRepository->get(
                    (string) $product->getSku(),
                    false,
                    0,
                    true
                );

                $gtin = trim((string) $defaultProduct->getData('gtin'));
            }

            // Never export placeholder or invalid GTIN values.
            if (!preg_match('/^\d{8,14}$/', $gtin)) {
                $gtin = '';
            }


            $xml->startElement('item');

            $xml->writeElement('g:id', (string) $product->getSku());
            $xml->writeElement('title', (string) $product->getName());

            $description = trim(strip_tags(
                (string) $product->getData('description')
            ));

            $xml->writeElement(
                'description',
                $description !== '' ? $description : (string) $product->getName()
            );

            $xml->writeElement('link', $productUrl);
            $xml->writeElement('g:image_link', $imageUrl);

            $xml->writeElement(
                'g:price',
                number_format($customerPrice, 2, '.', '') . ' GBP'
            );

            $xml->writeElement('g:availability', $availability);
            $xml->writeElement('g:condition', 'new');

            if ($brand !== '') {
                $xml->writeElement('g:brand', $brand);
            }

            if ($gtin !== '') {
                $xml->writeElement('g:gtin', $gtin);
            }

            $xml->endElement(); // item

            echo "Brand: " . $brand . "\n";
            echo "GTIN: " . $gtin . "\n";

        

            echo "Availability: " . $availability . "\n";

            echo "SKU: " . $product->getSku() . "\n";
            echo "Name: " . $product->getName() . "\n";

            echo "Storefront Price: £"
                . number_format($customerPrice, 2)
                . "\n";

            echo "Product URL: " . $productUrl . "\n";
            echo "Image URL: " . $imageUrl . "\n";

            echo "-----------------------------\n";
        }

        // End of pagination batch
    }

    $xml->endElement(); // channel
    $xml->endElement(); // rss
    $xml->endDocument();

    $xml->flush();

    if (!is_file($tempFile) || filesize($tempFile) === 0) {
        throw new \RuntimeException('Generated XML file is empty.');
    }

    // Validate the completed XML before publishing.
    libxml_use_internal_errors(true);

    $reader = new \XMLReader();

    if (!$reader->open($tempFile, null, LIBXML_NONET)) {
        throw new \RuntimeException('Unable to open generated XML.');
    }

    try {
        while ($reader->read()) {
            // Parse the entire document to detect malformed XML.
        }
    } catch (\Throwable $e) {
        throw new \RuntimeException(
            'Generated XML validation failed: ' . $e->getMessage(),
            0,
            $e
        );
    } finally {
        $reader->close();
    }

    $errors = libxml_get_errors();
    libxml_clear_errors();

    if (!empty($errors)) {
        throw new \RuntimeException('Generated XML contains parsing errors.');
    }

    // Update the internal feed after successful XML validation.
    if (!rename($tempFile, $feedFile)) {
        throw new \RuntimeException('Unable to replace internal XML feed.');
    }

    // Publish a complete copy before replacing the public feed.
    $publicFile = BP . '/pub/google-shopping.xml';
    $publicTempFile = BP . '/pub/google-shopping.xml.tmp';

    if (!copy($feedFile, $publicTempFile)) {
        throw new \RuntimeException('Unable to create public feed temporary file.');
    }

    if (!rename($publicTempFile, $publicFile)) {
        throw new \RuntimeException('Unable to publish public XML feed.');
    }

    echo "Internal XML feed: {$feedFile}\n";
    echo "Public XML feed: {$publicFile}\n";

} catch (\Throwable $e) {
    // Remove incomplete temporary files after a failed export.
    if (isset($tempFile) && is_file($tempFile)) {
        @unlink($tempFile);
    }

    if (isset($publicTempFile) && is_file($publicTempFile)) {
        @unlink($publicTempFile);
    }

    fwrite(STDERR, "Export error: " . $e->getMessage() . "\n");
    exit(1);
}
