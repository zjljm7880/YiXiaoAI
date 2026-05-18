<?php
if (function_exists('opcache_reset')) {
    opcache_reset();
    echo '{"opcache":true,"message":"opcache_reset done"}';
} else {
    echo '{"opcache":false,"message":"no opcache"}';
}
exit;
