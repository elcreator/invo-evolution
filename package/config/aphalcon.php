<?php

/**
 * Written by `php artisan invo:install`: INVO's MVC application under /app/,
 * and every other front-end path rendered by aPhalcon from the documents'
 * views/<alias>.latte templates.
 */
return [
    'providers' => [
        EvoDemo\Invo\Phalcon\InvoProvider::class,
    ],

    // INVO is a full MVC application; it routes itself (/:controller/:action/:params).
    'app' => Phalcon\Mvc\Application::class,

    'routes' => [
        'prefix' => 'app',
        'handlers' => [],
    ],

    'frontend' => [
        'takeover' => true,
        // A page whose template is still kept in the database goes to the CMS parser.
        'fallback' => true,
    ],
];
