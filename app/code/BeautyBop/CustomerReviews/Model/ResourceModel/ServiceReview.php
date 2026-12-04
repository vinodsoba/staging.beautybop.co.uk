<?php

declare(strict_types=1);

namespace BeautyBop\CustomerReviews\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class ServiceReview extends AbstractDb
{
    protected function _construct()
    {
        $this->_init(
            'beautybop_service_review',
            'service_review_id'
        );
    }
}
