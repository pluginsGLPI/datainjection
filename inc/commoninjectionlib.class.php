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

use Glpi\Asset\Asset;
use Glpi\DBAL\QueryExpression;
use Glpi\DBAL\QuerySubQuery;
use Glpi\Exception\Http\HttpException;
use Glpi\Features\AssignableItem;
use GlpiPlugin\Datainjection\AssetInjection;

use function Safe\preg_match;
use function Safe\preg_replace;

class PluginDatainjectionCommonInjectionLib
{
    //Injection results
    private $results = [];

    //Fields mandatory for injection
    private $mandatory_fields = [];

    private $optional_infos = [];

    //Primary type to inject
    private $primary_type;

    //Store checks to perform on values
    private $checks = [];

    //Store rights
    private $rights = [];

    //Store specific fields formats
    private $formats = [];

    //Entity in which data will be inserted
    private $entity = 0;

    public const ACTION_CHECK  = 0;

    //Type of action to perform
    public const IMPORT_ADD    = 0;

    public const IMPORT_UPDATE = 1;

    public const IMPORT_DELETE = 2;


    //Action return constants
    public const SUCCESS                        = 10;

    //Injection OK
    public const FAILED                         = 11;

    //Error during injection
    public const WARNING                        = 12; //Injection ok but partial

    //Field check return constants
    public const TYPE_MISMATCH                  = 22;

    public const MANDATORY                      = 23;

    public const ITEM_NOT_FOUND                 = 24;

    //Injection Message
    public const ERROR_CANNOT_IMPORT              = 31;

    public const ERROR_CANNOT_UPDATE              = 32;

    public const WARNING_NOTFOUND                 = 33;

    public const ERROR_FIELDSIZE_EXCEEDED         = 37;

    public const ERROR_IMPORT_REFUSED             = 39; //Dictionnary explicitly refuse import

    public const ERROR_NAME_NOT_MAPPED            = 40; //Dropdown/device not created: its name field is not mapped or empty in the row

    public const WARNING_NETPORT_NOT_FOUND         = 41; //Network port not connected: no matching network equipment port

    public const WARNING_NETPORT_AMBIGUOUS         = 42; //Network port not connected: several network equipment ports match

    public const WARNING_NETPORT_ALREADY_CONNECTED = 43; //Network port not connected: the network equipment port is used

    //Empty values
    public const EMPTY_VALUE          = '';

    public const DROPDOWN_EMPTY_VALUE = 0;

    //Format constants
    public const FLOAT_TYPE_COMMA        = 0;

    //xxxx,xx
    public const FLOAT_TYPE_DOT          = 1;

    //xxxx.xx
    public const FLOAT_TYPE_DOT_AND_COM  = 2; //xx,xxx.xx

    //Date management constants
    public const DATE_TYPE_DDMMYYYY   = "dd-mm-yyyy";

    public const DATE_TYPE_MMDDYYYY   = "mm-dd-yyyy";

    public const DATE_TYPE_YYYYMMDD   = "yyyy-mm-dd";

    //Port unicity constants
    public const UNICITY_NETPORT_LOGICAL_NUMBER            = 0;

    public const UNICITY_NETPORT_NAME                      = 1;

    public const UNICITY_NETPORT_MACADDRESS                = 2;

    public const UNICITY_NETPORT_LOGICAL_NUMBER_NAME       = 3;

    public const UNICITY_NETPORT_LOGICAL_NUMBER_MAC        = 4;

    public const UNICITY_NETPORT_LOGICAL_NUMBER_NAME_MAC   = 5;

    //Field status must evolve when ticket #2216 will be resolved
    public const FIELD_INJECTABLE     = 1;

    public const FIELD_VIRTUAL        = 2;



    /**
    * Set default values for injection parameters
    *
    * @return void nothing
   **/
    public function setDefaultValues(): void
    {

        $this->checks = ['ip'           => false, 'mac'          => false,
            'integer'      => false, 'yes'          => false,
            'bool'         => false, 'date'         => false,
            'float'        => false, 'string'       => false,
            'right_r'      => false, 'right_rw'     => false,
            'interface'    => false, 'auth_method'  => false,
            'port_unicity' => false,
        ];

        //Rights options
        $this->rights = ['add_dropdown'              => false,
            'overwrite_notempty_fields' => false,
            'can_add'                   => false,
            'can_update'                => false,
            'can_delete'                => false,
            'replace_multiline_value'   => false,
        ];

        //Field format options
        $this->formats = ['date_format'  => self::DATE_TYPE_YYYYMMDD,
            'float_format' => self::FLOAT_TYPE_COMMA,
        ];
    }


    /**
    * Constructor : store all needed options into the library
    *
    * @param PluginDatainjectionInjectionInterface $injectionClass            class which represents the itemtype to injection
    *                                   (in 0.80, will be directly the itemtype class)
    * @param array|null $values              array values to injection into GLPI
    * @param array|null $injection_options   array options that can be used during the injection
    *                                   (maybe an empty array)
    *
    * @return void nothing
   **/
    public function __construct(private $injectionClass, private $values = [], $injection_options = [])
    {

        $this->setDefaultValues();

        if (isset($injection_options['checks'])) {
            foreach ($injection_options['checks'] as $key => $value) {
                $this->checks[$key] = $value;
            }
        }

        if (isset($injection_options['checks'])) {
            foreach ($injection_options['checks'] as $key => $value) {
                $this->checks[$key] = $value;
            }
        }

        if (isset($injection_options['rights'])) {
            foreach ($injection_options['rights'] as $key => $value) {
                $this->rights[$key] = $value;
            }
        }

        if (isset($injection_options['mandatory_fields'])) {
            $this->mandatory_fields = $injection_options['mandatory_fields'];
        }

        if (isset($injection_options['optional_data'])) {
            $this->optional_infos = $injection_options['optional_data'];
        }

        //Split $injection_options array and store data into the rights internal arrays
        if (isset($injection_options['formats'])) {
            $this->formats = $injection_options['formats'];
        } else {
            $this->formats = ['date_format'  => self::DATE_TYPE_YYYYMMDD,
                'float_format' => self::FLOAT_TYPE_DOT,
            ];
        }

        $this->primary_type   = self::getItemtypeByInjectionClass($this->injectionClass);

        //If entity is given stores it, then use root entity
        $this->entity = $injection_options['entities_id'] ?? 0;
    }


    /**
    * Check and add fields for itemtype which depend on other itemtypes
    * (for example SoftwareLicense needs to be linked to a Software)
    *
    * @param PluginDatainjectionInjectionInterface $injectionClass class to use for injection
   **/
    public function areTypeMandatoryFieldsOK($injectionClass)
    {

        $itemtype = self::getItemtypeByInjectionClass($injectionClass);

        //Add more values needed for mandatory fields management
        if (method_exists($injectionClass, 'getValueForAdditionalMandatoryFields')) {
            $this->values = $injectionClass->getValueForAdditionalMandatoryFields($this->values);
        }

        //Add new mandatory fields to check, needed by other itemtypes to inject
        if (method_exists($injectionClass, 'addSpecificMandatoryFields')) {
            $fields = $injectionClass->addSpecificMandatoryFields();
            foreach ($fields as $key => $value) {
                $this->mandatory_fields[$itemtype][$key] = $value;
            }
        }

        $status_check = true;
        $mandatory_fields = $this->mandatory_fields[$itemtype] ?? [];
        if ($mandatory_fields !== []) {
            foreach ($mandatory_fields as $field => $value) {
                //Get value associated with the mandatory field
                $value = $this->getValueByItemtypeAndName($itemtype, $field);

                //Get search option associated with the mandatory field
                $option = self::findSearchOption($injectionClass->getOptions($itemtype), $field);

                //If field not defined, or if value is the dropdown's default value
                //If no value found or value is 0 and field is a dropdown,
                //then mandatory field management failed
                if (
                    ($value === false)
                    || (($value == self::DROPDOWN_EMPTY_VALUE)
                    && self::isFieldADropdown($option['displaytype']))
                ) {
                    $status_check = false;
                    $this->results[self::ACTION_CHECK][] = [self::MANDATORY, $option['name']];
                }
            }
        } else {
            $status_check = false;
            $this->results[self::ACTION_CHECK][] = [
                self::FAILED,
                __('No mandatory field is defined for this model', 'datainjection'),
            ];
        }

        return $status_check;
    }


    /**
    * Check if a field type represents a dropdown or not
    *
    * @param string $field_type the type of field
    *
    * @return bool true if it's a dropdown type, false if not
   **/
    public static function isFieldADropdown($field_type)
    {
        return !in_array(
            $field_type,
            ['integer', 'decimal', 'tree',
                'text', 'multiline_text', 'date',
            ],
        );
    }


    /**
    * Return an the class of an item by giving his injection class
    *
    * @param string $injectionClassName the injection class name
    *
    * @return CommonDBTM instance of the itemtype associated to the injection class name
    */
    public static function getItemtypeInstanceByInjection($injectionClassName)
    {

        if (
            !is_a($injectionClassName, PluginDatainjectionInjectionInterface::class, true)
            || is_a($injectionClassName, AssetInjection::class, true)
        ) {
            throw new HttpException(500, 'Class ' . $injectionClassName . ' is not a valid class');
        }

        $injection = self::getItemtypeByInjectionClass(new $injectionClassName());
        if (!is_a($injection, CommonDBTM::class, true)) {
            throw new HttpException(500, 'Class ' . $injection . ' is not a valid class');
        }

        return new $injection();
    }


    /**
    * Get an itemtype name by giving his injection class name
    *
    * @param string $injectionClassName the injection class name
    *
    * @return string the itemtype associated
    */
    public static function getItemtypeByInjection($injectionClassName)
    {
        // A generic asset injection class needs its itemtype: it cannot be instanciated from its name
        if (!is_a($injectionClassName, CommonDBTM::class, true) || is_a($injectionClassName, AssetInjection::class, true)) {
            throw new HttpException(500, 'Class ' . $injectionClassName . ' is not a valid class');
        }

        return self::getItemtypeByInjectionClass(new $injectionClassName());
    }


    /**
    * Get an itemtype by giving an injection class object
    *
    * @param object $injectionClass Name the injection class object
    *
    * @return string instance of the itemtype associated to the injection class
    */
    public static function getItemtypeByInjectionClass($injectionClass)
    {
        // All generic assets share the same table
        if ($injectionClass instanceof AssetInjection) {
            return $injectionClass->itemtype;
        }

        return Toolbox::ucfirst(getItemTypeForTable($injectionClass->getTable()));
    }


    /**
    * Get an injection class instance for an itemtype
    *
    * @param string $itemtype  the itemtype
    *
    * @return PluginDatainjectionInjectionInterface the injection class instance
    */
    public static function getInjectionClassInstance($itemtype)
    {
        if (is_a($itemtype, Asset::class, true)) {
            return AssetInjection::forItemtype($itemtype);
        }

        if (!isPluginItemType($itemtype)) {
            $itemtype = (new ReflectionClass($itemtype))->getShortName(); // get shortname of class when full namespaced class given (from GLPI)
            $injectionClass = 'PluginDatainjection' . ucfirst($itemtype) . 'Injection';
        } else {
            $injectionClass = ucfirst($itemtype) . 'Injection';
        }

        if (!is_a($injectionClass, PluginDatainjectionInjectionInterface::class, true)) {
            throw new HttpException(500, 'Class ' . $injectionClass . ' is not a valid class');
        }

        return new $injectionClass();
    }


    /**
    * Add blacklisted fields for an itemtype
    *
    * @param string $itemtype the itemtype
    *
    * @return array the array of all blacklisted fields
    */
    public static function getBlacklistedOptions($itemtype)
    {
        /** @var array $CFG_GLPI */
        global $CFG_GLPI;

        // 2 : id
        // 19 : date_mod
        // 80 : entity
        // 121 : date_creation
        // 200 : notepad
        $blacklist = [
            2,   // id
            19,  // last update
            80,  // completename
            121, // creation date
            200, // notepad - content
            201, // notepad - creation date
            202, // notepad - writer
            203, // notepad - last update
            204, // notepad - last updater
        ];

        $raw_options_to_blacklist = [];

        //add document fields
        if (in_array($itemtype, $CFG_GLPI["document_types"])) {
            $raw_options_to_blacklist = array_merge(
                $raw_options_to_blacklist,
                Document::rawSearchOptionsToAdd($itemtype),
            );
        }

        //add infocoms fields
        if (in_array($itemtype, $CFG_GLPI["infocom_types"])) {
            $raw_options_to_blacklist = array_merge(
                $raw_options_to_blacklist,
                Infocom::rawSearchOptionsToAdd($itemtype),
            );
        }

        //add contract fields
        if (in_array($itemtype, $CFG_GLPI["contract_types"])) {
            $raw_options_to_blacklist = array_merge(
                $raw_options_to_blacklist,
                Contract::rawSearchOptionsToAdd(),
            );
        }

        //add networkport fields
        if (in_array($itemtype, $CFG_GLPI["networkport_types"])) {
            $raw_options_to_blacklist = array_merge(
                $raw_options_to_blacklist,
                NetworkPort::rawSearchOptionsToAdd($itemtype),
            );
        }

        foreach ($raw_options_to_blacklist as $raw_option) {
            if (!is_numeric($raw_option['id'])) {
                continue;
            }

            $blacklist[] = $raw_option['id'];
        }

        //add ticket_types fields
        if (in_array($itemtype, $CFG_GLPI["ticket_types"])) {
            $blacklist[] = 60;
            $blacklist[] = 140;
        }

        return $blacklist;
    }


    /**
    * Find and return the right search option
    *
    * @param array $options the search options array
    * @param string $lookfor the search option we're looking for
    *
    * @return array the search option matching lookfor parameter or false it not found
   **/
    public static function findSearchOption($options, $lookfor)
    {

        $found = false;
        foreach ($options as $option) {
            if (
                isset($option['injectable']) && ($option['injectable'] == self::FIELD_INJECTABLE)
                && isset($option['linkfield']) && ($option['linkfield'] == $lookfor)
            ) {
                $found = $option;
            }
        }

        return $found;
    }


    //--------------------------------------------------//
    //----------- Injection options getters -----------//
    //------------------------------------------------//

    /**
    * Get date format used for injection
    *
    * @return string date format used
   **/
    private function getDateFormat()
    {

        return $this->formats['date_format'];
    }


    /**
    * Get date format used for injection
    *
    * @return string date format used
   **/
    private function getFloatFormat()
    {

        return $this->formats['float_format'];
    }


    /**
    * Get itemtype associated to the injectionClass
    *
    * @return CommonDBTM an itemtype
   **/
    private function getItemInstance()
    {

        $itemtype = $this->primary_type;
        if (!is_a($itemtype, CommonDBTM::class, true)) {
            throw new HttpException(500, 'Class ' . $itemtype . ' is not a valid class');
        }

        return new $itemtype();
    }


    /**
    * Return injection results
    *
    * @return array which contains the reformat/check/injection logs
   **/
    public function getInjectionResults()
    {

        return $this->results;
    }


    /**
    * Get ID associate to the value from the CSV file is needed (for example for dropdown tables)
    *
    * @return void nothing
   **/
    private function manageFieldValues()
    {

        $blacklisted_fields = ['id'];

        foreach ($this->values as $itemtype => $data) {
            $injectionClass = self::getInjectionClassInstance($itemtype);
            $searchOptions  = $injectionClass->getOptions($this->primary_type);

            foreach ($data as $field => $value) {
                if (!in_array($field, $blacklisted_fields)) {
                    $searchOption = self::findSearchOption($searchOptions, $field);
                    //searchoption relation type is already manage by manageRelations()
                    //skip it
                    if (
                        !empty($searchOption)
                        && ((isset($searchOption['displaytype']) && $searchOption['displaytype'] != 'relation')
                        || !isset($searchOption['displaytype']))
                    ) {
                        $this->getFieldValue($injectionClass, $itemtype, $searchOption, $field, $value);
                    }
                }
            }

            //TODO : This is ugly, need to find why it adds an empty value to the array
            foreach ($this->values[$itemtype] as $field => $value) {
                if ($field == '') {
                    unset($this->values[$itemtype][$field]);
                }
            }
        }
    }


    /**
     * Get the ID associated with a value from the CSV file
     *
     * @param PluginDatainjectionInjectionInterface|null $injectionClass
     * @param string $itemtype               itemtype of the values to inject
     * @param array $searchOption           option associated with the field to check
     * @param string $field                  the field to check
     * @param string $value                  the value coming from the CSV file
     *
     * @return void nothing
     **/
    private function getFieldValue(
        $injectionClass,
        $itemtype,
        $searchOption,
        $field,
        $value,
    ) {
        $linkfield = $searchOption['storevaluein'] ?? $searchOption['linkfield'];

        switch ($searchOption['displaytype']) {
            case 'tree':

            case 'decimal':
            case 'text':
                $this->setValueForItemtype($itemtype, $linkfield, $value);
                break;

            case 'password':
                //Core needs both the password and its confirmation to validate and hash it, on add as well as on update
                if ($itemtype == 'User') {
                    $this->setValueForItemtype($itemtype, $linkfield, $value);
                    //Add field password2 if not already present
                    //(can be present if password was an addtional information)
                    if (!isset($this->values[$itemtype][$linkfield . "2"])) {
                        $this->setValueForItemtype($itemtype, $linkfield . "2", $value);
                    }
                }

                break;

            case 'dropdown':
            case 'relation':
                // Generic assets types and models, or custom dropdowns, share their table with other itemtypes
                $tmptype = $searchOption['itemtype'] ?? getItemTypeForTable($searchOption['table']);
                if (!is_a($tmptype, CommonDBTM::class, true)) {
                    return;
                }

                $item    = new $tmptype();
                if ($item instanceof CommonTreeDropdown) {
                    // use findID instead of getID
                    $input =  [
                        'completename' => $value,
                        'entities_id'  => $this->entity,
                    ];

                    if ($item::class == 'Entity') {
                        // Blocks entity creation. The findID method only searches for direct sub-entities of the root, not deeper levels.
                        $crit = 'name';
                        if (strpos($input['completename'], '>')) {
                            $crit = 'completename';
                        }

                        $entity = new Entity();
                        $result = $entity->getFromDBByCrit(
                            [
                                $crit => $input['completename'],
                                'entities_id' => $input['entities_id'],
                            ],
                        );
                        if ($result !== false) {
                            $input['entities_id'] = $entity->fields['id'];
                        }

                        $sons = getSonsOf('glpi_entities', $input['entities_id']);
                        if ($result === false && $sons !== []) {
                            foreach ($sons as $son_id) {
                                $result = $entity->getFromDBByCrit(
                                    [
                                        $crit => $input['completename'],
                                        'entities_id' => $son_id,
                                    ],
                                );
                                if ($result !== false) {
                                    $input['entities_id'] = $entity->fields['id'];
                                    break;
                                }
                            }
                        }

                        $id = $input['entities_id'];
                    } elseif ($item->canCreate() && $this->rights['add_dropdown']) {
                        $id = $item->import($input);
                    } else {
                        $id = $item->findID($input);
                    }
                } elseif ($item instanceof CommonDropdown) {
                    $canadd = $item->canCreate() && $this->rights['add_dropdown'];
                    $id = $item->importExternal(
                        $value,
                        $this->entity,
                        $this->addExternalDropdownParameters($itemtype),
                        '',
                        $canadd,
                    );
                } else {
                    $id = $this->findSingle($item, $searchOption, $this->entity, $value);
                }

                // Use EMPTY_VALUE for Mandatory field check
                $this->setValueForItemtype($itemtype, $linkfield, ($id > 0 ? $id : self::EMPTY_VALUE));
                if ($value && $id <= 0) {
                    $this->results['status']                     = self::WARNING;
                    $this->results[self::ACTION_CHECK]['status'] = self::WARNING;
                    $this->results[self::ACTION_CHECK][]         = [self::WARNING_NOTFOUND,
                        $searchOption['name'] . sprintf("='%s'", $value),
                    ];
                }

                break;

            case 'template':
                $id = $this->getTemplateIDByName($itemtype, $value);
                if ($id) {
                    //Template id is stored into the item's id : when adding the object
                    //glpi will understand that it needs to take fields from the template
                    $this->setValueForItemtype($itemtype, '_oldID', $id);
                }

                break;

            case 'contact':
                if ($value === self::EMPTY_VALUE || $value == self::DROPDOWN_EMPTY_VALUE || $value === Dropdown::EMPTY_VALUE) {
                    $id = self::DROPDOWN_EMPTY_VALUE;
                } else {
                    $id = $this->findContact($value, $this->entity);
                }

                $this->setValueForItemtype($itemtype, $linkfield, $id);
                break;

            case 'user':
                if ($value === self::EMPTY_VALUE || $value == self::DROPDOWN_EMPTY_VALUE || $value === Dropdown::EMPTY_VALUE) {
                    $id = self::DROPDOWN_EMPTY_VALUE;
                } else {
                    $id = $this->findUser($value, $this->entity);
                }

                $this->setValueForItemtype($itemtype, $linkfield, $id);
                break;

            default:
                if (method_exists($injectionClass, 'getSpecificFieldValue')) {
                    $id = $injectionClass->getSpecificFieldValue(
                        $itemtype,
                        $searchOption,
                        $field,
                        $this->values,
                    );
                    $this->setValueForItemtype($itemtype, $linkfield, $id);
                } else {
                    $this->setValueForItemtype($itemtype, $linkfield, $value);
                }
        }
    }

    /**
    * Add additional parameters needed for dropdown import
    *
    * @param string $itemtype dropdrown's itemtype
    *
    * @return array with additional options to be added
   **/
    private function addExternalDropdownParameters($itemtype)
    {
        /** @var DBmysql $DB */
        global $DB;

        $external = [];
        $values   = $this->getValuesForItemtype($itemtype);
        $toadd    = ['manufacturers_id' => 'manufacturer'];

        foreach ($toadd as $field => $addvalue) {
            if (isset($values[$field])) {
                switch ($addvalue) {
                    case 'manufacturer':
                        if (intval($values[$field]) > 0) {
                            $external[$addvalue]
                            = $DB->escape(
                                Dropdown::getDropdownName(
                                    'glpi_manufacturers',
                                    $values[$field],
                                ),
                            );
                            break;
                        }
                        // TODO: is fall-through intentional here ?

                        // no break
                    default:
                        $external[$addvalue] = $values[$field];
                }
            } else {
                $external[$addvalue] = '';
            }
        }

        return $external;
    }


    /**
    * Find a user. Look for login OR firstname + lastname OR lastname + firstname
    *
    * @param string $value the user to look for
    * @param int|string $entity the entity where the user should have right
    *
    * @return int|string the user ID if found or ''
   **/
    private function findUser($value, $entity)
    {
        /** @var DBmysql $DB */
        global $DB;

        $safe_lower = "'" . $DB->escape(strtolower($value)) . "'";
        $result = $DB->request([
            'SELECT' => ['id'],
            'FROM'   => 'glpi_users',
            'WHERE'  => [
                'OR' => [
                    new QueryExpression('LOWER(`name`) = ' . $safe_lower),
                    new QueryExpression("CONCAT(LOWER(`realname`),' ',LOWER(`firstname`)) = " . $safe_lower),
                    new QueryExpression("CONCAT(LOWER(`firstname`),' ',LOWER(`realname`)) = " . $safe_lower),
                ],
            ],
        ]);
        if (count($result) > 0) {
            $ID       = $result->current()['id'];
            $entities = Profile_User::getUserEntities($ID, true);

            if (in_array($entity, $entities)) {
                return $ID;
            }

            return self::DROPDOWN_EMPTY_VALUE;
        }

        return self::DROPDOWN_EMPTY_VALUE;
    }


    /**
    * Find a user. Look for login OR firstname + lastname OR lastname + firstname
    *
    * @param string $value the user to look for
    * @param int|string $entity the entity where the user should have right
    *
    * @return int|string the user ID if found or ''
   */
    private function findContact($value, $entity)
    {
        /** @var DBmysql $DB */
        global $DB;

        $safe_lower = "'" . $DB->escape(strtolower($value)) . "'";
        $result = $DB->request([
            'SELECT' => ['id'],
            'FROM'   => 'glpi_contacts',
            'WHERE'  => [
                'entities_id' => $entity,
                'OR'          => [
                    new QueryExpression('LOWER(`name`) = ' . $safe_lower),
                    new QueryExpression("CONCAT(LOWER(`name`),' ',LOWER(`firstname`)) = " . $safe_lower),
                    new QueryExpression("CONCAT(LOWER(`firstname`),' ',LOWER(`name`)) = " . $safe_lower),
                ],
            ],
        ]);

        if (count($result) > 0) {
            return $result->current()['id'];
        }

        return self::DROPDOWN_EMPTY_VALUE;
    }


    /**
    * Find id for a single type
    *
    * @param CommonDBTM $item the CommonDBTM item representing an itemtype
    * @param array $searchOption searchOption related to the item
    * @param int|string $entity the current entity
    * @param string $value the name of the item for which id must be returned
    *
    * @return int|string the id of the item found
   **/
    private function findSingle($item, $searchOption, $entity, $value)
    {
        /** @var DBmysql $DB */
        global $DB;

        $where = [];

        if ($item->maybeTemplate()) {
            $where['is_template'] = 0;
        }

        if ($item->isEntityAssign()) {
            $where += getEntitiesRestrictCriteria(
                $item->getTable(),
                'entities_id',
                $entity,
                $item->maybeRecursive(),
            );
        }

        $where[$searchOption['field']] = $value;
        $where += $item::getSystemSQLCriteria();

        $result = $DB->request([
            'SELECT' => ['id'],
            'FROM'   => $item->getTable(),
            'WHERE'  => $where,
        ]);

        if (count($result) > 0) {
            return $result->current()['id'];
        }

        return self::DROPDOWN_EMPTY_VALUE;
    }

    /**
    * Get values to inject for an itemtype
    *
    * @param string $itemtype
    *
    * @return string|false an array with all values for this itemtype
   **/
    public function getValuesForItemtype($itemtype)
    {

        return $this->values[$itemtype] ?? false;
    }


    /**
    * Get values to inject for an itemtype
    *
    * @param string $itemtype
    *
    * @return string|false an array with all values for this itemtype
   **/
    private function getValueByItemtypeAndName($itemtype, $field)
    {

        $values = $this->getValuesForItemtype($itemtype);
        if ($values) {
            return ($values[$field] ?? false);
        }

        return false;
    }


    /**
    * Unset a value to inject for an itemtype
    *
    * @param string $itemtype
    *
    * @return void nothing
   **/
    private function unsetValue($itemtype, $field)
    {

        if ($this->getValueByItemtypeAndName($itemtype, $field)) {
            unset($this->values[$itemtype][$field]);
        }
    }


    /**
     * Set values to inject for an itemtype
     *
     * @param string $itemtype
     * @param string $field name
     * @param string|int $value of the field
     * @param bool $fromdb boolean
     **/
    private function setValueForItemtype($itemtype, $field, $value, $fromdb = false)
    {
        //The stored password is a hash: taking it back from the DB would overwrite the imported one
        if ($itemtype === User::class && in_array($field, ['pdffont', 'password'], true) && $fromdb) {
            return;
        }

        $injectionClass = self::getInjectionClassInstance($itemtype);
        // TODO awfull hack, text ftom CSV set more than once, so check if "another" value
        if (isset($this->values[$itemtype][$field]) && $this->values[$itemtype][$field] != $value) {
            // Data set twice (probably CSV + Additional info)
            $option = self::findSearchOption($injectionClass->getOptions($itemtype), $field);

            if (isset($option['displaytype']) && $option['displaytype'] == 'multiline_text') {
                // If replace_multiline_value is true, the old value is replaced with the new value
                // else, the new value is added to the old value
                if (!$this->rights['replace_multiline_value']) {
                    if ($fromdb) {
                        $this->values[$itemtype][$field] = $value . "\n" . $this->values[$itemtype][$field];
                    } else {
                        $this->values[$itemtype][$field] = $this->values[$itemtype][$field] . "\n" . $value;
                    }
                }
            } elseif (
                ($fromdb && $value && !$this->rights['overwrite_notempty_fields'])
                || !$fromdb
            ) {
                // Overwrite value in DB (from CSV) if allowed in the model option.
                $this->values[$itemtype][$field] = $value;
            }
        } else { // First value
            $booleanFields = [
                'is_dynamic',
                'is_recursive',
                'is_template',
                'is_deleted',
                'is_active',
            ];
            if (empty($value) && $value !== 0 && $value !== '0') {
                if (isForeignKeyField($field) || (str_starts_with($field, 'is_')) || (method_exists($injectionClass, 'isNullable') && !$injectionClass->isNullable($field))) {
                    //If the field concernes groupds, unseting it instead of setting it to 0 in order to avoid associating the item to a non existing group (id 0)
                    $group_fields = ['groups_id_tech', 'groups_id', 'groups_id_normal'];
                    if (in_array($field, $group_fields) && Toolbox::hasTrait($itemtype, AssignableItem::class)) {
                        unset($this->values[$itemtype][$field]);
                    } else {
                        // If the field is an id, we set it to 0
                        $this->values[$itemtype][$field] = self::DROPDOWN_EMPTY_VALUE;
                    }
                } else {
                    // Else we set it to NULL
                    $this->values[$itemtype][$field] = self::EMPTY_VALUE;
                }
            } else {
                $this->values[$itemtype][$field] = $value;
            }
        }
    }


    /**
    * Get a template name by giving his ID
    *
    * @param string $itemtype the objet's type
    * @param string $name the template's name
    *
    * @return string|false name of the template or false is no template found
   **/
    private function getTemplateIDByName($itemtype, $name)
    {
        /** @var DBmysql $DB */
        global $DB;
        if (!is_a($itemtype, CommonDBTM::class, true)) {
            throw new HttpException(500, 'Class ' . $itemtype . ' is not a valid class');
        }

        new $itemtype();
        $result = $DB->request([
            'SELECT' => ['id'],
            'FROM'   => getTableForItemType($itemtype),
            'WHERE'  => [
                'is_template'   => 1,
                'template_name' => $name,
            ] + $itemtype::getSystemSQLCriteria(),
        ]);

        if (count($result) > 0) {
            return $result->current()['id'];
        }

        return false;
    }


    //--------------------------------------------------//
    //----------- Reformat methods --------------------//
    //------------------------------------------------//
    //Several pass are needed to reformat data
    //because dictionnaries need to be process in a specific order

    /**
    * First pass of data reformat : check values like NULL or values coming from dropdown tables
    *
    * @return void nothing
   **/
    private function reformatFirstPass()
    {

        //Browse all fields & values
        foreach ($this->values as $itemtype => $data) {
            $injectionClass = self::getInjectionClassInstance($itemtype);

            //Get search options associated with the injectionClass
            $searchOptions = $injectionClass->getOptions($itemtype);

            // TODO: fix this code
            // foreach ($data as $field => $value) {
            //     if ($value && $value == "NULL") {
            //         if (false) {
            //             $this->values[$itemtype][$field] = self::EMPTY_VALUE;
            //         }
            //     }
            // }
        }
    }


    /**
    * Second pass of reformat : check if the itemtype needs specific reformat (like Software)
    *
    * @return void nothing
   **/
    private function reformatSecondPass()
    {

        foreach ($this->values as $itemtype => $data) {
            $injectionClass = self::getInjectionClassInstance($itemtype);
            if (method_exists($injectionClass, 'reformat')) {
                //Specific reformat action is itemtype needs it
                $injectionClass->reformat($this->values);
            }
        }
    }


    /**
    * Third pass of reformat : data, mac address & floats
   */
    private function reformatThirdPass()
    {
        /** @var array $CFG_GLPI */
        global $CFG_GLPI;

        foreach ($this->values as $itemtype => $data) {
            //Get injectionClass associated with the itemtype
            $injectionClass = self::getInjectionClassInstance($itemtype);

            //Get search options associated with the injectionClass
            $searchOptions = $injectionClass->getOptions($this->primary_type);

            foreach ($data as $field => $value) {
                //Get search option associated with the field
                $option = self::findSearchOption($searchOptions, $field);

                if ($option && !isset($option['checktype'])) {
                    // In some cases, float datatype is wrongly detected as string, decimal or number, so we check that first.
                    //Regex matches all decimal formats accepted by glpi
                    $option['checktype'] = (preg_match($this->getFloatDetectionRegex(), $value) !== 0)
                        ? "float"
                        : $option['datatype'];
                }

                // Check some types
                switch ($option['checktype'] ?? 'text') {
                    case "date":
                        //If the value is a date, try to reformat it if it's not the good type
                        //(dd-mm-yyyy instead of yyyy-mm-dd)
                        $date = $this->reformatDate($value, $this->getDateFormat());
                        $this->setValueForItemtype($itemtype, $field, $date);
                        break;

                    case "datetime":
                        //Normalize to "Y-m-d H:i:s", stripping ISO8601 microseconds/timezone if present
                        $datetime = $this->reformatDateTime($value, $this->getDateFormat());
                        $this->setValueForItemtype($itemtype, $field, $datetime);
                        break;

                    case "mac":
                        $this->setValueForItemtype($itemtype, $field, $this->reformatMacAddress($value));
                        break;

                    case "float":
                        $float = $this->reformatFloat($value, $this->getFloatFormat());
                        $this->setValueForItemtype($itemtype, $field, (string) $float);
                        break;

                    default:
                        break;
                }
            }
        }
    }


    /**
    * Perform field reformat (if needed)
    * Composed of 3 passes (one is optional, and depends on the itemtype to inject)
    *
    * @return void nothing
   **/
    private function reformat()
    {

        $this->reformatFirstPass();
        $this->reformatSecondPass();
        $this->reformatThirdPass();
    }



    /**
    * Reformat float value. Input could be :
    * xxxx.xx
    * xx,xxx.xx
    * xxxx,xx
    *
    * @param float|array $value : the float to reformat
    * @param string $format the float format
    *
    * @return float|array modified as expected in GLPI
   **/
    private function reformatFloat($value, $format)
    {

        if ($value == self::EMPTY_VALUE) {
            return $value;
        }

        //TODO : replace str_replace by a regex
        $value = match ($format) {
            self::FLOAT_TYPE_COMMA => str_replace(
                [" ", ","],
                ["","."],
                $value,
            ),
            self::FLOAT_TYPE_DOT => str_replace(" ", "", $value),
            self::FLOAT_TYPE_DOT_AND_COM => str_replace(",", "", $value),
            default => $value,
        };

        return $value;
    }



    /**
    * Reformat date from dd-mm-yyyy to yyyy-mm-dd
    *
    * @param string $original_date the original date
    *
    * @return string the date reformated, if needed
   **/
    private function reformatDate($original_date, $date_format)
    {

        if (empty($original_date)) {
            return "NULL"; // required to avoid "0000-00-00" in the DB
        }

        $new_date = "";
        switch ($date_format) {
            case self::DATE_TYPE_YYYYMMDD:
                $new_date = preg_replace(
                    '/(\d{4})[-\/](\d{1,2})[-\/](\d{1,2})/',
                    '\1-\2-\3',
                    $original_date,
                );
                break;

            case self::DATE_TYPE_DDMMYYYY:
                $new_date = preg_replace(
                    '/(\d{1,2})[-\/](\d{1,2})[-\/](\d{4})/',
                    '\3-\2-\1',
                    $original_date,
                );
                break;

            case self::DATE_TYPE_MMDDYYYY:
                $new_date = preg_replace(
                    '/(\d{1,2})[-\/](\d{1,2})[-\/](\d{4})/',
                    '\3-\1-\2',
                    $original_date,
                );
                break;
        }

        if (preg_match('/\d{2,4}-\d{1,2}-\d{1,2}/', $new_date) !== 0) {
            return $new_date;
        }

        return $original_date;
    }


    /**
    * Reformat a datetime value to the MySQL "Y-m-d H:i:s" format expected by the DB.
    * Accepts ISO8601 values (with a "T" separator, microseconds and/or a timezone offset)
    * as well as the same date formats supported by reformatDate().
    *
    * @param string $original_datetime the original datetime
    * @param string $date_format the configured date format (dd-mm-yyyy, mm-dd-yyyy, yyyy-mm-dd)
    *
    * @return string the datetime reformated, if needed
   **/
    private function reformatDateTime($original_datetime, $date_format)
    {

        if (empty($original_datetime)) {
            return "NULL"; // required to avoid "0000-00-00 00:00:00" in the DB
        }

        $original_datetime = trim($original_datetime);
        $separator          = (str_contains($original_datetime, 'T')) ? 'T' : ' ';
        [$date_part, $time_part] = array_pad(explode($separator, $original_datetime, 2), 2, '00:00:00');

        // Strip timezone offset (+00:00, -0500, Z) and microseconds from the time part
        $time_part = preg_replace('/(Z|[+-]\d{2}:?\d{2})$/', '', $time_part);
        $time_part = preg_replace('/\.\d+/', '', $time_part);
        $time_part = trim($time_part);
        if ($time_part === '') {
            $time_part = '00:00:00';
        }

        $new_date = $this->reformatDate($date_part, $date_format);
        if ($new_date === "NULL") {
            return "NULL";
        }

        return $new_date . ' ' . $time_part;
    }


    /**
    * Reformat mac adress if mac doesn't contains : or - as seperator
    *
    * @param string $mac the original mac address
    *
    * @return string the mac address modified, if needed
   **/
    private function reformatMacAddress($mac)
    {

        $pattern  = "/^([0-9a-fA-F]{2})([0-9a-fA-F]{2})([0-9a-fA-F]{2})";
        $pattern .= "([0-9a-fA-F]{2})([0-9a-fA-F]{2})([0-9a-fA-F]{2})/";
        preg_match($pattern, $mac, $results);

        if (count($results) > 0) {
            $mac   = "";
            $first = true;
            unset($results[0]);

            foreach ($results as $result) {
                $mac  .= ($first ? "" : ":") . $result;
                $first = false;
            }
        }

        return $mac;
    }

    //--------------------------------------------------//
    //----------- Utility methods -----------------------//
    //------------------------------------------------//
    public function getFloatDetectionRegex(): string
    {
        return '/^(?:(?:\d{1,3}(?: \d{3})+|\d+)[.,]|\d{1,3}(?:,\d{3})+\.)\d+$/';
    }

    //--------------------------------------------------//
    //----------- Check methods -----------------------//
    //------------------------------------------------//

    /**
    * Check all data to be imported
    *
    * @return void nothing
   **/
    private function check()
    {

        $continue = true;

        foreach ($this->values as $itemtype => $fields) {
            $injectionClass = self::getInjectionClassInstance($itemtype);
            //Get search options associated with the injectionClass
            $searchOptions = $injectionClass->getOptions($itemtype);

            foreach ($fields as $field => $value) {
                $mandatory = false;
                if (isset($this->mandatory_fields[$itemtype][$field])) {
                    $mandatory = $this->mandatory_fields[$itemtype][$field];
                }

                //Get search option associated with the field
                $option = self::findSearchOption($searchOptions, $field);

                if ($value == self::EMPTY_VALUE && $mandatory) {
                    $this->results['status']                     = self::FAILED;
                    $this->results[self::ACTION_CHECK]['status'] = self::FAILED;
                    $this->results[self::ACTION_CHECK][]         = [self::MANDATORY, $field];
                    $continue = false;
                } else {
                    $check_result = $this->checkType(
                        $injectionClass,
                        $option,
                        $field,
                        $value,
                        $mandatory,
                    );
                    $this->results[self::ACTION_CHECK][] = [$check_result,
                        $field . sprintf("='%s'", $value),
                    ];

                    if ($check_result != self::SUCCESS) {
                        $this->results[self::ACTION_CHECK]['status'] = self::FAILED;
                        $this->results['status']                     = self::FAILED;
                        $continue = false;
                    }
                }
            }
        }
    }


    /**
    * Is a value a float ?
    *
    * @param mixed $val the value to check
    *
    * @return bool true if it's a float, false otherwise
    */
    private function isFloat($val)
    {

        return is_numeric($val) && ($val == floatval($val));
    }

    /**
    * Is a value an integer ?
    *
    * @param mixed $val the value to check
    *
    * @return bool true if it's an integer, false otherwise
    */
    private function isInteger($val)
    {

        return is_numeric($val) && ($val == intval($val));
    }

    /**
    * Check one data
    *
    * @param PluginDatainjectionInjectionInterface $injectionClass the injection class
    * @param array $option the option associated with the field
    * @param string $field_name the field name
    * @param mixed $data the data to check
    * @param bool $mandatory is the field mandatory
    *
    * @return int the result of the check
   **/
    private function checkType($injectionClass, $option, $field_name, $data, $mandatory)
    {

        if (!empty($option)) {
            $field_type = ($option['checktype'] ?? $option['datatype'] ?? 'text');

            //If no data provided AND this mapping is not mandatory
            if (
                !$mandatory
                && (in_array($data, [null, "NULL", self::EMPTY_VALUE]))
            ) {
                return self::SUCCESS;
            }

            switch ($field_type) {
                case 'tree':
                case 'text':
                    if (isset($option['displaytype']) && $option['displaytype'] == 'multiline_text') {
                        return self::SUCCESS;
                    }

                    if (strlen((string) $data) > 255) {
                        return self::ERROR_FIELDSIZE_EXCEEDED;
                    }

                    return self::SUCCESS;

                case 'integer':
                    return (self::isInteger($data) ? self::SUCCESS : self::TYPE_MISMATCH);

                case 'decimal':
                case 'float':
                    return (self::isFloat($data) ? self::SUCCESS : self::TYPE_MISMATCH);

                case 'date':
                    // Date is already "reformat" according to getDateFormat()
                    $pat = '/^(\d{4})-(\d{1,2})-(\d{1,2})$/';
                    $res = preg_match($pat, $data, $regs);
                    return ($res !== 0 ? self::SUCCESS : self::TYPE_MISMATCH);

                case 'datetime':
                    // Datetime is already reformated to "Y-m-d H:i:s" by reformatThirdPass()
                    $pat = '/^(\d{4})-(\d{1,2})-(\d{1,2}) (\d{1,2}):(\d{1,2}):(\d{1,2})$/';
                    $res = preg_match($pat, $data, $regs);
                    return ($res !== 0 ? self::SUCCESS : self::TYPE_MISMATCH);

                case 'ip':
                    preg_match("/(\\d{1,3})\\.(\\d{1,3})\\.(\\d{1,3})\\.(\\d{1,3})/", $data, $regs);
                    return ((count($regs) > 0) ? self::SUCCESS : self::TYPE_MISMATCH);

                case 'mac':
                    preg_match("/([0-9a-fA-F]{2}([:-]|$)){6}$/", $data, $regs);
                    return ((count($regs) > 0) ? self::SUCCESS : self::TYPE_MISMATCH);

                case 'itemtype':
                    return (class_exists($data) ? self::SUCCESS : self::TYPE_MISMATCH);

                case 'bool':
                    //If not numeric => type mismatch
                    if (!is_numeric($data)) {
                        return self::TYPE_MISMATCH;
                    }

                    if ($data == 0 || $data == 1) {
                        return self::SUCCESS;
                    }

                    return self::TYPE_MISMATCH;

                default:
                    //Not a standard check ? Try checks specific to the injection class
                    //Will return SUCCESS if it's not a specific check
                    if (method_exists($injectionClass, 'checkType')) {
                        return $injectionClass->checkType($field_name, $data, $mandatory);
                    }

                    return self::SUCCESS;
            }
        }

        return self::SUCCESS;
    }


    //--------------------------------------------------//
    //------ Pre and post injection methods -----------//
    //------------------------------------------------//

    /**
    * Add fields needed for all type injection
    *
    * @return void nothing
   **/
    private function addNecessaryFields()
    {

        if (!isset($this->values[$this->primary_type]['entities_id'])) {
            $this->setValueForItemtype($this->primary_type, 'entities_id', $this->entity);
        }

        if (method_exists($this->injectionClass, 'addSpecificNeededFields')) {
            $specific_fields = $this->injectionClass->addSpecificNeededFields(
                $this->primary_type,
                $this->values,
            );
            foreach ($specific_fields as $field => $value) {
                $this->setValueForItemtype($this->primary_type, $field, $value);
            }
        }
    }

    /**
    * Add fields needed to inject and itemtype
    *
    * @param object $injectionClass class which represents the object to inject
    * @param string $itemtype the itemtype to inject
    *
    * @return void nothing
   **/
    private function addNeededFields($injectionClass, $itemtype)
    {

        //Add itemtype
        $this->setValueForItemtype($itemtype, 'itemtype', $this->primary_type);

        //Add primary item's id
        $id = $this->getValueByItemtypeAndName($this->primary_type, 'id');
        $this->setValueForItemtype($itemtype, 'items_id', $id);

        //Add entities_id if itemtype can be assigned to an entity
        if ($injectionClass->isEntityAssign()) {
            //An entity belongs to itself: its entities_id field holds its parent
            $entities_id = $this->primary_type === Entity::class
                ? $id
                : $this->getValueByItemtypeAndName($this->primary_type, 'entities_id');
            $this->setValueForItemtype($itemtype, 'entities_id', $entities_id);
        }

        //Add is_recursive if itemtype can be assigned recursive
        if ($injectionClass->isRecursive()) {
            $recursive = $this->getValueByItemtypeAndName($this->primary_type, 'is_recursive');
            $this->setValueForItemtype($itemtype, 'is_recursive', $recursive);
        }

        if (method_exists($injectionClass, 'addSpecificNeededFields')) {
            $specific_fields = $injectionClass->addSpecificNeededFields(
                $this->primary_type,
                $this->values,
            );
            foreach ($specific_fields as $field => $value) {
                $this->setValueForItemtype($itemtype, $field, $value);
            }
        }
    }


    /**
    * Check value before processing import. Last change to stop import of data
    *
    * @return bool
   **/
    private function lastCheckBeforeProcess($injectionClass)
    {

        //Specific reformat action is itemtype needs it
        if (method_exists($injectionClass, 'lastCheck')) {
            return $injectionClass->lastCheck($this->values);
        }

        return true;
    }

    //--------------------------------------------------//
    //-------- Add /Update/Delete methods -------------//
    //------------------------------------------------//

    /**
    * Process of inject data into GLPI
    *
    * @return array which contains the injection results
   **/
    public function processAddOrUpdate()
    {
        $process  = false;
        $add      = true;
        $accepted = false;

        //Toolbox::logDebug("processAddOrUpdate(), start with", $this->values);

        // Initial value, will be change when problem
        $this->results['status']                     = self::SUCCESS;
        $this->results[self::ACTION_CHECK]['status'] = self::SUCCESS;

        //Manage fields belonging to relations between tables
        $this->manageRelations();

        $accepted = $this->processDictionnariesIfNeeded();

        //Get real value for fields (ie dropdown, etc)
        $this->manageFieldValues();

        //Check if the type to inject requires additional fields
        //(for example to link it with another type)
        if (!$this->areTypeMandatoryFieldsOK($this->injectionClass)) {
            $process                                     = false;
            $this->results['status']                     = self::FAILED;
            $this->results[self::ACTION_CHECK]['status'] = self::FAILED;
        } else {
            //Check is data to be inject still exists in DB (update) or not (add)
            $this->dataAlreadyInDB($this->injectionClass, $this->primary_type);
            $process = true;

            //No item found in DB
            if ($this->getValueByItemtypeAndName($this->primary_type, 'id') == self::ITEM_NOT_FOUND) {
                //Can add item ?
                $this->results['type'] = self::IMPORT_ADD;
                if (!$accepted) {
                    $this->results['status'] = self::ERROR_IMPORT_REFUSED;
                    $process = false;
                } elseif ($this->rights['can_add']) {
                    $add = true;
                    $this->unsetValue($this->primary_type, 'id');
                } else {
                    $process = false;
                    $this->results['status'] = self::ERROR_CANNOT_IMPORT;
                }
            } else { //Item found in DB
                $this->results['type'] = self::IMPORT_UPDATE;
                $this->results[$this->primary_type]
                        = $this->getValueByItemtypeAndName($this->primary_type, 'id');

                if ($this->rights['can_update']) {
                    $add = false;
                } else {
                    $process = false;
                    $this->results['status'] = self::ERROR_CANNOT_UPDATE;
                }
            }
        }

        if ($process) {
            //First : reformat data
            $this->reformat();

            //Second : check data
            $this->check();
            if ($this->results['status'] != self::FAILED) {
                //Third : inject data
                $item = $this->getItemInstance();
                $item->getEmpty();

                //Add important fields for injection
                $this->addNecessaryFields();

                //Add aditional infos
                $this->addOptionalInfos();

                //Manage template only when adding an item
                if ($this->results['type'] == self::IMPORT_ADD) {
                    //If needed, manage templates
                    $this->addTemplateFields($this->primary_type);
                }

                $values = $this->getValuesForItemtype($this->primary_type);
                if ($add && is_array($values)) {
                    //Fields checks its mandatory fields when the item is created, before its own values are injected
                    $values += $this->getFieldsDomContainerValues($values);
                }

                $newID  = $this->effectiveAddOrUpdate($this->injectionClass, $item, $values, $add);

                if ($newID) {
                    //Store id of the injected item
                    $this->setValueForItemtype($this->primary_type, 'id', $newID);

                    //If type needs it : process more data after type import
                    if (($code = $this->processAfterInsertOrUpdate($this->injectionClass, $add)) !== null) {
                        $this->addCheckWarning($code, $item::class);
                    }

                    //$this->results['status'] = self::SUCCESS;
                    $this->results[$item::class] = $newID;

                    //Process other types

                    //change order of items if needed
                    if (isset($this->values['NetworkPort']) && isset($this->values['NetworkName'])) {
                        $nw = $this->values['NetworkPort'];
                        unset($this->values['NetworkPort']);
                        $networkNameIndex = array_search('NetworkName', array_keys($this->values), true);
                        $this->values = array_merge(
                            array_slice($this->values, 0, $networkNameIndex),
                            ['NetworkPort' => $nw],
                            array_slice($this->values, $networkNameIndex),
                        );
                    }

                    foreach ($this->values as $itemtype => $data) {
                        //Do not process primary_type
                        if ($itemtype != $item::class) {
                            $injectionClass = self::getInjectionClassInstance($itemtype);
                            if (is_a($itemtype, CommonDBTM::class, true)) {
                                $item           = new $itemtype();

                                $this->addNeededFields($injectionClass, $itemtype);
                                $this->dataAlreadyInDB($injectionClass, $itemtype);

                                if ($this->getValueByItemtypeAndName($itemtype, 'id') == self::ITEM_NOT_FOUND) {
                                    $add = true;
                                    $this->unsetValue($itemtype, 'id');
                                } else {
                                    $add = false;
                                }

                                $values = $this->getValuesForItemtype($itemtype);
                                if ($this->lastCheckBeforeProcess($injectionClass)) {
                                    $tmpID = $this->effectiveAddOrUpdate($injectionClass, $item, $values, $add);
                                    if ($tmpID && ($code = $this->processAfterInsertOrUpdate($injectionClass, $add)) !== null) {
                                        $this->addCheckWarning($code, $itemtype);
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }

        return $this->results;
    }


    /**
     * Flag the current line as partially injected and log the reason
     *
     * @param int $code     log label describing the reason
     * @param string  $itemtype itemtype that could not be written
     **/
    private function addCheckWarning(int $code, string $itemtype): void
    {
        $this->results['status']                     = self::WARNING;
        $this->results[self::ACTION_CHECK]['status'] = self::WARNING;
        $this->results[self::ACTION_CHECK][]         = [$code, $itemtype];
    }


    /**
     * Non empty values mapped to the Fields "dom" container of the primary item, when it is displayed
     * (the only container Fields checks when the item is created)
     *
     * @param array<string, mixed> $primary_values values of the primary item
     *
     * @return array<string, mixed>
     **/
    private function getFieldsDomContainerValues(array $primary_values): array
    {
        if (!class_exists('PluginFieldsContainer') || !class_exists('PluginFieldsContainerDisplayCondition')) {
            return [];
        }

        foreach ($this->values as $itemtype => $data) {
            if (!self::isFieldsContainerItemtype($itemtype)) {
                continue;
            }

            $container = new PluginFieldsContainer();
            if (!$container->getFromDB(self::getFieldsContainerId($itemtype)) || $container->fields['type'] !== 'dom') {
                continue;
            }

            $item = getItemForItemtype($this->primary_type);
            if ($item === false) {
                return [];
            }

            $item->input = $primary_values;
            if (!(new PluginFieldsContainerDisplayCondition())->computeDisplayContainer($item, $container->getID())) {
                return [];
            }

            $values  = [];
            $options = self::getInjectionClassInstance($itemtype)->getOptions($this->primary_type);
            foreach ($data as $key => $value) {
                //An empty value is left to the injection of the container itself
                if ($value == self::EMPTY_VALUE || self::findSearchOption($options, $key) === false) {
                    continue;
                }

                $values[$key] = $value;
            }

            return $values;
        }

        return [];
    }

    public static function isFieldsContainerItemtype(string $itemtype): bool
    {
        return is_a($itemtype, 'PluginFieldsAbstractContainerInstance', true);
    }


    public static function canWriteFieldsContainer(string $itemtype): bool
    {
        return class_exists('PluginFieldsProfile') && PluginFieldsProfile::getRightOnContainer(
            (int) $_SESSION['glpiactiveprofile']['id'],
            self::getFieldsContainerId($itemtype),
        ) > READ;
    }

    private static function getFieldsContainerId(string $itemtype): int
    {
        /** @var DBmysql $DB */
        global $DB;

        //The generated table stores its container id as the column default
        $columns = $DB->listFields(getTableForItemType($itemtype));

        return (int) ($columns['plugin_fields_containers_id']['Default'] ?? 0);
    }


    /**
    * Perform data injection into GLPI DB
    *
    * @param PluginDatainjectionInjectionInterface $injectionClass class which represents the object to inject
    * @param CommonDBTM $item the CommonDBTM object representing the itemtype to inject
    * @param array|string|false $values the values to inject
    * @param bool $add true to insert an object, false to update an existing object
    *
    * @return int|string the id of the object added or updated
   **/
    private function effectiveAddOrUpdate($injectionClass, $item, $values, $add = true)
    {

        //The plugin acts as the front controller here: rights must be checked before writing.
        //Skipped without a session, as the lib is also a programmatic entry point for scripts.
        if (Session::getLoginUserID() !== false) {
            $input = is_array($values) ? $values : [];
            //Fields values are only written once the parent item passed its own check
            if (self::isFieldsContainerItemtype($item::class)) {
                if (!self::canWriteFieldsContainer($item::class)) {
                    $this->addCheckWarning($add ? self::ERROR_CANNOT_IMPORT : self::ERROR_CANNOT_UPDATE, $item::class);
                    return 0;
                }
            } elseif ($add) {
                //Passing the input to can() makes the check cover the target entity
                if (!$item->can(-1, CREATE, $input)) {
                    $this->addCheckWarning(self::ERROR_CANNOT_IMPORT, $item::class);
                    return 0;
                }

                //On the update path the target id is known, so the per-item check also covers the entity scope
            } elseif (!isset($values['id']) || !$item->can($values['id'], UPDATE)) {
                $this->addCheckWarning(self::ERROR_CANNOT_UPDATE, $item::class);
                return 0;
            }
        }

        //Insert data using the standard add() method
        $toinject = [];
        $options  = $injectionClass->getOptions();

        foreach ($values as $key => $value) {
            $option = self::findSearchOption($options, $key);
            if (!empty($option) && isset($option['checktype']) && $option['checktype'] == self::FIELD_VIRTUAL) {
                break;
            }

            //CommonDBRelation are managed separately, so related field should be ignored
            // Ex : User -> groups_id -> Group_User
            // groups_id should not be injected in User (field contains group name (string))
            if (!empty($option) && isset($option['displaytype']) && $option['displaytype'] == 'relation') {
                continue;
            }

            if (!empty($option) && self::isFieldADropdown($option['displaytype']) && $value == self::EMPTY_VALUE) {
                //If field is a dropdown and value is '', then replace it by 0
                $toinject[$key] = 0;
            } else {
                // Skip empty values for fields that cannot accept empty strings during updates
                // Check if the field is nullable using the injection class method
                if ($value === self::EMPTY_VALUE && !$add && (method_exists($injectionClass, 'isNullable') && !$injectionClass->isNullable($key))) {
                    // Skip this field during update if value is empty and field is not nullable
                    continue;
                }

                $toinject[$key] = $value;
            }

            //for CommonDBRelation, keep items_id and itemtype and items_id_1
            if (
                $item instanceof CommonDBRelation
                && in_array($key, [
                    'items_id',
                    'itemtype',
                    $item::$items_id_1,
                ])
            ) {
                $toinject[$key] = $value;
            }

            // Normalize group assignment fields to GLPI relation payload keys.
            // Some search options do not expose a stable joinparams shape, but GLPI
            // still expects _groups_id/_groups_id_tech arrays when saving equipment groups.
            // Only apply to items using the AssignableItem trait.
            // Non-AssignableItem types store groups_id as a plain FK; skip array normalisation for them.
            if (
                in_array($key, ['groups_id_tech', 'groups_id', 'groups_id_normal'], true)
                && !empty($option)
                && isset($option['table'])
                && $option['table'] === getTableForItemType(Group::class)
                && Toolbox::hasTrait($item::class, AssignableItem::class)
            ) {
                $normalized_value = $toinject[$key];
                $group_type = null;
                if (isset($option['joinparams']['beforejoin']['joinparams']['condition']['NEWTABLE.type'])) {
                    $group_type = $option['joinparams']['beforejoin']['joinparams']['condition']['NEWTABLE.type'];
                }

                // Keep explicit technical group semantics from key or metadata.
                if ($key === 'groups_id_tech' || $group_type == Group_Item::GROUP_TYPE_TECH) {
                    $toinject['_groups_id_tech'] = [$normalized_value];
                } else {
                    $toinject['_groups_id'] = [$normalized_value];
                }

                unset($toinject[$key]);
            }

            //keep id in case of update
            if (!$add && $key === 'id') {
                $toinject[$key] = $value;
            }
        }

        $newID = null;
        if (method_exists($injectionClass, 'customimport')) {
            $newID = $injectionClass->customimport($toinject, $add, $this->rights);
        } elseif ($item instanceof CommonDropdown && $add && !($item instanceof SoftwareLicense)) {
            $newID = $item->import($toinject);

            // import() silently rejects items without a name (designation for devices): tell the user which field to map or fill
            $name_field = $item instanceof CommonDevice ? 'designation' : 'name';
            if ($newID <= 0 && empty($toinject[$name_field]) && empty($toinject['completename'])) {
                $option = self::findSearchOption($options, $name_field);
                $this->addCheckWarning(
                    self::ERROR_NAME_NOT_MAPPED,
                    sprintf(
                        __('%1$s - %2$s'),
                        $item::getTypeName(1),
                        $option['name'] ?? $name_field,
                    ),
                );
                $this->setValueForItemtype($item::class, 'id', 0);
                return 0; // reason already logged: no generic warning
            }
        } elseif ($add) {
            if ($newID = $item->add($toinject)) {
                self::logAddOrUpdate($item, $add);
            }
        } else {
            // allow to update locked fields from datainjection
            // for dynamic item if needed
            if ($item->maybeDynamic()) {
                unset($toinject['is_dynamic']);
            }

            if ($item->update($toinject)) {
                $newID = $toinject['id'];
                self::logAddOrUpdate($item, $add);
            }
        }

        if (!$newID) {
            $this->addCheckWarning(self::WARNING, $item::class);
        }

        $this->setValueForItemtype($item::class, 'id', $newID);
        return $newID;
    }


    /**
    * Add optional informations filled by the user
    *
    * @return void nothing
   **/
    private function addOptionalInfos()
    {

        foreach ($this->optional_infos as $itemtype => $data) {
            foreach ($data as $field => $value) {
                //Exception for template management
                //We've got the template id, not let's add the template name
                if ($field == 'templates_id') {
                    if (is_a($itemtype, CommonDBTM::class, true)) {
                        $item = new $itemtype();
                        if ($item->getFromDB($value)) {
                            $this->setValueForItemtype(
                                $itemtype,
                                'template_name',
                                $item->fields['template_name'],
                            );
                            $this->setValueForItemtype($itemtype, '_oldID', $value);
                        }
                    }
                } else {
                    $this->setValueForItemtype($itemtype, $field, $value);
                }

                $this->addSpecificOptionalInfos($itemtype, $field, $value);
            }
        }
    }

    /**
    * If an optional info need more processing (for example password)
    *
    * @param  $itemtype being injected
    * @param  $field the optional info field
    * @param  $value the optional info value
    * @return void nothing
    */
    protected function addSpecificOptionalInfos($itemtype, $field, $value) {}

    /**
    * Process dictionnaries if needed
    *
    * @since  2.1.6
    * @return bool
    */
    protected function processDictionnariesIfNeeded()
    {

        //If itemtype implements special process after type injection
        if (method_exists($this->injectionClass, 'processDictionnariesIfNeeded')) {
            //Invoke it
            return $this->injectionClass->processDictionnariesIfNeeded($this->values);
        }

        return true;
    }

    /**
    * Manage fields tagged as relations
    *
    * @return void nothing
   **/
    private function manageRelations()
    {

        foreach ($this->values as $itemtype => $data) {
            $injectionClass = self::getInjectionClassInstance($itemtype);
            //Get search options associated with the injectionClass
            $searchOptions = $injectionClass->getOptions($this->primary_type);

            foreach ($searchOptions as $option) {
                //If it's a relation
                if (
                    isset($option['displaytype'])
                    && $option['displaytype'] == 'relation'
                    && isset($this->values[$itemtype][$option['linkfield']])
                ) {
                    //Get the relation object associated with the field
                    //Add a new array for the relation object
                    $value = $this->getValueByItemtypeAndName($itemtype, $option['linkfield']);
                    $this->getFieldValue(
                        null,
                        $option['relationclass'],
                        $option,
                        $option['linkfield'],
                        $value,
                    );
                }
            }
        }
    }


    /**
    * Function to check if the data to inject already exists in DB
    *
    * @param object $injectionClass which represents type to inject
    * @param string $itemtype the itemtype to inject
    *
    * @return void nothing
   **/
    private function dataAlreadyInDB($injectionClass, $itemtype)
    {
        /** @var DBmysql $DB */
        global $DB;

        $continue = true;

        $injectionClass->getOptions($this->primary_type);

        //Add sql request checks specific to this itemtype
        $options['checks']   = $this->checks;
        $options['itemtype'] = $this->primary_type;

        //If injectionClass has a method to check if needed parameters are present
        $values = $this->getValuesForItemtype($itemtype);

        //If an itemtype needs special treatment (for example entity)
        if (method_exists($injectionClass, 'customDataAlreadyInDB')) {
            if ($res = $injectionClass->customDataAlreadyInDB($injectionClass, $values, $options)) {
                $this->setValueForItemtype($itemtype, 'id', $res);
            } else {
                $this->setValueForItemtype($itemtype, 'id', self::ITEM_NOT_FOUND);
            }
        } else {
            if (method_exists($injectionClass, 'checkParameters')) {
                $continue = $injectionClass->checkParameters($values, $options);
            }

            //Needed parameters are not present : not found
            if (!$continue) {
                $this->values[$itemtype]['id'] = self::ITEM_NOT_FOUND;
            } else {
                if (!is_a($itemtype, CommonDBTM::class, true)) {
                    throw new HttpException(500, 'Class ' . $itemtype . ' is not a valid class');
                }

                $item  = new $itemtype();
                $where = [];

                //If it's a computer device
                if ($item instanceof CommonDevice) {
                    $where['designation'] = $this->getValueByItemtypeAndName($itemtype, 'designation');
                } elseif ($item instanceof CommonDBRelation) {
                    //Type is a relation : check it this relation still exists
                    //Define the side of the relation to use
                    $side = method_exists($injectionClass, 'relationSide') ? $injectionClass->relationSide() : true;
                    if ($side) {
                        $source_id            = $item::$items_id_2;
                        $destination_id       = $item::$items_id_1;
                        $source_itemtype      = $item::$itemtype_2;
                        $destination_itemtype = $item::$itemtype_1;
                    } else {
                        $source_id            = $item::$items_id_1;
                        $destination_id       = $item::$items_id_2;
                        $source_itemtype      = $item::$itemtype_1;
                        $destination_itemtype = $item::$itemtype_2;
                    }

                    $where[$source_id]      = $this->getValueByItemtypeAndName($itemtype, $source_id);
                    $where[$destination_id] = $this->getValueByItemtypeAndName($itemtype, $destination_id);
                    if ($item->isField('itemtype')) {
                        $where[$source_itemtype] = $this->getValueByItemtypeAndName($itemtype, $source_itemtype);
                    }
                } else {
                    //Type is not a relation

                    //Type can be deleted
                    if ($injectionClass->maybeDeleted()) {
                        $where['is_deleted'] = 0;
                    }

                    //Type can be a template
                    if ($injectionClass->maybeTemplate()) {
                        $where['is_template'] = 0;
                    }

                    //Type can be assigned to an entity
                    if ($injectionClass->isEntityAssign()) {
                        //Type can be recursive
                        if ($injectionClass->maybeRecursive()) {
                            $where = array_merge(
                                $where,
                                getEntitiesRestrictCriteria(
                                    $injectionClass->getTable(),
                                    'entities_id',
                                    $this->getValueByItemtypeAndName($itemtype, 'entities_id'),
                                    true,
                                ),
                            );
                        } else {
                            //Type cannot be recursive
                            $where['entities_id'] = $this->getValueByItemtypeAndName($itemtype, 'entities_id');
                        }
                    }

                    //Add mandatory fields to the query only if it's the primary_type to be injected
                    if ($itemtype == $this->primary_type) {
                        foreach ($this->mandatory_fields[$itemtype] as $field => $is_mandatory) {
                            if ($is_mandatory) {
                                if ($item instanceof User && $field == "useremails_id") {
                                    $where['id'] = new QuerySubQuery([
                                        'SELECT' => 'users_id',
                                        'FROM'   => 'glpi_useremails',
                                        'WHERE'  => ['email' => $this->getValueByItemtypeAndName($itemtype, $field)],
                                    ]);
                                } elseif (
                                    $injectionClass instanceof AssetInjection
                                    && ($criterion = $injectionClass->getCustomFieldCriterion($field, $this->getValueByItemtypeAndName($itemtype, $field))) instanceof QueryExpression
                                ) {
                                    $where[] = $criterion;
                                } else {
                                    $where[$field] = $this->getValueByItemtypeAndName($itemtype, $field);
                                }
                            }
                        }
                    } else {
                        //Table contains an itemtype field
                        if ($injectionClass->isField('itemtype')) {
                            $where['itemtype'] = $this->getValueByItemtypeAndName($itemtype, 'itemtype');
                        }

                        //Table contains an items_id field
                        if ($injectionClass->isField('items_id')) {
                            $where['items_id'] = $this->getValueByItemtypeAndName($itemtype, 'items_id');
                        }
                    }

                    //Add additional parameters specific to this itemtype (or function checkPresent exists)
                    if (method_exists($injectionClass, 'checkPresent')) {
                        $extra = $injectionClass->checkPresent($this->values, $options);
                        if (is_array($extra)) {
                            if ($extra !== []) {
                                $where = array_merge($where, $extra);
                            }
                        } elseif (!empty($extra)) {
                            trigger_error(
                                sprintf(
                                    '%s::checkPresent() must return an array, %s returned instead.',
                                    $injectionClass::class,
                                    gettype($extra),
                                ),
                                E_USER_WARNING,
                            );
                        }
                    }
                }

                // Restrict to the items of the itemtype when its table is shared (generic assets)
                $where += $item::getSystemSQLCriteria();

                $result = $DB->request([
                    'FROM'  => $injectionClass->getTable(),
                    'WHERE' => $where,
                ]);

                if (count($result) > 0) {
                    $db_fields = $result->current();
                    if ($injectionClass instanceof AssetInjection) {
                        $db_fields += $injectionClass->getCustomFieldValues($db_fields);
                    }

                    foreach ($db_fields as $key => $value) {
                        $this->setValueForItemtype($itemtype, $key, $value, true);
                    }

                    $this->setValueForItemtype($itemtype, 'id', $db_fields['id']);
                } else {
                    $this->setValueForItemtype($itemtype, 'id', self::ITEM_NOT_FOUND);
                }
            }
        }
    }


    /**
    * Add fields coming for a template to the values to be injected
    *
    * @param string $itemtype the itemtype to inject
    *
    * @return void
   **/
    private function addTemplateFields($itemtype)
    {

        //If data inserted is not a template
        if (!$this->getValueByItemtypeAndName($itemtype, 'is_template')) {
            if (!is_a($itemtype, CommonDBTM::class, true)) {
                throw new HttpException(500, 'Class ' . $itemtype . ' is not a valid class');
            }

            $template    = new $itemtype();
            $template_id = $this->getValueByItemtypeAndName($itemtype, '_oldID');

            if ($template->getFromDB($template_id) && $itemtype != 'Entity') {
                unset($template->fields["id"]);
                unset($template->fields["date_mod"]);
                unset($template->fields["is_template"]);
                unset($template->fields["entities_id"]);

                foreach ($template->fields as $key => $value) {
                    if (
                        $value != self::EMPTY_VALUE
                        && (!isset($this->values[$itemtype][$key])
                        || $this->values[$itemtype][$key] == self::EMPTY_VALUE
                        || $this->values[$itemtype][$key] == self::DROPDOWN_EMPTY_VALUE)
                    ) {
                        //$value = Toolbox::addslashes_deep($value);
                        $this->setValueForItemtype($itemtype, $key, $value);
                    }
                }

                if (isset($this->values[$itemtype]['name'])) {
                    $name = autoName(
                        $this->values[$itemtype]['name'],
                        "name",
                        true,
                        $itemtype,
                        $this->values[$itemtype]['entities_id'],
                    );
                    $this->setValueForItemtype($itemtype, 'name', $name);
                }

                if (isset($this->values[$itemtype]['otherserial'])) {
                    $otherserial = autoName(
                        $this->values[$itemtype]['otherserial'],
                        "otherserial",
                        true,
                        $itemtype,
                        $this->values[$itemtype]['entities_id'],
                    );
                    $this->setValueForItemtype($itemtype, 'otherserial', $otherserial);
                }
            }
        }
    }


    /**
    * Log event into the history
    *
    * @param object $item the item to log
    * @param bool $add true if it's an add, false if it's an update
    *
    * @return void nothing
   **/
    public static function logAddOrUpdate($item, $add = true)
    {

        if ($item->dohistory) {
            $changes[0] = 0;

            $changes[2] = $add ? __('Add from CSV file', 'datainjection') : __('Update from CSV file', 'datainjection');
            $changes[1] = "";
            Log::history($item->fields['id'], $item::class, $changes);
        }
    }


    /**
    * Get label associated with an injection action
    *
    * @param string $action code as defined in the head of this file
    *
    * @return string label associated with the code
   **/
    public static function getActionLabel($action)
    {

        $actions = [self::IMPORT_ADD    => __('Add'),
            self::IMPORT_UPDATE => __('Update'),
            self::IMPORT_DELETE => __('Delete'),
        ];
        return $actions[$action] ?? "";
    }


    /**
    * Get label associated with an injection result
    *
    * @param string|int $type code as defined in the head of this file
    *
    * @return string label associated with the code
   **/
    public static function getLogLabel($type)
    {

        $message = "";

        switch ($type) {
            case self::ERROR_CANNOT_IMPORT:
                $message = __('No right to import data', 'datainjection');
                break;

            case self::ERROR_CANNOT_UPDATE:
                $message = __('No right to update data', 'datainjection');
                break;

            case self::ERROR_FIELDSIZE_EXCEEDED:
                $message = __('Size of the inserted value is to expansive', 'datainjection');
                break;

            case self::ERROR_IMPORT_REFUSED:
                $message = __('Import not allowed', 'datainjection');
                break;

            case self::ERROR_NAME_NOT_MAPPED:
                $message = __('Item not created: the following field is not mapped or is empty', 'datainjection');
                break;

            case self::WARNING_NETPORT_NOT_FOUND:
                $message = __('Network port not connected: no matching network equipment port found', 'datainjection');
                break;

            case self::WARNING_NETPORT_AMBIGUOUS:
                $message = __('Network port not connected: several network equipment ports match', 'datainjection');
                break;

            case self::WARNING_NETPORT_ALREADY_CONNECTED:
                $message = __('Network port not connected: the network equipment port is already connected to another port', 'datainjection');
                break;

            case self::FAILED:
                $message = __('Import failed', 'datainjection');
                break;

            case self::MANDATORY:
                $message = __('At least one mandatory field is not present', 'datainjection');
                break;

            case self::SUCCESS:
                $message = __('Data to insert are correct', 'datainjection');
                break;

            case self::TYPE_MISMATCH:
                $message = __('One data is not the good type', 'datainjection');
                break;

            case self::WARNING:
                $message = __('Warning', 'datainjection');
                break;

            case self::WARNING_NOTFOUND:
                $message = __('Data not found', 'datainjection');
                break;

            default:
                $message = __('Undetermined', 'datainjection');
                break;
        }

        return $message;
    }

    /**
    * Manage search options
   **/
    public static function addToSearchOptions(
        array $type_searchOptions,
        array $options,
        PluginDatainjectionInjectionInterface $injectionClass,
    ) {

        self::addTemplateSearchOptions($injectionClass, $type_searchOptions);

        //Add linkfield for theses fields : no massive action is allowed in the core, but they can be
        //imported using the commonlib
        $add_linkfield = ['comment' => 'comment',
            'notepad' => 'notepad',
        ];

        foreach ($type_searchOptions as $id => $tmp) {
            if (!is_array($tmp) || !isset($tmp['field']) || in_array($id, $options['ignore_fields'])) {
                unset($type_searchOptions[$id]);
            } else {
                if (in_array($tmp['field'], $add_linkfield)) {
                    $type_searchOptions[$id]['linkfield'] = $add_linkfield[$tmp['field']];
                }

                if (!in_array($id, $options['ignore_fields']) && $id < 1000) {
                    $type_searchOptions[$id]['injectable'] = isset($tmp['linkfield']) ? self::FIELD_INJECTABLE : self::FIELD_VIRTUAL;
                    //Some injection.class files are missing dropdown options. Set displaytype as dropdown if datatype is dropdown
                    //$tmp['displaytype'] is still empty. Set to prevent overwriting on next IF
                    if ((isset($tmp['datatype']) && $tmp['datatype'] == 'dropdown') && !isset($tmp['displaytype'])) {
                        $type_searchOptions[$id]['displaytype'] = 'dropdown';
                        $tmp['displaytype'] = 'dropdown';
                    }

                    //Some injection.class files are missing checktype for datetime fields.
                    //Without it, the value is never reformated/validated before being sent to the DB.
                    if ((isset($tmp['datatype']) && $tmp['datatype'] == 'datetime') && !isset($tmp['checktype'])) {
                        $type_searchOptions[$id]['checktype'] = 'datetime';
                        $tmp['checktype'] = 'datetime';
                    }

                    if (isset($tmp['linkfield']) && !isset($tmp['displaytype'])) {
                        $type_searchOptions[$id]['displaytype'] = 'text';
                    }

                    if (isset($tmp['linkfield']) && !isset($tmp['checktype'])) {
                        $type_searchOptions[$id]['checktype'] = 'text';
                    }
                }
            }
        }

        // Drop not injectable fields
        foreach ($type_searchOptions as $id => $tmp) {
            if (!isset($tmp['injectable']) || $tmp['injectable'] <= 0) {
                unset($type_searchOptions[$id]);
            }
        }

        foreach (['displaytype', 'checktype'] as $paramtype) {
            if (isset($options[$paramtype])) {
                foreach ($options[$paramtype] as $type => $tabsID) {
                    foreach ($tabsID as $tabID) {
                        $type_searchOptions[$tabID][$paramtype] = $type;
                    }
                }
            }
        }

        /*
        * Preserve only one option per linkfield, as mapping process is based on arrays indexed by linkfield.
        * This is a hack to handle behaviour explained in issue https://github.com/pluginsGLPI/datainjection/issues/121.
        *
        * Preserved option is "complename" if existing, or "name" if existing,
        * or first founded option for each linkfield.
        */
        $linkfield_preserved_option = array_fill_keys(array_column($type_searchOptions, 'linkfield'), null);
        foreach ($type_searchOptions as $option) {
            if (!array_key_exists('linkfield', $option)) {
                continue;
            }

            $linkfield = $option['linkfield'];

            if (
                null === $linkfield_preserved_option[$linkfield]
                || ('name' === $option['field'] && 'completename' !== $linkfield_preserved_option[$linkfield]['field'])
                || 'completename' === $option['field']
            ) {
                $linkfield_preserved_option[$linkfield] = $option;
            }
        }

        $type_searchOptions = array_filter(
            $type_searchOptions,
            fn($option) => in_array($option, $linkfield_preserved_option),
        );

        $main_itemtype = self::getItemtypeByInjectionClass($injectionClass);
        $main_table    = getTableForItemType($main_itemtype);
        foreach ($type_searchOptions as &$value) {
            $value_itemtype = $value['table'] === $main_table
                ? $main_itemtype
                : $value['itemtype'] ?? getItemTypeForTable($value['table']);
            $value_itemtype_name_singular = $value_itemtype::getTypeName(1);
            $value_itemtype_name_plural   = $value_itemtype::getTypeName(Session::getPluralNumber());
            if (
                $main_itemtype === $value_itemtype
                || $value['name'] === $value_itemtype_name_singular
                || $value['name'] === $value_itemtype_name_plural
            ) {
                continue;
            }

            $value['name'] = $value['name'] . " (" . $value_itemtype_name_singular . ")";
        }

        return $type_searchOptions;
    }


    /**
    * Add necessary search options for template management
    *
    * @param PluginDatainjectionInjectionInterface $injectionClass the injection class to use
    * @param array $tab the options tab, as an array (passed as a reference)
    *
    * @return void nothing
   **/
    public static function addTemplateSearchOptions($injectionClass, &$tab)
    {

        $itemtype = self::getItemtypeByInjectionClass($injectionClass);
        if (!is_a($itemtype, CommonDBTM::class, true)) {
            throw new HttpException(500, 'Class ' . $itemtype . ' is not a valid class');
        }

        $item     = new $itemtype();

        if ($item->maybeTemplate()) {
            $tab[300]['table']       = $item->getTable();
            $tab[300]['field']       = 'is_template';
            $tab[300]['linkfield']   = 'is_template';
            $tab[300]['name']        = __('is') . " " . __('Template') . " ?";
            $tab[300]['type']        = 'integer';
            $tab[300]['injectable']  = 1;
            $tab[300]['checktype']   = 'integer';
            $tab[300]['displaytype'] = 'bool';

            $tab[301]['table']       = $item->getTable();
            $tab[301]['field']       = 'template_name';
            $tab[301]['name']        = __('Template');
            $tab[301]['injectable']  = 1;
            $tab[301]['checktype']   = 'text';
            $tab[301]['displaytype'] = 'template';
            $tab[301]['linkfield']   = 'templates_id';
        }
    }


    /**
    * If itemtype injection needs to process things after data is written in DB
    *
    * @param PluginDatainjectionInjectionInterface $injectionClass the injection class to use
    * @param  $add true if an item is created, false if it's an update
    *
    * @return int|null log code of the rejected post-processing step, null if none
   **/
    private function processAfterInsertOrUpdate($injectionClass, $add = true): ?int
    {

        //If itemtype implements special process after type injection
        if (method_exists($injectionClass, 'processAfterInsertOrUpdate')) {
            //Invoke it: false is a generic failure, an int is the log code explaining it
            $result = $injectionClass->processAfterInsertOrUpdate($this->values, $add, $this->rights);
            if (is_int($result)) {
                return $result;
            }

            return $result === false ? self::WARNING : null;
        }

        return null;
    }
}
