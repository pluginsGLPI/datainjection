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

<<<<<<< HEAD
Session::checkRight(PluginDatainjectionClientInjection::$rightname, READ);
=======
use Glpi\Exception\Http\AccessDeniedHttpException;
use Glpi\Exception\Http\BadRequestHttpException;

Session::checkRight("plugin_datainjection_use", READ);
>>>>>>> c784dc8 (Fix - Injection form checks and CSV exports (#717))

Html::header(
    __('Data injection', 'datainjection'),
    $_SERVER["PHP_SELF"],
    "tools",
    "plugindatainjectionmenu",
    "client",
);

if (isset($_SESSION['datainjection']['go'])) {
    $model = PluginDatainjectionSession::unserialize($_SESSION['datainjection']['currentmodel']);
    PluginDatainjectionClientInjection::showInjectionForm($model, $_SESSION['glpiactive_entity']);
} elseif (isset($_POST['upload'])) {
    $model = new PluginDatainjectionModel();
    $models_id = (int) ($_POST['id'] ?? 0);
    if ($models_id <= 0) {
        throw new BadRequestHttpException();
    }

    //Injection users may lack the model management right: only check the model itself is visible
    if (!$model->getFromDB($models_id) || !$model->canViewItem()) {
        throw new AccessDeniedHttpException();
    }

    $_SESSION['datainjection']['infos'] = ($_POST['info'] ?? []);

    //If additional informations provided : check if mandatory infos are present
    if (!$model->checkMandatoryFields($_SESSION['datainjection']['infos'])) {
        Session::addMessageAfterRedirect(
            __s('One mandatory field is not filled', 'datainjection'),
            true,
            ERROR,
            true,
        );
    } elseif (
        isset($_FILES['filename']['name'])
        && $_FILES['filename']['name']
         && $_FILES['filename']['tmp_name']
            && !$_FILES['filename']['error']
               && $_FILES['filename']['size']
    ) {
        $uploaded_filename = $_FILES['filename']['name'];

        //Read file using automatic encoding detection, and do not delete file once readed
        $options = [
            'file_encoding' => $_POST['file_encoding'],
            'mode'          => PluginDatainjectionModel::PROCESS,
            'delete_file'   => false,
        ];
        $response = $model->processUploadedFile($options);
        $model->cleanData();

        if ($response) {
            //File uploaded successfully and matches the given model : switch to the import tab
            $_SESSION['datainjection']['file_name']    = $uploaded_filename;
            $_SESSION['datainjection']['step']         = PluginDatainjectionClientInjection::STEP_PROCESS;
            //Store model in session for injection
            $_SESSION['datainjection']['currentmodel'] = serialize($model);
            $_SESSION['datainjection']['go']           = true;
        } else {
            //Got back to the file upload page
            $_SESSION['datainjection']['step'] = PluginDatainjectionClientInjection::STEP_UPLOAD;
        }
    } else {
        Session::addMessageAfterRedirect(
            __s('The file could not be found (Maybe it exceeds the maximum size allowed)', 'datainjection'),
            true,
            ERROR,
            true,
        );
    }

    Html::back();
} elseif (isset($_POST['finish']) || isset($_POST['cancel'])) {
    PluginDatainjectionSession::removeParams();
    Html::redirect(Toolbox::getItemTypeFormURL('PluginDatainjectionClientInjection'));
} else {
    if (isset($_GET['id'])) { // Allow link to a model
        PluginDatainjectionSession::setParam('models_id', $_GET['id']);
    }

    $clientInjection = new PluginDatainjectionClientInjection();
    $clientInjection->title();
    $clientInjection->showForm(0);
}

Html::footer();
