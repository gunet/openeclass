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

namespace OpenEclass\Api\Middleware;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;
use Slim\Psr7\Response as SlimResponse;

/**
 * Refuses requests while the platform is in maintenance mode.
 *
 * init.php did this by redirecting to maintenance/ (HTML) and exempted admins.
 * Since the bootstrap no longer loads init.php, the same rule is enforced here --
 * as a machine-readable 503 with Retry-After, so a φοιτητολόγιο sync backs off
 * instead of writing while migrations run.
 *
 * Runs after AuthMiddleware so the caller's role is known. Must therefore be added
 * BEFORE AuthMiddleware: Slim invokes middleware last-added-first, so the one added
 * first is the innermost.
 *
 * Only role 'admin' passes, mirroring init.php's `!$is_admin` test. Service accounts
 * are deliberately refused -- an unattended sync is exactly what should back off.
 * The public routes (health, jwks, docs, system/info, oauth/token) carry no
 * middleware and stay reachable, so monitoring still works and an admin can still
 * obtain a token during maintenance.
 */
class MaintenanceMiddleware implements MiddlewareInterface
{
    public function process(Request $request, RequestHandler $handler): Response
    {
        if (get_config('maintenance') != 1) {
            return $handler->handle($request);
        }

        $user = $request->getAttribute('user');
        if (is_array($user) && ($user['role'] ?? null) === 'admin') {
            return $handler->handle($request);
        }

        $response = new SlimResponse();
        $payload = [
            'error' => [
                'code' => 'MAINTENANCE',
                'message' => 'The platform is under maintenance. Try again later.',
                'timestamp' => date('c'),
            ]
        ];
        $response->getBody()->write(json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Retry-After', '3600')
            ->withStatus(503);
    }
}
