<?php

/*
 *  ========================================================================
 *  * Open eClass
 *  * E-learning and Course Management System
 *  * ========================================================================
 *  * Copyright 2003-2024, Greek Universities Network - GUnet
 *  *
 *  * Open eClass is an open platform distributed in the hope that it will
 *  * be useful (without any warranty), under the terms of the GNU (General
 *  * Public License) as published by the Free Software Foundation.
 *  * The full license can be read in "/info/license/license_gpl.txt".
 *  *
 *  * Contact address: GUnet Asynchronous eLearning Group
 *  *                  e-mail: info@openeclass.org
 *  * ========================================================================
 *
 */

/**
 * @file bin/routes.php
 * @brief Shows the API v2 route table that the OpenAPI attributes produce.
 *
 * Since index.php no longer lists the routes, this is how you see what is
 * actually registered -- and the check to run after adding an endpoint.
 *
 *   php api/v2/bin/routes.php            list the routes (bypasses the cache)
 *   php api/v2/bin/routes.php --json     the same table as JSON
 *   php api/v2/bin/routes.php --clear    drop the cached table
 *
 * Exits 1 when discovery reported a problem, so it can gate a deploy.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Only the autoloader: discovery reads attributes and never touches the database,
// so this runs on a checkout with no config.php -- in CI, for instance.
require_once dirname(__DIR__, 3) . '/vendor/autoload.php';

use OpenEclass\Api\Routing\RouteLoader;

$sources = [
    dirname(__DIR__) . '/src/Controllers',
    dirname(__DIR__) . '/src/Models',
];

$basePath = '/api/v2';
$cacheFile = dirname(__DIR__, 3) . '/storage/api/routes.php';

$loader = new RouteLoader($sources, $basePath, $cacheFile);

$options = array_slice($argv, 1);

if (in_array('--clear', $options, true)) {
    echo $loader->clearCache()
        ? "Cleared $cacheFile\n"
        : "Nothing to clear at $cacheFile\n";
    exit(0);
}

// Always a fresh scan: the point of the command is to see what the current
// annotations say, not what was cached earlier.
$routes = $loader->discover();
$problems = $loader->problems();

if (in_array('--json', $options, true)) {
    echo json_encode(
        ['routes' => $routes, 'problems' => $problems],
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
    ), "\n";
    exit($problems ? 1 : 0);
}

$widths = ['method' => 6, 'pattern' => 7, 'handler' => 7, 'name' => 4];

// Rows are built first so the columns can be sized to the widest entry.
$rows = [];
foreach ($routes as $route) {
    [$class, $method] = $route['handler'];
    $rows[] = [
        'method' => $route['method'],
        'pattern' => $basePath . $route['pattern'],
        'handler' => substr((string) strrchr('\\' . $class, '\\'), 1) . '::' . $method . '()',
        'auth' => $route['secured'] ? 'bearer' : 'public',
        'name' => $route['name'] ?? '-',
        // Required of service-account tokens; a bearer route listing none is closed to them.
        'scopes' => $route['secured'] ? (implode(' ', $route['scopes'] ?? []) ?: '(none)') : '',
    ];
}

foreach ($rows as $row) {
    foreach ($widths as $column => $width) {
        $widths[$column] = max($width, strlen($row[$column]));
    }
}

printf(
    "%-{$widths['method']}s  %-{$widths['pattern']}s  %-{$widths['handler']}s  %-6s  %-{$widths['name']}s  %s\n",
    'METHOD', 'PATTERN', 'HANDLER', 'AUTH', 'NAME', 'SCOPES'
);

foreach ($rows as $row) {
    printf(
        "%-{$widths['method']}s  %-{$widths['pattern']}s  %-{$widths['handler']}s  %-6s  %-{$widths['name']}s  %s\n",
        $row['method'], $row['pattern'], $row['handler'], $row['auth'], $row['name'], $row['scopes']
    );
}

printf("\n%d route%s\n", count($routes), count($routes) === 1 ? '' : 's');

if ($problems) {
    fwrite(STDERR, "\nProblems:\n");
    foreach ($problems as $problem) {
        fwrite(STDERR, '  - ' . $problem . "\n");
    }
    exit(1);
}

exit(0);
