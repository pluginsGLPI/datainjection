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

use Glpi\Application\View\TemplateRenderer;
use Symfony\Component\HttpFoundation\Response;

use function Safe\fclose;
use function Safe\fopen;
use function Safe\fputcsv;
use function Safe\rewind;
use function Safe\stream_get_contents;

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

class PluginDatainjectionModelcsv extends CommonDBChild
{
    public static $rightname = "plugin_datainjection_model";

    public $specific_fields;

    // From CommonDBChild
    public static $itemtype  = 'PluginDatainjectionModel';

    public static $items_id  = 'models_id';

    public $dohistory        = true;


    public function getEmpty()
    {

        $this->fields['delimiter']         = ';';
        $this->fields['is_header_present'] = 1;

        return true;
    }

    public function init() {}


    //---- Getters -----//

    public function getDelimiter()
    {

        return $this->fields["delimiter"];
    }


    public function isHeaderPresent()
    {

        return $this->fields["is_header_present"];
    }


    /**
    * If a Sample could be generated
   **/
    public function haveSample()
    {

        return $this->fields["is_header_present"];
    }


    /**
    * Display Sample
    *
    * @param PluginDatainjectionModel $model     PluginDatainjectionModel object
   **/
    public function showSample(PluginDatainjectionModel $model): Response
    {

        $headers = PluginDatainjectionMapping::getMappingsSortedByRank($model->fields['id']);
        $handle  = fopen('php://temp', 'r+');
        fputcsv($handle, array_map(PluginDatainjectionClientInjection::escapeCsvFormula(...), $headers), $this->getDelimiter());
        rewind($handle);
        $sample = stream_get_contents($handle);
        fclose($handle);

        return new Response($sample, Response::HTTP_OK, [
            'Content-Disposition'       => 'attachment; filename="' . str_replace(' ', '_', $model->getName()) . '.csv"',
            'Content-Type'              => 'text/comma-separated-values',
            'Content-Transfer-Encoding' => 'UTF-8',
            'Content-Length'            => strlen($sample),
            'Pragma'                    => 'no-cache',
            'Cache-Control'             => 'no-store, no-cache, must-revalidate, post-check=0, pre-check=0',
            'Expires'                   => '0',
        ]);
    }


    /**
    * Check if filename ends with .csv
    *
    * @param string $filename  the filename
    *
    * @return boolean true if name is correct, false is not
   **/
    public function checkFileName($filename)
    {

        return (!strstr(strtolower(substr($filename, strlen($filename) - 4)), '.csv'));
    }


    /**
    * Get CSV's specific ID for a model
    * If row doesn't exists, it creates it
    *
    * @param int $models_id the model ID
    *
    * @return int the ID of the row in glpi_plugin_datainjection_modelcsv
   **/
    public function getFromDBByModelID(int $models_id): int
    {
        /** @var DBmysql $DB */
        global $DB;

        $iterator = $DB->request([
            'SELECT' => 'id',
            'FROM'   => $this->getTable(),
            'WHERE'  => ['models_id' => $models_id],
            'LIMIT'  => 1,
        ]);

        if (count($iterator) > 0) {
            $id = (int) $iterator->current()['id'];
            $this->getFromDB($id);
        } else {
            $this->getEmpty();
            $tmp = $this->fields;
            $tmp['models_id'] = $models_id;
            $id  = (int) $this->add($tmp);
            $this->getFromDB($id);
        }

        return $id;
    }


    /**
    * @param PluginDatainjectionModel $model              PluginDatainjectionModel object
    * @param array $options   array
   **/
    public function showAdditionnalForm(PluginDatainjectionModel $model, $options = [])
    {
        $id = $this->getFromDBByModelID($model->fields['id']);
        $canedit = $this->can($id, UPDATE);

        $data = [
            'canedit' => $canedit,
            'is_header_present' => $this->isHeaderPresent(),
            'delimiter' => $this->getDelimiter(),
        ];

        TemplateRenderer::getInstance()->display('@datainjection/modelcsv_additional_form.html.twig', $data);
    }


    /**
    * @param array $fields
   **/
    public function saveFields($fields)
    {

        $csv                      = clone $this;
        $tmp['models_id']         = $fields['id'];
        $tmp['delimiter']         = $fields['delimiter'];
        $tmp['is_header_present'] = $fields['is_header_present'];
        $csv->getFromDBByModelID($fields['id']);
        $tmp['id']                = $csv->fields['id'];
        $csv->update($tmp);
    }
}
