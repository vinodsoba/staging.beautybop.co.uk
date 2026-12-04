<?php

declare(strict_types=1);

namespace BeautyBop\CustomerReviews\Model;

use Magento\Framework\Model\AbstractModel;

class ReviewItem extends AbstractModel
{
    protected function _construct()
    {
        $this->_init(
            \BeautyBop\CustomerReviews\Model\ResourceModel\ReviewItem::class
        );
    }
}
