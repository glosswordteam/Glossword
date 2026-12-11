<?php

/** Serve the common and administration scripts as one classic JavaScript file. */
$common_script = __DIR__ . '/templates/common/scripts.js';
$admin_script = __DIR__ . '/gw_temp/t/gw_admin/scripts.js';

if (!is_readable($common_script) || !is_readable($admin_script)) {
    http_response_code(404);
    return;
}

header('Content-Type: text/javascript; charset=UTF-8');
readfile($common_script);
echo "\n;\n";
readfile($admin_script);
