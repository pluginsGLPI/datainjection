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

// Direct access to file
if (strpos((string) $_SERVER['PHP_SELF'], "dropdownMandatory.php")) {
    header("Content-Type: text/html; charset=UTF-8");
    Html::header_nocache();
}

<<<<<<< HEAD
Session::checkCentralAccess();
=======
Session::checkRight(PluginDatainjectionClientInjection::$rightname, READ);
// Reads the session only: release it so that the calls of a tab run in parallel
Session::writeClose();
>>>>>>> c784dc8 (Fix - Injection form checks and CSV exports (#717))
PluginDatainjectionInjectionType::showMandatoryCheckbox($_POST);
