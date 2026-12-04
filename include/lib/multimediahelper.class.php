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

require_once 'include/lib/modalboxhelper.class.php';
require_once 'include/lib/forcedownload.php';

class MultimediaHelper {

    /**
     * Construct a proper <a href> html tag for opening media files in a modal box.
     *
     * @param  MediaResource $mediaRsrc
     * @return string
     */
    public static function chooseMediaAhref($mediaRsrc) {
        return self::chooseMediaAhrefRaw(
                        $mediaRsrc->getAccessURL(), $mediaRsrc->getPlayURL(), $mediaRsrc->getTitle(), $mediaRsrc->getPath());
    }

    /**
     * Construct a proper <a href> html tag for opening media files in a modal box.
     *
     * @param  string $mediaDL   - access or download url
     * @param  string $mediaPlay - media playback url
     * @param  string $title     - media file title
     * @param  string $filename  - media filename
     * @return string
     */
    public static function chooseMediaAhrefRaw($mediaDL, $mediaPlay, $title, $filename): string {
        $title = q($title);
        $filename = q($filename);
        $ahref = "<a href='$mediaDL' class='fileURL' target='_blank' title='$title'>" . $title . "</a>";
        $class = '';
        $extraParams = '';
        $is_mobile = (isset($_SESSION['mobile']) && $_SESSION['mobile'] == true);
        // also use user-agent detection, i.e. http://detectmobilebrowsers.com/
        $useragent = $_SERVER['HTTP_USER_AGENT'];
        if (!$is_mobile && preg_match('/(android|bb\d+|meego).+mobile|avantgo|bada\/|blackberry|blazer|compal|elaine|fennec|hiptop|iemobile|ip(hone|od)|iris|kindle|lge |maemo|midp|mmp|mobile.+firefox|netfront|opera m(ob|in)i|palm( os)?|phone|p(ixi|re)\/|plucker|pocket|psp|series(4|6)0|symbian|treo|up\.(browser|link)|vodafone|wap|windows ce|xda|xiino/i',$useragent)||preg_match('/1207|6310|6590|3gso|4thp|50[1-6]i|770s|802s|a wa|abac|ac(er|oo|s\-)|ai(ko|rn)|al(av|ca|co)|amoi|an(ex|ny|yw)|aptu|ar(ch|go)|as(te|us)|attw|au(di|\-m|r |s )|avan|be(ck|ll|nq)|bi(lb|rd)|bl(ac|az)|br(e|v)w|bumb|bw\-(n|u)|c55\/|capi|ccwa|cdm\-|cell|chtm|cldc|cmd\-|co(mp|nd)|craw|da(it|ll|ng)|dbte|dc\-s|devi|dica|dmob|do(c|p)o|ds(12|\-d)|el(49|ai)|em(l2|ul)|er(ic|k0)|esl8|ez([4-7]0|os|wa|ze)|fetc|fly(\-|_)|g1 u|g560|gene|gf\-5|g\-mo|go(\.w|od)|gr(ad|un)|haie|hcit|hd\-(m|p|t)|hei\-|hi(pt|ta)|hp( i|ip)|hs\-c|ht(c(\-| |_|a|g|p|s|t)|tp)|hu(aw|tc)|i\-(20|go|ma)|i230|iac( |\-|\/)|ibro|idea|ig01|ikom|im1k|inno|ipaq|iris|ja(t|v)a|jbro|jemu|jigs|kddi|keji|kgt( |\/)|klon|kpt |kwc\-|kyo(c|k)|le(no|xi)|lg( g|\/(k|l|u)|50|54|\-[a-w])|libw|lynx|m1\-w|m3ga|m50\/|ma(te|ui|xo)|mc(01|21|ca)|m\-cr|me(rc|ri)|mi(o8|oa|ts)|mmef|mo(01|02|bi|de|do|t(\-| |o|v)|zz)|mt(50|p1|v )|mwbp|mywa|n10[0-2]|n20[2-3]|n30(0|2)|n50(0|2|5)|n7(0(0|1)|10)|ne((c|m)\-|on|tf|wf|wg|wt)|nok(6|i)|nzph|o2im|op(ti|wv)|oran|owg1|p800|pan(a|d|t)|pdxg|pg(13|\-([1-8]|c))|phil|pire|pl(ay|uc)|pn\-2|po(ck|rt|se)|prox|psio|pt\-g|qa\-a|qc(07|12|21|32|60|\-[2-7]|i\-)|qtek|r380|r600|raks|rim9|ro(ve|zo)|s55\/|sa(ge|ma|mm|ms|ny|va)|sc(01|h\-|oo|p\-)|sdk\/|se(c(\-|0|1)|47|mc|nd|ri)|sgh\-|shar|sie(\-|m)|sk\-0|sl(45|id)|sm(al|ar|b3|it|t5)|so(ft|ny)|sp(01|h\-|v\-|v )|sy(01|mb)|t2(18|50)|t6(00|10|18)|ta(gt|lk)|tcl\-|tdg\-|tel(i|m)|tim\-|t\-mo|to(pl|sh)|ts(70|m\-|m3|m5)|tx\-9|up(\.b|g1|si)|utst|v400|v750|veri|vi(rg|te)|vk(40|5[0-3]|\-v)|vm40|voda|vulc|vx(52|53|60|61|70|80|81|83|85|98)|w3c(\-| )|webc|whit|wi(g |nc|nw)|wmlb|wonu|x700|yas\-|your|zeto|zte\-/i',substr($useragent,0,4))) {
            $is_mobile = true;
        }

        if (self::isSupportedFile($filename)) {
            if (file_exists(ModalBoxHelper::getShadowboxDir())) {
                $class = 'shadowbox';
                $extraParams = (self::isSupportedImage($filename)) ? "rel='shadowbox'" : "rel='shadowbox;width=" .
                        ModalBoxHelper::getShadowboxWidth()
                        . ";height=" .
                        ModalBoxHelper::getShadowboxHeight() .
                        ModalBoxHelper::getShadowboxPlayer($filename) . "'";
            } else if (file_exists(ModalBoxHelper::getFancybox2Dir())) {
                $class = (self::isSupportedImage($filename)) ? 'fancybox' : 'fancybox iframe';
            } else if (file_exists(ModalBoxHelper::getColorboxDir())) {
                $class = (self::isSupportedImage($filename)) ? 'colorbox' : 'colorboxframe';
            }
            $ahref = "<a href='$mediaPlay' class='$class fileURL' $extraParams title='$title'>$title</a>";
            if (self::isSupportedImage($filename)) {
                $ahref = "<a href='$mediaDL' class='$class fileURL' title='$title'>$title</a>";
            }
        } else if(self::isSupportedModalFile($filename)) {
            $modalClass = ($is_mobile) ? '' : 'fileModal';
            $ahref = "<a href='$mediaDL' class='fileURL $modalClass' target='_blank' title='$title'>$title</a>";
        }

        return $ahref;
    }

    /**
     * Construct a proper <a href> html tag for opening media links in a modal box.
     *
     * @global string $userServer
     * @global string $course_code
     * @param  MediaResource $mediaRsrc
     * @return string
     */
    public static function chooseMedialinkAhref($mediaRsrc): string {
        $title = q($mediaRsrc->getTitle());
        $playURL = $mediaRsrc->getPlayURL();
        // Play media via playURL so that view is tracked for user progress
        if (empty($playURL)) {
            // Direct link to video if playURL is empty
            $playURL = q($mediaRsrc->getPath());
        }
        $ahref = "<a href='$playURL' class='fileURL' target='_blank' title='$title'>$title</a>";

        if (self::isEmbeddableMedialink($mediaRsrc->getPath())) {
            $class = '';
            $extraParams = '';

            if (file_exists(ModalBoxHelper::getShadowboxDir())) {
                $class = 'shadowbox';
                $extraParams = "rel='shadowbox;width=" .
                        ModalBoxHelper::getShadowboxWidth()
                        . ";height=" .
                        ModalBoxHelper::getShadowboxHeight() . "'";
            } else if (file_exists(ModalBoxHelper::getFancybox2Dir())) {
                $class = 'fancybox iframe';
            } else if (file_exists(ModalBoxHelper::getColorboxDir())) {
                $class = 'colorboxframe';
            }
            $ahref = "<a href='" . $mediaRsrc->getPlayURL() . "' class='$class fileURL' $extraParams title='$title'>$title</a>";
        }

        return $ahref;
    }

    /**
     * Construct a proper <object> html tag for each type of media.
     *
     * @param MediaResource $mediaRsrc
     * @return string
     */
    public static function mediaHtmlObject($mediaRsrc): string {
        return self::mediaHtmlObjectRaw($mediaRsrc->getAccessURL(),
            $mediaRsrc->getAccessURL(), $mediaRsrc->getPath());
    }

    /**
     * Construct a proper <object> html tag for each type of media.
     *
     * @global string $urlAppend
     * @param  string $mediaPlay
     * @param  string $mediaDL
     * @param  string $mediaPath
     * @return string
     */
    public static function mediaHtmlObjectRaw($mediaPlay, $mediaDL, $mediaPath = null): string {
        global $urlAppend;

        if ($mediaPath == null) {
            $mediaPath = $mediaPlay;
        }
        $extension = get_file_extension($mediaPath);

        $ret = '<!DOCTYPE HTML>
                <html><head>
                <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">';

        $startdiv = '</head><body style="font-weight: bold"><div align="center">';
        $enddiv = '</div></body>';

        switch ($extension) {
            case "asf":
            case "avi":
            case "wm":
            case "wmv":
            case "wma":
                $ret .= $startdiv;
                if (self::isUsingIE()) {
                    $ret .= '<object width="' . self::getObjectWidth() . '" height="' . self::getObjectHeight() . '"
                                classid="clsid:6BF52A52-394A-11d3-B153-00C04F79FAA6">
                                <param name="url" value="' . $mediaPlay . '">
                                <param name="autostart" value="1">
                                <param name="uimode" value="full">
                                <param name="wmode" value="transparent">
                            </object>';
                } else {
                    $ret .= '<object width="' . self::getObjectWidth() . '" height="' . self::getObjectHeight() . '"
                                type="video/x-ms-wmv"
                                data="' . $mediaPlay . '">
                                <param name="autostart" value="1">
                                <param name="showcontrols" value="1">
                                <param name="wmode" value="transparent">
                            </object>';
                }
                $ret .= $enddiv;
                break;
            case "dv":
            case "mov":
            case "moov":
            case "movie":
            case "mpg":
            case "mpeg":
            case "3gp":
            case "3g2":
            case "m2v":
            case "mp4":
            case "ogv":
            case "webm":
            case "m4v":
                $mime = get_mime_type("." . $extension);
                $ret .= self::serveVideojs($mime, $mediaPlay, $startdiv, $enddiv);
                break;
            case "aac":
            case "m4a":
            case "mka":
            case "ogg":
            case "mp3":
            case "opus":
                $mime = get_mime_type("." . $extension);
                $ret .= self::serveAudio($mime, $mediaPlay, $startdiv, $enddiv);
                break;
            default:
                $ret .= $startdiv;
                $ret .= '<a href="' . $mediaDL . '">Download media</a>';
                $ret .= $enddiv;
                break;
        }

        $ret .= '</html>';

        return $ret;
    }

    /**
     * Serve audio in a plain <audio> tag
     *
     * @global string $urlAppend
     * @param  string $mime
     * @param  string $mediaPlay
     * @param  string $startdiv
     * @param  string $enddiv
     * @return string
     */
    public static function serveAudio($mime, $mediaPlay, $startdiv, $enddiv): string {
        global $urlAppend;
        return $startdiv . "
            <div id='media-element'>
              <audio controls preload='auto' style='padding: 24px 12px'>
                <source type='{$mime}' src='{$mediaPlay}'>
              </audio>
            </div>
            <script>
              document.addEventListener('DOMContentLoaded', function(e) {
                var el = document.getElementById('media-element'),
                    size = {width: el.offsetWidth, height: el.offsetHeight + 82};
                parent.jQuery && parent.jQuery.colorbox.resize(size);
              });
            </script>" .
            $enddiv;
    }

    /**
     * Serve HTML5 Video.js player.
     *
     * @global string $urlAppend
     * @param  string $mime
     * @param  string $mediaPlay
     * @param  string $startdiv
     * @param  string $enddiv
     * @return string
     */
    public static function serveVideojs($mime, $mediaPlay, $startdiv, $enddiv): string {
        global $urlAppend;
        $data_setup = [ 'responsive' => true ];
        $css = "<link rel='stylesheet' href='{$urlAppend}js/video.js/video-js.min.css'>";
        $js = "<script src='{$urlAppend}js/video.js/video.min.js'></script>";
        if (false and strpos($mime, 'audio') !== false) {
            $element = 'audio';
            $css .= "<link rel='stylesheet' href='{$urlAppend}js/videojs-wavesurfer/css/videojs.wavesurfer.css'>";
            $js .= "<script src='{$urlAppend}js/wavesurfer.js/wavesurfer.js'></script>" .
                "<script src='{$urlAppend}js/videojs-wavesurfer/videojs.wavesurfer.min.js'></script>";
            $data_setup['plugins'] = [
                'wavesurfer' => [
                    'backend' => 'MediaElement',
                    'displayMilliseconds' => true,
                    'debug' => true,
                    'waveColor' => 'grey',
                    'progressColor' => 'black',
                    'cursorColor' => 'black',
                    'hideScrollbar' => true,
                ]];
        } else {
            $element = 'video';
            $extra = '';
        }
        $data_setup = json_encode($data_setup);
        $ret = $css . $js . $startdiv .
               '<div style="max-width: ' . (self::getObjectWidth() - 4) . 'px">' .
                 "<$element id='media-element' class='video-js vjs-default-skin vjs-fluid' controls autoplay preload='auto' data-setup='$data_setup'>" .
                   "<source type='{$mime}' src='{$mediaPlay}'></$element></div>" . "
                    <script>
                      document.getElementById('media-element').addEventListener('loadeddata', function () {
                        parent.jQuery && parent.jQuery.colorbox.resize({width: this.offsetWidth, height: this.offsetHeight + 52});
                      });
                    </script>" .
               $enddiv;
        return $ret;
    }

    /**
     * Construct a proper <iframe> html tag for each type of medialink.
     *
     * @param  MediaResource $mediaRsrc
     * @return string
     */
    public static function medialinkIframeObject($mediaRsrc): string {
        $mediaURL = q(urldecode(self::makeEmbeddableMedialink($mediaRsrc->getAccessURL())));
        $ret = '<!DOCTYPE HTML>
            <html><head>
            <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
            </head>
            <body style="font-weight: bold">
            <div align="center">
            <iframe width="' . self::getObjectWidth() . '" height="' . self::getObjectHeight() . '"
                    src="' . $mediaURL . '"
                    frameborder="0"
                    scrolling="no"
                    webkitallowfullscreen="true"
                    mozallowfullscreen="true"
                    allowfullscreen="true"></iframe>
            </div></body></html>';

        return $ret;
    }

    /**
     * Whether the client uses Internet Explorer or not
     *
     * @return boolean
     */
    public static function isUsingIE(): bool {
        $u_agent = $_SERVER['HTTP_USER_AGENT'];
        return (preg_match('/MSIE/i', $u_agent)) ? true : false;
    }

    /**
     * Whether the client uses Firefox or not
     *
     * @return boolean
     */
    public static function isUsingFirefox(): bool {
        $u_agent = $_SERVER['HTTP_USER_AGENT'];
        return (preg_match('/Firefox/i', $u_agent)) ? true : false;
    }

    /**
     * Whether the client uses an iOS device or not
     *
     * @return boolean
     */
    public static function isUsingIOS(): bool {
        $u_agent = $_SERVER['HTTP_USER_AGENT'];
        return (preg_match('/iPhone/i', $u_agent) ||
                preg_match('/iPod/i', $u_agent) ||
                preg_match('/iPad/i', $u_agent)) ? true : false;
    }

    /**
     * Whether the image is supported or not
     *
     * @param  string  $filename
     * @return boolean
     */
    public static function isSupportedImage($filename): bool {
        return in_array(get_file_extension($filename), self::getSupportedImages());
    }

    /**
     * Whether the file is supported by browser (in order to open it via bootsrap modal)
     *
     * @param  string  $filename
     * @return boolean
     */
    public static function isSupportedModalFile($filename): bool {
        return in_array(get_file_extension($filename), self::getSupportedModalFiles());
    }

    /**
     * Whether the media (video or audio) is supported or not
     *
     * @param  string  $filename
     * @return boolean
     */
    public static function isSupportedMedia($filename): bool {
        return in_array(get_file_extension($filename), self::getSupportedMedia());
    }

    /**
     * Whether the file (video or audio or image) is supported or not
     *
     * @param  string  $filename
     * @return boolean
     */
    public static function isSupportedFile($filename): bool {
        return (self::isSupportedMedia($filename) || self::isSupportedImage($filename));
    }

    /**
     * Whether the medialink can be embedded in a modal box
     *
     * @param  string $medialink
     * @return boolean
     */
    public static function isEmbeddableMedialink($medialink): bool {
        $supported = array_merge(self::getYoutubePatterns(), self::getVimeoPatterns(), self::getDailymotionPatterns(), self::getNineSlidesPatterns(), self::getVokiPatterns());
        $ret = false;

        foreach ($supported as $pattern) {
            if (preg_match($pattern, $medialink)) {
                $ret = true;
            }
        }

        return $ret;
    }

    /**
     * Convert known media link types to embeddable links
     *
     * @param  string $medialink
     * @return string
     */
    public static function makeEmbeddableMedialink($medialink): string {
        $matches = null;

        foreach (self::getYoutubePatterns() as $pattern) {
            if (preg_match($pattern, $medialink, $matches)) {
                $sanitized = strip_tags($matches[1]);
                $start = '';
                $end = '';
                if (preg_match(self::getStartPattern(), $medialink, $stmatches)) {
                    $start = '&start=' . intval($stmatches[1]);
                }
                if (preg_match(self::getEndPattern(), $medialink, $endmatches)) {
                    $end = '&end=' . intval($endmatches[1]);
                }
                $medialink = 'https://www.youtube.com/embed/' . $sanitized . '?hl=en&fs=1&rel=0&autoplay=1&wmode=transparent' . $start . $end;
            }
        }

        foreach (self::getVimeoPatterns() as $pattern) {
            if (preg_match($pattern, $medialink, $matches)) {
                $sanitized = strip_tags($matches[1]);
                $medialink = 'https://player.vimeo.com/video/' . $sanitized . '?color=00ADEF&fullscreen=1&autoplay=1';
            }
        }

        foreach (self::getDailymotionPatterns() as $pattern) {
            if (preg_match($pattern, $medialink, $matches)) {
                $sanitized = strip_tags($matches[1]);
                $medialink = 'https://www.dailymotion.com/embed/video/' . $sanitized . '?autoPlay=1';
            }
        }

        foreach (self::getNineSlidesPatterns() as $pattern) {
            if (preg_match($pattern, $medialink, $matches)) {
                $sanitized = strip_tags($matches[1]);
                $medialink = 'https://www.9slides.com/embed/' . $sanitized;
            }
        }

        foreach (self::getVokiPatterns() as $pattern) {
            if (preg_match($pattern, $medialink, $matches)) {
                $matches[1] = strip_tags($matches[1]);
                $matches[2] = strip_tags($matches[2]);
                $medialink = "https://www.voki.com/site/pickup?scid={$matches[1]}&chsm={$matches[2]}&allowshare=0";
            }
        }

        return urlencode($medialink);
    }

    //--- Static properties ---//

    public static function getObjectWidth(): int {
        return ModalBoxHelper::getModalWidth() - 20;
    }

    public static function getObjectHeight(): int {
        return ModalBoxHelper::getModalHeight() - 20;
    }

    public static function getSupportedMedia(): array {
        return array("asf", "avi", "wm", "wmv", "wma",
            "dv", "mov", "moov", "movie", "mp4", "mpg", "mpeg",
            "3gp", "3g2", "m2v", "aac", "m4a", "m4v",
            "mp3", "webm", "ogv", "ogg", "mka");
    }

    public static function getSupportedImages(): array {
        return array("jpg", "jpeg", "png", "gif", "bmp");
    }

    public static function getSupportedModalFiles(): array {
        return array("htm", "html", "txt", "glo", "pdf");
    }

    public static function getYoutubePatterns(): array {
        return array('/youtube\.com\/v\/([^&^\?]+)/i',
            '/youtube\.com\/watch\?v=([^&]+)/i',
            '/youtube\.com\/embed\/([^&^\?]+)/i',
            '/youtu\.be\/([^&^\?]+)/i');
    }

    public static function getVimeoPatterns(): array {
        return array('/http:\/\/vimeo\.com\/([^&^\?]+)/i',
            '/player\.vimeo\.com\/video\/([^&^\?]+)/i');
    }

    public static function getDailymotionPatterns(): array {
        return array('/dailymotion\.com.*\/video\/(([^&^\?^_]+))/i');
    }

    public static function getNineSlidesPatterns(): array {
        return array('/9slides\.com\/talks\/([^&^\?]+)/i');
    }

    public static function getVokiPatterns(): array {
        return array('/voki\.com\/.*pickup?.*scid=([0-9]+).*chsm=([0-9a-fA-F]+)/i');
    }

    public static function getStartPattern(): string {
        return '/start=([0-9]*)/i';
    }

    public static function getEndPattern(): string {
        return '/end=([0-9]*)/i';
    }

}
