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

require_once 'include/lib/curlutil.class.php';
require_once 'H5PFactory.php';

class H5PHubUpdater {

    /** @var H5PFactory */
    protected $factory;

    /** @var H5PFramework The Open eClass H5PFramework implementation */
    protected $framework;

    /** @var H5PCore The Open eClass H5PCore implementation */
    protected $core;

    /** @var H5PValidator */
    protected $h5pValidator;

    /** @var H5PStorage */
    protected $h5pStorage;

    protected $h5pPath;
    protected $uploadDir;

    /** @var int|null HTTP code of the last site registration attempt, null if the hub could not be reached */
    protected $registrationCode = null;

    /**
     * H5PHubUpdater constructor.
     */
    public function __construct() {
        global $webDir, $course_code;

        $this->h5pPath = $webDir . '/courses/h5p';
        $this->uploadDir = $webDir . '/courses/temp/h5p/' . $course_code;

        $this->factory = new H5PFactory();
        $this->framework = $this->factory->getFramework();
        $this->core = new H5PCore($this->framework, $this->h5pPath, $this->uploadDir, 'en', FALSE);
        $this->h5pValidator = new H5PValidator($this->framework, $this->core);
        $this->h5pStorage = new H5PStorage($this->framework, $this->core);
    }

    /**
     * Fetch and install the latest H5P content types libraries from the official H5P repository.
     * If the latest version of a content type library is present in the system, nothing is done for that content type.
     *
     * @return stdClass|null Null on success, or an error object (see getLatestContentTypes()) if the H5P Hub
     *                       could not provide the content types. Use errorMessage() to present it.
     */
    public function fetchLatestContentTypes(): ?stdClass {

        $contentTypes = $this->getLatestContentTypes();
        if (isset($contentTypes->error)) {
            return $contentTypes;
        }

        $framework = $this->factory->getFramework();

        foreach ($contentTypes->contentTypes as $type) {

            $library = [
                'machineName' => $type->id,
                'majorVersion' => $type->version->major,
                'minorVersion' => $type->version->minor,
                'patchVersion' => $type->version->patch,
            ];

            // Don't fetch content types that require a higher H5P core API version.
            if (!$this->isRequiredCoreApi($type->coreApiVersionNeeded)) {
                error_log("skip fetching: " .  H5PCore::libraryToString($library)); // log for backtracking purposes
                continue;
            }

            // Add example and tutorial to the library, to store this information too.
            if (isset($type->example)) {
                $library['example'] = $type->example;
            }
            if (isset($type->tutorial)) {
                $library['tutorial'] = $type->tutorial;
            }

            $shoulddownload = true;
            if ($framework->getLibraryId($type->id, $type->version->major, $type->version->minor)) {
                if (!$framework->isPatchedLibrary($library)) {
                    $shoulddownload = false;
                }
            }

            if ($shoulddownload) {
                $this->fetchContentType($library);
            }
        }

        return null;
    }

    /**
     * Given an H5P content type machine name, fetch and install the required library from the official H5P repository.
     *
     * @param array $library Library machineName, majorVersion and minorVersion.
     * @return int|null Returns the id of the content type library installed, null otherwise.
     */
    public function fetchContentType(array $library): ?int {
        if (file_exists($this->uploadDir)) {
            H5PCore::deleteFileTree($this->uploadDir);
        }
        mkdir($this->uploadDir, 0775, true);

        $endpoint = $this->getApiEndpoint($library['machineName']);
        $targetFile = $this->uploadDir . "/" . $library['machineName'] . '-' . $library['majorVersion'] . '.' . $library['minorVersion'] . '.h5p';
        list($response, $code) = CurlUtil::httpGetRequest($endpoint, [], true, $targetFile);

        if ($code == 200 && file_exists($targetFile)) {
            if ($this->h5pValidator->isValidPackage(true, false)) {
                $this->h5pStorage->savePackage(null, null, true);
            }
        }

        if (file_exists($targetFile)) {
            unlink($targetFile);
        }

        $libraryKey = H5PCore::libraryToString($library);
        $libraryId = $this->h5pStorage->h5pC->librariesJsonData[$libraryKey]["libraryId"] ?? null;
        if ($libraryId) {
            error_log("endpoint: " . $endpoint . ", librarykey: " . $libraryKey . ", libraryid: " . $libraryId); // log for backtracking purposes

            // Update example and tutorial (if any of them are defined in $library).
            $example = $library['example'] ?? null;
            $tutorial = $library['tutorial'] ?? null;
            $sql = "UPDATE h5p_library
                           SET example = ?s, tutorial = ?s
                         WHERE id = ?d";
            Database::get()->query($sql, $example, $tutorial, $libraryId);
        }

        return $libraryId;
    }

    /**
     * Get the latest version of the H5P content types available in the official repository.
     *
     * @return stdClass The H5P content types object. On failure, an error object with properties:
     *                  error (HTTP code, 0 if none), reason ('registration', 'connection' or 'http') and response.
     */
    public function getLatestContentTypes(): stdClass {
        // The hub only serves content types to registered sites, never ask without a UUID.
        $siteUuid = $this->getSiteUuid();
        if (empty($siteUuid)) {
            if (empty($this->registrationCode)) {
                return $this->hubError('connection', 0, '');
            }
            return $this->hubError('registration', $this->registrationCode, '');
        }
        $postdata = ['uuid' => $siteUuid];

        // Get the latest content-types json.
        $endpoint = $this->getApiEndpoint();
        list($response, $code, $responseHeaders) = CurlUtil::httpPostRequest($endpoint, $postdata);
        if (empty($code)) {
            return $this->hubError('connection', 0, '');
        }

        $code = intval($code);
        if ($code == 200) {
            $contentTypes = json_decode($response);
            if (isset($contentTypes->contentTypes)) {
                return $contentTypes;
            }
        }

        return $this->hubError('http', $code, $response);
    }

    /**
     * Build the error object returned when the H5P Hub cannot be used, also log the details.
     *
     * @param string $reason 'registration', 'connection' or 'http'.
     * @param int $code The HTTP code returned by the hub, 0 if there was none.
     * @param string|bool|null $response The raw hub response, if any.
     * @return stdClass
     */
    protected function hubError(string $reason, int $code, $response): stdClass {
        $response = is_string($response) ? $response : '';
        error_log("H5P Hub error ($reason), HTTP code: $code, response: " . substr($response, 0, 500));
        return (object)['error' => $code, 'reason' => $reason, 'response' => $response];
    }

    /**
     * Get a message suitable for the user.
     *
     * @param stdClass $result The error object.
     * @return string
     */
    public static function errorMessage(stdClass $result): string {
        global $langH5pHubRegistrationFailed, $langH5pHubConnectionFailed, $langH5pHubError;

        $reason = $result->reason ?? 'http';
        if ($reason == 'registration') {
            return $langH5pHubRegistrationFailed;
        } elseif ($reason == 'connection') {
            return $langH5pHubConnectionFailed;
        }

        return sprintf($langH5pHubError, intval($result->error ?? 0));
    }

    /**
     * Get the site UUID. If site UUID is not defined, try to register the site.
     *
     * @return string The site UUID, null if it is not set.
     */
    public function getSiteUuid(): ?string {
        $siteUuid = get_config('core_h5p_site_uuid');

        if (empty($siteUuid)) {
            $siteUuid = $this->registerSite();
        }

        return $siteUuid;
    }

    /**
     * Get H5P generated site UUID.
     *
     * @return string Returns H5P generated site UUID, null if can't get it.
     */
    public function registerSite(): ?string {
        global $webDir;

        $endpoint = $this->getApiEndpoint(null, 'site');
        $platform = $this->framework->getPlatformInfo();
        // The hub only accepts POST for site registration (same payload as H5PCore::fetchLibrariesMetadata).
        $postdata = [
            'uuid' => '', // empty: the site has not been registered with the H5P Hub yet
            'platform_name' => $platform['name'],
            'platform_version' => $platform['version'],
            'h5p_version' => $platform['h5pVersion'],
            'disabled' => 0,
            'local_id' => hash('crc32', $webDir),
            'type' => 'local',
            'core_api_version' => H5PCore::$coreApi['majorVersion'] . '.' . H5PCore::$coreApi['minorVersion'],
        ];
        list($siteUuid, $code) = CurlUtil::httpPostRequest($endpoint, $postdata);
        $this->registrationCode = empty($code) ? null : intval($code);

        if ($code == 200 || $code == 201) {
            $json = json_decode($siteUuid);
            if (isset($json->uuid)) {
                set_config('core_h5p_site_uuid', $json->uuid);
                return $json->uuid;
            }
        }

        return null;
    }

    /**
     * Get H5P endpoints.
     *
     * If $endpoint = 'content' and $library is null, the returned url is the endpoint of the latest version of the H5P content
     * types; however, if $library is the machine name of a content type, the returned url is the endpoint to download the content type.
     * The SITES endpoint ($endpoint = 'site') may be used to get a site UUID or send site data.
     *
     * @param string|null $library The machineName of the library whose endpoint is requested.
     * @param string $endpoint The endpoint required. Valid values: "site", "content".
     * @return string The endpoint url.
     */
    public function getApiEndpoint(?string $library = null, string $endpoint = 'content'): ?string {
        $h5purl = null;

        if ($endpoint == 'site') {
            $h5purl = H5PHubEndpoints::createURL(H5PHubEndpoints::SITES );
        } else if ($endpoint == 'content') {
            $h5purl = H5PHubEndpoints::createURL(H5PHubEndpoints::CONTENT_TYPES ) . $library;
        }

        return $h5purl;
    }

    /**
     * Checks that the required H5P core API version or higher is installed.
     *
     * @param stdClass $coreapi Object with properties major and minor for the core API version required.
     * @return bool True if the required H5P core API version is installed. False if not.
     */
    public function isRequiredCoreApi(stdClass $coreapi): bool {
        if (isset($coreapi) && !empty($coreapi)) {
            if (($coreapi->major > H5PCore::$coreApi['majorVersion']) ||
                (($coreapi->major == H5PCore::$coreApi['majorVersion']) && ($coreapi->minor > H5PCore::$coreApi['minorVersion']))) {
                return false;
            }
        }
        return true;
    }

}
