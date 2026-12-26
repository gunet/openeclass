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

namespace OpenEclass\Api;

/**
 * Single source of truth for the versions the API reports.
 *
 * The API version used to be hardcoded in four places in two different formats
 * ('2.0.0' and '2.0'), and the platform version was a literal '4.1' that had not
 * been updated in three releases.
 */
final class Version
{
    /**
     * Version of the API contract itself. Bump deliberately -- clients key off it.
     */
    public const API = '2.0.0';

    /**
     * Version of the platform code that is running, from include/constants.php.
     */
    public static function platform(): string
    {
        return defined('ECLASS_VERSION') ? ECLASS_VERSION : 'unknown';
    }

    /**
     * Version the database was provisioned or last upgraded to.
     *
     * Reported alongside platform() on purpose: when the two disagree, the code has
     * moved without an upgrade step being recorded, which is worth being able to see
     * from outside rather than having to guess at it.
     */
    public static function platformDatabase(): string
    {
        $version = function_exists('get_config') ? get_config('version') : null;

        return $version !== null && $version !== '' ? (string) $version : 'unknown';
    }
}
