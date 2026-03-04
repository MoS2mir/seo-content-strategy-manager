<?php
if (!defined('ABSPATH')) exit;

class SEOCOSTM_Ajax {

    public function init() {
        add_action('wp_ajax_seocostm_save_keyword', [$this, 'save_keyword']);
        add_action('wp_ajax_seocostm_get_and_save_intent', [$this, 'get_and_save_intent']);
        add_action('wp_ajax_seocostm_handle_entities_ajax', [$this, 'handle_entities']);
        add_action('wp_ajax_seocostm_quick_audit', [$this, 'quick_audit']);
        add_action('wp_ajax_seocostm_get_smart_links', [$this, 'get_smart_links']);
        add_action('wp_ajax_seocostm_apply_smart_link', [$this, 'apply_smart_link']);
        add_action('wp_ajax_seocostm_set_pillar_status', [$this, 'set_pillar_status']);
        add_action('wp_ajax_seocostm_set_cluster_parent', [$this, 'set_cluster_parent']);
        add_action('wp_ajax_seocostm_bulk_analyze_intent', [$this, 'bulk_analyze_intent']);
        add_action('wp_ajax_seocostm_bulk_apply_smart_links', [$this, 'bulk_apply_smart_links']);
        add_action('wp_ajax_seocostm_test_api_connection', [$this, 'test_api_connection']);
    }

    public function test_api_connection() {
        if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized');
        check_ajax_referer('seocostm_nonce', 'security');

        $service = isset($_POST['seocostm_service']) ? sanitize_text_field(wp_unslash($_POST['seocostm_service'])) : '';
        $key = isset($_POST['seocostm_key']) ? sanitize_text_field(wp_unslash($_POST['seocostm_key'])) : ''; // Use passed key to test unsaved ones

        if (empty($key)) {
            wp_send_json_error('Please enter a key properly.');
        }

        require_once SEOCOSTM_PLUGIN_DIR . 'includes/class-seocostm-analyzer.php';
        $test_keyword = 'apple';
        
        $response = null;
        if ($service === 'groq') {
            $url = "https://api.groq.com/openai/v1/chat/completions";
            $body = ['messages' => [['role' => 'user', 'content' => 'Say Hi']], 'model' => 'llama-3.3-70b-versatile'];
            $response = wp_remote_post($url, ['body' => wp_json_encode($body), 'headers' => ['Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $key], 'timeout' => 10]);
        } else {
            wp_send_json_error('Unknown service');
        }

        if (is_wp_error($response)) {
             wp_send_json_error($response->get_error_message());
        }

        $code = wp_remote_retrieve_response_code($response);
        if ($code === 200) {
            wp_send_json_success('Connected Successfully!');
        } else {
             $body = wp_remote_retrieve_body($response);
             $err = json_decode($body, true);
             $msg = $err['error']['message'] ?? 'Unknown API Error';
             wp_send_json_error('Error ' . $code . ': ' . $msg);
        }
    }

    public function save_keyword() {
        if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized');
        check_ajax_referer('seocostm_nonce', 'security');

        global $wpdb;
        $table = $wpdb->prefix . "seocostm_keywords";
        $keyword = isset($_POST['seocostm_keyword']) ? sanitize_text_field(wp_unslash($_POST['seocostm_keyword'])) : '';
        $action_type = isset($_POST['seocostm_action_type']) ? sanitize_text_field(wp_unslash($_POST['seocostm_action_type'])) : '';

        if (!$keyword) wp_send_json_error(__('Keyword is empty.', 'seo-content-strategy-manager'));

        if ($action_type === 'add') {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->insert($table, ['keyword'=>$keyword], ['%s']); 
            delete_transient('seocostm_funnel_analysis_v5');
            delete_transient('seocostm_intent_percentages_v3');
            wp_send_json_success(__('Added Successfully.', 'seo-content-strategy-manager'));
        } elseif ($action_type === 'delete') {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->delete($table, ['keyword'=>$keyword], ['%s']); 
            delete_transient('seocostm_funnel_analysis_v5');
            delete_transient('seocostm_intent_percentages_v3');
            wp_send_json_success(__('Deleted Successfully.', 'seo-content-strategy-manager'));
        } else {
            wp_send_json_error(__('Unknown action.', 'seo-content-strategy-manager'));
        }
    }

    public function get_and_save_intent() {
        if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized');
        check_ajax_referer('seocostm_nonce', 'security');

        global $wpdb;
        $table = esc_sql($wpdb->prefix . "seocostm_keywords");
        $keyword = isset($_POST['seocostm_keyword']) ? sanitize_text_field(wp_unslash($_POST['seocostm_keyword'])) : '';

        if (!$keyword) wp_send_json_error(['message' => __('Keyword is empty.', 'seo-content-strategy-manager')]);

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query($wpdb->prepare("INSERT IGNORE INTO $table (keyword, intent) VALUES (%s, %s)", $keyword, __('Updating...', 'seo-content-strategy-manager')));

        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-seocostm-analyzer.php';
        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-seocostm-analyzer.php';
        $intent = SEOCOSTM_Analyzer::get_keyword_intent($keyword);

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $updated = $wpdb->update($table, ['intent' => $intent], ['keyword' => $keyword], ['%s'], ['%s']);

        if ($updated === false) {
            wp_send_json_error(['message' => "DB Error: " . $wpdb->last_error, 'intent' => $intent]);
        } else {
            delete_transient('seocostm_funnel_analysis_v5');
            delete_transient('seocostm_intent_percentages_v3');
            wp_send_json_success(['intent' => $intent, 'message' => __('Done.', 'seo-content-strategy-manager')]);
        }
    }

    public function handle_entities() {
        if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized');
        check_ajax_referer('seocostm_entities_nonce', 'security');

        global $wpdb;
        $table = $wpdb->prefix . "seocostm_entities";
        $action_type = isset($_POST['seocostm_action_type']) ? sanitize_text_field(wp_unslash($_POST['seocostm_action_type'])) : '';
        $entity = isset($_POST['seocostm_entity']) ? sanitize_text_field(wp_unslash($_POST['seocostm_entity'])) : '';
        $group = isset($_POST['seocostm_group']) ? sanitize_text_field(wp_unslash($_POST['seocostm_group'])) : 'General';

        if (!$entity) wp_send_json_error(__('Entity is empty.', 'seo-content-strategy-manager'));

        if ($action_type === 'add') {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $inserted = $wpdb->insert($table, ['entity_name' => $entity, 'entity_group' => $group], ['%s', '%s']);
            
            if ($inserted === false) {
                wp_send_json_error(['message' => "Database error: " . $wpdb->last_error]);
            }

            // Clear Cache
            delete_transient('seocostm_entities_analysis_result');
            delete_transient('seocostm_all_entities_list');
            wp_send_json_success("Added");
        } elseif ($action_type === 'delete') {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $deleted = $wpdb->delete($table, ['entity_name' => $entity], ['%s']);

            if ($deleted === false) {
                wp_send_json_error(['message' => "Database error: " . $wpdb->last_error]);
            }

            // Clear Cache
            delete_transient('seocostm_entities_analysis_result');
            delete_transient('seocostm_all_entities_list');
            wp_send_json_success(__('Deleted Successfully.', 'seo-content-strategy-manager'));
        } else {
            wp_send_json_error("Unknown action");
        }
    }

    public function quick_audit() {
        if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized');
        check_ajax_referer('seocostm_nonce', 'security');

        $post_id = intval($_POST['seocostm_post_id'] ?? 0);
        if (!$post_id) wp_send_json_error(['message' => 'Invalid Post ID']);

        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-seocostm-analyzer.php';
        $report = SEOCOSTM_Analyzer::audit_post_technical_seo($post_id);

        if ($report['success']) {
            wp_send_json_success($report['data']);
        } else {
            wp_send_json_error($report['message'] ?? 'Unknown Error');
        }
    }

    public function get_smart_links() {
        if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized');
        check_ajax_referer('seocostm_nonce', 'security');
        
        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-seocostm-analyzer.php';
        
        // Use a transient to cache suggestions for a short time (e.g., 5 mins) to avoid spamming DB on refresh, 
        // but since standard users might want fresh data, we won't cache too aggressively.
        // For now, no cache, or maybe user-triggered.
        $results = SEOCOSTM_Analyzer::get_smart_link_suggestions(50);
        
        wp_send_json_success($results);
    }
    
    public function apply_smart_link() {
        if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized');
        check_ajax_referer('seocostm_nonce', 'security');
        
        $source_id = isset($_POST['seocostm_source_id']) ? intval($_POST['seocostm_source_id']) : 0;
        $target_url = isset($_POST['seocostm_target_url']) ? esc_url_raw(wp_unslash($_POST['seocostm_target_url'])) : '';
        $keyword = isset($_POST['seocostm_keyword']) ? sanitize_text_field(wp_unslash($_POST['seocostm_keyword'])) : '';
        
        if (!$source_id || !$target_url || !$keyword) {
             wp_send_json_error(['message' => 'Invalid parameters']);
        }

        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-seocostm-analyzer.php';
        $res = SEOCOSTM_Analyzer::apply_smart_link_suggestion($source_id, $target_url, $keyword);
        
        if ($res) {
            wp_send_json_success(['message' => 'Link applied successfully']);
        } else {
            wp_send_json_error(['message' => 'Failed to apply link. Keyword might be inside an existing tag or not found.']);
        }
    }

    public function set_pillar_status() {
        if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized');
        check_ajax_referer('seocostm_nonce', 'security');

        $post_id = isset($_POST['seocostm_post_id']) ? intval($_POST['seocostm_post_id']) : 0;
        $is_pillar = isset($_POST['seocostm_is_pillar']) ? sanitize_text_field(wp_unslash($_POST['seocostm_is_pillar'])) : 'no';

        if (!$post_id) wp_send_json_error('Invalid ID');

        update_post_meta($post_id, '_seocostm_is_pillar', $is_pillar);
        
        // If it becomes a pillar, it cannot have a parent (unless we support multi-level clusters, but simple is checking)
        if ($is_pillar === 'yes') {
            delete_post_meta($post_id, '_seocostm_pillar_parent');
        }
        
        // Clear clusters cache
        delete_transient('seocostm_content_clusters_result');
        
        wp_send_json_success(['message' => 'Updated']);
    }

    public function set_cluster_parent() {
        if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized');
        check_ajax_referer('seocostm_nonce', 'security');

        $post_id = isset($_POST['seocostm_post_id']) ? intval($_POST['seocostm_post_id']) : 0;
        $parent_id = isset($_POST['seocostm_parent_id']) ? intval($_POST['seocostm_parent_id']) : 0;

        if (!$post_id) wp_send_json_error('Invalid ID');

        if ($parent_id > 0) {
            update_post_meta($post_id, '_seocostm_pillar_parent', $parent_id);
            // It cannot be a pillar itself if it has a parent
            update_post_meta($post_id, '_seocostm_is_pillar', 'no');
        } else {
            delete_post_meta($post_id, '_seocostm_pillar_parent');
        }
        
        // Clear clusters cache
        delete_transient('seocostm_content_clusters_result');

        wp_send_json_success(['message' => 'Updated']); 
    }

    public function bulk_analyze_intent() {
        if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized');
        check_ajax_referer('seocostm_nonce', 'security');

        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-seocostm-analyzer.php';
        global $wpdb;
        $table = esc_sql($wpdb->prefix . "seocostm_keywords");
        
        // Get all unknown
        $unknown = SEOCOSTM_Analyzer::get_all_unknown_intent_keywords();
        
        // Process batch (e.g., 3 at a time to avoid timeout)
        $batch = array_slice($unknown, 0, 3);
        $processed = 0;

        foreach($batch as $item) {
            $keyword = $item->keyword;
            // Double check if already done in minimal DB lookup to avoid race
            // Double check if already done in minimal DB lookup to avoid race
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $exists = $wpdb->get_var($wpdb->prepare("SELECT intent FROM $table WHERE keyword = %s AND intent != ''", $keyword));
            if (!$exists) {
                // Ensure row exists
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->query($wpdb->prepare("INSERT IGNORE INTO $table (keyword, intent) VALUES (%s, '')", $keyword));
                
                $intent = SEOCOSTM_Analyzer::get_keyword_intent($keyword);
                if (!str_contains($intent, 'Error')) {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                    $wpdb->update($table, ['intent' => $intent], ['keyword' => $keyword], ['%s'], ['%s']);
                    $processed++;
                }
            }
        }
        
        // Clear cache so next request sees updated list
        delete_transient('seocostm_unknown_intent_kws_v3');
        delete_transient('seocostm_funnel_analysis_v5');
        delete_transient('seocostm_intent_percentages_v3');
        
        $remaining = count($unknown) - count($batch); // approx
        if ($remaining < 0) $remaining = 0;

        wp_send_json_success(['processed' => $processed, 'remaining' => $remaining]);
    }

    public function bulk_apply_smart_links() {
        if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized');
        check_ajax_referer('seocostm_nonce', 'security');

        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-seocostm-analyzer.php';
        
        // Get High Confidence Suggestions (limit 10 per batch)
        // We assume get_smart_link_suggestions returns the best matches first
        $suggestions = SEOCOSTM_Analyzer::get_smart_link_suggestions(10);
        $applied = 0;

        foreach($suggestions as $s) {
            $res = SEOCOSTM_Analyzer::apply_smart_link_suggestion($s['source_id'], $s['target_url'], $s['keyword']);
            if ($res) $applied++;
        }

        wp_send_json_success(['applied' => $applied, 'remaining' => (count($suggestions) - $applied)]); // simplistic remaining count logic
    }
}
