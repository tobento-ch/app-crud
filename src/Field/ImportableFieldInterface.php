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

/**
 * A field converting the value of an import file into its input, e.g. block data to create new blocks from.
 */
interface ImportableFieldInterface
{
    /**
     * Returns the input of the field for the imported value.
     * The field saves the input with its store and update processes as usual.
     *
     * @param mixed $value The value of the import file.
     * @param ActionInterface $action The store or update action.
     * @return mixed
     */
    public function importInput(mixed $value, ActionInterface $action): mixed;
}