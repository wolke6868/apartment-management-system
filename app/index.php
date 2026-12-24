<?php

// Errors belong in the log, never in a response, whatever the server's php.ini says.
ini_set('display_errors', '0');

require_once 'vanvo/config/config.php';
require_once 'vanvo/helpers/SecurityHeaders.php';
require_once 'vanvo/helpers/Escape.php';
require_once 'vanvo/helpers/RequestLimit.php';
SecurityHeaders::send();
RequestLimit::enforce(); // before the session: an oversized request has no fields left to check
require_once 'vanvo/config/Database.php';
require_once 'vanvo/config/Controller.php';
require_once 'vanvo/config/App.php';
require_once 'vanvo/helpers/PasswordHelper.php';
require_once 'vanvo/helpers/Email.php';
require_once 'vanvo/helpers/MediaStorage.php';
require_once 'vanvo/helpers/UploadHelper.php';
require_once 'vanvo/helpers/CsvHelper.php';
require_once 'vanvo/helpers/Input.php';
require_once 'vanvo/helpers/Csrf.php';
require_once 'vanvo/helpers/SessionHelper.php';
require_once 'vanvo/helpers/Auth.php';
require_once 'vanvo/helpers/ResidentInput.php';
require_once 'vanvo/helpers/RoomTakenException.php';
require_once 'vanvo/services/BillingService.php';
// Khởi chạy App
$init = new App();
?>