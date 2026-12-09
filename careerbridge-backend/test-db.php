<?php
$c = require "config/database.php";

try {
    $dsn = "mysql:host={$c['host']};port={$c['port']};dbname={$c['database']};charset={$c['charset']}";
    $pdo = new PDO($dsn, $c['username'], $c['password'], $c['options']);
    echo "DATABASE CONNECTION SUCCESSFUL\n";
} catch (Throwable $e) {
    echo "DATABASE CONNECTION FAILED: " . $e->getMessage() . "\n";
    exit(1);
}
