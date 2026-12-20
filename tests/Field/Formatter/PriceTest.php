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

namespace Tobento\App\Crud\Test\Field\Formatter;

use PHPUnit\Framework\TestCase;
use Tobento\App\Crud\Field;
use Tobento\App\Crud\Field\Formatter\Price;
use Tobento\Service\Money\Currency\Currencies;
use Tobento\Service\Money\Currency\Currency;
use Tobento\Service\Money\Price\PriceFactory;
use Tobento\Service\Money\Price\PriceFormatter;
use Tobento\Service\Support\HtmlString;

class PriceTest extends TestCase
{
    protected function createPrice(bool $usesGross = true): Price
    {
        return new Price(
            priceFactory: new PriceFactory(defaultCurrencyKey: 'CHF', usesGross: $usesGross),
            priceFormatter: new PriceFormatter(currencies: new Currencies(
                new Currency(key: 'CHF', name: 'Swiss Franc'),
            )),
        );
    }

    public function testInvokeMethodReturnsFormattedPrice()
    {
        $price = $this->createPrice();
        $formatted = $price(value: '20', field: new Field\Text(name: 'price'));

        $this->assertInstanceOf(HtmlString::class, $formatted);
        $this->assertSame(
            '<span class="price-regular"><span class="price-currency">CHF</span>&nbsp;<data class="price-number" value="20.00">20.00</data></span>',
            (string)$formatted
        );
    }

    public function testInvokeMethodReturnsFormattedNetPrice()
    {
        $price = $this->createPrice(usesGross: false);

        $this->assertSame(
            '<span class="price-regular"><span class="price-currency">CHF</span>&nbsp;<data class="price-number" value="10.00">10.00</data></span>',
            (string)$price(value: '10', field: new Field\Text(name: 'price'))
        );
    }

    public function testInvokeMethodWithIntAndFloatValue()
    {
        $price = $this->createPrice();

        $this->assertSame(
            '<span class="price-regular"><span class="price-currency">CHF</span>&nbsp;<data class="price-number" value="20.00">20.00</data></span>',
            (string)$price(value: 20, field: new Field\Text(name: 'price'))
        );

        $this->assertSame(
            '<span class="price-regular"><span class="price-currency">CHF</span>&nbsp;<data class="price-number" value="7.50">7.50</data></span>',
            (string)$price(value: 7.5, field: new Field\Text(name: 'price'))
        );
    }

    public function testInvokeMethodReturnsEmptyStringIfInvalidValue()
    {
        $price = $this->createPrice();

        $this->assertSame('', $price(value: 'foo', field: new Field\Text(name: 'price')));
    }

    public function testInvokeMethodReturnsEmptyStringIfNoValue()
    {
        $price = $this->createPrice();

        $this->assertSame('', $price(value: '', field: new Field\Text(name: 'price')));
        $this->assertSame('', $price(value: null, field: new Field\Text(name: 'price')));
        $this->assertSame('', $price(value: ['20'], field: new Field\Text(name: 'price')));
    }
}