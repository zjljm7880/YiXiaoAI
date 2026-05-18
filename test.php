<?php
echo "Hello World";
file_put_contents(__DIR__ . '/test_output.txt', date('Y-m-d H:i:s') . " - test\n");
