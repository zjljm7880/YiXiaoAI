<?php
if (function_exists('opcache_reset')) {
    opcache_reset();
    echo '{"opcache":true,"message":"opcache_reset() called successfully"}';
} else {
    echo '{"opcache":false,"message":"opcache not available"}';
}
