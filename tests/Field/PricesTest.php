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

namespace Tobento\App\Crud\Test\Field;

use PHPUnit\Framework\TestCase;
use Stringable;
use Tobento\App\Crud\Action;
use Tobento\App\Crud\Action\ActionInterface;
use Tobento\App\Crud\Entity\Entity;
use Tobento\App\Crud\Field;
use Tobento\App\Crud\Field\FieldInterface;
use Tobento\App\Crud\Field\FieldsInterface;
use Tobento\App\Crud\Input\Input;
use Tobento\App\Crud\Test\Factory;

class PricesTest extends TestCase
{
    private function createAction(string $name, array $input = [], array $entity = []): ActionInterface
    {
        $action = match ($name) {
            'create' => new Action\Create(),
            'edit' => new Action\Edit(),
            'store' => new Action\Store(),
            default => new Action\Update(),
        };

        return $action->setInput(new Input($input))->setEntity(new Entity($entity));
    }

    private function rowFields(Field\Prices $prices, array $input = []): FieldsInterface
    {
        return $prices->getFields(action: $this->createAction(name: 'update', input: $input));
    }

    private function rowField(Field\Prices $prices, string $name, array $input = []): FieldInterface
    {
        $field = $this->rowFields(prices: $prices, input: $input)->get(name: $name);

        $this->assertInstanceOf(FieldInterface::class, $field);

        return $field;
    }

    private function textField(Field\Prices $prices, string $name, array $input = []): Field\Text
    {
        $field = $this->rowField(prices: $prices, name: $name, input: $input);

        $this->assertInstanceOf(Field\Text::class, $field);

        return $field;
    }

    private function infoText(FieldInterface $field): string
    {
        $text = $field->getInfoText(action: 'edit');

        return $text instanceof Stringable ? $text->__toString() : $text;
    }

    private function infoHtml(string $text): string
    {
        return '<p class="text-xxs mt-xs">'.$text.'</p>';
    }

    private function renderEdit(Field\Prices $prices, string $actionName = 'create', array $entity = []): string
    {
        $action = $this->createAction(name: $actionName, entity: $entity)->setFields(new Field\Fields($prices));
        $actionProcessor = Factory::createActionProcessor();
        $actionProcessor->processFields(action: $action);

        return $action->fields()->get(name: $prices->name())->render();
    }

    public function testThatImplementsInterfaces()
    {
        $prices = new Field\Prices(name: 'prices.regular', label: 'Price');

        $this->assertInstanceOf(FieldInterface::class, $prices);
        $this->assertInstanceOf(Field\Items::class, $prices);
    }

    public function testDefaultValues()
    {
        $prices = new Field\Prices(name: 'prices.regular', label: 'Price');
        $input = ['prices' => ['regular1' => ['gross' => '20']]];

        $this->assertSame('Add price', $prices->getAddText());
        $this->assertSame(
            ['prices.regular1.gross', 'prices.regular1.type'],
            $this->rowFields(prices: $prices, input: $input)->getNames()
        );

        $gross = $this->textField(prices: $prices, name: 'prices.regular1.gross', input: $input);
        $this->assertSame('incl. tax', $gross->getSuffix());
        $this->assertSame(['required|decimal|minNum:0'], $gross->getValidate());
        $this->assertSame(['step' => 'any', 'data-index' => '1'], $gross->getAttributes());
    }

    public function testConfigureMethodSetsTypeFromName()
    {
        $html = $this->renderEdit(new Field\Prices(name: 'prices.break', label: 'Price Breaks')->defaultItems(num: 1));
        $this->assertStringContainsString('name="prices[break1][type]"', $html);
        $this->assertStringContainsString('type="hidden" value="break"', $html);

        $html = $this->renderEdit(new Field\Prices(name: 'prices.special', label: 'Special Prices')->defaultItems(num: 1));
        $this->assertStringContainsString('name="prices[special1][type]"', $html);
        $this->assertStringContainsString('type="hidden" value="regular"', $html);
    }

    public function testTypeMethod()
    {
        $prices = new Field\Prices(name: 'prices.special', label: 'Special Prices')
            ->type('break')
            ->defaultItems(num: 1);

        $this->assertStringContainsString('type="hidden" value="break"', $this->renderEdit($prices));
    }

    public function testUsesGrossMethodWithGross()
    {
        $prices = new Field\Prices(name: 'prices.regular', label: 'Price')
            ->usesGross(usesGross: true, currency: 'CHF');
        $input = ['prices' => ['regular1' => ['gross' => '20']]];

        $gross = $this->textField(prices: $prices, name: 'prices.regular1.gross', input: $input);
        $this->assertSame('CHF incl. tax', $gross->getSuffix());
        $this->assertNull($this->rowFields(prices: $prices, input: $input)->get(name: 'prices.regular1.net'));
    }

    public function testUsesGrossMethodWithNet()
    {
        $prices = new Field\Prices(name: 'prices.regular', label: 'Price')
            ->usesGross(usesGross: false, currency: 'CHF');
        $input = ['prices' => ['regular1' => ['net' => '20']]];

        $net = $this->textField(prices: $prices, name: 'prices.regular1.net', input: $input);
        $this->assertSame('CHF excl. tax', $net->getSuffix());
        $this->assertNull($this->rowFields(prices: $prices, input: $input)->get(name: 'prices.regular1.gross'));
    }

    public function testPriceSuffixMethodSetsSuffixOfPriceAndDiscountPrice()
    {
        $prices = new Field\Prices(name: 'prices.regular', label: 'Price')
            ->usesGross(usesGross: true, currency: 'CHF')
            ->withDiscount()
            ->priceSuffix('CHF incl. VAT');
        $input = ['prices' => ['regular1' => ['gross' => '20']]];

        $this->assertSame('CHF incl. VAT', $this->textField(prices: $prices, name: 'prices.regular1.gross', input: $input)->getSuffix());
        $this->assertSame('CHF incl. VAT', $this->textField(prices: $prices, name: 'prices.regular1.discount_gross', input: $input)->getSuffix());
    }

    public function testPriceSuffixMethodWithEmptyStringSetsNoSuffix()
    {
        $prices = new Field\Prices(name: 'prices.regular', label: 'Price')
            ->usesGross(usesGross: true, currency: 'CHF')
            ->priceSuffix('');
        $input = ['prices' => ['regular1' => ['gross' => '20']]];

        $this->assertSame('', $this->textField(prices: $prices, name: 'prices.regular1.gross', input: $input)->getSuffix());
    }

    public function testPriceSuffixMethodWithNullUsesDefault()
    {
        $prices = new Field\Prices(name: 'prices.regular', label: 'Price')
            ->usesGross(usesGross: true, currency: 'CHF')
            ->priceSuffix('CHF incl. VAT')
            ->priceSuffix(null);
        $input = ['prices' => ['regular1' => ['gross' => '20']]];

        $this->assertSame('CHF incl. tax', $this->textField(prices: $prices, name: 'prices.regular1.gross', input: $input)->getSuffix());
    }

    public function testPriceSuffixMethodDefaultIsWithoutCurrencyIfWithCurrencies()
    {
        $prices = new Field\Prices(name: 'prices.special', label: 'Special Prices')
            ->usesGross(usesGross: true, currency: 'CHF')
            ->withCurrencies(options: ['CHF' => 'CHF', 'EUR' => 'EUR']);
        $input = ['prices' => ['special1' => ['gross' => '20']]];

        $this->assertSame('incl. tax', $this->textField(prices: $prices, name: 'prices.special1.gross', input: $input)->getSuffix());

        // a set suffix is used anyway:
        $prices->priceSuffix('CHF incl. VAT');
        $this->assertSame('CHF incl. VAT', $this->textField(prices: $prices, name: 'prices.special1.gross', input: $input)->getSuffix());
    }

    public function testSingleMethodRendersOneRowWithoutAddMoveAndDelete()
    {
        $html = $this->renderEdit(new Field\Prices(name: 'prices.regular', label: 'Price')->single());

        $this->assertStringContainsString('name="prices[regular1][gross]"', $html);
        $this->assertStringNotContainsString('prices[regular2]', $html);
        $this->assertStringNotContainsString('Add price', $html);
        $this->assertStringNotContainsString('data-items-action="delete"', $html);
    }

    public function testSingleMethodRendersLabelNotTranslatedAgainAndEscaped()
    {
        $html = $this->renderEdit(new Field\Prices(name: 'prices.regular', label: 'Price <b>"&')->single());

        $this->assertStringContainsString('<div class="mb-xs">Price &lt;b&gt;&quot;&amp;</div>', $html);
    }

    public function testPriceRequiredMethod()
    {
        $input = ['prices' => ['min1' => ['gross' => '']]];

        $prices = new Field\Prices(name: 'prices.min', label: 'Minimum Value')->priceRequired(false);
        $this->assertSame(['decimal|minNum:0'], $this->textField(prices: $prices, name: 'prices.min1.gross', input: $input)->getValidate());

        $prices->priceRequired(true);
        $this->assertSame(['required|decimal|minNum:0'], $this->textField(prices: $prices, name: 'prices.min1.gross', input: $input)->getValidate());
    }

    public function testWithTaxMethod()
    {
        $prices = new Field\Prices(name: 'prices.regular', label: 'Price')
            ->withTax(options: [1 => 'Standard', 2 => 'Reduced']);
        $input = ['prices' => ['regular1' => ['gross' => '20']]];

        $tax = $this->rowField(prices: $prices, name: 'prices.regular1.tax_id', input: $input);
        $this->assertInstanceOf(Field\Select::class, $tax);
        $this->assertSame([1 => 'Standard', 2 => 'Reduced'], $tax->getOptions());
        $this->assertSame(['', 'No Tax'], $tax->getEmptyOption());
        $this->assertSame($this->infoHtml('No Tax for amounts without tax.'), $this->infoText($tax));
    }

    public function testWithTaxFromMethodAddsHiddenTaxField()
    {
        $prices = new Field\Prices(name: 'prices.break', label: 'Price Breaks')
            ->withTaxFrom(name: 'prices.regular');
        $input = ['prices' => ['break1' => ['gross' => '18']]];

        $this->assertSame('hidden', $this->textField(prices: $prices, name: 'prices.break1.tax_id', input: $input)->getType());
    }

    public function testWithQuantityMethod()
    {
        $prices = new Field\Prices(name: 'prices.break', label: 'Price Breaks')->withQuantity(min: 2);
        $input = ['prices' => ['break1' => ['quantity' => '5', 'gross' => '18']]];

        $quantity = $this->textField(prices: $prices, name: 'prices.break1.quantity', input: $input);
        $this->assertSame('number', $quantity->getType());
        $this->assertSame(['required|digit|minNum:2'], $quantity->getValidate());
        $this->assertSame(['step' => '1', 'data-index' => '1'], $quantity->getAttributes());
    }

    public function testWithDiscountMethod()
    {
        $prices = new Field\Prices(name: 'prices.special', label: 'Special Prices')->withDiscount();
        $input = ['prices' => ['special1' => ['gross' => '20']]];

        $percentage = $this->textField(prices: $prices, name: 'prices.special1.percentage', input: $input);
        $this->assertSame(['decimal|minNum:0|maxNum:100'], $percentage->getValidate());
        $this->assertSame('%', $percentage->getSuffix());
        $this->assertSame($this->infoHtml('e.g. 20 for 20% off, empty for no discount.'), $this->infoText($percentage));

        $discount = $this->textField(prices: $prices, name: 'prices.special1.discount_gross', input: $input);
        $this->assertSame(['decimal|minNum:0'], $discount->getValidate());
        $this->assertSame(
            $this->infoHtml('The reduced price, e.g. 16 for a price of 20. If set, the discount in % is not used.'),
            $this->infoText($discount)
        );
    }

    public function testWithCurrenciesMethod()
    {
        $prices = new Field\Prices(name: 'prices.special', label: 'Special Prices')
            ->withCurrencies(options: ['CHF' => 'CHF', 'EUR' => 'EUR']);
        $input = ['prices' => ['special1' => ['gross' => '20']]];

        $currency = $this->rowField(prices: $prices, name: 'prices.special1.currency_key', input: $input);
        $this->assertInstanceOf(Field\Select::class, $currency);
        $this->assertSame(['CHF' => 'CHF', 'EUR' => 'EUR'], $currency->getOptions());
        $this->assertSame($this->infoHtml('Empty for the default currency.'), $this->infoText($currency));
    }

    public function testWithRolesMethod()
    {
        $prices = new Field\Prices(name: 'prices.special', label: 'Special Prices')
            ->withRoles(options: ['guest' => 'Guest', 'customer' => 'Customer']);
        $input = ['prices' => ['special1' => ['gross' => '20']]];

        $role = $this->rowField(prices: $prices, name: 'prices.special1.role_key', input: $input);
        $this->assertInstanceOf(Field\Select::class, $role);
        $this->assertSame(['guest' => 'Guest', 'customer' => 'Customer'], $role->getOptions());
        $this->assertSame($this->infoHtml('Empty for all user roles.'), $this->infoText($role));
    }

    public function testWithCountriesMethod()
    {
        $prices = new Field\Prices(name: 'prices.special', label: 'Special Prices')
            ->withCountries(options: ['CH' => 'Switzerland', 'DE' => 'Germany']);
        $input = ['prices' => ['special1' => ['gross' => '20']]];

        $country = $this->rowField(prices: $prices, name: 'prices.special1.country_key', input: $input);
        $this->assertInstanceOf(Field\Select::class, $country);
        $this->assertSame(['CH' => 'Switzerland', 'DE' => 'Germany'], $country->getOptions());
        $this->assertSame($this->infoHtml('Empty for all countries.'), $this->infoText($country));
    }

    public function testWithActiveMethod()
    {
        $prices = new Field\Prices(name: 'prices.special', label: 'Special Prices')->withActive();
        $input = ['prices' => ['special1' => ['gross' => '20']]];

        $active = $this->rowField(prices: $prices, name: 'prices.special1.active', input: $input);
        $this->assertInstanceOf(Field\Radios::class, $active);
        // the radios add the rule for their options:
        $this->assertSame('required', $active->getValidate()[0][0]);

        // first, so it is seen right away if the price is used:
        $this->assertSame('prices.special1.active', $this->rowFields(prices: $prices, input: $input)->getNames()[0]);
    }

    public function testWithDatesMethod()
    {
        $prices = new Field\Prices(name: 'prices.special', label: 'Special Prices')->withDates();
        $input = ['prices' => ['special1' => ['gross' => '20']]];

        // also adds active:
        $this->assertInstanceOf(Field\Radios::class, $this->rowField(prices: $prices, name: 'prices.special1.active', input: $input));

        $from = $this->textField(prices: $prices, name: 'prices.special1.from', input: $input);
        $this->assertSame('datetime-local', $from->getType());
        $this->assertSame(['date'], $from->getValidate());
        $this->assertSame($this->infoHtml('The price is used from this date, empty for no start.'), $this->infoText($from));

        $to = $this->textField(prices: $prices, name: 'prices.special1.to', input: $input);
        $this->assertSame('datetime-local', $to->getType());
        $this->assertSame(['date'], $to->getValidate());
        $this->assertSame($this->infoHtml('The price is used until this date, empty for no end.'), $this->infoText($to));
    }

    public function testWithPriorityMethod()
    {
        $prices = new Field\Prices(name: 'prices.special', label: 'Special Prices')->withPriority();
        $input = ['prices' => ['special1' => ['gross' => '20']]];

        $priority = $this->textField(prices: $prices, name: 'prices.special1.priority', input: $input);
        $this->assertSame(['int'], $priority->getValidate());
        $this->assertSame($this->infoHtml('Prices with a higher priority are used before cheaper ones.'), $this->infoText($priority));
    }

    public function testWithFieldMethodAddsFieldsToEachRow()
    {
        $prices = new Field\Prices(name: 'prices.special', label: 'Special Prices')
            ->withField(
                new Field\Text(name: 'meta.note', label: 'Note'),
                new Field\Text(name: 'meta.code', label: 'Code'),
            );
        $input = ['prices' => ['special1' => ['gross' => '20'], 'special2' => ['gross' => '18']]];

        $names = $this->rowFields(prices: $prices, input: $input)->getNames();
        $this->assertContains('prices.special1.meta.note', $names);
        $this->assertContains('prices.special1.meta.code', $names);
        $this->assertContains('prices.special2.meta.note', $names);
        $this->assertContains('prices.special2.meta.code', $names);
    }

    public function testGroupMethodSetsGroupOfRowFields()
    {
        $prices = new Field\Prices(name: 'prices.regular', label: 'Price')->group('Prices');
        $input = ['prices' => ['regular1' => ['gross' => '20']]];

        $this->assertSame('Prices', $prices->groupName());
        $this->assertSame('Prices', $this->rowField(prices: $prices, name: 'prices.regular1.gross', input: $input)->groupName());
    }

    public function testColumnNameMethod()
    {
        $this->assertSame('prices', new Field\Prices(name: 'prices.break', label: 'Price Breaks')->columnName());
        $this->assertSame('meta.prices', new Field\Prices(name: 'meta.prices.break', label: 'Price Breaks')->columnName());
        $this->assertSame('prices', new Field\Prices(name: 'prices', label: 'Prices')->columnName());
    }

    public function testKeyPrefixMethod()
    {
        $this->assertSame('break', new Field\Prices(name: 'prices.break', label: 'Price Breaks')->keyPrefix());
        $this->assertSame('break', new Field\Prices(name: 'meta.prices.break', label: 'Price Breaks')->keyPrefix());
        $this->assertSame('price', new Field\Prices(name: 'prices', label: 'Prices')->keyPrefix());
    }

    public function testCreatePriceFieldMethodCanBeOverridden()
    {
        $prices = new class(name: 'prices.regular', label: 'Price') extends Field\Prices {
            protected function createPriceField(string $amount, string $suffix): FieldInterface
            {
                return parent::createPriceField(amount: $amount, suffix: $suffix)
                    ->validate('required|decimal|minNum:1');
            }
        };
        $input = ['prices' => ['regular1' => ['gross' => '20']]];

        $this->assertSame(['required|decimal|minNum:1'], $this->textField(prices: $prices, name: 'prices.regular1.gross', input: $input)->getValidate());
    }

    public function testGetFieldsMethodUsesPostedRowsOfSectionOnUpdate()
    {
        $prices = new Field\Prices(name: 'prices.break', label: 'Price Breaks');
        $action = $this->createAction(
            name: 'update',
            input: ['prices' => [
                'regular1' => ['gross' => '20'],
                'break1' => ['gross' => '18'],
                'break3' => ['gross' => '16'],
            ]],
            entity: ['prices' => ['break2' => ['gross' => '17']]],
        );

        $this->assertSame(
            ['prices.break1.gross', 'prices.break1.type', 'prices.break3.gross', 'prices.break3.type'],
            $prices->getFields(action: $action)->getNames()
        );
    }

    public function testGetFieldsMethodIgnoresInvalidRows()
    {
        $prices = new Field\Prices(name: 'prices.break', label: 'Price Breaks');
        $action = $this->createAction(
            name: 'update',
            input: ['prices' => [
                'break' => [['gross' => '18']], // no number, e.g. the field name of validate()
                'breakX' => ['gross' => '18'],
                'break1' => [],
                'break2' => 'invalid',
                'xbreak3' => ['gross' => '18'],
                'break4' => ['gross' => '18'],
            ]],
        );

        $this->assertSame(['prices.break4.gross', 'prices.break4.type'], $prices->getFields(action: $action)->getNames());
    }

    public function testGetFieldsMethodUsesNoStoredRowsOnUpdate()
    {
        $prices = new Field\Prices(name: 'prices.break', label: 'Price Breaks');
        $action = $this->createAction(name: 'update', entity: ['prices' => ['break1' => ['gross' => '18']]]);

        $this->assertSame([], $prices->getFields(action: $action)->getNames());
    }

    public function testGetFieldsMethodUsesStoredRowsOnEdit()
    {
        $prices = new Field\Prices(name: 'prices.break', label: 'Price Breaks');
        $action = $this->createAction(name: 'edit', entity: ['prices' => [
            'regular1' => ['gross' => '20'],
            'break2' => ['gross' => '18'],
        ]]);

        $this->assertSame(['prices.break2.gross', 'prices.break2.type'], $prices->getFields(action: $action)->getNames());
    }

    public function testGetFieldsMethodUsesDefaultItemsOnCreateAndEditOnly()
    {
        $prices = new Field\Prices(name: 'prices.break', label: 'Price Breaks')->defaultItems(num: 2);
        $names = ['prices.break1.gross', 'prices.break1.type', 'prices.break2.gross', 'prices.break2.type'];

        $this->assertSame($names, $prices->getFields(action: $this->createAction(name: 'create'))->getNames());
        $this->assertSame($names, $prices->getFields(action: $this->createAction(name: 'edit'))->getNames());
        $this->assertSame([], $prices->getFields(action: $this->createAction(name: 'store'))->getNames());
        $this->assertSame([], $prices->getFields(action: $this->createAction(name: 'update'))->getNames());
    }

    public function testGetFieldsMethodSetsParentAndIndex()
    {
        $prices = new Field\Prices(name: 'prices.break', label: 'Price Breaks');
        $input = ['prices' => ['break1' => ['gross' => '18'], 'break5' => ['gross' => '16']]];

        $first = $this->rowField(prices: $prices, name: 'prices.break1.gross', input: $input);
        $second = $this->rowField(prices: $prices, name: 'prices.break5.gross', input: $input);

        $this->assertSame('prices.break', $first->parentField());
        $this->assertSame('1', $first->getAttributes()['data-index']);
        $this->assertSame('2', $second->getAttributes()['data-index']);
    }

    public function testGetFieldsMethodCallsOnCreateField()
    {
        $calls = [];

        $prices = new Field\Prices(name: 'prices.regular', label: 'Price')
            ->group('Prices')
            ->onCreateField(function (FieldInterface $field, int $index, array $rowInput) use (&$calls): FieldInterface {
                $calls[] = [$field->name(), $index, $rowInput];

                if ($field->name() === 'gross') {
                    return new Field\Text(name: 'gross', label: 'Custom Price')
                        ->validate('required|decimal|minNum:1');
                }

                return $field;
            });
        $input = ['prices' => ['regular1' => ['gross' => '20'], 'regular2' => ['gross' => '18']]];

        $gross = $this->textField(prices: $prices, name: 'prices.regular2.gross', input: $input);

        $this->assertSame([
            ['gross', 1, ['gross' => '20']],
            ['type', 1, ['gross' => '20']],
            ['gross', 2, ['gross' => '18']],
            ['type', 2, ['gross' => '18']],
        ], $calls);
        $this->assertSame('Custom Price', $gross->label());
        $this->assertSame(['required|decimal|minNum:1'], $gross->getValidate());
        $this->assertSame('prices.regular', $gross->parentField());
        $this->assertSame('Prices', $gross->groupName());
    }

    public function testProcessBeforeSaveMethodSetsRowsOfSectionUnderFieldName()
    {
        $prices = new Field\Prices(name: 'prices.break', label: 'Price Breaks');
        $input = new Input([
            'prices' => [
                'regular1' => ['gross' => '20'],
                'break2' => ['gross' => '18'],
                'break5' => ['gross' => '16'],
            ],
        ]);

        $prices->processBeforeSave(action: $this->createAction(name: 'update'), field: $prices, input: $input);

        $this->assertSame([['gross' => '18'], ['gross' => '16']], $input->get('prices.break'));
        $this->assertSame(['gross' => '20'], $input->get('prices.regular1'));
    }

    public function testProcessBeforeSaveMethodSetsEmptyRowsOnStoreWithoutColumn()
    {
        $prices = new Field\Prices(name: 'prices.break', label: 'Price Breaks');
        $input = new Input(['title' => 'foo']);

        $prices->processBeforeSave(action: $this->createAction(name: 'store'), field: $prices, input: $input);

        $this->assertSame([], $input->get('prices.break'));
    }

    public function testProcessBeforeSaveMethodSetsNothingOnUpdateWithoutColumn()
    {
        $prices = new Field\Prices(name: 'prices.break', label: 'Price Breaks');
        $input = new Input(['title' => 'foo']);

        $prices->processBeforeSave(action: $this->createAction(name: 'update'), field: $prices, input: $input);

        $this->assertSame(['title' => 'foo'], $input->all());
    }

    public function testProcessBeforeSaveMethodSetsTaxOfPostedFirstRowOfTaxFromSection()
    {
        $prices = new Field\Prices(name: 'prices.break', label: 'Price Breaks')->withTaxFrom(name: 'prices.regular');
        $input = new Input([
            'prices' => [
                'regular1' => ['tax_id' => '2', 'gross' => '20'],
                'break1' => ['tax_id' => '', 'gross' => '18'],
                'break2' => ['gross' => '16'],
            ],
        ]);
        $action = $this->createAction(name: 'update', entity: ['prices' => ['regular1' => ['tax_id' => '1']]]);

        $prices->processBeforeSave(action: $action, field: $prices, input: $input);

        $this->assertSame('2', $input->get('prices.break1.tax_id'));
        $this->assertSame('2', $input->get('prices.break2.tax_id'));
    }

    public function testProcessBeforeSaveMethodSetsTaxOfStoredFirstRowIfTaxFromSectionIsNotPosted()
    {
        $prices = new Field\Prices(name: 'prices.break', label: 'Price Breaks')->withTaxFrom(name: 'prices.regular');
        $input = new Input(['prices' => ['break1' => ['gross' => '18']]]);
        $action = $this->createAction(name: 'update', entity: ['prices' => ['regular1' => ['tax_id' => 1, 'gross' => '20']]]);

        $prices->processBeforeSave(action: $action, field: $prices, input: $input);

        $this->assertSame('1', $input->get('prices.break1.tax_id'));
    }

    public function testProcessBeforeSaveMethodSetsNoTaxIfTaxFromSectionHasNoRow()
    {
        $prices = new Field\Prices(name: 'prices.break', label: 'Price Breaks')->withTaxFrom(name: 'prices.regular');
        $input = new Input(['prices' => ['break1' => ['tax_id' => '3', 'gross' => '18']]]);

        $prices->processBeforeSave(action: $this->createAction(name: 'store'), field: $prices, input: $input);

        // never from the input:
        $this->assertSame('', $input->get('prices.break1.tax_id'));
    }
}