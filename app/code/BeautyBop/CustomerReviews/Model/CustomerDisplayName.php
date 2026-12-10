<?php

declare(strict_types=1);

namespace BeautyBop\CustomerReviews\Model;

use Magento\Sales\Model\Order;

class CustomerDisplayName
{
    public const ANONYMOUS_NAME = 'Verified Customer';

    public function getDisplayName(
        Order $order,
        bool $anonymous = true
    ): string {
        if ($anonymous) {
            return self::ANONYMOUS_NAME;
        }

        $firstName = $this->normaliseName(
            $order->getCustomerFirstname()
        );

        $lastName = $this->normaliseName(
            $order->getCustomerLastname()
        );

        // Guest orders may store names on the billing address.
        if ($firstName === '') {
            $billingAddress = $order->getBillingAddress();

            if ($billingAddress) {
                $firstName = $this->normaliseName(
                    $billingAddress->getFirstname()
                );

                $lastName = $this->normaliseName(
                    $billingAddress->getLastname()
                );
            }
        }

        if ($firstName === '') {
            return self::ANONYMOUS_NAME;
        }

        // Use only the first part of the given name.
        $parts = explode(' ', $firstName);
        $firstName = $parts[0];

        $firstName = mb_substr(
            $firstName,
            0,
            80,
            'UTF-8'
        );

        if ($lastName === '') {
            return $firstName;
        }

        $initial = mb_strtoupper(
            mb_substr($lastName, 0, 1, 'UTF-8'),
            'UTF-8'
        );

        return $firstName . ' ' . $initial . '.';
    }

    private function normaliseName(mixed $value): string
    {
        if (
            !is_string($value)
            || !mb_check_encoding($value, 'UTF-8')
        ) {
            return '';
        }

        if (
            preg_match(
                "/[^\p{L}\p{M}\p{Zs}'’\-]/u",
                $value
            ) !== 0
        ) {
            return '';
        }

        $value = preg_replace(
            '/\p{Zs}+/u',
            ' ',
            $value
        ) ?? '';

        $value = trim($value);

        if (preg_match('/\p{L}/u', $value) !== 1) {
            return '';
        }

        return $value;
    }
}
