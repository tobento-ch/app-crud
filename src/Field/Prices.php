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

namespace Tobento\App\Crud\Field;

use Tobento\App\Crud\Action\ActionInterface;
use Tobento\App\Crud\ActionProcessorInterface;
use Tobento\App\Crud\Entity\Entity;
use Tobento\App\Crud\Field;
use Tobento\App\Crud\Input\InputInterface;
use Tobento\Service\Acl\AclInterface;
use Tobento\Service\Money\Currency\CurrenciesInterface;
use Tobento\Service\Money\Exception\PriceCreateException;
use Tobento\Service\Money\Price\PriceFormatterInterface;
use Tobento\Service\Money\Price\PricesFactoryInterface;
use Tobento\Service\Money\Tax\TaxClassesInterface;
use Tobento\Service\Support\HtmlString;
use Tobento\Service\Support\Str;
use Tobento\Service\View\ViewInterface;
use function Tobento\App\Translation\trans;

/**
 * A section of prices, e.g. the price, price breaks or special prices.
 *
 * The name is the column and the key prefix: 'prices.break' stores its rows as prices[break1..n],
 * so all sections of a column end up in one flat list in service-money's format.
 *
 * new Field\Prices(name: 'prices.special', label: trans('Special Prices'))
 *     ->usesGross(true)
 *     ->withTax()
 *     ->withDiscount()
 *     ->withRoles()
 *     ->withDates()
 *     ->withPriority();
 */
class Prices extends Items
{
    /**
     * @var string
     */
    protected string $type = 'regular';

    /**
     * @var bool
     */
    protected bool $usesGross = true;

    /**
     * @var string
     */
    protected string $currency = '';

    /**
     * @var null|string
     */
    protected null|string $priceSuffix = null;

    /**
     * @var bool
     */
    protected bool $single = false;

    /**
     * @var bool
     */
    protected bool $priceRequired = true;

    /**
     * @var array<string, mixed> The enabled row fields with their settings.
     */
    protected array $with = [];

    /**
     * @var array<int, FieldInterface>
     */
    protected array $customFields = [];

    /**
     * @var null|callable
     */
    protected $priceFormatter = null;

    /**
     * Configures the field, called by the constructor.
     *
     * @return void
     */
    protected function configure(): void
    {
        $this->type = $this->keyPrefix() === 'break' ? 'break' : 'regular';

        $this->process('index', [$this, 'processIndexPrices']);
        $this->process('show', [$this, 'processShowPrices']);
        $this->process('store:before|update:before', [$this, 'processBeforeSave']);

        $this->addText(trans('Add price'));
        $this->configureRowFields();
    }

    /**
     * Set the price type of the rows: 'regular' or 'break' (default from the name: 'prices.break' is 'break').
     *
     * @param string $type
     * @return static $this
     */
    public function type(string $type): static
    {
        $this->type = $type;
        return $this->configureRowFields();
    }

    /**
     * Set if the prices are entered gross (with tax) or net, and the currency shown after the amounts.
     *
     * @param bool $usesGross
     * @param string $currency Such as 'CHF'.
     * @return static $this
     */
    public function usesGross(bool $usesGross = true, string $currency = ''): static
    {
        $this->usesGross = $usesGross;
        $this->currency = $currency;
        return $this->configureRowFields();
    }

    /**
     * Set the text after the amounts of the price and the discount price, empty for none.
     * Without, it is the currency of usesGross() and 'incl. tax' or 'excl. tax',
     * without the currency if withCurrencies() is used, as it is chosen per row.
     *
     * @param null|string $priceSuffix Such as 'CHF incl. VAT', used as given.
     * @return static $this
     */
    public function priceSuffix(null|string $priceSuffix): static
    {
        $this->priceSuffix = $priceSuffix;
        return $this->configureRowFields();
    }

    /**
     * Set if the section has exactly one row, e.g. the price, without add, move and delete.
     *
     * @param bool $single
     * @return static $this
     */
    public function single(bool $single = true): static
    {
        $this->single = $single;
        $this->defaultItems(num: 1);
        return $this;
    }

    /**
     * Set if the price is required, e.g. false for an optional single price such as a minimum value, empty for none.
     *
     * @param bool $required
     * @return static $this
     */
    public function priceRequired(bool $required = true): static
    {
        $this->priceRequired = $required;
        return $this->configureRowFields();
    }

    /**
     * Adds the tax class select. Rows without it have no tax, unless they get the tax class
     * of another section by withTaxFrom().
     *
     * @param null|iterable<array-key, string>|callable $options id => name, null for the tax classes from the container.
     * @return static $this
     */
    public function withTax(null|iterable|callable $options = null): static
    {
        $this->with['tax'] = $options ?? static function (TaxClassesInterface $taxClasses): array {
            $options = [];

            foreach ($taxClasses->active()->sortByPriority()->all() as $taxClass) {
                $options[$taxClass->id()] = $taxClass->name();
            }

            return $options;
        };

        return $this->configureRowFields();
    }

    /**
     * Stores the tax class of the first row of the specified section on the rows when saving, e.g. the price breaks
     * get the tax class of the price, as they have no tax class select. Set on the server, not taken from the input.
     *
     * @param string $name The section of the same column, e.g. 'prices.regular'.
     * @return static $this
     */
    public function withTaxFrom(string $name): static
    {
        $this->with['taxFrom'] = $name;
        return $this->configureRowFields();
    }

    /**
     * Adds the quantity, e.g. for price breaks, or from 1 for special prices (filled with 1).
     *
     * @param int $min The minimum quantity.
     * @return static $this
     */
    public function withQuantity(int $min = 2): static
    {
        $this->with['quantity'] = $min;
        return $this->configureRowFields();
    }

    /**
     * Adds the discount in percent and the discount price.
     *
     * @return static $this
     */
    public function withDiscount(): static
    {
        $this->with['discount'] = true;
        return $this->configureRowFields();
    }

    /**
     * Adds the currency select.
     *
     * @param null|iterable<array-key, string>|callable $options key => name, null for the currencies from the container.
     * @return static $this
     */
    public function withCurrencies(null|iterable|callable $options = null): static
    {
        $this->with['currency'] = $options ?? static function (CurrenciesInterface $currencies): array {
            $options = [];

            foreach ($currencies->all() as $currency) {
                $options[$currency->key()] = $currency->key();
            }

            return $options;
        };

        return $this->configureRowFields();
    }

    /**
     * Adds the user role select.
     *
     * @param null|iterable<array-key, string>|callable $options key => name, null for the roles of the acl.
     * @return static $this
     */
    public function withRoles(null|iterable|callable $options = null): static
    {
        $this->with['role'] = $options ?? static function (AclInterface $acl): array {
            $options = [];

            foreach ($acl->getRoles() as $role) {
                $options[$role->key()] = $role->name();
            }

            return $options;
        };

        return $this->configureRowFields();
    }

    /**
     * Adds the country select.
     *
     * @param iterable<array-key, string>|callable $options key => name, or a callable returning them (autowired).
     * @return static $this
     */
    public function withCountries(iterable|callable $options): static
    {
        $this->with['country'] = $options;
        return $this->configureRowFields();
    }

    /**
     * Adds active, e.g. to switch a price break off without deleting it.
     *
     * @return static $this
     */
    public function withActive(): static
    {
        $this->with['active'] = true;
        return $this->configureRowFields();
    }

    /**
     * Adds active, available from and available to.
     *
     * @return static $this
     */
    public function withDates(): static
    {
        $this->with['dates'] = true;
        return $this->configureRowFields();
    }

    /**
     * Adds the priority: prices with a higher priority are used before cheaper ones,
     * e.g. a special price for a role which is higher than the price.
     *
     * @return static $this
     */
    public function withPriority(): static
    {
        $this->with['priority'] = true;
        return $this->configureRowFields();
    }

    /**
     * Adds own fields to each row, stored with the price, e.g. 'meta.note'.
     *
     * @param FieldInterface ...$fields
     * @return static $this
     */
    public function withField(FieldInterface ...$fields): static
    {
        foreach ($fields as $field) {
            $this->customFields[] = $field;
        }

        return $this->configureRowFields();
    }

    /**
     * Set the price formatter for the index and show action, e.g. another currency format.
     * Without, the PriceFormatterInterface of the container is used.
     *
     * @param callable $formatter Returns a PriceFormatterInterface, autowired.
     * @return static $this
     */
    public function priceFormatter(callable $formatter): static
    {
        $this->priceFormatter = $formatter;
        return $this;
    }

    /**
     * Set the group, also for the row fields.
     *
     * @param string $name
     * @return static $this
     */
    public function group(string $name): static
    {
        parent::group($name);
        return $this->configureRowFields();
    }

    /**
     * Returns the column name, e.g. 'prices' for 'prices.break'.
     *
     * @return string
     */
    public function columnName(): string
    {
        $pos = strrpos($this->name(), '.');

        return $pos === false ? $this->name() : substr($this->name(), 0, $pos);
    }

    /**
     * Returns the key prefix of the rows, e.g. 'break' for 'prices.break'.
     *
     * @return string
     */
    public function keyPrefix(): string
    {
        $pos = strrpos($this->name(), '.');

        return $pos === false ? 'price' : substr($this->name(), $pos + 1);
    }

    /**
     * Defines the row fields from the settings.
     *
     * @return static $this
     */
    protected function configureRowFields(): static
    {
        $this->fields(...$this->createRowFields());
        return $this;
    }

    /**
     * Returns the row fields from the settings. Override it to change the fields or their order,
     * or override a create field method to change a single field.
     *
     * @return array<int, FieldInterface>
     */
    protected function createRowFields(): array
    {
        $amount = $this->usesGross ? 'gross' : 'net';
        $tax = $this->usesGross ? trans('incl. tax') : trans('excl. tax');

        // with currencies, the currency is chosen per row, so it is not shown after the amounts:
        $currency = isset($this->with['currency']) ? '' : $this->currency;

        $suffix = match (true) {
            is_null($this->priceSuffix) => trim($currency.' '.$tax),
            default => $this->priceSuffix,
        };
        $fields = [];

        // first, so it is seen right away if the price is used:
        if (isset($this->with['active']) || isset($this->with['dates'])) {
            $fields[] = $this->createActiveField();
        }

        if (isset($this->with['quantity']) && is_int($this->with['quantity'])) {
            $fields[] = $this->createQuantityField(min: $this->with['quantity']);
        }

        if (isset($this->with['tax'])) {
            $fields[] = $this->createTaxField(options: $this->with['tax']);
        } elseif (isset($this->with['taxFrom'])) {
            $fields[] = $this->createTaxFromField();
        }

        $fields[] = $this->createPriceField(amount: $amount, suffix: $suffix);

        if (isset($this->with['discount'])) {
            $fields[] = $this->createPercentageField();
            $fields[] = $this->createDiscountPriceField(amount: $amount, suffix: $suffix);
        }

        if (isset($this->with['currency'])) {
            $fields[] = $this->createCurrencyField(options: $this->with['currency']);
        }

        if (isset($this->with['role'])) {
            $fields[] = $this->createRoleField(options: $this->with['role']);
        }

        if (isset($this->with['country'])) {
            $fields[] = $this->createCountryField(options: $this->with['country']);
        }

        if (isset($this->with['dates'])) {
            $fields[] = $this->createFromField();
            $fields[] = $this->createToField();
        }

        if (isset($this->with['priority'])) {
            $fields[] = $this->createPriorityField();
        }

        foreach ($this->customFields as $field) {
            $fields[] = clone $field;
        }

        $fields[] = $this->createTypeField();

        return $fields;
    }

    /**
     * Returns the active field, new rows are active also when editing.
     *
     * @return FieldInterface
     */
    protected function createActiveField(): FieldInterface
    {
        return new Field\Radios(name: 'active', label: trans('Active'))
            ->options(['1' => trans('Yes'), '0' => trans('No')])
            ->selected(value: '1', action: null)
            ->validate('required')
            ->displayInline();
    }

    /**
     * Returns the quantity field.
     *
     * @param int $min The minimum quantity.
     * @return FieldInterface
     */
    protected function createQuantityField(int $min): FieldInterface
    {
        $field = new Field\Text(name: 'quantity', label: trans('From Quantity'))
            ->type('number')
            ->attributes(['step' => '1'])
            ->validate(sprintf('required|digit|minNum:%d', $min));

        // from 1, e.g. a special price, filled with 1 for new rows and rows stored without a quantity:
        if ($min === 1) {
            $field->defaultValue('1');
        }

        return $field;
    }

    /**
     * Returns the tax class field.
     *
     * @param mixed $options The options of withTax().
     * @return FieldInterface
     */
    protected function createTaxField(mixed $options): FieldInterface
    {
        return new Field\Select(name: 'tax_id', label: trans('Tax Class'))
            ->options($options)
            ->emptyOption(value: '', label: trans('No Tax'))
            ->infoText(trans('No Tax for amounts without tax.'));
    }

    /**
     * Returns the hidden tax class field of withTaxFrom(), its value is set when saving, never from the input.
     *
     * @return FieldInterface
     */
    protected function createTaxFromField(): FieldInterface
    {
        return new Field\Text(name: 'tax_id')
            ->type('hidden');
    }

    /**
     * Returns the price field.
     *
     * @param string $amount The name, 'gross' or 'net'.
     * @param string $suffix The text after the amount, such as 'CHF incl. tax'.
     * @return FieldInterface
     */
    protected function createPriceField(string $amount, string $suffix): FieldInterface
    {
        return new Field\Text(name: $amount, label: trans('Price'))
            ->type('number')
            ->attributes(['step' => 'any'])
            ->suffix($suffix)
            ->validate($this->priceRequired ? 'required|decimal|minNum:0' : 'decimal|minNum:0');
    }

    /**
     * Returns the discount in percent field.
     *
     * @return FieldInterface
     */
    protected function createPercentageField(): FieldInterface
    {
        return new Field\Text(name: 'percentage', label: trans('Discount in %'))
            ->type('number')
            ->attributes(['step' => 'any'])
            ->suffix('%')
            ->infoText(trans('e.g. 20 for 20% off, empty for no discount.'))
            ->validate('decimal|minNum:0|maxNum:100');
    }

    /**
     * Returns the discount price field.
     *
     * @param string $amount The price name, 'gross' or 'net'.
     * @param string $suffix The text after the amount, such as 'CHF incl. tax'.
     * @return FieldInterface
     */
    protected function createDiscountPriceField(string $amount, string $suffix): FieldInterface
    {
        return new Field\Text(name: 'discount_'.$amount, label: trans('Discount Price'))
            ->type('number')
            ->attributes(['step' => 'any'])
            ->suffix($suffix)
            ->infoText(trans('The reduced price, e.g. 16 for a price of 20. If set, the discount in % is not used.'))
            ->validate('decimal|minNum:0');
    }

    /**
     * Returns the currency field.
     *
     * @param mixed $options The options of withCurrencies().
     * @return FieldInterface
     */
    protected function createCurrencyField(mixed $options): FieldInterface
    {
        return new Field\Select(name: 'currency_key', label: trans('Currency'))
            ->options($options)
            ->emptyOption(value: '', label: '---')
            ->infoText(trans('Empty for the default currency.'));
    }

    /**
     * Returns the user role field.
     *
     * @param mixed $options The options of withRoles().
     * @return FieldInterface
     */
    protected function createRoleField(mixed $options): FieldInterface
    {
        return new Field\Select(name: 'role_key', label: trans('User Role'))
            ->options($options)
            ->emptyOption(value: '', label: '---')
            ->infoText(trans('Empty for all user roles.'));
    }

    /**
     * Returns the country field.
     *
     * @param mixed $options The options of withCountries().
     * @return FieldInterface
     */
    protected function createCountryField(mixed $options): FieldInterface
    {
        return new Field\Select(name: 'country_key', label: trans('Country'))
            ->options($options)
            ->emptyOption(value: '', label: '---')
            ->infoText(trans('Empty for all countries.'));
    }

    /**
     * Returns the available from field.
     *
     * @return FieldInterface
     */
    protected function createFromField(): FieldInterface
    {
        return new Field\Text(name: 'from', label: trans('Available From'))
            ->type('datetime-local')
            ->infoText(trans('The price is used from this date, empty for no start.'))
            ->validate('date');
    }

    /**
     * Returns the available to field.
     *
     * @return FieldInterface
     */
    protected function createToField(): FieldInterface
    {
        return new Field\Text(name: 'to', label: trans('Available To'))
            ->type('datetime-local')
            ->infoText(trans('The price is used until this date, empty for no end.'))
            ->validate('date');
    }

    /**
     * Returns the priority field.
     *
     * @return FieldInterface
     */
    protected function createPriorityField(): FieldInterface
    {
        return new Field\Text(name: 'priority', label: trans('Priority'))
            ->type('number')
            ->attributes(['step' => '1'])
            ->infoText(trans('Prices with a higher priority are used before cheaper ones.'))
            ->validate('int');
    }

    /**
     * Returns the hidden price type field.
     *
     * @return FieldInterface
     */
    protected function createTypeField(): FieldInterface
    {
        return new Field\Text(name: 'type')
            ->type('hidden')
            ->value($this->type);
    }

    /**
     * Returns the row fields of this section, named after the column and key, e.g. 'prices.break1.gross'.
     *
     * @param ActionInterface $action
     * @return FieldsInterface
     * @throws \LogicException If no fields are defined.
     */
    public function getFields(ActionInterface $action): FieldsInterface
    {
        if (is_null($this->fields)) {
            throw new \LogicException('You need to define the fields first!');
        }

        $keys = $this->rowKeys($action->getInput()->get($this->columnName()));

        if (empty($keys) && !in_array($action->name(), ['store', 'update'], true)) {
            $keys = $this->rowKeys($action->entity()->get($this->columnName()));
        }

        if (empty($keys) && $this->defaultItems && in_array($action->name(), ['create', 'edit'], true)) {
            $keys = array_map(fn (int $num): string => $this->keyPrefix().$num, range(1, $this->defaultItems));
        }

        $rows = $action->getInput()->get($this->columnName());
        $fields = [];
        $index = 1;

        foreach ($keys as $key) {
            $rowInput = is_array($rows) && is_array($rows[$key] ?? null) ? $rows[$key] : [];

            foreach ($this->fields as $field) {
                $field = clone $field;

                // dynamic override, see Items::onCreateField():
                if ($this->onCreateFieldCallback) {
                    $dynamic = call_user_func($this->onCreateFieldCallback, $field, $index, $rowInput);

                    if ($dynamic instanceof FieldInterface) {
                        $field = $dynamic;
                        $field->parent($this->name());
                        $field->group($this->groupName());
                    }
                }

                $field->rename($this->columnName().'.'.$key.'.'.$field->name());
                $field->attributes($field->getAttributes() + ['data-index' => sprintf('%d', $index)]);
                $fields[] = $field;
            }

            $index++;
        }

        return new Fields(...$fields);
    }

    /**
     * Returns the keys of this section's rows, e.g. ['break1', 'break2'].
     *
     * @param mixed $rows The stored or posted prices.
     * @return array<int, string>
     */
    protected function rowKeys(mixed $rows): array
    {
        if (!is_array($rows)) {
            return [];
        }

        $keys = [];

        foreach ($rows as $key => $row) {
            if (
                is_string($key)
                && is_array($row)
                && !empty($row)
                && preg_match('/^'.preg_quote($this->keyPrefix(), '/').'\d+$/', $key)
            ) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * Processes the edit action: renders the rows, with add, move and delete unless single.
     * A single price renders like a field: the info text above (below: false) before the price, the one below after it.
     *
     * @param ActionProcessorInterface $actionProcessor
     * @param ActionInterface $action
     * @param Items $field
     * @param ViewInterface $view
     * @return void
     * @throws \LogicException If no fields are defined.
     */
    public function processEdit(
        ActionProcessorInterface $actionProcessor,
        ActionInterface $action,
        Items $field,
        ViewInterface $view
    ): void {
        if ($field->isHidden()) {
            $field->html('');
            return;
        }

        if (is_null($this->fields)) {
            throw new \LogicException('You need to define the fields first!');
        }

        $items = [];

        foreach ($action->fields()->parent($field->name()) as $f) {
            $index = $f->getAttributes()['data-index'] ?? 1;
            $items[$index][] = $f;
        }

        if ($this->single) {
            $html = '<div data-field="'.Str::esc($field->name()).'">';

            if ($this->withoutLabel === false && $field->label()) {
                $html .= '<div class="mb-xs">'.Str::esc($field->label()).'</div>';
            }

            $html .= $view->esc($field->getInfoText(action: $action->name(), below: false));

            // each field has its own margin, the hidden ones take no space:
            foreach ($items[array_key_first($items) ?? 1] ?? [] as $f) {
                $html .= $f->render();
            }

            $html .= $view->esc($field->getInfoText(action: $action->name(), below: true));

            $field->html($html.'</div>');
            return;
        }

        // template fields:
        $fields = [];

        foreach ($this->fields as $tf) {
            $tf = clone $tf;
            $tf->rename($this->columnName().'.'.$this->keyPrefix().'{num}.'.$tf->name());
            $fields[] = $tf;
        }

        $action = clone $action;
        $action->setFields(new Fields(...$fields));
        $actionProcessor->processFields($action, new Entity());

        $field->html($view->render(
            view: 'crud/field/items',
            data: [
                'field' => $field,
                'entity' => $field->entity(),
                'actionName' => $action->name(),
                'templateFields' => $action->fields(),
                'items' => $items,
                'asCard' => $this->displayAsCard,
                'withoutLabel' => $this->withoutLabel,
            ],
        ));
    }

    /**
     * Processes the store and update action before the validation: the rows of this section are set under
     * the field name, so validate() works like for items, and the rows get the tax class of the first row
     * of the section set by withTaxFrom(), e.g. the price breaks the one of the price. Removed rows are
     * not posted, and the rows of other sections must stay.
     *
     * @param ActionInterface $action
     * @param FieldInterface $field
     * @param InputInterface $input
     * @return void
     */
    public function processBeforeSave(
        ActionInterface $action,
        FieldInterface $field,
        InputInterface $input,
    ): void {
        $rows = $input->get($this->columnName());

        // the rows of this section under the field name, so validate() works like for items,
        // e.g. 'required|minItems:1|maxItems:30'. Not stored, as only the row fields are storable.
        // Not on an update without the column, e.g. a bulk edit of other fields, as the stored rows stay:
        if ($action->getFieldActionType() === 'store' || $input->has($this->columnName())) {
            $sectionRows = [];

            foreach ($this->rowKeys($rows) as $key) {
                $sectionRows[] = $rows[$key];
            }

            $input->set($this->name(), $sectionRows);
        }

        $from = $this->with['taxFrom'] ?? null;

        if (!is_string($from)) {
            return;
        }

        // the posted tax class, e.g. changed in the same form, otherwise the stored one, empty for no tax:
        $taxId = $this->taxIdOf($from, $input->get($this->columnName()))
            ?? $this->taxIdOf($from, $action->entity()->get($this->columnName()))
            ?? '';

        foreach ($this->rowKeys($input->get($this->columnName())) as $key) {
            $input->set($this->columnName().'.'.$key.'.tax_id', $taxId);
        }
    }

    /**
     * Returns the tax class id of the first row of the section, null if the section has no row.
     *
     * @param string $name The section such as 'prices.regular'.
     * @param mixed $rows The posted or stored prices.
     * @return null|string The id, empty for no tax.
     */
    protected function taxIdOf(string $name, mixed $rows): null|string
    {
        if (!is_array($rows)) {
            return null;
        }

        $pos = strrpos($name, '.');
        $prefix = $pos === false ? $name : substr($name, $pos + 1);

        foreach ($rows as $key => $row) {
            if (is_string($key) && is_array($row) && preg_match('/^'.preg_quote($prefix, '/').'\d+$/', $key)) {
                $taxId = $row['tax_id'] ?? '';

                return is_string($taxId) || is_int($taxId) ? strval($taxId) : '';
            }
        }

        return null;
    }

    /**
     * Processes the index action: the price of the column and the number of other prices.
     *
     * @param FieldInterface $field
     * @param ActionProcessorInterface $actionProcessor
     * @param PricesFactoryInterface $pricesFactory
     * @param PriceFormatterInterface $priceFormatter
     * @return void
     */
    public function processIndexPrices(
        FieldInterface $field,
        ActionProcessorInterface $actionProcessor,
        PricesFactoryInterface $pricesFactory,
        PriceFormatterInterface $priceFormatter,
    ): void {
        $stored = $field->entity()->get($this->columnName(), []);

        if (!is_array($stored) || empty($stored)) {
            $field->html('-');
            return;
        }

        try {
            $prices = $pricesFactory->createPricesFromArray($stored);
        } catch (PriceCreateException $e) {
            $field->html(Str::esc(trans('Invalid prices')));
            return;
        }

        $price = $prices->find(quantity: 1, type: 'regular');

        if ($price->type() === 'fallback') {
            $field->html('-');
            return;
        }

        $html = $this->createPriceFormatter($actionProcessor, $priceFormatter)->price($price)->old()->get()->render();
        $more = count($prices->all()) - 1;

        if ($more > 0) {
            $html .= ' · '.Str::esc(trans(':num more prices', [':num' => $more]));
        }

        $field->html($html);
    }

    /**
     * Processes the show action: the prices of this section.
     *
     * @param FieldInterface $field
     * @param ViewInterface $view
     * @param ActionProcessorInterface $actionProcessor
     * @param PricesFactoryInterface $pricesFactory
     * @param PriceFormatterInterface $priceFormatter
     * @return void
     */
    public function processShowPrices(
        FieldInterface $field,
        ViewInterface $view,
        ActionProcessorInterface $actionProcessor,
        PricesFactoryInterface $pricesFactory,
        PriceFormatterInterface $priceFormatter,
    ): void {
        $stored = $field->entity()->get($this->columnName(), []);
        $formatter = $this->createPriceFormatter($actionProcessor, $priceFormatter);
        $lines = [];

        foreach ($this->rowKeys($stored) as $key) {
            try {
                $price = $pricesFactory->createPricesFromArray([$stored[$key]])->all()[0] ?? null;
            } catch (PriceCreateException $e) {
                $lines[] = Str::esc(trans('Invalid price'));
                continue;
            }

            if ($price === null) {
                continue;
            }

            $line = $formatter->price($price)->old()->get()->render();
            $info = [];

            if ($price->quantity() > 1) {
                $info[] = trans('from :num pieces', [':num' => $price->quantity()]);
            }

            // only what is set on the row, as the price gets the default currency if none:
            foreach (['currency_key', 'role_key', 'country_key'] as $name) {
                $value = $stored[$key][$name] ?? null;

                if (is_string($value) && $value !== '') {
                    $info[] = $value;
                }
            }

            if (!empty($info)) {
                $line .= ' <small>'.Str::esc(implode(', ', $info)).'</small>';
            }

            $lines[] = $line;
        }

        $field->html($view->render(
            view: 'crud/field/show/field',
            data: [
                'field' => $field,
                'entity' => $field->entity(),
                'renderLabel' => true,
                'text' => new HtmlString(empty($lines) ? '-' : implode('<br>', $lines)),
            ],
        ));
    }

    /**
     * Returns the price formatter set by priceFormatter(), otherwise the one of the container.
     *
     * @param ActionProcessorInterface $actionProcessor
     * @param PriceFormatterInterface $priceFormatter The formatter of the container.
     * @return PriceFormatterInterface
     */
    protected function createPriceFormatter(
        ActionProcessorInterface $actionProcessor,
        PriceFormatterInterface $priceFormatter,
    ): PriceFormatterInterface {
        if (is_null($this->priceFormatter)) {
            return $priceFormatter;
        }

        $formatter = $actionProcessor->call($this->priceFormatter);

        return $formatter instanceof PriceFormatterInterface ? $formatter : $priceFormatter;
    }
}