<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// Di XAMPP proyek dapat dibuka sebagai /NAMA_FOLDER/ karena .htaccess di folder utama meneruskan permintaan ke
// public/. Tanpa penyesuaian ini Laravel tidak mengenali alamat dasarnya.
$base = strstr($_SERVER['SCRIPT_NAME'] ?? '', '/public/index.php', true);
if ($base !== false && ! str_starts_with($_SERVER['REQUEST_URI'] ?? '', "$base/public/")) {
    $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = "$base/index.php";
}

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
