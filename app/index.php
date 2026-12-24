<?php

require_once 'vanvo/config/config.php';
require_once 'vanvo/config/Database.php';
require_once 'vanvo/config/Controller.php';
require_once 'vanvo/config/App.php';
require_once 'vanvo/helpers/PasswordHelper.php';
require_once 'vanvo/helpers/Email.php';
require_once 'vanvo/helpers/Csrf.php';
require_once 'vanvo/helpers/SessionHelper.php';
require_once 'vanvo/helpers/Auth.php';
// Khởi chạy App
$init = new App();
?>