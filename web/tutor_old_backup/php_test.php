<?php
echo "Test Output";
file_put_contents(__DIR__ . '/php_test_result.txt', date('Y-m-d H:i:s') . " - test\n");
