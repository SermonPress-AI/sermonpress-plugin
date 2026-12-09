<?php
declare(strict_types=1);

namespace SermonPress\IA\Importer\infrastructure\wordpress;

use SermonPress\IA\Importer\infrastructure\repository\TableImportJobRepository;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Schema installer and upgrader for background import job tables.
 */
final class Installer
{
    public const SCHEMA_VERSION = '1';
    public const VERSION_OPTION = 'spia_importer_db_version';

    public static function register(): void
    {
        add_action('init', [self::class, 'maybeUpgrade'], 5);
    }

    public static function maybeUpgrade(): void
    {
        if (get_option(self::VERSION_OPTION) === self::SCHEMA_VERSION) {
            return;
        }
        self::install();
    }

    public static function install(): void
    {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charsetCollate = $wpdb->get_charset_collate();
        $jobsTable = TableImportJobRepository::jobsTable();
        $itemsTable = TableImportJobRepository::itemsTable();

        $sqlJobs = "CREATE TABLE {$jobsTable} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            job_type varchar(32) NOT NULL DEFAULT 'selection',
            status varchar(24) NOT NULL DEFAULT 'pending',
            broadcaster_id varchar(120) NOT NULL DEFAULT '',
            post_status varchar(20) NOT NULL DEFAULT 'publish',
            include_transcripts tinyint(1) NOT NULL DEFAULT 1,
            existing_behavior varchar(40) NOT NULL DEFAULT 'inject_missing_transcript',
            import_featured_image tinyint(1) NOT NULL DEFAULT 1,
            map_taxonomies tinyint(1) NOT NULL DEFAULT 1,
            date_from varchar(20) NOT NULL DEFAULT '',
            date_to varchar(20) NOT NULL DEFAULT '',
            total_items int(11) NOT NULL DEFAULT 0,
            processed_items int(11) NOT NULL DEFAULT 0,
            imported_count int(11) NOT NULL DEFAULT 0,
            updated_count int(11) NOT NULL DEFAULT 0,
            skipped_count int(11) NOT NULL DEFAULT 0,
            failed_count int(11) NOT NULL DEFAULT 0,
            cursor_page int(11) NOT NULL DEFAULT 1,
            cursor_done tinyint(1) NOT NULL DEFAULT 0,
            current_sermon_id varchar(64) NOT NULL DEFAULT '',
            current_sermon_title text NOT NULL,
            last_error text NOT NULL,
            created_at bigint(20) unsigned NOT NULL DEFAULT 0,
            updated_at bigint(20) unsigned NOT NULL DEFAULT 0,
            completed_at bigint(20) unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY  (id),
            KEY status (status),
            KEY created_at (created_at)
        ) {$charsetCollate};";

        $sqlItems = "CREATE TABLE {$itemsTable} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            job_id bigint(20) unsigned NOT NULL,
            sermon_id varchar(64) NOT NULL DEFAULT '',
            sermon_title text NOT NULL,
            preach_date varchar(20) NOT NULL DEFAULT '',
            status varchar(24) NOT NULL DEFAULT 'pending',
            wp_post_id bigint(20) unsigned NOT NULL DEFAULT 0,
            error_message text NOT NULL,
            processed_at bigint(20) unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY  (id),
            KEY job_status (job_id,status),
            KEY sermon_id (sermon_id)
        ) {$charsetCollate};";

        dbDelta($sqlJobs);
        dbDelta($sqlItems);

        update_option(self::VERSION_OPTION, self::SCHEMA_VERSION, true);
    }
}
