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


/**===========================================================================
	scromExport.inc.php
	@authors list: Thanos Kyritsis <atkyritsis@upnet.gr>
	               Sakis Agorastos <th_agorastos@hotmail.com>
                       Amand Tihon <amand.tihon@alrj.org>
==============================================================================
    @Description: This script is for export to IMS CP 1.1.4 format. It is
                  based on scormExport12.inc.php.

                  How SCORM/IMSCP export should be done

                  1. Get (flat) list of LP's content
                  2. Create export directory structure, with base files
                  (dtd/xsd, javascript, ...)
                  3. Find if any SCOs are used in the LP
                  4. If it's the case, copy the whole SCORM content into
                  destination directory
                  5. Rebuild imsmanifest.xml from the list we got in 1.
                     - *EVERY* document must be present in the LP. If an
                     HTML document includes an image,
                     it must be declared in the LP, but marked as "invisible".
                     - If a module is "visible", add it both as an <item> and
                     as a <resource>, otherwise, add it only as a <resource>.
                     - The rebuild must take into acount that modules are ordered
                     in a tree, not a flat list.

                  Current limitations :
                  - Dependencies between resources are not taken into account.
                  - No multi-page exercises

                  This file is currently supposed to be included by
                  index.php, in order to inherit some of its global
                  variables, like some tables' names.
==============================================================================
*/

if (!class_exists('IMSCPExport')) {

    require_once 'modules/exercise/exercise.class.php';
    require_once 'modules/exercise/question.class.php';
    require_once 'modules/exercise/answer.class.php';
    require_once 'modules/exercise/exercise.lib.php';
    require_once 'modules/exercise/StandaloneQuizBuilder.php';

    /**
     * Exports a Learning Path to a SCORM package.
     *
     * @author Thanos Kyritsis <atkyritsis@upnet.gr>
     * @author Amand Tihon <amand@alrj.org>
     */
    class IMSCPExport
    {
        private $id;
        private $name;
        private $comment;
        private $language;
        private $resourceMap;
        private $itemTree;
        private $fromScorm;
        private $destDir;
        private $destZipFile;
        private $srcDirScorm;
        private $srcDirDocument;
        private $srcDirExercise;
        private $srcDirVideo;
        private $manifest_itemTree;
        private $scormURL;
        private $mp3Found;

        private $error;

        /**
         * Constructor
         *
         * @param $learnPathId The ID of the learning path to export
         * @author Amand Tihon <amand@alrj.org>
         */
        public function __construct($learnPathId, $language)
        {
            /* Default values */
            $this->id = (int)$learnPathId;
            $this->fromScorm = false;
            $this->mp3Found = false;
            $this->resourceMap = [];
            $this->itemTree = [];
            $this->error = [];
            $this->language = $language;

        }


        /**
         * Returns the error
         *
         * @author Amand Tihon <amand@alrj.org>
         */
        function getError()
        {
            return $this->error;
        }

        /**
         * Fetch info from the database
         *
         * @return False on error, true otherwise.
         * @author Thanos Kyritsis <atkyritsis@upnet.gr>
         * @author Amand Tihon <amand@alrj.org>
         */
        function fetch()
        {
            global $webDir, $course_code, $course_id, $langLearningPathNotFound, $langLearningPathEmpty;

            /* Get general infos about the learning path */
            $lp = Database::get()->querySingle("SELECT `name`, `comment` FROM `lp_learnPath`
                    WHERE `learnPath_id` = ?d AND `course_id` = ?d", $this->id, $course_id);
            if (!$lp) {
                $this->error[] = $langLearningPathNotFound;
                return false;
            }

            $this->name = $lp->name;
            $this->comment = $lp->comment;

            /* Build various directories' names */

            $this->destDir = "$webDir/courses/$course_code/temp/LP_{$this->id}";
            $this->destZipFile = "$webDir/courses/$course_code/temp/" .
                str_replace(',', '_', replace_dangerous_char($this->name)) . '.zip';
            $this->srcDirDocument = $webDir . "/courses/" . $course_code . "/document";
            $this->srcDirExercise  = $webDir . "/courses/" . $course_code . "/exercise";
            $this->srcDirScorm    = $webDir . "/courses/" . $course_code . "/scormPackages/path_".$this->id;
            $this->srcDirVideo = $webDir . "/video/" . $course_code;

            /* Now, get the complete list of modules, etc... */
            $sql = 'SELECT  LPM.`learnPath_module_id` ID, LPM.`lock`, LPM.`visible`, LPM.`rank`,
                            LPM.`parent`, LPM.`raw_to_pass`, LPM.`specificComment` itemComment,
                            M.`name`, M.`contentType`, M.`comment` resourceComment, A.`path`
                    FROM `lp_rel_learnPath_module` AS LPM
                    LEFT JOIN `lp_module` AS M
                           ON LPM.`module_id` = M.`module_id`
                    LEFT JOIN `lp_asset` AS A
                           ON M.`startAsset_id` = A.`asset_id`
                    WHERE LPM.`learnPath_id` = ?d
                    AND M.`course_id` = ?d
                    ORDER BY LPM.`parent`, LPM.`rank`';

            $result = Database::get()->queryArray($sql, $this->id, $course_id);
            if (!$result) {
                $this->error[] = $langLearningPathEmpty;
                return false;
            }

            $module = [];
            foreach ($result as $modobj) {
                $module['ID'] = $modobj->ID;
                $module['lock'] = $modobj->lock;
                $module['visible'] = $modobj->visible;
                $module['rank'] = $modobj->rank;
                $module['parent'] = $modobj->parent;
                $module['raw_to_pass'] = $modobj->raw_to_pass;
                $module['itemComment'] = $modobj->itemComment;
                $module['name'] = $modobj->name;
                $module['contentType'] = $modobj->contentType;
                $module['resourceComment'] = $modobj->resourceComment;
                $module['path'] = $modobj->path;

                // Check for SCORM content. If at least one module is SCORM, we need to export the existing SCORM package
                if ( $module['contentType'] == 'SCORM' || $module['contentType'] == 'SCORM_ASSET' ) {
                    $this->fromScorm = true;
                }

                // If it is an exercise, create a filename for it.
                if ( $module['contentType'] == 'EXERCISE' ) {
                    $module['fileName'] = 'quiz_' . $module['path'] . '.html';
                }

                // Only for clarity :
                $id = $module['ID'];
                $parent = $module['parent'];

                // Add to the flat resource map
                $this->resourceMap[$id] = $module;

                // Build Item tree, only keeping visible modules
                if ( $module['visible'] == 1) {
                    if ( ! $parent )
                    {
                        // parent is 0, item is at root
                        $this->itemTree[$id] = &$this->resourceMap[$id];
                    }
                    else
                    {
                        /* item has a parent. Add it to the list of its children.
                           Note that references are used, not copies. */
                        $this->resourceMap[$parent]['children'][] = &$this->resourceMap[$id];
                    }
                }
            }

            return true;
        }


        /**
        * Exports an exercise as a SCO.
        * This method is intended to be called from the prepare method.
        *
        *@note The page is built by StandaloneQuizBuilder::build().
        *
        * @see prepare
        * @param $quizId The quiz
        * @param $raw_to_pass The needed score to attain
        * @return False on error, True if everything went well.
        * @author Thanos Kyritsis <atkyritsis@upnet.gr>
        * @author  Amand Tihon <amand@alrj.org>
        */
        function prepareQuiz($quizId, $raw_to_pass=50)
        {
            $result = StandaloneQuizBuilder::build((int) $quizId, (int) $raw_to_pass, '2004'); // IMS CP pages use the SCORM 2004 calls
            foreach ($result->errors as $error) {
                $this->error[] = $error;
            }
            if (!$result->ok) {
                return false;
            }

            // Save the HTML file.
            $filename = "quiz_" . $quizId . ".html";
            if (!$f = fopen($this->destDir . '/' . $filename, 'w')) {
                $this->error[] = $GLOBALS['langErrorCreatingFile'] . $filename;
                return false;
            }
            fwrite($f, $result->page());
            fclose($f);

            // Copy the files the page needs.
            foreach ($result->files as $file) {
                $destination = $this->destDir . '/' . $file['dest'];
                if (!is_dir(dirname($destination))) {
                    make_dir(dirname($destination));
                }
                if (!copy($file['src'], $destination)) {
                    $this->error[] = $GLOBALS['langErrorCreatingFile'] . $file['dest'];
                    return false;
                }
            }

            // Went well.
            return True;
        }


        /**
         * Prepare the temporary destination directory that'll be zipped and exported.
         * Existing SCORM, documents, as well as required or helper javascript files and XML schemas
         * are copied into the directory.
         * No manifest created yet.
         *
         * @return False on error, true otherwise.
         * @see createManifest
         * @author Sakis Agorastos <th_agorastos@hotmail.com>
         * @author Thanos Kyritsis <atkyritsis@upnet.gr>
         * @author Amand Tihon <amand@alrj.org>
         */
        function prepare()
        {
            global $clarolineRepositorySys, $claro_stylesheet;
            global $langErrorCopyScormFiles, $langErrorCreatingDirectory, $langErrorCopyingScorm, $langErrorCopyAttachedFile;
            // (re)create fresh directory

            claro_delete_file($this->destDir);
            if (!make_dir($this->destDir))
            {
                $this->error[] = $langErrorCreatingDirectory . $this->destDir;
                return false;
            }

            // Copy IMS CP 1.1.4 XSD file + standard Scorm API files
            if ( !claro_copy_file('modules/learnPath/export/APIWrapper.js', $this->destDir)
              || !claro_copy_file('modules/learnPath/export/scores.js', $this->destDir)
              || !claro_copy_file('modules/learnPath/export/imscp_v1p2.xsd', $this->destDir)
              || !claro_copy_file('template/modern/css/bootstrap.min.css', $this->destDir))
            {
                $this->error[] = $langErrorCopyScormFiles;
                return false;
            }


            // Copy SCORM package, if needed
            if ($this->fromScorm)
            {
                // Copy the scorm directory as OrigScorm/
                if (
                       !claro_copy_file($this->srcDirScorm,  $this->destDir)
                    || !rename($this->destDir.'/path_'.$this->id, $this->destDir.'/OrigScorm')  )
                {
                    $this->error[] = $langErrorCopyingScorm;
                    return false;
                }
            }

            // Create destination directory for "pure" documents
            make_dir($this->destDir.'/Documents');

            // And for exercises
            make_dir($this->destDir.'/Exercises');

            // Copy documents into the created directory
            foreach($this->resourceMap as $module)
            {
                if ( $module['contentType'] == 'DOCUMENT' )
                {
                    $documentName = basename($module['path']);
                    if ( dirname($module['path']) != '/' )
                    {
                        $destinationDir = $this->destDir . '/Documents' . dirname($module['path']) . '/';
                    }
                    else
                    {
                        $destinationDir = $this->destDir . '/Documents/';
                    }
                    if ( ! is_dir($destinationDir) )
                    {
                        make_dir($destinationDir);
                    }
                    @copy($this->srcDirDocument . $module['path'], $destinationDir . $documentName);
                }
                elseif ( $module['contentType'] == 'EXERCISE' )
                {
                    if ( !$this->prepareQuiz($module['path'], $module['raw_to_pass']))    return false;
                }
                elseif ( $module['contentType'] == 'MEDIA' )
                {
                    $documentName = basename($module['path']);
                    $destinationDir = $this->destDir . '/Documents/';
                    if ( ! is_dir($destinationDir) )
                    {
                        make_dir($destinationDir);
                    }
                    @copy($this->srcDirVideo . $module['path'], $destinationDir . $documentName);
                }
            }

            // Did we find an mp3 ?
            /*if ( $this->mp3Found)
            {
                if ( !claro_copy_file($clarolineRepositorySys . '/exercise/claroPlayer.swf', $this->destDir) )
                {
                    $this->error[] = $langErrorCopyAttachedFile . $clarolineRepositorySys . '/exercise/claroPlayer.swf';

                    // This is *NOT* a fatal error.
                    // Do *NOT* return false.
                }
            }*/


            return true;
        }


        /**
         * Create the imsmanifest.xml file.
         *
         * @return False on error, true otherwise.
         * @author Thanos Kyritsis <atkyritsis@upnet.gr>
         * @author Amand Tihon <amand@alrj.org>
         */
        function createManifest()
        {
            /**
             * Create a <metadata> for the whole CAM model package
             *
             *
             * @param $title The resource title
             * @param $description The resource description
             * @param $language The resource language (required in IMS CP 1.1.4). Defaults to "en"
             * @return A string containing the metadata block.
             *
             * @author Sakis Agorastos <th_agorastos@hotmail.com>
             * @author Thanos Kyritsis <atkyritsis@upnet.gr>
             */
            function makeCAMetaData($title, $description, $language)
            {
                if(empty($language)) {
                    $language = "en";
                }
                if ( empty($title) and empty($description) ) {
                    return ' ';
                }

                $out = "<metadata>"."\n"
                        ."<schema>IMS Content</schema>"."\n"
                        ."<schemaversion>1.1.4</schemaversion>"."\n"
                        ."<imsmd:lom>"."\n"
                          ."<imsmd:general>"."\n";

                if (empty($title))
                {
                    $title = "null";
                }
                $out .= "<imsmd:title>"."\n"
                         ."<imsmd:langstring xml:lang=\"". $language ."\">"
                           .htmlspecialchars($title)
                         ."</imsmd:langstring>"."\n"
                       ."</imsmd:title>"."\n";

                $out .= "<imsmd:language>". $language ."</imsmd:language>"."\n";

                if (empty($description))
                {
                    $description = "null";
                }
                $out .= "<imsmd:description>"."\n"
                         ."<imsmd:langstring xml:lang=\"". $language ."\">"
                           .htmlspecialchars($description)
                         ."</imsmd:langstring>"."\n"
                       ."</imsmd:description>"."\n";

                $out .= "<imsmd:structure>"."\n"
                                            ."<imsmd:source>"."\n"
                                                    ."<imsmd:langstring xml:lang=\"x-none\">LOMv1.0</imsmd:langstring>"."\n"
                                            ."</imsmd:source>"."\n"
                                            ."<imsmd:value>"."\n"
                                                    ."<imsmd:langstring xml:lang=\"x-none\">Hierarchical</imsmd:langstring>"."\n"
                                            ."</imsmd:value>"."\n"
                                    ."</imsmd:structure>";

                $out .= "</imsmd:general>"."\n"
                     ."</imsmd:lom>"."\n"
                   ."</metadata>"."\n";

                return $out;
            }

            /**
             * Recursive function to deal with the tree representation of the items
             *
             * @param $itemlist the subtree to build
             * @param $depth indentation level. Is it really useful ?
             * @return the (sub-)tree representation
             *
             * @author Thanos Kyritsis <atkyritsis@upnet.gr>
             * @author Amand Tihon <amand@alrj.org>
             */
            $blocking = "";

            function createItemList($itemlist, $depth=0)
            {
                global $blocking;
                $out = "";
                $ident = "";
                for ($i=0; $i<$depth; $i++) {
                    $ident .= "    ";
                }
                foreach ($itemlist as $item)
                {
                    $identifier = "I_".$item['ID'];
                    $out .= $ident . '<item identifier="'.$identifier.'" isvisible="true" ';
                    if ( $item['contentType'] != 'LABEL' )
                    {
                        $out .= 'identifierref="R_' . $item['ID'] . '" ';
                    }
                    $out .= '>' . "\n";
                    $out .= $ident . '    <title>'.htmlspecialchars($item['name']).'</title>' . "\n";

                    if ( ! isset($item['children']) )
                    {
                        // change only if we do not recurse.
                        $blocking = ($item['lock'] == 'CLOSE') ? $item['ID'] : '';
                    }
                    else
                    {
                        $out .= createItemList($item['children'], $depth+1);
                    }
                    $out .= $ident . '</item>' . "\n";
                }
                return $out;
            }

            /**
             * Create the frame file that'll hold the document. This frame is supposed to
             * set the SCO's status
             * @param $filename string: the name of the file to create, absolute.
             * @param $targetPath string: The actual document path, relative to the scorm
             * @return False on error, true otherwise.
             *
             * @author Thanos Kyritsis <atkyritsis@upnet.gr>
             * @author Amand Tihon <amand@alrj.org>
             */
            function createFrameFile($fileName, $targetPath)
            {
                global $langErrorCreatingFrame, $langErrorCreatingManifest, $charset, $langFrameOpens;

                if ( !($f = fopen($fileName, 'w')) )
                {
                    $this->error[] = $langErrorCreatingFrame;
                    return false;
                }

                fwrite($f, '<html><head>
        <meta http-equiv="Content-Type" content="text/html; charset='.$charset.'">
        <script src="APIWrapper.js" type="text/javascript" language="JavaScript"></script>
        <title>Default Title</title>
    </head>
    <frameset border="0" rows="100%" onload="immediateComplete()">
        <frame title="'.$langFrameOpens.'" src="' . $targetPath . '" scrolling="auto">
    </frameset>
    </html>');
                fclose($f);

                return true;
            }

            /**
             * Create the frame file that'll hold the course description.
             * This frame sets the SCO's status
             * @param $filename string: the name of the file to create, absolute.
             * @return False on error, true otherwise.
             *
             * @author Thanos Kyritsis <atkyritsis@upnet.gr>
             */
            function createDescFrameFile($fileName)
            {
                global $langErrorCreatingFrame, $course_id, $langThisCourseDescriptionIsEmpty, $charset;

                if ( !($f = fopen($fileName, 'w')) )
                {
                    $this->error[] = $langErrorCreatingFrame;
                    return false;
                }

                $course_description = "";
                $blocs = Database::get()->queryArray("SELECT `id`, `title`, `comments` FROM `course_description` WHERE course_id = ?d ORDER BY id", $course_id);
                if (count($blocs) > 0) {
                        $course_description .= "
                                <hr noshade size=\"1\">";
                        foreach ($blocs as $bloc)
                        {
                                $course_description .= "
                                <H4>
                                        " . $bloc->title . "
                                </H4>
                                <font size=2 face='arial, helvetica'>
                                        " . make_clickable(nl2br($bloc->comments)) . "
                                </font>";
                        }
                }
                else
                {
                        $course_description .= "<br><h4>$langThisCourseDescriptionIsEmpty</h4>";
                }

                fwrite($f, '<html>'."\n"
                    .'<head>'."\n"
                    .'<meta http-equiv="Content-Type" content="text/html; charset='.$charset.'">'."\n"
                    .'<script src="APIWrapper.js" type="text/javascript" language="JavaScript"></script>'."\n"
                    .'</head>'."\n"
                                    .'<body onload="immediateComplete()">'."\n"
                                    .'<table width="99%" border="0">'."\n"
                                    .'<tr>'."\n"
                                    .'<td colspan="2">'."\n"
                                    .$course_description."\n"
                                    .'</td>'."\n"
                                    .'</tr>'."\n"
                                    .'<tr name="bottomLine">'."\n"
                                    .'<td colspan="2">'."\n"
                                    .'<br>'."\n"
                                    .'<hr noshade size="1">'."\n"
                                    .'</td>'."\n"
                                    .'</tr>'."\n"
                                    .'</table>'."\n"
                                    .'</body>'."\n"
                                    .'</html>'."\n"
                    );
                fclose($f);

                return true;
            }



            // Start creating sections for items and resources

            // First the items...
            $manifest_itemTree = '<organizations default="A1">'
                                  .'<organization identifier="A1" structure = "hierarchical">'
                                    .'<title>' . $this->name . '</title>'
                . createItemList($this->itemTree)
                                  .'</organization>' . ""
                                .'</organizations>' . "";

            // ...Then the resources

            $manifest_resources = "<resources>\n";
            foreach ( $this->resourceMap as $module )
            {
                if ( $module['contentType'] == 'LABEL' ) {
                    continue;
                }

                switch ( $module['contentType'] )
                {
                    case 'DOCUMENT':
                    case 'MEDIA':
                        $framefile = $this->destDir . '/frame_for_' . $module['ID'] . '.html';
                        $targetfile = 'Documents'.$module['path'];

                        // Create an html file with a frame for the document.
                        if ( !createFrameFile($framefile, $targetfile)) return false;

                        // Add the resource to the manifest
                        $ridentifier = "R_".$module['ID'];
                        $manifest_resources .= '<resource identifier="' . $ridentifier . '" type="webcontent" '
                            . ' href="' . basename($framefile) . '">' . "\n"
                            . '  <file href="' . basename($framefile) . '" />' . "\n"
                            . '  <file href="' . $targetfile . '">' . "\n"
                            . "</file>\n"
                            . "</resource>\n";
                        break;

                    case 'EXERCISE':
                        $targetfile = $module['fileName'];

                        // Add the resource to the manifest
                        $ridentifier = "R_".$module['ID'];
                        $manifest_resources .= '<resource identifier="' . $ridentifier . '" type="webcontent"  '
                            . ' href="' . $targetfile . '" >' . "\n"
                            . '  <file href="' . $targetfile . '">' . "\n"
                            . "</file>\n"
                            . "</resource>\n";
                        break;

                    case 'SCORM_ASSET' :
                            // Add the resource to the manifest
                        $path = 'OrigScorm';
                        $ridentifier = "R_".$module['ID'];
                        $manifest_resources .= '<resource identifier="' . $ridentifier . '" type="webcontent" '
                            . ' href="OrigScorm' . $module['path'] . '">' . "\n"
                            . '  <file href="OrigScorm' . $module['path'] . '">' . "\n"
                            . "</file>\n"
                            . "</resource>\n";
                        break;

                    case 'SCORM'   :
                        // Add the resource to the manifest
                        $path = 'OrigScorm';
                        $ridentifier = "R_".$module['ID'];
                        $manifest_resources .= '<resource identifier="' . $ridentifier . '" type="webcontent"  '
                            . ' href="OrigScorm' . $module['path'] . '">' . "\n"
                            . '  <file href="OrigScorm' . $module['path'] . '">' . "\n"
                            . "</file>\n"
                            . "</resource>\n";
                        break;

                     case 'COURSE_DESCRIPTION':
                            $framefile = $this->destDir . '/frame_for_' . $module['ID'] . '.html';

                            // Create an html file with a frame for the document.
                        if ( !createDescFrameFile($framefile)) return false;

                        // Add the resource to the manifest
                        $ridentifier = "R_".$module['ID'];
                        $manifest_resources .= '<resource identifier="' . $ridentifier . '" type="webcontent" '
                            . ' href="' . basename($framefile) . '">' . "\n"
                            . '  <file href="' . basename($framefile) . '">' . "\n"
                            . "</file>\n"
                            . "</resource>\n";

                            break;

                     case 'LINK':
                     case 'MEDIALINK':
                        $framefile = $this->destDir . '/frame_for_' . $module['ID'] . '.html';
                        $targetfile = $module['path'];

                        // Create an html file with a frame for the document.
                        if ( !createFrameFile($framefile, $targetfile)) return false;

                        // Add the resource to the manifest
                        $ridentifier = "R_".$module['ID'];
                        $manifest_resources .= '<resource identifier="' . $ridentifier . '" type="webcontent"  '
                            . ' href="' . basename($framefile) . '">' . "\n"
                            . '  <file href="' . basename($framefile) . '" />' . "\n"
                            . "</resource>\n";
                        break;

                    default        : break;
                }

            }
            $manifest_resources .= '</resources>' . "\n";

            $manifestPath = $this->destDir . '/imsmanifest.xml';
            if ( ! $f = fopen($manifestPath, 'w') )
            {
                $this->error[] = $GLOBALS['langErrorCreatingManifest'];
                return false;
            }

            // Prepare Metadata
            $metadata = makeCAMetaData($this->name, $this->comment, $this->language);

            // Write header
            fwrite($f, '<?xml version = "1.0" encoding = "UTF-8"?>
                        <manifest xmlns = "http://www.imsglobal.org/xsd/imscp_v1p1"
                            xmlns:imsmd = "http://www.imsglobal.org/xsd/imsmd_v1p2"
                            xmlns:xsi = "http://www.w3.org/2001/XMLSchema-instance"
                            xsi:schemaLocation = "http://www.imsglobal.org/xsd/imscp_v1p1 http://www.imsglobal.org/xsd/imscp_v1p1.xsd http://www.imsglobal.org/xsd/imsmd_v1p2 http://www.imsglobal.org/xsd/imsmd_v1p2.xsd "
                            identifier="Manifest1"
                            version="IMS CP 1.1.4">' . "\n");
            fwrite($f, $metadata);
            fwrite($f, $manifest_itemTree);
            fwrite($f, $manifest_resources);
            fwrite($f, "</manifest>\n");
            fclose($f);

            return true;
        }


        /**
         * Create the final zip file.
         *
         * @return False on error, True otherwise.
         * @author Amand Tihon <amand@alrj.org>
         */
        function zip() {
            global $langErrorCreatingScormArchive;

            $zipFile = new ZipArchive();
            $zipFile->open($this->destZipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE);

            // Create recursive directory iterator
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($this->destDir),
                RecursiveIteratorIterator::LEAVES_ONLY
            );

            foreach ($files as $name => $file) {
                // Skip directories (they will be added automatically)
                if (!$file->isDir()) {
                    // Get real and relative path for current file
                    $filePath = $file->getRealPath();
                    $relativePath = substr($filePath, strlen($this->destDir) + 1);
                    // Add current file to archive
                    $zipFile->addFile($filePath, $relativePath);
                }
            }

            if (!$zipFile->close()) {
                $this->error[] = $langErrorCreatingScormArchive;
                return false;
            }

            claro_delete_file($this->destDir);
            return true;
        }

        /**
         * Send the .zip file to the browser.
         *
         * @return Does NOT return !
         * @author Amand Tihon <amand@alrj.org>
         */
        function send()
        {
            $filename = $this->destZipFile;
            header('Content-Description: File Transfer');
            header('Content-Type: application/zip');
            header('Content-Length: ' . filesize($filename));
            header("Content-Disposition: attachment; filename=\"" . my_basename($filename) . "\"");
            readfile($filename);
            exit(0);
        }

        /**
         * Helper method : take care of everything
         *
         * @return False on error. Does NOT return on success.
         * @author Amand Tihon <amand@alrj.org>
         */
        function export()
        {
            if ( !$this->fetch() ) return false;
            if ( !$this->prepare() ) return false;
            if ( !$this->createManifest() ) return false;
            if ( !$this->zip() ) return false;
            $this->send();
            return True;
        }

    }

}
