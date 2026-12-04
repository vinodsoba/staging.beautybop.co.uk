<?php

declare(strict_types=1);

namespace BeautyBop\CustomerReviews\Model;

use Magento\Framework\Model\AbstractModel;

class ReviewRequest extends AbstractModel
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_SENT = 'sent';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_EXPIRED = 'expired';

    protected function _construct()
    {
        $this->_init(
            \BeautyBop\CustomerReviews\Model\ResourceModel\ReviewRequest::class
        );
    }
}
