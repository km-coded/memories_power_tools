<?php
declare(strict_types=1);

return [
    'routes' => [
        ['name' => 'page#index', 'url' => '/', 'verb' => 'GET'],
        ['name' => 'status#show', 'url' => '/api/status', 'verb' => 'GET'],
        ['name' => 'analytics#show', 'url' => '/api/analytics', 'verb' => 'GET'],
        ['name' => 'photos#index', 'url' => '/api/photos', 'verb' => 'GET'],
        ['name' => 'settings#show', 'url' => '/api/settings', 'verb' => 'GET'],
        ['name' => 'settings#save', 'url' => '/api/settings', 'verb' => 'POST'],
        ['name' => 'settings#diagnostics', 'url' => '/api/diagnostics', 'verb' => 'GET'],
        ['name' => 'photos#saveFix', 'url' => '/api/photofix', 'verb' => 'POST'],
        ['name' => 'photos#removeFix', 'url' => '/api/photofix/remove', 'verb' => 'POST'],
        ['name' => 'photos#lensfunSearch', 'url' => '/api/lensfun', 'verb' => 'GET'],
        ['name' => 'settings#folders', 'url' => '/api/folders', 'verb' => 'GET'],
        ['name' => 'settings#lensFixes', 'url' => '/api/lensfix', 'verb' => 'GET'],
        ['name' => 'settings#saveLensFix', 'url' => '/api/lensfix', 'verb' => 'POST'],
        ['name' => 'settings#removeLensFix', 'url' => '/api/lensfix/{id}', 'verb' => 'DELETE'],
        ['name' => 'settings#exifIndex', 'url' => '/api/exifindex', 'verb' => 'GET'],
        ['name' => 'settings#grouping', 'url' => '/api/grouping', 'verb' => 'GET'],
    ],
];
