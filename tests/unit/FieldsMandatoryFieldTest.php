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

namespace GlpiPlugin\Datainjection\Tests\Unit;

use CommonDBTM;
use Computer;
use Entity;
use Glpi\Tests\DbTestCase;
use Glpi\Tests\GLPITestCase;
use GlpiPlugin\Datainjection\Tests\DatainjectionFieldTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Plugin;
use PluginDatainjectionCommonInjectionLib;
use PluginDatainjectionComputerInjection;

//Runs against the real Fields plugin: its mandatory fields are checked when the parent item is written
final class FieldsMandatoryFieldTest extends DbTestCase
{
    use DatainjectionFieldTestTrait;

    private string $computer_name;

    public function setUp(): void
    {
        if (!Plugin::isPluginLoaded('fields')) {
            $this->markTestSkipped('Requires the fields plugin');
        }

        //No transaction: Fields creates the tables of its blocks
        GLPITestCase::setUp();

        $this->login();

        $this->computer_name = 'Test_Computer_mandatory_' . random_int(1, PHP_INT_MAX);
    }

    public function tearDown(): void
    {
        if (!isset($this->computer_name)) {
            //skipped in setUp
            return;
        }

        $computer = new Computer();
        if ($computer->getFromDBByCrit(['name' => $this->computer_name])) {
            $computer->delete(['id' => $computer->getID()], true);
        }

        $this->tearDownFieldTest();

        GLPITestCase::tearDown();
    }

    /**
     * Create a block on computers with one mandatory field
     *
     * @return array{string, string, CommonDBTM} the container class, the key of the field value and the container
     */
    private function createMandatoryField(string $type, string $label = 'Subsidiary', string $container_type = 'dom'): array
    {
        $container = $this->createFieldContainer([
            'label'        => $label . ' ' . $type,
            'type'         => $container_type,
            'is_active'    => 1,
            'entities_id'  => 0,
            'is_recursive' => 1,
            'itemtypes'    => [Computer::class],
        ]);

        $field = $this->createField([
            'label'                       => 'Company',
            'type'                        => $type,
            'plugin_fields_containers_id' => $container->getID(),
            'ranking'                     => 1,
            'mandatory'                   => 1,
            'is_readonly'                 => 0,
            'is_active'                   => 1,
        ]);

        $key = $type === 'dropdown'
            ? 'plugin_fields_' . $field->fields['name'] . 'dropdowns_id'
            : $field->fields['name'];

        return [$this->getFieldContainerClass($container, Computer::class), $key, $container];
    }

    /**
     * Add an optional text field to the block
     *
     * @return string the key of the field value
     */
    private function addOptionalField(CommonDBTM $container): string
    {
        $field = $this->createField([
            'label'                       => 'Comment',
            'type'                        => 'text',
            'plugin_fields_containers_id' => $container->getID(),
            'ranking'                     => 2,
            'mandatory'                   => 0,
            'is_readonly'                 => 0,
            'is_active'                   => 1,
        ]);

        return $field->fields['name'];
    }

    private function inject(string $container_class, string $key, string $value, bool $overwrite = true): array
    {
        $entities_id = getItemByTypeName(Entity::class, '_test_root_entity', true);

        $lib = new PluginDatainjectionCommonInjectionLib(
            new PluginDatainjectionComputerInjection(),
            [
                Computer::class  => ['name' => $this->computer_name, 'entities_id' => $entities_id],
                $container_class => [$key => $value],
            ],
            [
                'rights' => [
                    'can_add'                   => true,
                    'can_update'                => true,
                    'add_dropdown'              => true,
                    'overwrite_notempty_fields' => $overwrite,
                ],
                'mandatory_fields' => [Computer::class => ['name' => true]],
                'entities_id'      => $entities_id,
            ],
        );
        //Fields skips its mandatory check on command line, an import is run from the web interface
        $GLOBALS['GLPI_IS_COMMAND_LINE'] = false;
        try {
            $lib->processAddOrUpdate();
        } finally {
            unset($GLOBALS['GLPI_IS_COMMAND_LINE']);
        }

        return $lib->getInjectionResults();
    }

    public static function fieldTypeProvider(): iterable
    {
        yield 'text'     => ['text'];
        yield 'dropdown' => ['dropdown'];
    }

    #[DataProvider('fieldTypeProvider')]
    public function testItemIsInjectedWithMappedMandatoryField(string $type): void
    {
        [$container_class, $key] = $this->createMandatoryField($type);
        $results = $this->inject($container_class, $key, 'ACME');

        $this->assertSame(PluginDatainjectionCommonInjectionLib::SUCCESS, $results['status']);
        $this->assertGreaterThan(0, $results[Computer::class] ?? 0);
        $container_item = getItemForItemtype($container_class);
        $this->assertTrue($container_item->getFromDBByCrit([
            'itemtype' => Computer::class,
            'items_id' => $results[Computer::class],
        ]));
        $this->assertNotEmpty($container_item->fields[$key]);

        //Updating the item keeps working, with a new value
        $results = $this->inject($container_class, $key, 'ACME 2');

        $this->assertSame(PluginDatainjectionCommonInjectionLib::IMPORT_UPDATE, $results['type']);
        $this->assertSame(PluginDatainjectionCommonInjectionLib::SUCCESS, $results['status']);
    }

    public function testItemIsRejectedWhenMandatoryFieldIsEmpty(): void
    {
        [$container_class, $key] = $this->createMandatoryField('text');
        $results = $this->inject($container_class, $key, PluginDatainjectionCommonInjectionLib::EMPTY_VALUE);

        $this->assertNotSame(PluginDatainjectionCommonInjectionLib::SUCCESS, $results['status']);
        $this->assertSame(0, countElementsInTable(Computer::getTable(), ['name' => $this->computer_name]));
        $this->hasSessionMessages(ERROR, [
            'Some mandatory fields are empty : Company',
            'The form or source creating this item does not provide the mandatory fields above: map them to it, or make them optional.',
        ]);
    }

    public function testStoredValueIsKeptOnUpdateWithoutOverwrite(): void
    {
        [$container_class, $key] = $this->createMandatoryField('text', 'Kept');
        $this->inject($container_class, $key, 'ACME');

        $results = $this->inject($container_class, $key, 'Other', false);

        $this->assertSame(PluginDatainjectionCommonInjectionLib::IMPORT_UPDATE, $results['type']);
        $container_item = getItemForItemtype($container_class);
        $this->assertTrue($container_item->getFromDBByCrit([
            'itemtype' => Computer::class,
            'items_id' => $results[Computer::class],
        ]));
        $this->assertSame('ACME', $container_item->fields[$key]);
    }

    public function testTabBlockMandatoryFieldIsNotCheckedOnCreation(): void
    {
        //Fields does not check the mandatory fields of a tab block when the item is created
        [$container_class, , $container] = $this->createMandatoryField('text', 'Tab', 'tab');
        $results = $this->inject($container_class, $this->addOptionalField($container), 'Note');

        $this->assertSame(PluginDatainjectionCommonInjectionLib::SUCCESS, $results['status']);
        $this->assertGreaterThan(0, $results[Computer::class] ?? 0);
    }

    public function testHiddenBlockMandatoryFieldIsNotChecked(): void
    {
        [$container_class, , $container] = $this->createMandatoryField('text', 'Hidden');
        //the block is hidden for the injected computer
        $this->createFieldHideCondition($container, Computer::class, 1, $this->computer_name);
        $results = $this->inject($container_class, $this->addOptionalField($container), 'Note');

        $this->assertSame(PluginDatainjectionCommonInjectionLib::SUCCESS, $results['status']);
        $this->assertGreaterThan(0, $results[Computer::class] ?? 0);
    }
}
