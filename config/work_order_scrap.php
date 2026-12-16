<?php

return [
    // Share and back up this directory across every application process/node.
    // The store adds a connection/server/database namespace below this root.
    'path' => env('WORK_ORDER_OPERATIONAL_PATH', storage_path('app/work-order-operations')),
];
