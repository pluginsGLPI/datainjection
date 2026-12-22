<?php

/**
 * -------------------------------------------------------------------------
 * DataInjection plugin for GLPI
 * -------------------------------------------------------------------------
 *
 * LICENSE
 *
 * This file is part of DataInjection.
 *
 * DataInjection is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * DataInjection is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with DataInjection. If not, see <http://www.gnu.org/licenses/>.
 * -------------------------------------------------------------------------
 * @copyright Copyright (C) 2007-2023 by DataInjection plugin team.
 * @license   GPLv2 https://www.gnu.org/licenses/gpl-2.0.html
 * @link      https://github.com/pluginsGLPI/datainjection
 * -------------------------------------------------------------------------
 */

namespace GlpiPlugin\Datainjection\Tests;

use CommonDBTM;
use DBmysql;

/**
 * Create blocks and fields of the real Fields plugin in DbTestCase tests
 *
 * Fields classes are only referenced by name: this file is loaded even when the plugin is missing.
 * Fields creates a table per block: the test must run outside the DbTestCase transaction
 * and call tearDownFieldTest() in its tearDown().
 */
trait DatainjectionFieldTestTrait
{
    /** @var CommonDBTM[] */
    private array $created_containers = [];

    public function tearDownFieldTest(): void
    {
        //Deleting a block deletes its fields, display conditions and tables
        foreach ($this->created_containers as $container) {
            $container->delete($container->fields, true);
        }

        $this->created_containers = [];

        $this->refreshFields();
    }

    public function createFieldContainer(array $input): CommonDBTM
    {
        $container = $this->createItem('PluginFieldsContainer', $input, ['itemtypes']);
        $this->created_containers[] = $container;

        $this->refreshFields();

        return $container;
    }

    public function createField(array $input): CommonDBTM
    {
        $field = $this->createItem('PluginFieldsField', $input, ['allowed_values']);

        $this->refreshFields();

        return $field;
    }

    /**
     * Hide the block when the given search option of the item equals the value
     */
    public function createFieldHideCondition(CommonDBTM $container, string $itemtype, int $search_option, string $value): CommonDBTM
    {
        return $this->createItem('PluginFieldsContainerDisplayCondition', [
            'itemtype'                    => $itemtype,
            'plugin_fields_containers_id' => $container->getID(),
            'search_option'               => $search_option,
            'condition'                   => constant('PluginFieldsContainerDisplayCondition::SHOW_CONDITION_EQ'),
            'value'                       => $value,
            'is_visible'                  => 1,
        ]);
    }

    /**
     * Class Fields generates for the values of a block on an itemtype
     */
    public function getFieldContainerClass(CommonDBTM $container, string $itemtype): string
    {
        return call_user_func(['PluginFieldsContainer', 'getClassname'], $itemtype, $container->fields['name']);
    }

    //Fields declares the classes of its blocks on init, and alters the schema
    private function refreshFields(): void
    {
        if (function_exists('plugin_init_fields')) {
            plugin_init_fields();
        }

        /** @var DBmysql $DB */
        global $DB;
        $DB->clearSchemaCache();
    }
}
