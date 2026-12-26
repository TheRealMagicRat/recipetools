<?php
return [
    'routes' => [
        ['name' => 'share#share', 'url' => '/share', 'verb' => 'POST'],
        ['name' => 'print#categories', 'url' => '/print/categories', 'verb' => 'GET'],
        ['name' => 'print#build', 'url' => '/print', 'verb' => 'POST'],
    ],
];
