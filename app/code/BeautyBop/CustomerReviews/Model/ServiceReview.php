<?php

declare(strict_types=1);

namespace BeautyBop\CustomerReviews\Model;

use Magento\Framework\Model\AbstractModel;

class ServiceReview extends AbstractModel
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    protected function _construct()
    {
        $this->_init(
            \BeautyBop\CustomerReviews\Model\ResourceModel\ServiceReview::class
        );
    }
}
