<?php
/**
 * Plugin Name:       SermonPress AI
 * Plugin URI:        https://sermonpress.ai/
 * Description:       Connect SermonAudio broadcasters, browse and filter sermons, import Gutenberg-ready AI transcripts, and schedule automated background syncs into Church Content.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      8.2
 * Author:            SermonPress AI Team
 * Author URI:        https://sermonpress.ai/directors-of-sermonpress-ai/
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       sermonpress-ia
 */

if (!defined('ABSPATH')) {
    exit;
}

define('SPIA_MAIN_FILE', __FILE__);
define('SPIA_PLUGIN_DIR', __DIR__);
define('SPIA_VERSION', '1.0.0');

require_once __DIR__ . '/bootstrap.php';
