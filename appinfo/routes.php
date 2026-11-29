<?php
declare(strict_types=1);

return [
    'routes' => [
        ['name' => 'page#index', 'url' => '/', 'verb' => 'GET'],
        ['name' => 'status#show', 'url' => '/api/status', 'verb' => 'GET'],
        ['name' => 'analytics#show', 'url' => '/api/analytics', 'verb' => 'GET'],
    ],
];
