<?php
$c = require "config/database.php";

echo "Host: " . $c["host"] . "\n";
echo "Database: " . $c["database"] . "\n";
echo "Username: " . $c["username"] . "\n";
echo "Password length: " . strlen($c["password"]) . "\n";
echo "CB_DB_USER environment variable: " . (getenv("CB_DB_USER") !== false ? "SET" : "NOT SET") . "\n";
echo "CB_DB_PASS environment variable: " . (getenv("CB_DB_PASS") !== false ? "SET" : "NOT SET") . "\n";
