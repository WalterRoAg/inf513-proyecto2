<?php
return [
    'default' => 'local',
    'disks' => [
        'local' => ['driver' => 'local', 'root' => storage_path('app/private'), 'throw' => true],
        'public' => ['driver' => 'local', 'root' => storage_path('app/public'), 'visibility' => 'public', 'throw' => true],
    ],
    'links' => [],
];
