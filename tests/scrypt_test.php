<?php
declare(strict_types=1);

// php tests/scrypt_test.php
define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/app/Services/Scrypt.php';

use App\Services\Scrypt;

$expected = 'fdbabe1c9d3472007856e7190d01e9fe7c6ad7cbc8237830e77376634b3731622eaf30d92e22a3886ff109279d9830dac727afb94a83ee6d8360cbdfa2cc0640';
$got = bin2hex(Scrypt::derive('password', 'NaCl', 1024, 8, 16, 64));
echo $got === $expected ? "scrypt RFC7914 vector: OK\n" : "scrypt MISMATCH\n$got\n";
exit($got === $expected ? 0 : 1);
