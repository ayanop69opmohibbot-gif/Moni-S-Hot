<?php
// PDO connection to the MySQL database.
function db_config(): array
{
    static $config = null;
    if ($config === null) {
        $config = require __DIR__ . '/config.php';
    }
    return $config;
}

function db_connect(): PDO
{
    $c = db_config();
    $dsn = 'mysql:host=' . $c['host'] . ';port=' . $c['port']
         . ';dbname=' . $c['name'] . ';charset=' . $c['charset'];

    return new PDO($dsn, $c['user'], $c['pass'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
}
