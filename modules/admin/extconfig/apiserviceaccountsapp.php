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

require_once 'genericrequiredparam.php';

/**
 * @brief External Tools entry for API v2 service accounts.
 *
 * Its on/off switch is the feature's master switch: while it is off, the API
 * refuses every service-account token (ServiceAccounts::toolEnabled()). The
 * accounts themselves are managed on modules/admin/apiserviceaccounts.php.
 */
class ApiServiceAccountsApp extends ExtApp
{
    /**
     * Fixed rather than derived from the display name, which is translated: the
     * name keys the stored ext_<name>_enabled setting the API reads.
     */
    public function getName() {
        return \OpenEclass\Api\Services\ServiceAccounts::APP_NAME;
    }

    public function getDisplayName() {
        return $GLOBALS['langApiServiceAccounts'];
    }

    public function getShortDescription() {
        return $GLOBALS['langApiServiceAccountsShortDesc'];
    }

    public function getLongDescription() {
        return $GLOBALS['langApiServiceAccountsLongDesc'];
    }

    public function getConfigUrl() {
        return 'modules/admin/apiserviceaccounts.php';
    }

    public function getAppIcon() {
        return $this->getBaseURL() . 'resources/icons/apitoken.png';
    }
}
