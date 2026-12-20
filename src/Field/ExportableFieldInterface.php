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
use Tobento\App\Crud\Entity\EntityInterface;

/**
 * A field providing its value for an export file, e.g. the values stored in a pivot table.
 */
interface ExportableFieldInterface
{
    /**
     * Returns the value of the entity for an export file, e.g. the ids of a pivot table.
     *
     * @param EntityInterface $entity
     * @param ActionInterface $action The action configuring the fields, e.g. the edit action.
     * @return mixed
     */
    public function exportValue(EntityInterface $entity, ActionInterface $action): mixed;
}