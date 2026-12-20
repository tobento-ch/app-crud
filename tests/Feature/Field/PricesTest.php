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

namespace Tobento\App\Crud\Test\Feature\Field;

use Tobento\App\AppInterface;
use Tobento\App\Crud\AbstractCrudController;
use Tobento\App\Crud\Action;
use Tobento\App\Crud\Boot\Crud;
use Tobento\App\Crud\Field;
use Tobento\App\Crud\Test\Factory;
use Tobento\Service\Money\Currency\Currencies;
use Tobento\Service\Money\Currency\CurrenciesInterface;
use Tobento\Service\Money\Currency\Currency;
use Tobento\Service\Money\Price\PriceFactory;
use Tobento\Service\Money\Price\PriceFactoryInterface;
use Tobento\Service\Money\Price\PriceFormatter;
use Tobento\Service\Money\Price\PriceFormatterInterface;
use Tobento\Service\Money\Price\PricesFactory;
use Tobento\Service\Money\Price\PricesFactoryInterface;
use Tobento\Service\Money\Tax\TaxClass;
use Tobento\Service\Money\Tax\TaxClasses;
use Tobento\Service\Money\Tax\TaxClassesInterface;
use Tobento\Service\Repository\RepositoryInterface;
use Tobento\Service\Repository\Storage\Column;
use Tobento\Service\Storage\StorageInterface;

class PricesTest extends \Tobento\App\Crud\Test\Feature\TestCase
{
    use \Tobento\App\Testing\Database\RefreshDatabases;

    public function createApp(): AppInterface
    {
        $app = $this->createTmpApp(rootDir: __DIR__.'/../../..');
        $app->boot(Crud::class);

        $app->set(CurrenciesInterface::class, function(): CurrenciesInterface {
            return new Currencies(
                new Currency(key: 'CHF', name: 'Swiss Franc'),
                new Currency(key: 'EUR', name: 'Euro', symbol: '€'),
            );
        });

        $app->set(TaxClassesInterface::class, function(): TaxClassesInterface {
            return new TaxClasses(
                new TaxClass(id: 1, key: 'standard', name: 'Standard'),
                new TaxClass(id: 2, key: 'reduced', name: 'Reduced'),
            );
        });

        $app->set(PriceFactoryInterface::class, function(): PriceFactoryInterface {
            return new PriceFactory(defaultCurrencyKey: 'CHF');
        });

        $app->set(PricesFactoryInterface::class, function(PriceFactoryInterface $priceFactory): PricesFactoryInterface {
            return new PricesFactory(priceFactory: $priceFactory);
        });

        $app->set(PriceFormatterInterface::class, function(CurrenciesInterface $currencies): PriceFormatterInterface {
            return new PriceFormatter(currencies: $currencies);
        });

        return $app;
    }

    protected function createRepository(AppInterface $app): RepositoryInterface
    {
        return Factory::createStorageRepository(
            table: 'users',
            columns: [
                new Column\Id(),
                new Column\Json('prices'),
            ],
            storage: $app->get(StorageInterface::class)->new(),
        );
    }

    protected function createCrudController(AppInterface $app): AbstractCrudController
    {
        return $this->createController($app, fields: [
            new Field\Prices(name: 'prices.regular', label: 'Price')
                ->single()
                ->withTax(),
            new Field\Prices(name: 'prices.break', label: 'Price Breaks')
                ->withQuantity(2)
                ->withTaxFrom('prices.regular'),
        ]);
    }

    protected function createController(AppInterface $app, array $fields): AbstractCrudController
    {
        return Factory::createCrudController(
            repository: $this->createRepository($app),
            resourceName: $this->getCrudControllerResourceName(),
            fields: [
                new Field\Text('id'),
                ...$fields,
            ],
            actions: [
                new Action\Index(),
                new Action\Create(),
                new Action\Store(),
                new Action\Edit(),
                new Action\Update(),
                new Action\Delete(),
                new Action\Show(),
            ],
        );
    }

    protected function storedPrices(): mixed
    {
        return $this->getCrudRepository()->findById(1)?->get('prices');
    }

    public function testStoreAction()
    {
        $http = $this->fakeHttp();
        $http->request(method: 'POST', uri: $this->generateStoreUri())->body([
            'prices' => [
                'regular1' => ['tax_id' => '1', 'gross' => '20', 'type' => 'regular'],
                'break1' => ['quantity' => '10', 'gross' => '16', 'type' => 'break'],
            ],
        ]);

        $http->response()->assertStatus(302);

        $prices = $this->storedPrices();

        $this->assertSame('20', $prices['regular1']['gross'] ?? null);
        $this->assertSame('1', $prices['regular1']['tax_id'] ?? null);
        $this->assertSame('10', $prices['break1']['quantity'] ?? null);
        $this->assertSame('16', $prices['break1']['gross'] ?? null);
        $this->assertSame('break', $prices['break1']['type'] ?? null);
        // the helper keys of the sections are not stored:
        $this->assertFalse(isset($prices['regular']));
        $this->assertFalse(isset($prices['break']));
    }

    public function testStoreActionStoresTaxFromOtherSection()
    {
        $http = $this->fakeHttp();
        $http->request(method: 'POST', uri: $this->generateStoreUri())->body([
            'prices' => [
                'regular1' => ['tax_id' => '2', 'gross' => '20', 'type' => 'regular'],
                // never taken from the input:
                'break1' => ['quantity' => '10', 'tax_id' => '1', 'gross' => '16', 'type' => 'break'],
            ],
        ]);

        $http->response()->assertStatus(302);

        $this->assertSame('2', $this->storedPrices()['break1']['tax_id'] ?? null);
    }

    public function testUpdateActionReplacesRows()
    {
        $http = $this->fakeHttp();
        $http->request(method: 'PATCH', uri: $this->generateUpdateUri(id: 1))->body([
            'prices' => [
                'regular1' => ['tax_id' => '1', 'gross' => '25', 'type' => 'regular'],
                'break1' => ['quantity' => '10', 'gross' => '18', 'type' => 'break'],
            ],
        ]);

        $this->getSeedFactory(['prices' => [
            'regular1' => ['tax_id' => '1', 'gross' => '20', 'type' => 'regular'],
            'break1' => ['quantity' => '10', 'gross' => '16', 'type' => 'break'],
            'break2' => ['quantity' => '20', 'gross' => '14', 'type' => 'break'],
        ]])->times(1)->create();

        $http->response()->assertStatus(302)->assertLocation($this->generateIndexUri());

        $prices = $this->storedPrices();

        $this->assertSame('25', $prices['regular1']['gross'] ?? null);
        $this->assertSame('18', $prices['break1']['gross'] ?? null);
        $this->assertFalse(isset($prices['break2']));
    }

    public function testUpdateActionWithoutColumnKeepsRows()
    {
        // e.g. a form or a bulk edit of other fields:
        $this->withCrudController(function (AppInterface $app) {
            return Factory::createCrudController(
                repository: Factory::createStorageRepository(
                    table: 'users',
                    columns: [
                        new Column\Id(),
                        new Column\Text('title'),
                        new Column\Json('prices'),
                    ],
                    storage: $app->get(StorageInterface::class)->new(),
                ),
                resourceName: $this->getCrudControllerResourceName(),
                fields: [
                    new Field\Text('title'),
                    new Field\Prices(name: 'prices.regular', label: 'Price')
                        ->single()
                        ->withTax(),
                    new Field\Prices(name: 'prices.break', label: 'Price Breaks')
                        ->withQuantity(2)
                        ->withTaxFrom('prices.regular'),
                ],
                actions: [
                    new Action\Index(),
                    new Action\Edit(),
                    new Action\Update(),
                ],
            );
        });
        
        $storedPrices = [
            'regular1' => ['tax_id' => '1', 'gross' => '20', 'type' => 'regular'],
            'break1' => ['quantity' => '10', 'tax_id' => '1', 'gross' => '16', 'type' => 'break'],
        ];
        
        $http = $this->fakeHttp();
        $http->request(method: 'PATCH', uri: $this->generateUpdateUri(id: 1))->body([
            'title' => 'New title',
        ]);
        
        $this->getSeedFactory(['title' => 'Title', 'prices' => $storedPrices])->times(1)->create();
        
        $http->response()->assertStatus(302)->assertLocation($this->generateIndexUri());
        
        $entity = $this->getCrudRepository()->findById(1);
        
        $this->assertSame('New title', $entity?->get('title'));
        $this->assertSame($storedPrices, $entity?->get('prices'));
    }
    
    public function testUpdateActionIgnoresDeletedRows()
    {
        $http = $this->fakeHttp();
        $http->request(method: 'PATCH', uri: $this->generateUpdateUri(id: 1))->body([
            'prices' => [
                'regular1' => ['tax_id' => '1', 'gross' => '20', 'type' => 'regular'],
                // the delete marker of the items js:
                'break1' => '',
                'break2' => ['quantity' => '20', 'gross' => '14', 'type' => 'break'],
            ],
        ]);

        $this->getSeedFactory(['prices' => [
            'regular1' => ['tax_id' => '1', 'gross' => '20', 'type' => 'regular'],
            'break1' => ['quantity' => '10', 'gross' => '16', 'type' => 'break'],
            'break2' => ['quantity' => '20', 'gross' => '14', 'type' => 'break'],
        ]])->times(1)->create();

        $http->response()->assertStatus(302)->assertLocation($this->generateIndexUri());

        $prices = $this->storedPrices();

        $this->assertFalse(isset($prices['break1']));
        $this->assertSame('14', $prices['break2']['gross'] ?? null);
    }

    public function testUpdateActionStoresTaxFromStoredRow()
    {
        $http = $this->fakeHttp();
        $http->request(method: 'PATCH', uri: $this->generateUpdateUri(id: 1))->body([
            'prices' => [
                'break1' => ['quantity' => '10', 'gross' => '16', 'type' => 'break'],
            ],
        ]);

        $this->getSeedFactory(['prices' => [
            'regular1' => ['tax_id' => '2', 'gross' => '20', 'type' => 'regular'],
        ]])->times(1)->create();

        $http->response()->assertStatus(302)->assertLocation($this->generateIndexUri());

        $this->assertSame('2', $this->storedPrices()['break1']['tax_id'] ?? null);
    }

    public function testUpdateActionWithMaxItemsValidation()
    {
        $this->withCrudController(function (AppInterface $app) {
            return $this->createController($app, fields: [
                new Field\Prices(name: 'prices.break', label: 'Price Breaks')
                    ->withQuantity(2)
                    ->validate('maxItems:1'),
            ]);
        });

        $storedPrices = [
            'break1' => ['quantity' => '10', 'gross' => '16', 'type' => 'break'],
        ];

        $http = $this->fakeHttp();
        $http->previousUri($this->generateEditUri(id: 1));
        $http->request(method: 'PATCH', uri: $this->generateUpdateUri(id: 1))->body([
            'prices' => [
                'break1' => ['quantity' => '10', 'gross' => '16', 'type' => 'break'],
                'break2' => ['quantity' => '20', 'gross' => '14', 'type' => 'break'],
            ],
        ]);

        $this->getSeedFactory(['prices' => $storedPrices])->times(1)->create();

        $http->followRedirects()
            ->assertStatus(200)
            ->assertBodyContains('The Price Breaks must have at most 1 items.');

        $this->assertSame($storedPrices, $this->storedPrices());
    }

    public function testUpdateActionWithInvalidPrice()
    {
        $storedPrices = [
            'regular1' => ['tax_id' => '1', 'gross' => '20', 'type' => 'regular'],
        ];

        $http = $this->fakeHttp();
        $http->previousUri($this->generateEditUri(id: 1));
        $http->request(method: 'PATCH', uri: $this->generateUpdateUri(id: 1))->body([
            'prices' => [
                'regular1' => ['tax_id' => '1', 'gross' => 'foo', 'type' => 'regular'],
            ],
        ]);

        $this->getSeedFactory(['prices' => $storedPrices])->times(1)->create();

        $http->followRedirects()
            ->assertStatus(200)
            ->assertBodyContains('The Price must be decimal.');

        $this->assertSame($storedPrices, $this->storedPrices());
    }

    public function testUpdateActionWithNegativePrice()
    {
        $storedPrices = [
            'regular1' => ['tax_id' => '1', 'gross' => '20', 'type' => 'regular'],
        ];

        $http = $this->fakeHttp();
        $http->previousUri($this->generateEditUri(id: 1));
        $http->request(method: 'PATCH', uri: $this->generateUpdateUri(id: 1))->body([
            'prices' => [
                'regular1' => ['tax_id' => '1', 'gross' => '-5', 'type' => 'regular'],
            ],
        ]);

        $this->getSeedFactory(['prices' => $storedPrices])->times(1)->create();

        $http->followRedirects()->assertStatus(200);

        $this->assertSame($storedPrices, $this->storedPrices());
    }

    public function testUpdateActionWithRequiredPrice()
    {
        $storedPrices = [
            'regular1' => ['tax_id' => '1', 'gross' => '20', 'type' => 'regular'],
        ];

        $http = $this->fakeHttp();
        $http->previousUri($this->generateEditUri(id: 1));
        $http->request(method: 'PATCH', uri: $this->generateUpdateUri(id: 1))->body([
            'prices' => [
                'regular1' => ['tax_id' => '1', 'gross' => '', 'type' => 'regular'],
            ],
        ]);

        $this->getSeedFactory(['prices' => $storedPrices])->times(1)->create();

        $http->followRedirects()
            ->assertStatus(200)
            ->assertBodyContains('The Price is required.');

        $this->assertSame($storedPrices, $this->storedPrices());
    }

    public function testEditAction()
    {
        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateEditUri(id: 1));

        $this->getSeedFactory(['prices' => [
            'regular1' => ['tax_id' => '1', 'gross' => '20', 'type' => 'regular'],
            'break1' => ['quantity' => '10', 'gross' => '16', 'type' => 'break'],
        ]])->times(1)->create();

        $http->response()
            ->assertStatus(200)
            ->assertCrudFormFieldExists(field: 'prices.regular1.gross')
            ->assertCrudFormFieldExists(field: 'prices.regular1.tax_id')
            ->assertCrudFormFieldExists(field: 'prices.break1.quantity')
            ->assertCrudFormFieldExists(field: 'prices.break1.gross');
    }

    public function testCreateActionWithDefaultItems()
    {
        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateCreateUri());

        $http->response()
            ->assertStatus(200)
            ->assertCrudFormFieldExists(field: 'prices.regular1.gross');
    }

    public function testOnCreateFieldCallbackModifiesField()
    {
        $this->withCrudController(function (AppInterface $app) {
            return $this->createController($app, fields: [
                new Field\Prices(name: 'prices.break', label: 'Price Breaks')
                    ->withQuantity(2)
                    ->onCreateField(function(Field\FieldInterface $template, int $index, array $rowInput) {
                        $template->infoText('Price break row '.$index);
                        return $template;
                    }),
            ]);
        });

        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateEditUri(id: 1));

        $this->getSeedFactory(['prices' => [
            'break1' => ['quantity' => '10', 'gross' => '16', 'type' => 'break'],
        ]])->times(1)->create();

        $http->response()
            ->assertStatus(200)
            ->assertBodyContains('Price break row 1');
    }

    public function testIndexAction()
    {
        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateIndexUri());

        $this->getSeedFactory(['prices' => [
            'regular1' => ['tax_id' => '1', 'gross' => '20', 'type' => 'regular'],
            'break1' => ['quantity' => '10', 'gross' => '16', 'type' => 'break'],
        ]])->times(1)->create();

        $http->response()
            ->assertStatus(200)
            ->assertBodyContains('<span class="price-currency">CHF</span>&nbsp;<data class="price-number" value="20.00">20.00</data>')
            ->assertBodyContains('1 more prices');
    }

    public function testShowAction()
    {
        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateShowUri(id: 1));

        $this->getSeedFactory(['prices' => [
            'regular1' => ['tax_id' => '1', 'gross' => '20', 'type' => 'regular'],
            'break1' => ['quantity' => '10', 'gross' => '16', 'type' => 'break'],
        ]])->times(1)->create();

        $http->response()
            ->assertStatus(200)
            ->assertBodyContains('<data class="price-number" value="20.00">20.00</data>')
            ->assertBodyContains('<data class="price-number" value="16.00">16.00</data></span> <small>from 10 pieces</small>')
            // the default currency is not shown as info, as it is not set on the row:
            ->assertBodyNotContains('<small>CHF</small>');
    }

    public function testShowActionShowsInfoSetOnRow()
    {
        $this->withCrudController(function (AppInterface $app) {
            return $this->createController($app, fields: [
                new Field\Prices(name: 'prices.special', label: 'Special Prices')
                    ->withQuantity(1)
                    ->withDiscount()
                    ->withCurrencies()
                    ->withRoles(['guest' => 'Guest']),
            ]);
        });

        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateShowUri(id: 1));

        $this->getSeedFactory(['prices' => [
            'special1' => [
                'quantity' => '1',
                'gross' => '20',
                'discount_gross' => '15',
                'currency_key' => 'EUR',
                'role_key' => 'guest',
                'type' => 'regular',
            ],
        ]])->times(1)->create();

        $http->response()
            ->assertStatus(200)
            ->assertBodyContains('<span class="price-old"><span class="price-currency">€</span>')
            ->assertBodyContains('<data class="price-number" value="15.00">15.00</data></span> <small>EUR, guest</small>');
    }

    public function testShowActionWithPriceFormatter()
    {
        $this->withCrudController(function (AppInterface $app) {
            return $this->createController($app, fields: [
                new Field\Prices(name: 'prices.regular', label: 'Price')
                    ->single()
                    ->priceFormatter(function(): PriceFormatterInterface {
                        return new PriceFormatter(currencies: new Currencies(
                            new Currency(key: 'CHF', name: 'Swiss Franc', symbol: 'Fr.'),
                        ));
                    }),
            ]);
        });

        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateShowUri(id: 1));

        $this->getSeedFactory(['prices' => [
            'regular1' => ['gross' => '20', 'type' => 'regular'],
        ]])->times(1)->create();

        $http->response()
            ->assertStatus(200)
            ->assertBodyContains('<span class="price-currency">Fr.</span>&nbsp;<data class="price-number" value="20.00">20.00</data>');
    }
}