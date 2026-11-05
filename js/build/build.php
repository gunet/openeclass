<?php

chdir(get_base_path());
require_once 'include/main_lib.php';

umask(0022);

$webDir = '.';

$command_line = (php_sapi_name() == 'cli' && !isset($_SERVER['REMOTE_ADDR']));
if (!$command_line) {
    exit;
}

if (exec('bun build js/build/uppy.js --outdir js/bundle --minify', $output) === false) {
    die("Unable to execute bun:\n\n" . implode("\n", $output));
}
if (exec('bun build js/build/codemirror.js --outdir js/bundle/codemirror --splitting --minify', $output) === false) {
    die("Unable to execute bun:\n\n" . implode("\n", $output));
}

if (exec('bun build modules/progress/js/src/signature.js --outfile js/signature/signature.js --format iife --target browser --minify', $output) === false) {
    die("Unable to execute bun:\n\n" . implode("\n", $output));
}
if (file_exists('js/bundle/uppy.min.css')) {
    unlink('js/bundle/uppy.min.css');
}
file_put_contents('js/bundle/uppy.min.css',
    implode("\n", array_map(function ($file) {
        return file_get_contents($file);
    }, glob('node_modules/@uppy/*/dist/*.min.css'))) . "\n");


if (!is_dir('js/recordrtc')) {
    mkdir('js/recordrtc');
}
copy('node_modules/recordrtc/RecordRTC.min.js', 'js/recordrtc/RecordRTC.min.js');

// h5p
removeDir('js/h5p-standalone');
mkdir('js/h5p-standalone');
foreach(['frame.bundle.js', 'main.bundle.js', 'fonts', 'images', 'styles'] as $file) {
    $path = 'node_modules/h5p-standalone/dist/' . $file;
    $dest = 'js/h5p-standalone/' . $file;
    if (is_dir($path)) {
        recurse_copy($path, $dest);
    } else {
        copy($path, $dest);
    }
}

// MathJax
removeDir('js/mathjax');
mkdir('js/mathjax');
recurse_copy('node_modules/mathjax', 'js/mathjax');
removeDir('resources/fonts/mathjax-newcm-font');
mkdir('resources/fonts/mathjax-newcm-font', recursive: true);
recurse_copy('node_modules/@mathjax/mathjax-newcm-font', 'resources/fonts/mathjax-newcm-font');

// video.js
removeDir('js/video.js');
mkdir('js/video.js');
foreach(['video.min.js', 'video-js.min.css', 'font', 'lang'] as $file) {
    $path = 'node_modules/video.js/dist/' . $file;
    $dest = 'js/video.js/' . $file;
    if (is_dir($path)) {
        recurse_copy($path, $dest);
    } else {
        copy($path, $dest);
    }
}

// jsMind
removeDir('js/jsmind');
mkdir('js/jsmind');
copy('node_modules/jsmind/es6/jsmind.js', 'js/jsmind/jsmind.js');
copy('node_modules/jsmind/es6/jsmind.screenshot.js', 'js/jsmind/jsmind.screenshot.js');
copy('node_modules/jsmind/style/jsmind.css', 'js/jsmind/jsmind.css');
copy('node_modules/dom-to-image/dist/dom-to-image.min.js', 'js/jsmind/dom-to-image.min.js');

function get_base_path() {
    $path = dirname(dirname(dirname(__FILE__)));
    if (DIRECTORY_SEPARATOR !== '/') {
        return(str_replace(DIRECTORY_SEPARATOR, '/', $path));
    } else {
        return $path;
    }
}
