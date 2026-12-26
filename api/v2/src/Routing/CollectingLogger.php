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

namespace OpenEclass\Api\Routing;

use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;

/**
 * Captures swagger-php's scan diagnostics instead of letting them escape.
 *
 * swagger-php's DefaultLogger reports through trigger_error(). During route
 * discovery that would print an HTML warning into a JSON response body, so the
 * messages are collected here and surfaced through RouteLoader::problems()
 * -- error_log() at runtime, stderr in bin/routes.php.
 */
class CollectingLogger extends AbstractLogger
{
    /** @var list<string> */
    public array $messages = [];

    /**
     * @param mixed $level
     * @param mixed $message swagger-php passes an Exception here on occasion
     */
    public function log($level, $message, array $context = []): void
    {
        if ($level === LogLevel::DEBUG) {
            return;
        }

        if ($message instanceof \Throwable) {
            $message = $message->getMessage();
        }

        $this->messages[] = strtoupper((string) $level) . ': ' . (string) $message;
    }
}
