<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Template Path
    |--------------------------------------------------------------------------
    | Root directory containing .view.php template source files.
    */
    'template_path' => resource_path('views'),

    /*
    |--------------------------------------------------------------------------
    | Compiled Path
    |--------------------------------------------------------------------------
    | Directory where compiled PHP class files are stored.
    */
    'compiled_path' => storage_path('framework/views/compiled'),

    /*
    |--------------------------------------------------------------------------
    | Generated Namespace
    |--------------------------------------------------------------------------
    | PHP namespace root for generated class files.
    */
    'namespace' => 'Generated',

    /*
    |--------------------------------------------------------------------------
    | Template Extension
    |--------------------------------------------------------------------------
    */
    'template_extension' => '.view.php',

    /*
    |--------------------------------------------------------------------------
    | i18n
    |--------------------------------------------------------------------------
    */
    'i18n' => [
        'enabled'      => true,
        'catalog_path' => resource_path('lang/vm'),
        'namespace'    => env('APP_NAME', 'app'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Fragment Cache
    |--------------------------------------------------------------------------
    */
    'cache' => [
        'driver' => env('VIEW_CACHE_DRIVER', 'array'), // 'filesystem' | 'array'
        'path'   => storage_path('framework/views/cache'),
    ],

];
