<?php

/*
 * jQuery File Upload Plugin PHP Example
 * https://github.com/blueimp/jQuery-File-Upload
 *
 * Copyright 2010, Sebastian Tschan
 * https://blueimp.net
 *
 * Licensed under the MIT license:
 * https://opensource.org/licenses/MIT
 */

require_once '../../../../videos/configuration.php';
require_once '../../../../objects/functions.php';
require_once '../../../../objects/Encoder.php';
require_once '../../../../objects/Login.php';

if(!Login::isLogged()){
    die("Not login");
}
convertDates();
$_FILES['upl'] = array();
$_FILES['upl']['error'] = 0;

$name = $_POST['file'] ?? '';
if (!is_string($name) || $name === '' || $name[0] === '.' || preg_match('~[/\\\\\x00-\x1f]~', $name)) {
    http_response_code(400);
    header('Content-Type: application/json');
    die(json_encode(['error' => true, 'msg' => 'Invalid upload name.']));
}
$_FILES['upl']['name'] = $name;
$_FILES['upl']['tmp_name'] = $global['systemRootPath'] . "videos/chunk/" . Login::getStreamerId() . "/" . $_FILES['upl']['name'];

$forceRename = true;

require_once '../../../upload.php';
