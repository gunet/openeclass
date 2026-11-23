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
 * @file AIImageGeneratorService.php
 * @brief AI image generation for course cover / description.
 */

require_once __DIR__ . '/AIService.php';

class AIImageGeneratorService extends AIService {

    /**
     * @brief Check if image generator is enabled for course
     * Falls back to AI_MODULE_TEXT_GENERATOR or available providers
     *
     * @return bool
     */
    public function isImageGeneratorEnabled(): bool {
        if (defined('AI_MODULE_IMAGE_GENERATOR') && $this->isEnabledForCourse(AI_MODULE_IMAGE_GENERATOR)) {
            return true;
        }
        return $this->isEnabledForCourse(AI_MODULE_TEXT_GENERATOR) || $this->isAvailable();
    }

    /**
     * @brief Get provider capable of image generation
     *
     * @return AIProviderInterface|null
     */
    public function getImageProvider(): ?AIProviderInterface {
        $provider = null;
        if (defined('AI_MODULE_IMAGE_GENERATOR')) {
            $provider = $this->getModuleProvider(AI_MODULE_IMAGE_GENERATOR);
        }
        if (!$provider) {
            $provider = $this->getModuleProvider(AI_MODULE_TEXT_GENERATOR);
        }
        if (!$provider && $this->isAvailable()) {
            $config = self::getUserProviderConfig($this->userId);
            if ($config) {
                $provider = AIProviderFactory::create($config->provider_type, (array) $config);
            } else {
                $provider = AIProviderFactory::getPrimaryProvider();
            }
        }
        return $provider;
    }

    /**
     * @brief Generate cropped binary image data using the configured AI provider
     *
     * @param string $title
     * @param string $notes
     * @param array $options
     * @return string PNG binary image data
     * @throws Exception
     */
    private function generateRawCourseImage(string $title, string $notes = '', array $options = []): string {
        global $langAINotAvailable;

        $provider = $this->getImageProvider();
        if (!$provider) {
            throw new Exception($langAINotAvailable ?? 'AI provider is not configured or available.');
        }

        if (!method_exists($provider, 'generateImage')) {
            throw new Exception("The configured AI provider (" . $provider->getDisplayName() . ") does not support image generation. Please configure a supported provider such as OpenAI.");
        }

        // Set model: if provider configured with an image model, use it; otherwise default to gpt-image-1
        if (empty($options['model'])) {
            $providerModel = method_exists($provider, 'getModelName') ? $provider->getModelName() : '';
            $imageModels = ['gpt-image-1', 'gpt-image-1-mini', 'gpt-image-1.5'];
            $options['model'] = in_array($providerModel, $imageModels) ? $providerModel : 'gpt-image-1';
        }

        // Build prompt optimized for course cover illustration
        $prompt = $this->buildCourseImagePrompt($title, $notes, $options);

        // Call provider to get binary image data
        $imageData = $provider->generateImage($prompt, $options);

        // Center-crop to target aspect ratio (default 270:200) keeping full resolution
        $ratioWidth = intval($options['ratio_width'] ?? 270);
        $ratioHeight = intval($options['ratio_height'] ?? 200);
        if ($ratioWidth > 0 && $ratioHeight > 0 && function_exists('imagecreatefromstring')) {
            $imageData = $this->cropToAspectRatio($imageData, $ratioWidth, $ratioHeight);
        }

        return $imageData;
    }

    /**
     * @brief Generate course image based on title and/or description/prompt
     *
     * @param string $courseCode
     * @param string $title Course title or item title
     * @param string $notes Additional prompt or description
     * @param array $options Options (size, model, set_as_course_image)
     * @return array [ 'filename' => string, 'url' => string, 'path' => string ]
     * @throws Exception
     */
    public function generateCourseImage(string $courseCode, string $title, string $notes = '', array $options = []): array {
        global $webDir, $urlAppend;

        $imageData = $this->generateRawCourseImage($title, $notes, $options);

        // Ensure directory exists: courses/{course_code}/image/
        $courseImageDir = "$webDir/courses/$courseCode/image";
        if (!is_dir($courseImageDir)) {
            make_dir($courseImageDir);
        }

        // Generate safe unique filename
        $filename = 'ai_course_' . $this->courseId . '_' . time() . '_' . substr(md5(uniqid()), 0, 6) . '.png';
        $fullPath = "$courseImageDir/$filename";

        if (file_put_contents($fullPath, $imageData) === false) {
            throw new Exception("Failed to save generated image to disk.");
        }

        // If requested to set immediately as the course image in database
        if (!empty($options['set_as_course_image'])) {
            Database::get()->query("UPDATE course SET course_image = ?s WHERE id = ?d", $filename, $this->courseId);
        }

        return [
            'filename' => $filename,
            'url' => "{$urlAppend}courses/{$courseCode}/image/{$filename}",
            'path' => $fullPath
        ];
    }

    /**
     * @brief Generate a temporary course image (used during course creation before course exists)
     *
     * @param string $title Course title
     * @param string $notes Additional prompt or description
     * @param array $options Options
     * @return array [ 'filename' => string, 'path' => string, 'data_uri' => string ]
     * @throws Exception
     */
    public function generateTempImage(string $title, string $notes = '', array $options = []): array {
        $imageData = $this->generateRawCourseImage($title, $notes, $options);

        $filename = 'ai_course_tmp_' . ($this->userId ?? 0) . '_' . time() . '_' . substr(md5(uniqid()), 0, 6) . '.png';
        $tempPath = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $filename;

        if (file_put_contents($tempPath, $imageData) === false) {
            throw new Exception("Failed to save temporary generated image.");
        }

        return [
            'filename' => $filename,
            'path' => $tempPath,
            'data_uri' => 'data:image/png;base64,' . base64_encode($imageData)
        ];
    }

    /**
     * @brief Construct an educational, visually appealing AI image prompt
     *
     * @param string $title
     * @param string $notes
     * @param array $options
     * @return string
     */
    private function buildCourseImagePrompt(string $title, string $notes, array $options): string {
        $promptParts = [];
        $promptParts[] = "A professional, modern, and high-quality educational illustration suitable as a course cover/banner image.";

        if (!empty($title)) {
            $promptParts[] = "Subject / Course Topic: \"$title\".";
        }
        if (!empty($notes)) {
            $promptParts[] = "Details / Focus: $notes.";
        }

        $promptParts[] = "Style: Clean, vibrant, conceptual digital art, academic and inspiring. Minimal or no typography/text in the image.";

        return implode(' ', $promptParts);
    }

    /**
     * @brief Center-crop binary image data to the exact target aspect ratio without downscaling
     *
     * @param string $imageData Raw binary image data
     * @param int $ratioWidth Aspect ratio width (e.g. 270)
     * @param int $ratioHeight Aspect ratio height (e.g. 200)
     * @return string PNG binary image data
     */
    private function cropToAspectRatio(string $imageData, int $ratioWidth, int $ratioHeight): string {
        $src = @imagecreatefromstring($imageData);
        if (!$src) {
            return $imageData;
        }

        $srcWidth = imagesx($src);
        $srcHeight = imagesy($src);

        if ($srcWidth <= 0 || $srcHeight <= 0) {
            imagedestroy($src);
            return $imageData;
        }

        $srcRatio = $srcWidth / $srcHeight;
        $targetRatio = $ratioWidth / $ratioHeight;

        if ($srcRatio > $targetRatio) {
            // Source is wider: crop width, keep full height
            $cropHeight = $srcHeight;
            $cropWidth = (int) round($srcHeight * $targetRatio);
            $srcX = (int) round(($srcWidth - $cropWidth) / 2);
            $srcY = 0;
        } else {
            // Source is taller or equal: crop height, keep full width
            $cropWidth = $srcWidth;
            $cropHeight = (int) round($srcWidth / $targetRatio);
            $srcX = 0;
            $srcY = (int) round(($srcHeight - $cropHeight) / 2);
        }

        $dst = imagecreatetruecolor($cropWidth, $cropHeight);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);

        imagecopy(
            $dst,
            $src,
            0, 0,
            $srcX, $srcY,
            $cropWidth, $cropHeight
        );

        ob_start();
        imagepng($dst);
        $croppedData = ob_get_clean();

        imagedestroy($src);
        imagedestroy($dst);

        return $croppedData !== false ? $croppedData : $imageData;
    }
}

