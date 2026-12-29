<?php
session_start();

require_once(__DIR__ . '/../src/activity.php');
require_once(__DIR__ . '/../src/tracer.php');
require_once(__DIR__ . '/../src/auth.php');
require_once(__DIR__ . '/../src/employer.php');
require_once(__DIR__ . '/../src/redirect.php');
require_once(__DIR__ . '/../src/session.php');
require_once(__DIR__ . '/../src/csrf.php');

define('BASE_URL','http://localhost/beacon');


//Require Composer Autoload
require_once(__DIR__ . '/../vendor/autoload.php');

//Load .env from the root directory (one level up from config/)
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->load();

//Define constants using the .env variables, with fallbacks just in case
define('DB_HOST', $_ENV['DB_HOST'] ?? '');
define('DB_NAME', $_ENV['DB_NAME'] ??'');
define('DB_USER', $_ENV['DB_USER'] ?? '');
define('DB_PASS', $_ENV['DB_PASS'] ?? ''); // Note: DB_PASS constant, but DB_PASSWORD in .env


try{
    $pdo =new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" .DB_NAME, DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
}catch(PDOException $e){
    die("Connection failed: " . $e->getMessage());
}
?>