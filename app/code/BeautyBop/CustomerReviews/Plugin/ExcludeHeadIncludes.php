<?php

declare(strict_types=1);

namespace BeautyBop\CustomerReviews\Plugin;

use Magento\Framework\App\Request\Http;
use Magento\Framework\View\Page\Config;

class ExcludeHeadIncludes
{
    private Http $request;

    public function __construct(Http $request)
    {
        $this->request = $request;
    }

    public function afterGetIncludes(
        Config $subject,
        $result
    ) {
        if ($this->request->getRouteName() === 'customerreviews') {
            return '';
        }

        return $result;
    }
}
