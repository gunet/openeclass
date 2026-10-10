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

use OpenEclass\Api\Models\ErrorResponse;
use OpenEclass\Api\Services\ServiceAccounts;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;
use Slim\Psr7\Response as SlimResponse;

/**
 * Refuses a service-account token that lacks a scope the route requires.
 *
 * RouteLoader attaches one instance per secured route, holding the scopes listed
 * in that operation's `security` attribute. It is added before AuthMiddleware,
 * which makes it the innermost of the two (Slim runs last-added first), so the
 * caller is already resolved here.
 *
 * Only service accounts are checked. A person's token stays governed by their
 * role, and the chatbot's `type: service` tokens by their course claims. A route
 * that lists no scopes is closed to service accounts outright, so a new endpoint
 * is not reachable by them until someone decides which scope covers it.
 *
 * The refusal follows RFC 6750 section 3.1: 403 with
 * `WWW-Authenticate: Bearer error="insufficient_scope", scope="..."`.
 */
class RequireScopes implements MiddlewareInterface
{
    /** @var list<string> */
    private array $scopes;

    /**
     * @param list<string> $scopes every one of them is required
     */
    public function __construct(array $scopes)
    {
        $this->scopes = array_values($scopes);
    }

    public function process(Request $request, RequestHandler $handler): Response
    {
        $user = $request->getAttribute('user');

        if (!ServiceAccounts::isServiceAccount($user)) {
            return $handler->handle($request);
        }

        $missing = array_values(array_diff($this->scopes, $user['scopes'] ?? []));

        if ($this->scopes !== [] && $missing === []) {
            return $handler->handle($request);
        }

        $message = $this->scopes === []
            ? 'This endpoint is not available to service accounts'
            : 'The token lacks a scope this endpoint requires';

        $response = ErrorResponse::createResponse(
            new SlimResponse(),
            'INSUFFICIENT_SCOPE',
            $message,
            403,
            $this->scopes === [] ? [] : ['required_scopes' => $this->scopes, 'missing_scopes' => $missing]
        );

        $challenge = 'Bearer realm="OpenEclass API v2", error="insufficient_scope"';
        if ($this->scopes !== []) {
            $challenge .= ', scope="' . implode(' ', $this->scopes) . '"';
        }

        return $response->withHeader('WWW-Authenticate', $challenge);
    }
}
