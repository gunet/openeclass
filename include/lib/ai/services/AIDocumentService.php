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
 * @file AIDocumentService.php
 * @brief Reads the text of a document (uploaded or from the course documents) so
 * that AI features can generate content from it.
 *
 * Supported formats are PDF (via smalot/pdfparser), DOCX and PPTX (read straight
 * from the zip, no extra dependency) and plain text. PDFs can be limited to a page
 * range and presentations to a slide range.
 * A PDF without a text layer (e.g. a scan) raises AIDocumentNoTextException, so
 * callers can fall back to sending the file itself to a provider that reads
 * documents (see AIProviderInterface::supportsDocumentInput()).
 */

class AIDocumentNoTextException extends Exception {}

class AIDocumentService {

    const MAX_FILE_SIZE = 20 * 1024 * 1024;
    // Text sent to the AI is cut at this many characters to stay within model limits
    const MAX_TEXT_LENGTH = 100000;

    /**
     * @brief File extensions text can be extracted from
     * @return array
     */
    public static function getSupportedExtensions(): array {
        return ['pdf', 'docx', 'pptx', 'txt'];
    }

    /**
     * @brief Get the course documents (main document area only) whose text can be extracted
     * @param int $course_id
     * @return array document rows (id, filename, path, format)
     */
    public static function getCourseDocuments(int $course_id): array {
        $formats = self::getSupportedExtensions();
        $placeholders = implode(', ', array_fill(0, count($formats), '?s'));
        return Database::get()->queryArray("SELECT id, filename, path, format FROM document
                    WHERE course_id = ?d AND subsystem = ?d AND extra_path = '' AND format IN ($placeholders)
                    ORDER BY filename", $course_id, MAIN, $formats);
    }

    /**
     * @brief Get the file of a course document on disk
     * @param int $course_id
     * @param string $course_code
     * @param int $document_id
     * @return object|null with path, filename and extension, or null if it isn't a usable course document
     */
    public static function getCourseDocumentFile(int $course_id, string $course_code, int $document_id): ?object {
        global $webDir;

        $doc = Database::get()->querySingle("SELECT filename, path, format FROM document
                    WHERE id = ?d AND course_id = ?d AND subsystem = ?d AND extra_path = ''",
                    $document_id, $course_id, MAIN);
        if (!$doc or !in_array(strtolower($doc->format), self::getSupportedExtensions())) {
            return null;
        }
        $path = "$webDir/courses/$course_code/document" . $doc->path;
        if (!is_file($path)) {
            return null;
        }
        return (object) ['path' => $path, 'filename' => $doc->filename, 'extension' => strtolower($doc->format)];
    }

    /**
     * @brief Largest file that can be used: the service's limit or the server's upload limit, whichever is lower
     * @return int bytes
     */
    public static function getMaxFileSize(): int {
        $upload = fileUploadMaxSize();
        return $upload > 0 ? min(self::MAX_FILE_SIZE, $upload) : self::MAX_FILE_SIZE;
    }

    /**
     * @brief Check an uploaded file and describe it
     * @param array $file entry of $_FILES
     * @return object with path, filename and extension
     * @throws Exception if the upload failed, is too large or of an unsupported type
     */
    public static function getUploadedFile(array $file): object {
        global $langUploadError, $langFileSizeExceeded, $langAIDocumentUnsupportedType;

        $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($error === UPLOAD_ERR_INI_SIZE or $error === UPLOAD_ERR_FORM_SIZE) {
            throw new Exception($langFileSizeExceeded);
        }
        if ($error !== UPLOAD_ERR_OK or !is_uploaded_file($file['tmp_name'])) {
            throw new Exception($langUploadError);
        }
        if ($file['size'] > self::MAX_FILE_SIZE) {
            throw new Exception($langFileSizeExceeded);
        }
        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($extension, self::getSupportedExtensions())) {
            throw new Exception($langAIDocumentUnsupportedType);
        }
        return (object) ['path' => $file['tmp_name'], 'filename' => $file['name'], 'extension' => $extension];
    }

    /**
     * @brief Extract the text of a document
     * @param string $path file on disk
     * @param string $extension one of getSupportedExtensions()
     * @param string $pages page (PDF) or slide (PPTX) range, e.g. "3-10, 15"; empty for all
     * @return string
     * @throws AIDocumentNoTextException if the document has no extractable text
     * @throws Exception if the document can't be read
     */
    public static function extractText(string $path, string $extension, string $pages = ''): string {
        global $langAIPDFNoText, $langAIDocumentNoText, $langAIDocumentUnsupportedType;

        if (filesize($path) > self::MAX_FILE_SIZE) {
            global $langFileSizeExceeded;
            throw new Exception($langFileSizeExceeded);
        }

        switch ($extension) {
            case 'pdf':
                $text = self::extractPDFText($path, $pages);
                break;
            case 'docx':
                $text = self::extractDOCXText($path);
                break;
            case 'pptx':
                $text = self::extractPPTXText($path, $pages);
                break;
            case 'txt':
                $text = self::decodeText(file_get_contents($path));
                break;
            default:
                throw new Exception($langAIDocumentUnsupportedType);
        }

        $text = self::cleanText($text);
        if ($text === '') {
            throw new AIDocumentNoTextException($extension === 'pdf' ? $langAIPDFNoText : $langAIDocumentNoText);
        }
        return $text;
    }

    /**
     * @brief Extract the text of each page of a PDF or each slide of a presentation
     * @param string $path file on disk
     * @param string $extension 'pdf' or 'pptx'
     * @return array page or slide number => cleaned text; pages without text are left out
     * @throws AIDocumentNoTextException if the document has no extractable text
     * @throws Exception if the document can't be read or isn't a PDF or presentation
     */
    public static function extractPages(string $path, string $extension): array {
        global $langAIPDFNoText, $langAIDocumentNoText, $langAIDocumentUnsupportedType, $langFileSizeExceeded;

        if (filesize($path) > self::MAX_FILE_SIZE) {
            throw new Exception($langFileSizeExceeded);
        }
        switch ($extension) {
            case 'pdf':
                $texts = self::getPDFPageTexts($path, '');
                break;
            case 'pptx':
                $texts = self::getPPTXSlideTexts($path, '');
                break;
            default:
                throw new Exception($langAIDocumentUnsupportedType);
        }
        $pages = [];
        foreach ($texts as $number => $text) {
            $text = self::cleanText($text);
            if ($text !== '') {
                $pages[$number] = $text;
            }
        }
        if (!$pages) {
            throw new AIDocumentNoTextException($extension === 'pdf' ? $langAIPDFNoText : $langAIDocumentNoText);
        }
        return $pages;
    }

    /**
     * @brief Cut text to the length sent to the AI
     * @param string $text
     * @return string
     */
    public static function limitText(string $text): string {
        if (mb_strlen($text) <= self::MAX_TEXT_LENGTH) {
            return $text;
        }
        return mb_substr($text, 0, self::MAX_TEXT_LENGTH);
    }

    /**
     * @brief Parse a page range such as "1-3, 7" into page numbers
     * @param string $range
     * @param int $page_count pages in the document; pages past it are dropped
     * @return array 1-based page numbers, sorted
     * @throws Exception if the range is malformed or selects no page
     */
    public static function parsePageRange(string $range, int $page_count): array {
        global $langAIInvalidPageRange;

        $pages = [];
        foreach (explode(',', $range) as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            if (!preg_match('/^(\d+)(?:\s*-\s*(\d+))?$/', $part, $m)) {
                throw new Exception($langAIInvalidPageRange);
            }
            $from = intval($m[1]);
            $to = isset($m[2]) ? intval($m[2]) : $from;
            if ($from < 1 or $to < $from) {
                throw new Exception($langAIInvalidPageRange);
            }
            for ($page = $from; $page <= min($to, $page_count); $page++) {
                $pages[$page] = $page;
            }
        }
        if (!$pages) {
            throw new Exception($langAIInvalidPageRange);
        }
        sort($pages);
        return $pages;
    }

    private static function extractPDFText(string $path, string $pages): string {
        return implode("\n", self::getPDFPageTexts($path, $pages)) . "\n";
    }

    /**
     * @brief Get the text of the pages of a PDF
     * @param string $path
     * @param string $pages page range; empty for all pages
     * @return array page number => raw text
     */
    private static function getPDFPageTexts(string $path, string $pages): array {
        global $langAIPDFParsingFailed;

        try {
            $pdf = (new \Smalot\PdfParser\Parser())->parseFile($path);
            $pdfPages = $pdf->getPages();
        } catch (\Exception $e) {
            // smalot reports encrypted and damaged files with plain exceptions
            error_log("PDF parsing error: " . $e->getMessage());
            throw new Exception($langAIPDFParsingFailed);
        }
        $selected = trim($pages) === '' ? range(1, count($pdfPages)) : self::parsePageRange($pages, count($pdfPages));
        $texts = [];
        foreach ($selected as $page) {
            try {
                $texts[$page] = $pdfPages[$page - 1]->getText();
            } catch (\Exception $e) {
                error_log("PDF page $page text error: " . $e->getMessage());
            }
        }
        return $texts;
    }

    /**
     * @brief Get a PDF reduced to some of its pages, to send to a provider that reads documents
     * @param string $path
     * @param string $pages page range
     * @return string|null PDF contents, or null if the file can't be split
     */
    public static function getPDFPages(string $path, string $pages): ?string {
        try {
            $mpdf = new \Mpdf\Mpdf(['tempDir' => _MPDF_TEMP_PATH]);
            $count = $mpdf->setSourceFile($path);
            foreach (self::parsePageRange($pages, $count) as $page) {
                $template = $mpdf->importPage($page);
                $size = $mpdf->getTemplateSize($template);
                $mpdf->AddPageByArray([
                    'orientation' => $size['width'] > $size['height'] ? 'L' : 'P',
                    'sheet-size' => [$size['width'], $size['height']]
                ]);
                $mpdf->useTemplate($template);
            }
            return $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);
        } catch (\Exception $e) {
            // e.g. a compression FPDI can't read
            error_log("PDF page extraction error: " . $e->getMessage());
            return null;
        }
    }

    private static function extractDOCXText(string $path): string {
        global $langAIDocumentReadFailed;

        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new Exception($langAIDocumentReadFailed);
        }
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        if ($xml === false) {
            throw new Exception($langAIDocumentReadFailed);
        }
        // Keep paragraph, line and tab breaks, then drop the markup
        $xml = preg_replace(['#</w:p>#', '#<w:(br|cr)\b[^>]*>#', '#<w:tab\b[^>]*/>#'], ["\n", "\n", "\t"], $xml);
        return html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private static function extractPPTXText(string $path, string $pages): string {
        return implode("\n\n", self::getPPTXSlideTexts($path, $pages)) . "\n\n";
    }

    /**
     * @brief Get the text of the slides of a presentation, in slide order
     * @param string $path
     * @param string $pages slide range; empty for all slides
     * @return array slide number => raw text
     */
    private static function getPPTXSlideTexts(string $path, string $pages): array {
        global $langAIDocumentReadFailed;

        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new Exception($langAIDocumentReadFailed);
        }
        // The slide order is the sldIdLst of presentation.xml, whose r:id entries
        // its relationships file maps to the slide parts
        $presentation = $zip->getFromName('ppt/presentation.xml');
        $rels = $zip->getFromName('ppt/_rels/presentation.xml.rels');
        if ($presentation === false or $rels === false) {
            $zip->close();
            throw new Exception($langAIDocumentReadFailed);
        }
        $targets = [];
        preg_match_all('#<Relationship\b[^>]*>#', $rels, $relationships);
        foreach ($relationships[0] as $relationship) {
            if (preg_match('#\bId="([^"]+)"#', $relationship, $id) and preg_match('#\bTarget="([^"]+)"#', $relationship, $target)) {
                // Targets are relative to ppt/, or absolute within the package
                $targets[$id[1]] = $target[1][0] === '/' ? ltrim($target[1], '/') : 'ppt/' . $target[1];
            }
        }
        $slideFiles = [];
        preg_match_all('#<p:sldId\b[^>]*\br:id="([^"]+)"#', $presentation, $slideIds);
        foreach ($slideIds[1] as $rid) {
            if (isset($targets[$rid])) {
                $slideFiles[] = $targets[$rid];
            }
        }
        $selected = trim($pages) === '' ? range(1, max(1, count($slideFiles))) : self::parsePageRange($pages, count($slideFiles));
        $texts = [];
        foreach ($selected as $slide) {
            if (!isset($slideFiles[$slide - 1])) {
                continue;
            }
            $xml = $zip->getFromName($slideFiles[$slide - 1]);
            if ($xml === false) {
                continue;
            }
            // Keep paragraph and line breaks, then drop the markup
            $xml = preg_replace(['#</a:p>#', '#<a:br\b[^>]*>#'], ["\n", "\n"], $xml);
            $texts[$slide] = html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
        }
        $zip->close();
        return $texts;
    }

    /**
     * @brief Convert a plain text file to UTF-8. Besides UTF-8, Greek text files are
     * often UTF-16 (Windows Notepad) or Windows-1253 / ISO-8859-7.
     * @param string $raw
     * @return string
     */
    private static function decodeText(string $raw): string {
        if (strncmp($raw, "\xFF\xFE", 2) === 0) {
            return mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16LE');
        }
        if (strncmp($raw, "\xFE\xFF", 2) === 0) {
            return mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16BE');
        }
        if (mb_check_encoding($raw, 'UTF-8')) {
            return $raw;
        }
        $converted = @iconv('CP1253', 'UTF-8//IGNORE', $raw);
        return $converted === false ? $raw : $converted;
    }

    /**
     * @brief Normalize extracted text: valid UTF-8, no control characters, collapsed whitespace
     * @param string $text
     * @return string
     */
    public static function cleanText(string $text): string {
        $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        $text = str_replace("\xEF\xBB\xBF", '', $text);
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text);
        if (!mb_check_encoding($text, 'UTF-8')) {
            $text = iconv('UTF-8', 'UTF-8//IGNORE', $text);
        }
        $text = preg_replace('/[ \t]+/u', ' ', $text);
        $text = preg_replace('/ *\n[\s]*\n\s*/u', "\n\n", $text);
        $text = preg_replace('/ *\n */u', "\n", $text);
        return trim($text);
    }
}
