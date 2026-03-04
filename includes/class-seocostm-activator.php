<?php
if (!defined('ABSPATH')) exit;

class SEOCOSTM_Activator {
    public static function activate() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        $keywords_table = $wpdb->prefix . "seocostm_keywords";
        $entities_table = $wpdb->prefix . "seocostm_entities";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');

        // Create Keywords Table
        $sql_keywords = "CREATE TABLE $keywords_table (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            keyword varchar(255) NOT NULL,
            intent varchar(50) DEFAULT '',
            PRIMARY KEY  (id),
            UNIQUE KEY keyword (keyword)
        ) $charset_collate;";
        dbDelta($sql_keywords);

        // Create Entities Table
        $sql_entities = "CREATE TABLE $entities_table (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            entity_name varchar(255) NOT NULL,
            entity_group varchar(100) DEFAULT 'General',
            PRIMARY KEY  (id),
            UNIQUE KEY entity_name (entity_name)
        ) $charset_collate;";
        dbDelta($sql_entities);
        
        // Add option for API Key if not exists

        if (false === get_option('seocostm_groq_api_key')) {
            add_option('seocostm_groq_api_key', '');
        }
    }
}

