<?php

/**
 * TOBENTO
 *
 * @copyright   Tobias Strub, TOBENTO
 * @license     MIT License, see LICENSE file distributed with this source code.
 * @author      Tobias Strub
 * @link        https://www.tobento.ch
 */

declare(strict_types=1);

namespace Tobento\App\Crud\Field\Formatter;

use Tobento\App\Crud\Field\FieldInterface;
use Tobento\Service\Money\Exception\PriceCreateException;
use Tobento\Service\Money\Price\PriceFactoryInterface;
use Tobento\Service\Money\Price\PriceFormatterInterface;
use Tobento\Service\Support\HtmlString;

/**
 * Formats a stored amount as price, e.g. a 'price' column on the index: CHF 20.00.
 * The amount is in the default currency, net or gross as the prices are entered.
 */
class Price
{
    /**
     * Create a new Price formatter.
     *
     * @param PriceFactoryInterface $priceFactory Creates the price, net or gross as the shop enters prices.
     * @param PriceFormatterInterface $priceFormatter Renders the price with its currency.
     */
    public function __construct(
        protected PriceFactoryInterface $priceFactory,
        protected PriceFormatterInterface $priceFormatter,
    ) {}

    /**
     * Returns the formatted price, empty if no or an invalid amount.
     *
     * @param mixed $value
     * @param FieldInterface $field
     * @return string|HtmlString
     */
    public function __invoke(mixed $value, FieldInterface $field): string|HtmlString
    {
        if ((!is_string($value) && !is_int($value) && !is_float($value)) || $value === '') {
            return '';
        }

        try {
            $price = $this->priceFactory->usesGross()
                ? $this->priceFactory->createPrice(gross: $value)
                : $this->priceFactory->createPrice(net: $value);
        } catch (PriceCreateException $e) {
            return '';
        }

        return new HtmlString($this->priceFormatter->price($price)->get()->render());
    }
}