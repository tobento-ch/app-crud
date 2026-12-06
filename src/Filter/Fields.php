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

namespace Tobento\App\Crud\Filter;

use Psr\Container\ContainerInterface;
use Tobento\App\Crud\Action\ActionInterface;
use Tobento\App\Crud\Action\Index;
use Tobento\App\Crud\Field\FieldInterface;
use Tobento\App\Crud\Field\FieldsInterface;
use Tobento\App\Crud\Field;
use Tobento\App\Crud\Input\InputInterface;
use Tobento\Service\Autowire\Autowire;
use Tobento\Service\Collection\Arr;
use Tobento\Service\HelperFunction\Functions;
use Tobento\Service\View\ViewInterface;

/**
 * Fields filter factory
 */
class Fields
{
    /**
     * @var string
     */
    protected string $group = 'field';
    
    /**
     * @var bool
     */
    protected bool $open = true;
    
    /**
     * @var null|FieldsInterface $fields
     */
    protected null|FieldsInterface $fields = null;
    
    /**
     * @var null|array<int, string>
     */
    protected null|array $only = null;
    
    /**
     * @var null|array<int, string>
     */
    protected null|array $except = null;
    
    /**
     * Create a new Fields.
     */
    final public function __construct()
    {
        //
    }
    
    /**
     * Sets the group.
     *
     * @param string $group
     * @return static $this
     */
    public function group(string $group): static
    {
        $this->group = $group;
        return $this;
    }
    
    /**
     * Sets if the filter is open.
     *
     * @param bool $open
     * @return static $this
     */
    public function open(bool $open = true): static
    {
        $this->open = $open;
        return $this;
    }

    /**
     * Sets the fields.
     *
     * @param FieldsInterface $fields
     * @return static $this
     */
    public function fields(FieldsInterface $fields): static
    {
        $this->fields = $fields;
        return $this;
    }
    
    /**
     * Returns the fields.
     *
     * @return FieldsInterface
     */
    public function getFields(): FieldsInterface
    {
        return $this->fields ?: new Field\Fields();
    }
    
    /**
     * Sets the field names to create filters only.
     *
     * @param string ...$name
     * @return static $this
     */
    public function only(string ...$name): static
    {
        $this->only = $name;
        return $this;
    }
    
    /**
     * Sets the field names to be excluded.
     *
     * @param string ...$name
     * @return static $this
     */
    public function except(string ...$name): static
    {
        $this->except = $name;
        return $this;
    }
    
    /**
     * Returns the created filters.
     *
     * @param null|ActionInterface $action
     * @return array<int, FilterInterface>
     */
    public function toFilters(null|ActionInterface $action = null): array
    {
        if (is_null($action)) {
            $action = new Index();
        }
        
        $fields = $this->getFields()->withParentFields($action);
        $fieldNames = $fields->getNames();
        
        if ($this->only !== null) {
            $fieldNames = array_keys(Arr::onlyPresent(array_flip($fieldNames), $this->only));
            $this->only = null;
        }

        if ($this->except !== null) {
            $fieldNames = array_flip(Arr::except(array_flip($fieldNames), $this->except));
            $this->except = null;
        }
        
        $filters = [];
        
        foreach($fieldNames as $name) {
            $field = $fields->get($name);
            
            if (is_null($field)) {
                continue;
            }
            
            if ($filter = $this->createFilterForField($field, action: $action)) {
                $filters[] = $filter;
            }
        }
        
        return $filters;
    }
    
    /**
     * Returns the created filter for the given field.
     *
     * @param FieldInterface $field
     * @param ActionInterface $action
     * @return null|FilterInterface
     * @psalm-suppress UndefinedInterfaceMethod
     */
    protected function createFilterForField(FieldInterface $field, ActionInterface $action): null|FilterInterface
    {
        $name = $field->name();
        $label = $field->label();

        if (
            ($field instanceof Field\Select && !$field->isMultipleSelection())
            || $field instanceof Field\Radios
        ) {
            $field = $this->resolveField(field: $field, action: $action);
            
            return new Select(name: 'field.'.$name, field: $this->dotToJsonSyntax($name))
                ->group($this->group)
                ->options($field->getOptions())
                ->comparison('=')
                ->attributes(['aria-label' => $label])
                ->open($this->open);
        }
        
        if (
            ($field instanceof Field\Select && $field->isMultipleSelection())
            || $field instanceof Field\Checkboxes
        ) {
            $field = $this->resolveField(field: $field, action: $action);
            
            return new Select(name: 'field.'.$name, field: $this->dotToJsonSyntax($name))
                ->group($this->group)
                ->options($field->getOptions())
                ->comparison('contains')
                ->attributes(['aria-label' => $label])
                ->open($this->open);
        }
        
        if ($field instanceof Field\SingleOptions) {
            return new Options(name: 'field.'.$name, field: $this->dotToJsonSyntax($name))
                ->group($this->group)
                ->repository($field->rawRepository())
                ->toOption(function(object $item, ViewInterface $view) use ($field): Field\Option {        
                    return $field->createOption(item: $item, view: $view, field: $field, action: 'index');
                })
                ->baseWhere($field->getBaseWhere())
                ->limit($field->getLimit())
                ->storeColumn($field->getStoreColumn())
                ->searchColumns(...$field->getSearchColumns())
                ->placeholder($field->getPlaceholder())
                ->comparison('=')
                ->open($this->open);
        }
        
        if ($field instanceof Field\Options) {
            return new Options(name: 'field.'.$name, field: $this->dotToJsonSyntax($name))
                ->group($this->group)
                ->repository($field->rawRepository())
                ->toOption(function(object $item, ViewInterface $view) use ($field): Field\Option {        
                    return $field->createOption(item: $item, view: $view, field: $field, action: 'index');
                })
                ->baseWhere($field->getBaseWhere())
                ->limit($field->getLimit())
                ->storeColumn($field->getStoreColumn())
                ->searchColumns(...$field->getSearchColumns())
                ->placeholder($field->getPlaceholder())
                ->comparison('contains')
                ->whereUsing($field->getFilterWhere())
                ->open($this->open);
        }
        
        if ($field instanceof Field\Text && $field->getType() === 'datetime-local') {
            return new Input(name: 'field.'.$name, field: $this->dotToJsonSyntax($name))
                ->group($this->group)
                ->type('search')
                ->comparison('like')
                ->attributes(['aria-label' => $label, 'placeholder' => sprintf('%s-04-25', date('Y'))])
                ->open($this->open);
        }
        
        return new Input(name: 'field.'.$name, field: $this->dotToJsonSyntax($name))
            ->group($this->group)
            ->type('search')
            ->comparison('like')
            ->attributes(['aria-label' => $label])
            ->open($this->open);
    }
    
    /**
     * Resolves field
     *
     * @param FieldInterface $field
     * @param ActionInterface $action
     * @return FieldInterface
     */
    protected function resolveField(FieldInterface $field, ActionInterface $action): FieldInterface
    {
        if (! Functions::has(ContainerInterface::class)) {
            return $field;
        }
        
        $autowire = new Autowire(Functions::get(ContainerInterface::class));
        
        foreach($field->getResolve() as $resolve) {
            if ($resolve->supportsAction($action->name())) {
                $resolve->resolved(
                    field: $field,
                    value: $autowire->call($resolve->callable(), ['action' => $action, 'field' => $field])
                );
            }
        }
        
        return $field;
    }

    /**
     * Converts dots to JSON syntax.
     *
     * @param string $string
     * @return string
     */
    public function dotToJsonSyntax(string $string): string
    {
        $parts = explode('.', $string);
        return implode('->', $parts);
    }
}