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
use Glpi\Debug\Profile;
use Glpi\Error\ErrorHandler;
use Safe\Exceptions\FilesystemException;
use Safe\Exceptions\InfoException;

use function Safe\fclose;
use function Safe\filesize;
use function Safe\fopen;
use function Safe\fputcsv;
use function Safe\ini_set;
use function Safe\json_decode;
use function Safe\json_encode;
use function Safe\readfile;
use function Safe\realpath;
use function Safe\tempnam;
use function Safe\unlink;

class PluginDatainjectionClientInjection
{
    public static string $rightname = "plugin_datainjection_use";

    public const STEP_UPLOAD  = 0;

    public const STEP_PROCESS = 1;

    public const STEP_RESULT  = 2;

    /**
    * Print a good title for group pages
    *
    *@return void nothing (display)
   **/
    public function title(): void
    {
        /** @var array $CFG_GLPI */
        global $CFG_GLPI;

        $buttons =  [];
        $title   = "";

        if (Session::haveRight(static::$rightname, UPDATE)) {
            $url           = Toolbox::getItemTypeSearchURL('PluginDatainjectionModel');
            $buttons[$url] = PluginDatainjectionModel::getTypeName();
            $title         = "";
            Html::displayTitle(
                plugin_datainjection_geturl() . "pics/datainjection.png",
                PluginDatainjectionModel::getTypeName(),
                $title,
                $buttons,
            );
        }
    }


    public function showForm($ID, $options = [])
    {
        /** @var array $CFG_GLPI */
        global $CFG_GLPI;

        TemplateRenderer::getInstance()->display('@datainjection/clientinjection.html.twig', [
            'form_action' => Toolbox::getItemTypeFormURL(self::class),
            'models' => PluginDatainjectionModel::getModels(Session::getLoginUserID(), 'name', $_SESSION['glpiactive_entity'], false),
            'can_create_model' => Session::haveRight(PluginDatainjectionModel::$rightname, CREATE),
            'model_type_name' => PluginDatainjectionModel::getTypeName(),
            'models_id' => PluginDatainjectionSession::getParam('models_id'),
            'step' => PluginDatainjectionSession::getParam('step'),
            'upload_url' => $CFG_GLPI['root_doc'] . "/plugins/datainjection/ajax/dropdownSelectModel.php",
            'result_url' => $CFG_GLPI['root_doc'] . "/plugins/datainjection/ajax/results.php",
            'params' => ['models_id' => PluginDatainjectionSession::getParam('models_id')],
            'upload_step' => self::STEP_UPLOAD,
            'result_step' => self::STEP_RESULT,
        ]);
    }


    /**
    * @param array $options
   **/
    public static function showUploadFileForm($options = [])
    {
        $add_form = (isset($options['add_form']) && $options['add_form']);
        $confirm  = ($options['confirm'] ?? false);
        $url      = (($confirm == 'creation') ? Toolbox::getItemTypeFormURL('PluginDatainjectionModel')
                                                : Toolbox::getItemTypeFormURL(self::class));

        $data = [
            'add_form' => $add_form,
            'url' => $url,
            'models_id' => $options['models_id'] ?? null,
            'confirm' => $confirm,
            'submit_label' => $options['submit'] ?? __('Launch the import', 'datainjection'),
            'file_encoding_values' => PluginDatainjectionDropdown::getFileEncodingValue(),
        ];

        TemplateRenderer::getInstance()->display('@datainjection/clientinjection_upload_file.html.twig', $data);
    }


    /**
    * @param PluginDatainjectionModel $model PluginDatainjectionModel object
    * @param int $entities_id
   **/
    public static function showInjectionForm(PluginDatainjectionModel $model, $entities_id)
    {
        /** @var array $CFG_GLPI */
        global $CFG_GLPI;

        if (!PluginDatainjectionSession::getParam('infos')) {
            PluginDatainjectionSession::setParam('infos', []);
        }

        $nblines = PluginDatainjectionSession::getParam('nblines');

        //Read all CSV lines into session for batch processing
        $backend = $model->getBackend();
        $model->loadSpecificModel();
        $backend->openFile();

        $lines = [];
        $line  = $backend->getNextLine();

        //If header is present, skip it
        if ($model->getSpecificModel()->isHeaderPresent()) {
            $line = $backend->getNextLine();
        }

        while ($line != null) {
            $lines[] = $line;
            $line    = $backend->getNextLine();
        }

        $backend->closeFile();

        //Store lines in session for batch processing
        PluginDatainjectionSession::setParam('injection_lines', json_encode($lines));
        PluginDatainjectionSession::setParam('injection_results', json_encode([]));
        PluginDatainjectionSession::setParam('injection_error_lines', json_encode([]));

        $batch_url  = $CFG_GLPI['root_doc'] . "/plugins/datainjection/ajax/inject_batch.php";
        $result_url = $CFG_GLPI['root_doc'] . "/plugins/datainjection/ajax/results.php";

        TemplateRenderer::getInstance()->display('@datainjection/clientinjection_injection.html.twig', [
            'model_name' => $model->fields['name'],
            'nblines'    => $nblines,
            'model_id'   => $model->fields['id'],
            'batch_url'  => $batch_url,
            'result_url' => $result_url,
            'plugin_url' => plugin_datainjection_geturl(),
        ]);

        echo "<span id='span_injection' name='span_injection'></span>";
    }


    /**
    * Process a batch of injection lines.
    *
    * @param int $offset     Starting line offset
    * @param int $batch_size Number of lines to process in this batch
    *
    * @return array JSON-serializable result with progress info
   **/
    public static function processBatch(int $offset, int $batch_size): array
    {
        try {
            ini_set("max_execution_time", "0");
        } catch (InfoException $infoException) {
            ErrorHandler::logCaughtException($infoException);
        }

        Profile::getCurrent()->disable();

        $model = PluginDatainjectionSession::unserialize($_SESSION['datainjection']['currentmodel']);
        $model->loadSpecificModel();

        $entities_id = $_SESSION['glpiactive_entity'];
        $lines_json  = PluginDatainjectionSession::getParam('injection_lines');
        $lines       = json_decode($lines_json, true);

        $results_json     = PluginDatainjectionSession::getParam('injection_results');
        $results          = json_decode($results_json, true) ?: [];
        $error_lines_json = PluginDatainjectionSession::getParam('injection_error_lines');
        $error_lines      = json_decode($error_lines_json, true) ?: [];

        $engine = new PluginDatainjectionEngine(
            $model,
            PluginDatainjectionSession::getParam('infos'),
            $entities_id,
        );

        $header_offset = $model->getSpecificModel()->isHeaderPresent() ? 2 : 1;
        $total         = count($lines);
        $end           = min($offset + $batch_size, $total);

        for ($i = $offset; $i < $end; $i++) {
            $injectionline = $i + $header_offset;
            try {
                $result = $engine->injectLine($lines[$i][0], $injectionline);
            } catch (Throwable $e) {
                ErrorHandler::logCaughtException($e);
                $result = [
                    'status' => PluginDatainjectionCommonInjectionLib::FAILED,
                    'line'   => $injectionline,
                ];
            }

            $results[]     = $result;

            if ($result['status'] != PluginDatainjectionCommonInjectionLib::SUCCESS) {
                $error_lines[] = $lines[$i][0];
            }
        }

        //Store updated results
        PluginDatainjectionSession::setParam('injection_results', json_encode($results));
        PluginDatainjectionSession::setParam('injection_error_lines', json_encode($error_lines));

        $done     = ($end >= $total);
        $progress = $total > 0 ? round(($end / $total) * 100, 1) : 100;

        if ($done) {
            //Finalize: move results to the standard session params, clean up
            PluginDatainjectionSession::setParam('results', json_encode($results));
            PluginDatainjectionSession::setParam('error_lines', json_encode($error_lines));

            $_SESSION['datainjection']['step'] = self::STEP_RESULT;
            unset($_SESSION['datainjection']['go']);

            //Delete CSV file
            $backend = $model->getBackend();
            $backend->deleteFile();
        }

        Profile::getCurrent()->enable();

        return [
            'progress'  => $progress,
            'done'      => $done,
            'offset'    => $end,
            'total'     => $total,
            'processed' => $end,
        ];
    }


    /**
    * to be used instead of Toolbox::stripslashes_deep to reduce memory usage
    * execute stripslashes in place (no copy)
    *
    * @param array|string|null $value array of value
    */
    public static function stripslashes_array(&$value) // phpcs:ignore
    {

        if (is_array($value)) {
            foreach (array_keys($value) as $key) {
                self::stripslashes_array($value[$key]);
            }
        } elseif (!is_null($value)) {
            $value = stripslashes($value);
        }
    }


    /**
    * @param PluginDatainjectionModel $model  PluginDatainjectionModel object
   **/
    public static function showResultsForm(PluginDatainjectionModel $model)
    {
        /** @var array $CFG_GLPI */
        global $CFG_GLPI;

        $results     = json_decode(PluginDatainjectionSession::getParam('results'), true);
        self::stripslashes_array($results);
        $error_lines = json_decode(PluginDatainjectionSession::getParam('error_lines'), true);
        self::stripslashes_array($error_lines);

        $ok = true;
        foreach ($results as $result) {
            if ($result['status'] != PluginDatainjectionCommonInjectionLib::SUCCESS) {
                $ok = false;
                break;
            }
        }

        $from_url = plugin_datainjection_geturl() . "front/clientinjection.form.php";
        $plugin      = new Plugin();

        $data = [
            'ok'            => $ok,
            'from_url'      => $from_url,
            'popup_url'     => plugin_datainjection_geturl() . "front/popup.php?popup=log&models_id=" . $model->fields['id'],
            'model_id'      => $model->fields['id'],
            'has_pdf'       => $plugin->isActivated('pdf'),
            'has_errors'    => !in_array($error_lines, ['', '0', []], true),
        ];

        TemplateRenderer::getInstance()->display('@datainjection/clientinjection_result.html.twig', $data);
    }

    public static function escapeCsvFormula(mixed $value): mixed
    {
        if (is_string($value) && isset($value[0]) && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }

        return $value;
    }

    private static function writeErrorsCsv(string $dir, array $error_lines, array $headers, string $delimiter): string
    {
        $upload_dir = realpath($dir);
        // tempnam() silently falls back to the system temp dir when the target dir is unusable
        if (!is_writable($upload_dir)) {
            throw new FilesystemException(sprintf('Upload directory "%s" is not writable.', $dir));
        }

        $file = tempnam($upload_dir, 'ERR');
        $tmpfile = null;
        try {
            $tmpfile = fopen($file, 'w');

            if ($headers !== []) {
                fputcsv($tmpfile, array_map(self::escapeCsvFormula(...), $headers), $delimiter);
            }

            foreach ($error_lines as $line) {
                fputcsv($tmpfile, array_map(self::escapeCsvFormula(...), $line), $delimiter);
            }

            fclose($tmpfile);
        } catch (FilesystemException $filesystemException) {
            self::discardErrorsCsv($tmpfile, $file);
            throw $filesystemException;
        }

        return $file;
    }

    /**
     * @param resource|null $handle
     */
    private static function discardErrorsCsv($handle, string $file): void
    {
        // Cleanup failures are swallowed so they never mask the original write error
        try {
            if (is_resource($handle)) {
                fclose($handle);
            }
        } catch (FilesystemException) {
        }

        if (!file_exists($file)) {
            return;
        }

        try {
            unlink($file);
        } catch (FilesystemException) {
        }
    }

    public static function exportErrorsInCSV()
    {

        $error_lines = json_decode(PluginDatainjectionSession::getParam('error_lines'), true);
        self::stripslashes_array($error_lines);

        if (!in_array($error_lines, ['', '0', []], true)) {
            $model   = PluginDatainjectionSession::unserialize(PluginDatainjectionSession::getParam('currentmodel'));
            $backend = $model->getBackend();
            $headers = $backend->isHeaderPresent()
                ? PluginDatainjectionMapping::getMappingsSortedByRank($model->fields['id'])
                : [];

            try {
                $file = self::writeErrorsCsv(PLUGIN_DATAINJECTION_UPLOAD_DIR, $error_lines, $headers, $backend->getDelimiter());
            } catch (FilesystemException $e) {
                ErrorHandler::logCaughtException($e);
                Session::addMessageAfterRedirect(
                    __s('Unable to generate the error file', 'datainjection'),
                    false,
                    ERROR,
                );
                Html::back();
            }

            header('Content-disposition: attachment; filename=Errors.csv');
            header('Content-Type: application/octet-stream');
            header('Content-Transfer-Encoding: fichier');
            header('Content-Length: ' . filesize($file));
            header('Pragma: no-cache');
            header('Cache-Control: no-store, no-cache, must-revalidate, post-check=0, pre-check=0');
            header('Expires: 0');
            try {
                readfile($file);
            } finally {
                unlink($file);
            }
        }
    }
}
