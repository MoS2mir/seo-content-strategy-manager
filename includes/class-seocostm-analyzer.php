<?php
if (!defined('ABSPATH')) exit;

class SEOCOSTM_Analyzer {

    // ------------------------------------------------------------------------
    // Helper Functions (Text Analysis)
    // ------------------------------------------------------------------------

    public static function count_words($content) {
        $content = wp_strip_all_tags($content);
        $content = preg_replace('/\s+/', ' ', $content);
        $words = explode(' ', trim($content));
        return count(array_filter($words));
    }

    public static function count_images($content, $post_id = null) {
        $count = 0;
        if (!empty($content)) {
            $count += preg_match_all('/<img\s[^>]*>/i', $content, $matches);
        }
        if ($post_id && has_post_thumbnail($post_id)) {
            $count++;
        }
        return $count;
    }

    public static function count_links($content) {
        $internal = 0;
        $external = 0;
        preg_match_all('/<a\s[^>]*href=["\']([^"\']+)["\']/i', $content, $matches);
        if (!empty($matches[1])) {
            foreach ($matches[1] as $url) {
                if (strpos($url, home_url()) !== false || str_starts_with($url, '/')) {
                    $internal++;
                } else {
                    $external++;
                }
            }
        }
        return ['internal' => $internal, 'external' => $external];
    }

    public static function get_schema_type($post_id, $post_content) {
        // 1. Rank Math (Schema Generator - High Priority)
        $rm_generator = get_post_meta($post_id, 'rank_math_schema_generator', true);
        if (!empty($rm_generator) && is_array($rm_generator)) {
            // Usually an array of schemas, we take the first valid one or specific types
            foreach ($rm_generator as $schema) {
                if (isset($schema['@type']) && !empty($schema['@type'])) {
                    return $schema['@type'];
                }
            }
        }

        // 2. Rank Math (Simple Rich Snippet Option)
        $rm_schema = get_post_meta($post_id, 'rank_math_rich_snippet', true);
        if (!empty($rm_schema) && $rm_schema !== 'off') {
            return ucfirst($rm_schema);
        }

        // Rank Math (Fallback to legacy/raw schema type)
        $rm_schema_data = get_post_meta($post_id, 'rank_math_schema_type', true);
        if (!empty($rm_schema_data)) {
            if (is_array($rm_schema_data) && isset($rm_schema_data['@type'])) {
                return $rm_schema_data['@type'];
            }
             // Sometimes it's a simple string
            if (is_string($rm_schema_data)) {
                return ucfirst($rm_schema_data);
            }
        }

        // 2. Yoast SEO
        $yoast_schema = get_post_meta($post_id, '_yoast_wpseo_schema_page_type', true);
        if (!empty($yoast_schema) && $yoast_schema !== 'default') {
            return ucfirst($yoast_schema);
        }
        $yoast_article = get_post_meta($post_id, '_yoast_wpseo_schema_article_type', true);
        if (!empty($yoast_article) && $yoast_article !== 'default') {
            return ucfirst($yoast_article);
        }

        // 3. Manual JSON-LD in Content
        if (strpos($post_content, 'application/ld+json') !== false) {
            return 'Custom JSON-LD';
        }

        // 4. Fallback based on Post Type (Implicit Default)
        $pt = get_post_type($post_id);
        if ($pt === 'post') return 'Article (Default)';
        if ($pt === 'page') return 'WebPage (Default)';

        return 'Default';
    }

    public static function get_keyword_frequency($content, $keyword) {
        $content = mb_strtolower(wp_strip_all_tags($content));
        $keyword = mb_strtolower(trim($keyword));
        if (empty($keyword)) return 0;
        preg_match_all('/\b' . preg_quote($keyword, '/') . '\b/u', $content, $matches);
        return count($matches[0]);
    }

    public static function get_keyword_score($frequency, $word_count) {
        if ($word_count == 0) {
            return ['score' => '0.00%', 'class' => 'bad', 'label' => 'سئ (مقال فارغ)'];
        }
        $density = ($frequency / $word_count) * 100;
        $score = number_format($density, 2) . '%';
        
        if ($density < 0.5) {
            return [
                'score' => $score, 
                'class' => 'poor', 
                'label' => __('Very Poor (Neglected)', 'seo-content-strategy-manager'),
                'tip' => __('Low density. Try adding the keyword to the introduction, subheadings (H2, H3), and conclusion naturally.', 'seo-content-strategy-manager')
            ];
        } elseif ($density >= 0.5 && $density <= 1.5) {
            return [
                'score' => $score, 
                'class' => 'good', 
                'label' => __('Good (Optimal)', 'seo-content-strategy-manager'),
                'tip' => __('Excellent! This is a natural and safe density range. Keep it up.', 'seo-content-strategy-manager')
            ];
        } elseif ($density > 1.5 && $density <= 3.0) {
            return [
                'score' => $score, 
                'class' => 'strong', 
                'label' => __('Strong (High Focus)', 'seo-content-strategy-manager'),
                'tip' => __('High visibility. Ensure the text remains readable and not repetitive.', 'seo-content-strategy-manager')
            ];
        } else {
            return [
                'score' => $score, 
                'class' => 'bad', 
                'label' => __('Bad (Stuffing/Spam)', 'seo-content-strategy-manager'),
                'tip' => __('Risk of Keyword Stuffing! Reduce the keyword usage to avoid search engine penalties.', 'seo-content-strategy-manager')
            ];
        }
    }

    /**
     * Analyze Funnel (TUFO / MOFO / POFO)
     */
    public static function analyze_funnel() {
        global $wpdb;
        $cache_key = 'seocostm_funnel_analysis_v5';
        $cached = get_transient($cache_key);
        if ($cached !== false) return $cached;

        $kw_table = esc_sql($wpdb->prefix . "seocostm_keywords");
        // Fetch known intents (ensure table exists logic handled elsewhere, assume yes)
        // Table name is trusted as it comes from $wpdb->prefix
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $intents = $wpdb->get_results("SELECT keyword, intent FROM {$kw_table} WHERE intent != ''", OBJECT_K);
        
        // Get all content
        $posts = get_posts(['post_type' => self::get_supported_post_types(), 'numberposts' => 500, 'post_status' => 'publish']);
        
        $stats = ['TUFO' => 0, 'MOFO' => 0, 'POFO' => 0, 'Unknown' => 0];
        $lists = ['TUFO' => [], 'MOFO' => [], 'POFO' => [], 'Unknown' => []];
        $kws_by_stage = ['TUFO' => [], 'MOFO' => [], 'POFO' => []];

        $post_details = [];
        foreach ($posts as $p) {
            $kws = self::get_post_focus_keywords($p->ID);
            $kw = $kws[0] ?? '';
            
            $stage = 'Unknown';
            $intent_label = 'Unknown';
            $reason = __('Unclassified', 'seo-content-strategy-manager');

            if ($kw && isset($intents[$kw])) {
                $intent_label = ucfirst(strtolower($intents[$kw]->intent));
                $i = $intent_label;
                if (strpos($i, 'Informational') !== false) { $stage = 'TUFO'; $reason = __('AI Classification: Informational', 'seo-content-strategy-manager'); }
                elseif (strpos($i, 'Navigational') !== false) { $stage = 'TUFO'; $reason = __('AI Classification: Navigational', 'seo-content-strategy-manager'); }
                elseif (strpos($i, 'Commercial') !== false) { $stage = 'MOFO'; $reason = __('AI Classification: Commercial', 'seo-content-strategy-manager'); }
                elseif (strpos($i, 'Comparison') !== false) { $stage = 'MOFO'; $reason = __('AI Classification: Comparison', 'seo-content-strategy-manager'); }
                elseif (strpos($i, 'Transactional') !== false) { $stage = 'POFO'; $reason = __('AI Classification: Transactional', 'seo-content-strategy-manager'); }
                elseif (strpos($i, 'Pricing') !== false) { $stage = 'POFO'; $reason = __('AI Classification: Pricing', 'seo-content-strategy-manager'); }
            } elseif ($kw) {
                 // Basic Regex Fallback
                 if (preg_match('/^(what|how|why|guide|tips|benefits|definition|examples)/i', $kw)) { 
                     $stage = 'TUFO'; 
                     $reason = __('Pattern Match: Informational Header', 'seo-content-strategy-manager'); 
                 }
                 elseif (preg_match('/(best|vs|review|comparison|top|monitor|analysis)/i', $kw)) { 
                     $stage = 'MOFO'; 
                     $reason = __('Pattern Match: Comparison/Review', 'seo-content-strategy-manager'); 
                 }
                 elseif (preg_match('/(buy|price|cost|service|hire|agency|tool|software)/i', $kw)) { 
                     $stage = 'POFO'; 
                     $reason = __('Pattern Match: Transactional Intent', 'seo-content-strategy-manager'); 
                 }
            }
            
            $stats[$stage]++;
            $lists[$stage][] = $p->ID;
            if ($stage != 'Unknown') {
                 if ($kw) $kws_by_stage[$stage][] = $kw;
                 $post_details[$p->ID] = [
                     'intent' => $intent_label,
                     'reason' => $reason
                 ];
            }
        }

        $total = count($posts);
        $percentages = [];
        foreach($stats as $k=>$v) $percentages[$k] = ($total > 0) ? round(($v/$total)*100, 1) : 0;

        // Health Score
        $score = 100;
        if ($percentages['Unknown'] > 20) $score -= 15;
        if ($percentages['TUFO'] > 75) $score -= 10; 
        if ($percentages['MOFO'] < 10) $score -= 20; 
        if ($percentages['POFO'] < 5) $score -= 20; 
        
        // Insights
        $insights = [];
        $balance_status = 'Balanced';

        if ($percentages['TUFO'] > 65) {
            $balance_status = 'Awareness Heavy';
            $insights[] = __('Your content is heavily skewed towards Top-of-Funnel (TUFO). While good for traffic, you need more MOFO/POFO pages to convert visitors.', 'seo-content-strategy-manager');
        } elseif ($percentages['POFO'] > 40) {
            $balance_status = 'Bottom-Heavy';
            $insights[] = __('You have a lot of sales pages (POFO) but might lack the educational content (TUFO) to attract new users.', 'seo-content-strategy-manager');
        } elseif ($percentages['MOFO'] < 10 && $percentages['POFO'] < 10) {
            $balance_status = 'Conversion Weak';
            $insights[] = __('Critical Gap: Very few conversion-focused pages found.', 'seo-content-strategy-manager');
        }

        // Keywords Analysis (Top 5 per stage)
        $top_kws = [];
        foreach($kws_by_stage as $s => $list) {
            $freq = array_count_values($list);
            arsort($freq);
            $top_kws[$s] = array_slice(array_keys($freq), 0, 5);
        }
        
        $result = [
            'stats' => $stats,
            'percentages' => $percentages,
            'score' => max(0, $score),
            'balance_status' => $balance_status,
            'insights' => $insights,
            'top_keywords' => $top_kws,
            'lists' => $lists,
            'post_details' => $post_details
        ];
        
        set_transient($cache_key, $result, 12 * HOUR_IN_SECONDS);
        return $result;
    }

    public static function get_image_score($img_count, $word_count) {
        if ($word_count < 100) return ['class' => 'neutral', 'label' => '', 'tip' => ''];

        if ($img_count == 0) {
            return ['class' => 'bad', 'label' => __('Zero', 'seo-content-strategy-manager'), 'tip' => __('No images found. Visuals improve engagement.', 'seo-content-strategy-manager')];
        }

        $ratio = $word_count / $img_count;

        if ($ratio <= 350) {
            /* translators: %d: word count per image */
            return ['class' => 'good', 'label' => __('Good', 'seo-content-strategy-manager'), 'tip' => sprintf(__('Great visual balance (~1 img per %d words).', 'seo-content-strategy-manager'), $ratio)];
        } elseif ($ratio <= 600) {
            /* translators: %d: word count per image */
            return ['class' => 'poor', 'label' => __('Fair', 'seo-content-strategy-manager'), 'tip' => sprintf(__('Consider adding more images (~1 img per %d words).', 'seo-content-strategy-manager'), $ratio)];
        } else {
            /* translators: %d: word count per image */
            return ['class' => 'bad', 'label' => __('Low', 'seo-content-strategy-manager'), 'tip' => sprintf(__('Text heavy! (~1 img per %d words).', 'seo-content-strategy-manager'), $ratio)];
        }
    }

    public static function get_link_score($count, $type = 'internal') {
        if ($type === 'internal') {
            if ($count == 0) {
                return ['class' => 'bad', 'tip' => __('No internal links. Add links to other related articles to improve site structure.', 'seo-content-strategy-manager')];
            } elseif ($count < 3) {
                return ['class' => 'poor', 'tip' => __('Few internal links. Consider adding more to strengthen the cluster.', 'seo-content-strategy-manager')];
            } elseif ($count < 10) {
                return ['class' => 'good', 'tip' => __('Good amount of internal links.', 'seo-content-strategy-manager')];
            } else {
                return ['class' => 'strong', 'tip' => __('High number of internal links. Excellent for pillar content.', 'seo-content-strategy-manager')];
            }
        } else {
            // External
            if ($count == 0) {
                return ['class' => 'poor', 'tip' => __('No external links. Linking to authoritative sources can improve credibility.', 'seo-content-strategy-manager')];
            } else {
                return ['class' => 'good', 'tip' => __('Good. You are linking to external sources.', 'seo-content-strategy-manager')];
            }
        }
    }
    // ------------------------------------------------------------------------
    // Focus Keywords Logic
    // ------------------------------------------------------------------------

    public static function get_post_focus_keywords($post_id) {
        $yoast_kw = get_post_meta($post_id, '_yoast_wpseo_focuskw', true);
        $rankmath_kw = get_post_meta($post_id, 'rank_math_focus_keyword', true);
        $keywords_str = $yoast_kw ?: $rankmath_kw;
        
        if (!$keywords_str) return [];
        
        $list = explode(',', $keywords_str);
        return array_filter(array_map('trim', $list));
    }

    // ------------------------------------------------------------------------

    // ------------------------------------------------------------------------

    // ------------------------------------------------------------------------
    // Comparison Logic (Detailed)
    // ------------------------------------------------------------------------

    public static function get_all_unknown_intent_keywords() {
         // Check transient
         $cache_key = 'seocostm_unknown_intent_kws_v3';
         // if (false !== ($cached = get_transient($cache_key))) { return $cached; } // Disable cache for dev testing or use short ttl

        global $wpdb;
        global $wpdb;
        $kw_table = esc_sql($wpdb->prefix . "seocostm_keywords");
        
        // DB Keywords (Known Intent)
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        // DB Keywords (Known Intent)
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $known_cache_key = 'seocostm_known_intents_list';
        $known_db = get_transient($known_cache_key);
        if (false === $known_db) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $known_db = $wpdb->get_col("SELECT keyword FROM $kw_table WHERE intent != '' AND intent IS NOT NULL");
            set_transient($known_cache_key, $known_db, 2 * HOUR_IN_SECONDS);
        }
        $known_map = array_fill_keys(array_map('mb_strtolower', $known_db), true);
        
        // Scan Posts
        $posts = get_posts(['fields' => 'ids', 'numberposts' => 500, 'post_status' => 'publish']);
        $unknown = [];

        foreach ($posts as $pid) {
            $kws = self::get_post_focus_keywords($pid);
            foreach($kws as $kw) {
                $kw_clean = mb_strtolower(trim($kw));
                if (!empty($kw) && !isset($known_map[$kw_clean])) {
                    // It's unknown
                    if (!isset($unknown[$kw_clean])) {
                         $unknown[$kw_clean] = (object) ['keyword' => $kw, 'id' => 0]; // Object format to match DB row style
                    }
                }
            }
        }
        
        $result = array_values($unknown);
        set_transient($cache_key, $result, 1 * HOUR_IN_SECONDS); 
        return $result;
    }

    // ------------------------------------------------------------------------
    // API Integrations (Groq)
    // ------------------------------------------------------------------------

    public static function get_keyword_intent($keyword) {
        $groq_key = get_option('seocostm_groq_api_key');

        if (empty($groq_key)) {
            return __('Error: No Groq API Key configured.', 'seo-content-strategy-manager');
        }

        $errors = [];

        // Use Groq
        if (!empty($groq_key)) {
             $result = self::call_groq_api($keyword, $groq_key);
             if ($result && !str_starts_with($result, 'Error')) {
                return $result;
            }
            $errors[] = "Groq: " . $result;
        }

        return 'Error: API Failed. Details: ' . implode(', ', $errors);
    }



    private static function call_groq_api($keyword, $api_key) {
        $url = "https://api.groq.com/openai/v1/chat/completions";
        
        $prompt_text = "Analyze the search intent of the keyword: '{$keyword}'. Return JUST ONE word from this list: Informational, Transactional, Commercial, Navigational. If unsure, return Informational. Do NOT add any extra text.";

        $body = [
            'messages' => [
                [
                    'role' => 'user',
                    'content' => $prompt_text
                ]
            ],
            'model' => 'llama-3.3-70b-versatile' 
        ];

        $args = [
            'body'        => wp_json_encode($body),
            'headers'     => [
                'Content-Type' => 'application/json',
                'Authorization' => 'Bearer ' . $api_key
            ],
            'timeout'     => 15,
            'blocking'    => true,
        ];

        $response = wp_remote_post($url, $args);

        if (is_wp_error($response)) {
             return 'Error: ' . $response->get_error_message();
        }

        $code = wp_remote_retrieve_response_code($response);
        if ($code !== 200) {
            $body = wp_remote_retrieve_body($response);
            $err_data = json_decode($body, true);
            $msg = $err_data['error']['message'] ?? 'Unknown Error';
            return 'Error: API ' . $code . ' - ' . $msg;
        }

        $data = json_decode(wp_remote_retrieve_body($response), true);
        
        if (isset($data['choices'][0]['message']['content'])) {
            $intent = trim($data['choices'][0]['message']['content']);
            // Clean up
            $intent = str_replace(['.', "\n", "*"], '', $intent);
            return ucfirst(strtolower($intent)); 
        }

        return 'Error: Invalid Response';
    }

    // ------------------------------------------------------------------------
    // Heavy Analysis (Cached)
    // ------------------------------------------------------------------------

    public static function get_all_entities() {
        global $wpdb;
        $entities_table = esc_sql($wpdb->prefix . "seocostm_entities");

        $cache_key = 'seocostm_all_entities_list';
        $results = get_transient($cache_key);
        if (false === $results) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $results = $wpdb->get_results("SELECT entity_name, entity_group FROM $entities_table ORDER BY entity_group, entity_name ASC", ARRAY_A);
            set_transient($cache_key, $results, 12 * HOUR_IN_SECONDS);
        }
        return $results;
    }

    /**
     * Heavy function: Entities Score
     * Cached for 12 hours
     */
    public static function analyze_entities_score($entities) {
        $cache_key = 'seocostm_entities_analysis_result';
        $cached = get_transient($cache_key);
        if ($cached !== false) {
             return $cached;
        }

        // Limit posts to avoid crash - analyze latest 500 posts only for score
        // (A compromise for performance on big sites)
        $posts = get_posts([
            'post_type' => self::get_supported_post_types(),
            'posts_per_page' => 500, 
            'post_status' => 'publish',
            'fields' => 'ids' // Fetch IDs first
        ]);
        
        $total_content_length = 0;
        $entity_scores = [];
        foreach ($entities as $entity) {
            $name = mb_strtolower(trim($entity['entity_name']));
            $entity_scores[$name] = ['group' => $entity['entity_group'], 'count' => 0];
        }
        
        // Batch processing using get_post isn't great, let's just loop.
        // If we have 500 posts, it might still be heavy. 
        // Optimization: Concatenate all content into one huge string and run regex once? 
        // No, PHP memory limit.
        // Loop is safer.
        
        foreach ($posts as $post_id) {
            $post = get_post($post_id);
            if (!$post) continue;
            
            $content = wp_strip_all_tags($post->post_content . ' ' . $post->post_title);
            $content_lower = mb_strtolower($content);
            $total_content_length += mb_strlen($content_lower, 'UTF-8');

            foreach ($entity_scores as $name => &$score_data) {
                // Using substr_count might be faster for simple matches but regex \b is needed for exact words
                $count = preg_match_all('/\b' . preg_quote($name, '/') . '\b/u', $content_lower);
                $score_data['count'] += $count;
            }
        }

        $final_scores = array_filter($entity_scores, function($e) { return $e['count'] > 0; });
        uasort($final_scores, function($a, $b) { return $b['count'] <=> $a['count']; });

        $result = [
            'total_content_length' => $total_content_length,
            'scores' => $final_scores,
        ];
        
        set_transient($cache_key, $result, 12 * HOUR_IN_SECONDS);
        return $result;
    }

    /**
     * Heavy function: Partial Matches & Cannibalization
     * Cached for 12 hours
     */
    public static function get_orphaned_posts() {
        $cache_key = 'seocostm_orphaned_posts_v1';
        $cached = get_transient($cache_key);
        if ($cached !== false) return $cached;

        // 1. Get all published posts (ID and Permalink)
        // We calculate permalinks. For standard WP, it's predictable, but filters might change it.
        // Safer to use get_permalink in loop, but slow.
        // Let's get IDs first.
        $posts = get_posts(['numberposts' => 150, 'post_type' => 'post', 'post_status' => 'publish', 'fields' => 'ids']);
        
        // 2. Build a list of all Target URLs present in content
        // We validly assume internal links start with home_url or relative slash
        global $wpdb;
        // Fetch content in chunks to save memory
        $limit = 200;
        $offset = 0;
        $found_links = [];

        $site_url = home_url();
        $site_url_no_proto = preg_replace('#^https?://#', '', $site_url);

        while(true) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_results($wpdb->prepare("SELECT post_content FROM $wpdb->posts WHERE post_type='post' AND post_status='publish' LIMIT %d OFFSET %d", $limit, $offset));
            if(empty($rows)) break;
            
            foreach($rows as $r) {
                preg_match_all('/href=["\']([^"\']+)["\']/i', $r->post_content, $matches);
                if(!empty($matches[1])) {
                    foreach($matches[1] as $url) {
                        // Normalize: remove hash/query, trailing slash
                        $clean = strtok($url, '#');
                        $clean = strtok($clean, '?');
                        $clean = rtrim($clean, '/');
                        
                        // Check if internal
                        if (strpos($clean, $site_url) !== false || strpos($clean, $site_url_no_proto) !== false || str_starts_with($clean, '/')) {
                            $found_links[md5($clean)] = true;
                        }
                    }
                }
            }
            $offset += $limit;
        }

        // 3. Check each post against found links
        $orphans = [];
        foreach($posts as $pid) {
            $p_link = get_permalink($pid);
            $p_link_clean = rtrim($p_link, '/');
            
            // Allow checking relative path too if user uses relative links
            $rel_path = wp_make_link_relative($p_link_clean);

            if (!isset($found_links[md5($p_link_clean)]) && !isset($found_links[md5($rel_path)])) {
                $orphans[] = $pid;
            }
        }

        set_transient($cache_key, $orphans, 12 * HOUR_IN_SECONDS);
        return $orphans;
    }

    // ------------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------------

    public static function get_supported_post_types() {
        // Default to post and page
        $types = ['post', 'page', 'product'];
        
        // Allow user to filter this (future-proof for settings)
        $types = apply_filters('seocostm_supported_post_types', $types);
        
        return $types;
    }

    public static function analyze_content_clusters() {
        $cache_key = 'seocostm_content_clusters_result_v4'; // Bump version -> v4
        $cached = get_transient($cache_key);
        if ($cached !== false) {
             return $cached;
        }

        $supported_types = self::get_supported_post_types();
        
        // Limit query to preventing memory exhaustion on large sites
        $posts = get_posts(['post_type' => self::get_supported_post_types(), 'numberposts' => 150, 'post_status' => 'publish']);

        $all_focus_kws_map = []; 
        $post_data_map = [];    
        $missing_content = [];
        
        // Manual Clustering Containers
        $manual_pillars = [];
        $manual_children = []; 
        $manual_involved_ids = [];  

        foreach ($posts as $post) {
            $keywords = self::get_post_focus_keywords($post->ID);
            
            if (empty($keywords)) {
                $missing_content[] = $post->ID;
            }

            foreach ($keywords as $kw) {
                $kw_clean = mb_strtolower($kw);
                if (!isset($all_focus_kws_map[$kw_clean])) {
                    $all_focus_kws_map[$kw_clean] = [];
                }
                $all_focus_kws_map[$kw_clean][] = $post->ID;
            }
            
            // Check Manual Cluster Settings
            $is_pillar = get_post_meta($post->ID, '_seocostm_is_pillar', true) === 'yes';
            $parent_id = (int)get_post_meta($post->ID, '_seocostm_pillar_parent', true);

            if ($is_pillar) {
                $manual_pillars[$post->ID] = $post;
            }
            if ($parent_id > 0) {
                if (!isset($manual_children[$parent_id])) $manual_children[$parent_id] = [];
                $manual_children[$parent_id][] = $post->ID;
            }
            
            $post_data_map[$post->ID] = [
                'word_count' => @str_word_count(wp_strip_all_tags($post->post_content)), 
                'links_count' => 0 
            ];
        }

        // Validate Manual Relationships
        foreach ($manual_pillars as $pid => $p) {
             $manual_involved_ids[$pid] = true;
             if (isset($manual_children[$pid])) {
                 foreach($manual_children[$pid] as $child_id) {
                     $manual_involved_ids[$child_id] = true;
                 }
             }
        }

        // 1. Cannibalization (Exact duplicates)
        $repeated_focus_kws = [];
        foreach ($all_focus_kws_map as $kw => $ids) {
            if (count($ids) >= 2) {
                $repeated_focus_kws[$kw] = $ids;
            }
        }
        
        // Filter out manual posts from auto-clustering
        foreach($all_focus_kws_map as $kw => $ids) {
            $filtered = array_diff($ids, array_keys($manual_involved_ids));
            if (empty($filtered)) {
                unset($all_focus_kws_map[$kw]);
            } else {
                $all_focus_kws_map[$kw] = array_values($filtered);
            }
        }

        // 2. Partial Match Clusters or Simple Groups
        $unique_kws = array_keys($all_focus_kws_map);
        $clusters = [];
        $processed_kws = [];

        $limit_counter = 0;
        
        foreach ($unique_kws as $kw1) {
            if ($limit_counter++ > 1000) break;
            if (in_array($kw1, $processed_kws)) continue;
            
            $kw1_words = preg_split('/[\s\.,\/#!$%\^&\*;:{}=\-_`~()]+/', $kw1);
            $kw1_words = array_filter($kw1_words);
            
            // Start cluster with this keyword
            $current_cluster = ['keywords' => [$kw1], 'posts' => $all_focus_kws_map[$kw1]];
            $processed_kws[] = $kw1;

            foreach ($unique_kws as $kw2) {
                if ($kw1 === $kw2 || in_array($kw2, $processed_kws)) continue;

                $kw2_words = preg_split('/[\s\.,\/#!$%\^&\*;:{}=\-_`~()]+/', $kw2);
                $kw2_words = array_filter($kw2_words);
                
                $intersect = array_intersect($kw1_words, $kw2_words);
                if (count($intersect) > 0) {
                     $max_count = max(count($kw1_words), count($kw2_words));
                     if ($max_count > 0 && (count($intersect) / $max_count * 100) >= 75) {
                         $current_cluster['keywords'][] = $kw2;
                         $current_cluster['posts'] = array_unique(array_merge($current_cluster['posts'], $all_focus_kws_map[$kw2]));
                         $processed_kws[] = $kw2;
                     }
                }
            }

            if (count($current_cluster['posts']) > 1) {
                $clusters['مجموعة: ' . $kw1] = self::process_single_cluster(
                    $current_cluster['posts'], 
                    $current_cluster['keywords'], 
                    $post_data_map, 
                    false
                );
            }
        }

        // 3. Append Manual Clusters
        foreach ($manual_pillars as $pid => $post) {
             $my_children = $manual_children[$pid] ?? [];
             $cluster_posts = array_unique(array_merge([$pid], $my_children));
             
             $kws = self::get_post_focus_keywords($pid);
             $main_kw = $kws[0] ?? $post->post_title;
             
             // Process manual cluster with forced pillar
             $cluster_data = self::process_single_cluster($cluster_posts, $kws, $post_data_map, true, $pid);
             $cluster_data['is_manual'] = true;
             
             $clusters['Manual Hub: ' . $main_kw] = $cluster_data;
        }

        $result = [
            'cannibalization' => $repeated_focus_kws,
            'clusters' => $clusters,
            'missing_content_ids' => $missing_content
        ];

        set_transient($cache_key, $result, 12 * HOUR_IN_SECONDS);
        return $result;
    }

    /**
     * Helper to process a cluster and calculate all scores/links
     */
    private static function process_single_cluster($post_ids, $keywords, $post_data_map, $is_manual = false, $forced_pillar_id = 0) {
        // 1. Identify Pillar (if not manual)
        $pillar_candidate = ['post_id' => 0, 'score' => -1];
        
        if ($is_manual && $forced_pillar_id) {
            $pillar_candidate = [
                'post_id' => $forced_pillar_id, 
                'score' => 999, 
                'reason' => __('Manually selected as Hub', 'seo-content-strategy-manager')
            ];
        } else {
            foreach($post_ids as $pid) {
                 $p_obj = get_post($pid);
                 $links = self::count_links($p_obj->post_content);
                 $wc = $post_data_map[$pid]['word_count'];
                 
                 $score = ($wc * 0.6) + ($links['internal'] * 0.4);
                 
                 // Reason generation
                 $details = [];
                 if ($wc > 1000) $details[] = sprintf(/* translators: %d: word count */ __('Deep Content (%d words)', 'seo-content-strategy-manager'), $wc);
                 elseif ($wc > 500) $details[] = sprintf(/* translators: %d: word count */ __('Medium Content (%d words)', 'seo-content-strategy-manager'), $wc);
                 else $details[] = sprintf(/* translators: %d: word count */ __('Short Content (%d words)', 'seo-content-strategy-manager'), $wc);
                 if ($links['internal'] > 5) $details[] = sprintf(/* translators: %d: link count */ __('Link Rich (%d links)', 'seo-content-strategy-manager'), $links['internal']);
                 
                 if ($score > $pillar_candidate['score']) {
                     $pillar_candidate = [
                         'post_id' => $pid, 
                         'score' => $score, 
                         'reason' => implode(' + ', $details)
                     ];
                 }
            }
        }

        // 2. Hub & Spoke Validation
        $cluster_posts_data = [];
        $pillar_id = $pillar_candidate['post_id'];
        $pillar_obj = get_post($pillar_id);
        $pillar_url = get_permalink($pillar_id);
        $pillar_path = wp_parse_url($pillar_url, PHP_URL_PATH); 
        
        // Cluster Health Metrics
        $total_spokes = 0;
        $linked_spokes_count = 0; // Spoke -> Pillar (Up)
        $pillar_links_down_count = 0; // Pillar -> Spoke (Down)
        $cluster_word_count = 0;
        
        // Pre-fetch all objects to avoid repeatable get_post
        $objects = [];
        foreach($post_ids as $pid) {
            $objects[$pid] = get_post($pid);
            $cluster_word_count += $post_data_map[$pid]['word_count'] ?? 0;
        }

        // --- Pass 1: Link Analysis ---
        foreach($post_ids as $pid) {
            $obj = $objects[$pid];
            $wc = $post_data_map[$pid]['word_count'] ?? 0;
            $links_data = self::count_links($obj->post_content);
            
            $data = [
                'internal_links' => $links_data['internal'],
                'word_count' => $wc,
                'is_pillar' => ($pid === $pillar_id),
                'links_to_pillar' => false, // Default
                'pillar_links_to_me' => false, // Default
                'sibling_opportunities' => []
            ];

            if ($pid === $pillar_id) {
                // Pillar logic
                $data['links_to_pillar'] = 'N/A';
                $data['pillar_links_to_me'] = 'N/A';
            } else {
                $total_spokes++;
                
                // A. Check Spoke -> Pillar (Link Up)
                $has_link = (strpos($obj->post_content, $pillar_url) !== false);
                if (!$has_link && $pillar_path) {
                    $has_link = (strpos($obj->post_content, $pillar_path) !== false);
                }
                if ($has_link) {
                    $linked_spokes_count++;
                    $data['links_to_pillar'] = true;
                } else {
                    // Opportunity Check
                    $p_kws = self::get_post_focus_keywords($pillar_id);
                    $check_terms = array_merge([$pillar_obj->post_title], $p_kws);
                    $found_opp = 0;
                    foreach($check_terms as $term) {
                         if(empty($term)) continue;
                         if (preg_match('/\b' . preg_quote($term, '/') . '\b/iu', wp_strip_all_tags($obj->post_content))) {
                             $found_opp++;
                         }
                    }
                    if ($found_opp > 0) $data['link_opportunity'] = $found_opp;
                }
                
                // B. Check Pillar -> Spoke (Link Down / Table of Contents)
                $spoke_url = get_permalink($pid);
                $spoke_path = wp_parse_url($spoke_url, PHP_URL_PATH);
                $pillar_content = $pillar_obj->post_content;
                
                $has_down_link = (strpos($pillar_content, $spoke_url) !== false);
                if (!$has_down_link && $spoke_path) {
                    $has_down_link = (strpos($pillar_content, $spoke_path) !== false);
                }
                
                if ($has_down_link) {
                    $pillar_links_down_count++;
                    $data['pillar_links_to_me'] = true; // Confirmed
                } else {
                    $data['pillar_links_to_me'] = false; // Missing
                }
            }
            
            $cluster_posts_data[$pid] = $data;
        }

        // --- Pass 2: Sibling Checking (Spoke <-> Spoke) ---
        // Optimization: Only check if cluster is small (< 20 posts) to avoid timeout
        if (count($post_ids) < 20) {
            foreach($post_ids as $pid_source) {
                if ($pid_source === $pillar_id) continue;
                
                $source_content = $objects[$pid_source]->post_content;
                $source_content_clean = wp_strip_all_tags($source_content);
                
                foreach($post_ids as $pid_target) {
                    if ($pid_source === $pid_target || $pid_target === $pillar_id) continue;
                    
                    // Do they link?
                    $target_url = get_permalink($pid_target);
                    // Simple string check is fast
                    if (strpos($source_content, $target_url) === false) {
                        // Not linked. Do we mention target's keyword?
                        $t_kws = self::get_post_focus_keywords($pid_target);
                        $t_title = $objects[$pid_target]->post_title;
                        $terms = array_filter(array_merge([$t_title], $t_kws));
                        
                        foreach($terms as $term) {
                            if (stripos($source_content_clean, $term) !== false) {
                                // Found Sibling Opportunity
                                $cluster_posts_data[$pid_source]['sibling_opportunities'][] = [
                                    'target_id' => $pid_target,
                                    'term' => $term
                                ];
                                break; // Found one, that's enough to flag
                            }
                        }
                    }
                }
            }
        }
        
        // --- Calculate Cluster Health Score ---
        $score = 0;
        if ($total_spokes > 0) {
            $link_up_ratio = $linked_spokes_count / $total_spokes;
            $link_down_ratio = $pillar_links_down_count / $total_spokes;
            
            // Weighting:
            // 40% for linking UP (Spokes support Pillar)
            // 40% for linking DOWN (Pillar organizes Spokes)
            // 20% for Depth (Words)
            
            $score += ($link_up_ratio * 40);
            $score += ($link_down_ratio * 40);
            
            // Bonus for depth (Cap at 20pts for > 5000 words total)
            $depth_score = min(20, ($cluster_word_count / 5000) * 20);
            $score += $depth_score;
        } else {
            // Only pillar exists
            $score = 50; 
        }
        
        return [
            'keywords' => $keywords,
            'posts' => $post_ids,
            'posts_data' => $cluster_posts_data,
            'pillar_suggestion' => $pillar_candidate,
            'health_score' => round($score),
            'total_words' => $cluster_word_count,
            'stats' => [
                'spokes' => $total_spokes,
                'linked_up' => $linked_spokes_count,
                'linked_down' => $pillar_links_down_count
            ]
        ];
    }

    public static function get_intent_percentages() {
        global $wpdb;
        $keywords_table = esc_sql($wpdb->prefix . "seocostm_keywords");
        $cache_key = 'seocostm_intent_percentages_v3';
        $cached = get_transient($cache_key);
        if ($cached !== false) {
             return $cached;
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $results = $wpdb->get_results($wpdb->prepare("SELECT intent FROM $keywords_table WHERE intent IS NOT NULL AND intent != ''"), ARRAY_A);
        
        if (empty($results)) return ['total' => 0, 'data' => []];

        $total = count($results);
        $counts = [];
        foreach ($results as $row) {
            $intent = $row['intent'];
            if (!isset($counts[$intent])) $counts[$intent] = 0;
            $counts[$intent]++;
        }

        $data = [];
        foreach ($counts as $intent => $count) {
            $data[$intent] = [
                'count' => $count,
                'percentage' => number_format(($count / $total) * 100, 0)
            ];
        }
        uasort($data, function($a, $b) { return $b['count'] <=> $a['count']; });

        $return_data = ['total' => $total, 'data' => $data];
        set_transient($cache_key, $return_data, 12 * HOUR_IN_SECONDS);
        return $return_data;
    }
    public static function audit_post_technical_seo($post_id) {
        $post = get_post($post_id);
        if (!$post) return ['success' => false, 'message' => 'Post not found'];

        $checks = [];
        $recommendations = [];
        
        $kws = self::get_post_focus_keywords($post_id);
        $main_kw = $kws[0] ?? '';
        $content = $post->post_content;
        $clean_content = wp_strip_all_tags($content);

        // -----------------------------------------------------
        // 1. URL Structure (Slug)
        // -----------------------------------------------------
        $slug = urldecode($post->post_name);
        if (!empty($main_kw)) {
             if (mb_stripos($slug, $main_kw) !== false || mb_stripos(str_replace('-', ' ', $slug), $main_kw) !== false) {
                 $checks[] = ['label' => __('URL Structure', 'seo-content-strategy-manager'), 'status' => true, 'details' => __('Focus keyword found in URL.', 'seo-content-strategy-manager')];
             } else {
                 $checks[] = ['label' => __('URL Structure', 'seo-content-strategy-manager'), 'status' => false, 'details' => __('Focus keyword missing from URL.', 'seo-content-strategy-manager')];
                 $recommendations[] = __('Include your focus keyword in the URL slug for better ranking signals.', 'seo-content-strategy-manager');
             }
        } else {
             $checks[] = ['label' => __('URL Structure', 'seo-content-strategy-manager'), 'status' => true, 'details' => __('Slug is clean (No focus kw set).', 'seo-content-strategy-manager')];
        }

        // -----------------------------------------------------
        // 2. SEO Title Checks
        // -----------------------------------------------------
        // Try to get actual SEO title from Yoast/RM
        $seo_title = get_post_meta($post_id, '_yoast_wpseo_title', true);
        if (!$seo_title) $seo_title = get_post_meta($post_id, 'rank_math_title', true);
        if (!$seo_title) $seo_title = get_the_title($post_id); // Fallback

        // Parse variables like %title% implies standard title
        if (strpos($seo_title, '%title%') !== false || strpos($seo_title, '%%title%%') !== false) {
             $seo_title = str_replace(['%title%', '%%title%%'], get_the_title($post_id), $seo_title);
        }

        $title_len = mb_strlen($seo_title);
        
        // Length Check
        if ($title_len >= 30 && $title_len <= 60) {
            /* translators: %d: title length in characters */
            $checks[] = ['label' => __('SEO Title Length', 'seo-content-strategy-manager'), 'status' => true, 'details' => sprintf(__('%d chars (Optimal)', 'seo-content-strategy-manager'), $title_len)];
        } else {
            /* translators: %d: title length in characters */
            $checks[] = ['label' => __('SEO Title Length', 'seo-content-strategy-manager'), 'status' => false, 'details' => sprintf(__('%d chars (Aim for 30-60)', 'seo-content-strategy-manager'), $title_len)];
            $recommendations[] = __('Optimize SEO Title length to be between 30 and 60 characters.', 'seo-content-strategy-manager');
        }
        
        // Keyword Check
        if (!empty($main_kw)) {
            if (mb_stripos($seo_title, $main_kw) !== false) {
                // Check if it's near the beginning (first 50%) works best visually
                 $checks[] = ['label' => __('Keyword in Title', 'seo-content-strategy-manager'), 'status' => true, 'details' => __('Present', 'seo-content-strategy-manager')];
            } else {
                 $checks[] = ['label' => __('Keyword in Title', 'seo-content-strategy-manager'), 'status' => false, 'details' => __('Missing', 'seo-content-strategy-manager')];
                 $recommendations[] = __('Add your focus keyword to the start of your SEO Title.', 'seo-content-strategy-manager');
            }
        }

        // -----------------------------------------------------
        // 3. Meta Description Checks
        // -----------------------------------------------------
        $meta_desc = get_post_meta($post_id, '_yoast_wpseo_metadesc', true);
        if (!$meta_desc) $meta_desc = get_post_meta($post_id, 'rank_math_description', true);
        
        if (!empty($meta_desc)) {
            $desc_len = mb_strlen($meta_desc);
            if ($desc_len >= 120 && $desc_len <= 160) {
                /* translators: %d: description length in characters */
                $checks[] = ['label' => __('Meta Description Length', 'seo-content-strategy-manager'), 'status' => true, 'details' => sprintf(__('%d chars (Optimal)', 'seo-content-strategy-manager'), $desc_len)];
            } else {
                /* translators: %d: description length in characters */
                $checks[] = ['label' => __('Meta Description Length', 'seo-content-strategy-manager'), 'status' => false, 'details' => sprintf(__('%d chars (Aim for 120-160)', 'seo-content-strategy-manager'), $desc_len)];
                $recommendations[] = __('Write a meta description between 120-160 characters.', 'seo-content-strategy-manager');
            }
            
            if (!empty($main_kw)) {
                 if (mb_stripos($meta_desc, $main_kw) !== false) {
                     $checks[] = ['label' => __('Keyword in Meta Desc', 'seo-content-strategy-manager'), 'status' => true, 'details' => __('Present', 'seo-content-strategy-manager')];
                 } else {
                     $checks[] = ['label' => __('Keyword in Meta Desc', 'seo-content-strategy-manager'), 'status' => false, 'details' => __('Missing', 'seo-content-strategy-manager')];
                     $recommendations[] = __('Include your focus keyword in the meta description.', 'seo-content-strategy-manager');
                 }
            }
        } else {
            $checks[] = ['label' => __('Meta Description', 'seo-content-strategy-manager'), 'status' => false, 'details' => __('Missing!', 'seo-content-strategy-manager')];
            $recommendations[] = __('Add a focused meta description for search engines.', 'seo-content-strategy-manager');
        }

        // -----------------------------------------------------
        // 4. Heading Structure & Content
        // -----------------------------------------------------
        preg_match_all('/<h([1-6])[^>]*>(.*?)<\/h\1>/i', $content, $h_matches);
        $found_levels = !empty($h_matches[1]) ? array_unique($h_matches[1]) : [];
        sort($found_levels);

        // H1 Check: Ensure NO H1 in content (Title handles it) OR exactly 1 if user codes it manually
        // Most WP themes output Title as H1. Content shouldn't have H1 usually. 
        // We will warn if MULTIPLE H1s are found in text.
        $h1_count = 0;
        foreach($h_matches[1] as $lvl) if($lvl == '1') $h1_count++;
        
        if ($h1_count > 1) {
             $checks[] = ['label' => __('H1 Usage', 'seo-content-strategy-manager'), 'status' => false, 'details' => __('Multiple H1 tags found.', 'seo-content-strategy-manager')];
             $recommendations[] = __('You should only have one H1 tag per page (usually the Title). Change others to H2.', 'seo-content-strategy-manager');
        } else {
             $checks[] = ['label' => __('H1 Usage', 'seo-content-strategy-manager'), 'status' => true, 'details' => __('Correct', 'seo-content-strategy-manager')];
        }

        // H2 Presence
        if (in_array('2', $found_levels)) {
             $checks[] = ['label' => __('Subheadings (H2)', 'seo-content-strategy-manager'), 'status' => true, 'details' => __('Found', 'seo-content-strategy-manager')];
             
             // Check Keyword in H2/H3
             if (!empty($main_kw)) {
                 $kw_in_heading = false;
                 foreach($h_matches[2] as $idx => $h_text) {
                     if (in_array($h_matches[1][$idx], ['2','3']) && mb_stripos(wp_strip_all_tags($h_text), $main_kw) !== false) {
                         $kw_in_heading = true; break;
                     }
                 }
                 if ($kw_in_heading) {
                     $checks[] = ['label' => __('Keyword in Subheadings', 'seo-content-strategy-manager'), 'status' => true, 'details' => __('Found in H2/H3', 'seo-content-strategy-manager')];
                 } else {
                     $checks[] = ['label' => __('Keyword in Subheadings', 'seo-content-strategy-manager'), 'status' => false, 'details' => __('Missing', 'seo-content-strategy-manager')];
                     $recommendations[] = __('Try to include your main keyword in at least one H2 or H3 subheading.', 'seo-content-strategy-manager');
                 }
             }

        } else {
             $checks[] = ['label' => __('Subheadings (H2)', 'seo-content-strategy-manager'), 'status' => false, 'details' => __('Missing H2 tags', 'seo-content-strategy-manager')];
             $recommendations[] = __('Structure your content with H2 subheadings.', 'seo-content-strategy-manager');
        }

        // -----------------------------------------------------
        // 5. Content analysis
        // -----------------------------------------------------
        // Keyword in First 100 Words (or 10%)
        if (!empty($main_kw)) {
             $intro_text = mb_substr($clean_content, 0, 800); // approx first 100-150 words
             if (mb_stripos($intro_text, $main_kw) !== false) {
                 $checks[] = ['label' => __('Keyword in Intro', 'seo-content-strategy-manager'), 'status' => true, 'details' => __('Found', 'seo-content-strategy-manager')];
             } else {
                 $checks[] = ['label' => __('Keyword in Intro', 'seo-content-strategy-manager'), 'status' => false, 'details' => __('Missing from intro', 'seo-content-strategy-manager')];
                 $recommendations[] = __('Mention your focus keyword in the first paragraph to signal relevance immediately.', 'seo-content-strategy-manager');
             }
        }

        // Readability: Paragraph Length Check (Simple)
        $paragraphs = explode("</p>", $content);
        $long_paragraphs = 0;
        foreach ($paragraphs as $p) {
            if (self::count_words(wp_strip_all_tags($p)) > 150) $long_paragraphs++;
        }
        if ($long_paragraphs > 0) {
             /* translators: %d: number of long paragraphs */
             $checks[] = ['label' => __('Readability', 'seo-content-strategy-manager'), 'status' => false, 'details' => sprintf(__('%d long paragraphs found', 'seo-content-strategy-manager'), $long_paragraphs)];
             $recommendations[] = __('Break up long paragraphs (over 150 words) to improve readability on mobile.', 'seo-content-strategy-manager');
        } else {
             $checks[] = ['label' => __('Readability', 'seo-content-strategy-manager'), 'status' => true, 'details' => __('Paragraphs length is good', 'seo-content-strategy-manager')];
        }


        // -----------------------------------------------------
        // 6. Links & Images
        // -----------------------------------------------------
        $link_counts = self::count_links($content);
        
        if ($link_counts['internal'] >= 1) {
             /* translators: %d: number of internal links */
             $checks[] = ['label' => __('Internal Links', 'seo-content-strategy-manager'), 'status' => true, 'details' => sprintf(__('%d found', 'seo-content-strategy-manager'), $link_counts['internal'])];
        } else {
             $checks[] = ['label' => __('Internal Links', 'seo-content-strategy-manager'), 'status' => false, 'details' => __('None found', 'seo-content-strategy-manager')];
             $recommendations[] = __('Add internal links to other relevant articles on your site.', 'seo-content-strategy-manager');
        }

        if ($link_counts['external'] >= 1) {
             /* translators: %d: number of outbound links */
             $checks[] = ['label' => __('Outbound Links', 'seo-content-strategy-manager'), 'status' => true, 'details' => sprintf(__('%d found', 'seo-content-strategy-manager'), $link_counts['external'])];
        } else {
             $checks[] = ['label' => __('Outbound Links', 'seo-content-strategy-manager'), 'status' => false, 'details' => __('None found', 'seo-content-strategy-manager')];
             $recommendations[] = __('Link to at least one authoritative external source.', 'seo-content-strategy-manager');
        }

        // Images Alt
        $img_count = self::count_images($content, $post_id);
        if ($img_count > 0) {
            preg_match_all('/<img\s+[^\>]*>/i', $content, $img_matches);
            $missing_alt = 0;
            if (!empty($img_matches[0])) {
                foreach ($img_matches[0] as $img_tag) {
                    if (stripos($img_tag, 'alt=') === false || stripos($img_tag, 'alt=""') !== false || stripos($img_tag, "alt=''") !== false) {
                        $missing_alt++;
                    }
                }
            }
            if ($missing_alt == 0) {
                $checks[] = ['label' => __('Image Attributes', 'seo-content-strategy-manager'), 'status' => true, 'details' => __('All have Alt Text', 'seo-content-strategy-manager')];
            } else {
                /* translators: %d: number of images missing alt text */
                $checks[] = ['label' => __('Image Attributes', 'seo-content-strategy-manager'), 'status' => false, 'details' => sprintf(__('%d images missing Alt Text', 'seo-content-strategy-manager'), $missing_alt)];
                $recommendations[] = __('Add Alt Text to your images for accessibility and SEO.', 'seo-content-strategy-manager');
            }
        } else {
             $checks[] = ['label' => __('Visual Content', 'seo-content-strategy-manager'), 'status' => false, 'details' => __('No images found', 'seo-content-strategy-manager')];
             $recommendations[] = __('Add images to make your content more engaging.', 'seo-content-strategy-manager');
        }

        return ['success' => true, 'data' => ['checks' => $checks, 'recommendations' => $recommendations]];
    }
    public static function get_seo_tasks($analysis_data) {
        $tasks = [];
        
        // 1. Cannibalization (Critical) - Grouped
        if (!empty($analysis_data['cannibalization'])) {
            $tasks[] = [
                'type' => 'critical',
                'title' => __('Keyword Cannibalization', 'seo-content-strategy-manager'),
                /* translators: %d: number of conflicting keywords */
                'message' => sprintf(__('Critical Alert! %d keywords are being targeted by multiple articles, causing SEO conflict.', 'seo-content-strategy-manager'), count($analysis_data['cannibalization'])),
                'action_url' => admin_url('admin.php?page=seo-content-strategy-manager&view=cannibalization'),
                'action_text' => __('Resolve Conflicts', 'seo-content-strategy-manager')
            ];
        }
        
        // 2. Missing Focus KW (Critical) - Grouped
        if (!empty($analysis_data['missing_content_ids'])) {
            $count = count($analysis_data['missing_content_ids']);
            $tasks[] = [
                'type' => 'critical',
                'title' => __('Missing Focus Keywords', 'seo-content-strategy-manager'),
                /* translators: %d: number of items without focus keyword */
                'message' => sprintf(__('You have %d items (posts/products) without a focus keyword defined. This hurts your SEO opportunities.', 'seo-content-strategy-manager'), $count),
                'action_url' => admin_url('admin.php?page=seo-content-strategy-manager&view=missing_kws'),
                'action_text' => __('Fix All', 'seo-content-strategy-manager')
            ];
        }

        // 3. Cluster Link Issues (Structural)
        if (!empty($analysis_data['clusters'])) {
            $smart_link_count = 0;
            foreach ($analysis_data['clusters'] as $name => $cluster) {
                 $pillar_id = $cluster['pillar_suggestion']['post_id'];
                 if (!$pillar_id) continue;
                 
                 foreach ($cluster['posts'] as $pid) {
                     $pid = (is_object($pid)) ? $pid->ID : $pid; // Safety cast
                     if ($pid == $pillar_id) continue;
                     
                     $p_data = $cluster['posts_data'][$pid] ?? [];
                     if (isset($p_data['links_to_pillar']) && $p_data['links_to_pillar'] === false) {
                         $has_opp = isset($p_data['link_opportunity']) && $p_data['link_opportunity'] > 0;
                         if ($has_opp) {
                             $smart_link_count++;
                         }
                     }
                 }
            }
            
            if ($smart_link_count > 0) {
                 $tasks[] = [
                    'type' => 'structural',
                    'title' => __('Smart Link Opportunities', 'seo-content-strategy-manager'),
                    /* translators: %d: number of unlinked mentions */
                    'message' => sprintf(__('Found %d articles mentioning their Cluster Pillar but not linking to it. Add these links to boost authority.', 'seo-content-strategy-manager'), $smart_link_count),
                    'action_url' => admin_url('admin.php?page=seo-content-strategy-manager&view=improvements&type=smart_links'),
                    'action_text' => __('View Opportunities', 'seo-content-strategy-manager')
                ];
            }
        }
        
        // 4. Intent Analysis (Optimization) - Grouped
        $unknown_intents = self::get_all_unknown_intent_keywords();
        $no_intent_count = count($unknown_intents);
        
        if ($no_intent_count > 0) {
             $tasks[] = [
                'type' => 'optimization',
                'title' => __('Unknown Search Intent', 'seo-content-strategy-manager'),
                /* translators: %d: number of keywords with unknown intent */
                'message' => sprintf(__('You have %d focus keywords without defined search intent. Analyze them to align your content strategy.', 'seo-content-strategy-manager'), $no_intent_count),
                'action_url' => admin_url('admin.php?page=seo-content-strategy-manager&view=unknown_intent'),
                'action_text' => __('Analyze Keywords', 'seo-content-strategy-manager')
            ];
        }

        // 5. Detailed Analysis (Latest 50 Posts for Performance) - Grouped
        $recent_posts = get_posts(['numberposts' => 50, 'post_status' => 'publish']);
        
        $weak_link_count = 0;
        $text_heavy_count = 0;
        $density_issues = ['low' => 0, 'high' => 0];

        foreach ($recent_posts as $p) {
            $content = $p->post_content;
            $word_count = self::count_words($content);
            $links = self::count_links($content);
            $img_count = self::count_images($content, $p->ID);
            
            // Poor Internal Linking
            if ($links['internal'] < 2 && $word_count > 300) {
                 $weak_link_count++;
            }

            // Content/Image Balance
            if ($word_count > 600 && $img_count < 2) {
                 $text_heavy_count++;
            }

            // Keyword Density Issues
            $kws = self::get_post_focus_keywords($p->ID);
            if (!empty($kws)) {
                foreach($kws as $kw) {
                    $freq = self::get_keyword_frequency($content, $kw);
                    $density = ($word_count > 0) ? ($freq / $word_count) * 100 : 0;
                    
                    if ($density < 0.3 && $word_count > 300) {
                        $density_issues['low']++;
                    } elseif ($density > 2.5) {
                         $density_issues['high']++;
                    }
                }
            }
        }

        // 6. Content Decay (Freshness) - Grouped
        global $wpdb;
        $six_months_ago = gmdate('Y-m-d H:i:s', strtotime('-180 days'));
        
        $types = self::get_supported_post_types();
        $placeholders = implode(',', array_fill(0, count($types), '%s'));
        $types = self::get_supported_post_types();
        $placeholders = implode(',', array_fill(0, count($types), '%s'));

        // We check post_modified date for published posts
        $query = "SELECT COUNT(*) FROM $wpdb->posts WHERE post_type IN ($placeholders) AND post_status = 'publish' AND post_modified < %s";
        $params = array_merge($types, [$six_months_ago]);
        
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $decay_count = $wpdb->get_var($wpdb->prepare($query, $params));

        if ($decay_count > 0) {
            $tasks[] = [
                'type' => 'optimization', // Good fit
                'title' => __('Content Decay', 'seo-content-strategy-manager'),
                /* translators: %d: number of old articles */
                'message' => sprintf(__('You have %d articles not updated in over 6 months. Refreshing content signals relevance to Google.', 'seo-content-strategy-manager'), $decay_count),
                'action_url' => admin_url('admin.php?page=seo-content-strategy-manager&view=improvements&type=decay'),
                'action_text' => __('Refresh Content', 'seo-content-strategy-manager')
            ];
        }

        // 7. Orphaned Content (Structural)
        $orphans = self::get_orphaned_posts();
        $orphan_count = count($orphans);
        if ($orphan_count > 0) {
            $tasks[] = [
                'type' => 'structural',
                'title' => __('Orphaned Content', 'seo-content-strategy-manager'),
                /* translators: %d: number of orphaned articles */
                'message' => sprintf(__('Found %d articles with NO internal links pointing to them. These are invisible to search engines.', 'seo-content-strategy-manager'), $orphan_count),
                'action_url' => admin_url('admin.php?page=seo-content-strategy-manager&view=improvements&type=orphaned'),
                'action_text' => __('View Orphans', 'seo-content-strategy-manager')
            ];
        }

        // Add Grouped Tasks from Loop
        if ($weak_link_count > 0) {
            $tasks[] = [
                'type' => 'structural',
                'title' => __('Weak Internal Linking', 'seo-content-strategy-manager'),
                /* translators: %d: number of articles with weak linking */
                'message' => sprintf(__('Found %d recent articles with insufficient internal links. Improve them to better distribute page authority.', 'seo-content-strategy-manager'), $weak_link_count),
                'action_url' => admin_url('admin.php?page=seo-content-strategy-manager&view=improvements&type=links'),
                'action_text' => __('View Articles', 'seo-content-strategy-manager')
            ];
        }

        if ($text_heavy_count > 0) {
            $tasks[] = [
                'type' => 'optimization',
                'title' => __('Text Heavy Content', 'seo-content-strategy-manager'),
                /* translators: %d: number of text-heavy articles */
                'message' => sprintf(__('%d articles have a lot of text but few images. Consider visualizing your content.', 'seo-content-strategy-manager'), $text_heavy_count),
                'action_url' => admin_url('admin.php?page=seo-content-strategy-manager&view=improvements&type=content'),
                'action_text' => __('View Articles', 'seo-content-strategy-manager')
            ];
        }

        if ($density_issues['low'] > 0 || $density_issues['high'] > 0) {
             $total_density = $density_issues['low'] + $density_issues['high'];
             $tasks[] = [
                'type' => 'optimization',
                'title' => __('Keyword Inconsistencies', 'seo-content-strategy-manager'),
                /* translators: %d: number of density issues */
                'message' => sprintf(__('Found %d density issues (Stuffing or Low usage). Check your content naturalness.', 'seo-content-strategy-manager'), $total_density),
                'action_url' => admin_url('admin.php?page=seo-content-strategy-manager&view=improvements&type=density'),
                'action_text' => __('Fix Keywords', 'seo-content-strategy-manager')
            ];
        }

        return $tasks;
    }



    public static function get_improvement_candidates($type) {
        // 1. Global Checks (Logic that doesn't iterate per recent post)
        if ($type === 'decay') {
             return self::get_decayed_posts();
        }
        
        if ($type === 'orphaned') {
             $orphan_ids = self::get_orphaned_posts();
             $orphan_ids = array_slice($orphan_ids, 0, 100); 
             $results = [];
             foreach($orphan_ids as $oid) {
                 $results[] = (object) [
                     'ID' => $oid,
                     'post_title' => get_the_title($oid),
                     'problem' => __('Orphaned Content (0 Inbound Links)', 'seo-content-strategy-manager')
                 ];
             }
             return $results;
        }

        if ($type === 'smart_links') {
             $analysis = self::analyze_content_clusters();
             $grouped_opportunities = [];

             if (!empty($analysis['clusters'])) {
                 foreach ($analysis['clusters'] as $name => $cluster) {
                      $pillar_id = $cluster['pillar_suggestion']['post_id'];
                      if (!$pillar_id) continue;
                      
                      $pillar_title = get_the_title($pillar_id);
                      
                      foreach ($cluster['posts'] as $pid) {
                          $pid = (is_object($pid)) ? $pid->ID : $pid; 
                          if ($pid == $pillar_id) continue;
                          
                          $p_data = $cluster['posts_data'][$pid] ?? [];
                          if (isset($p_data['links_to_pillar']) && $p_data['links_to_pillar'] === false) {
                              if (isset($p_data['link_opportunity']) && $p_data['link_opportunity'] > 0) {
                                  if (!isset($grouped_opportunities[$pid])) {
                                      $grouped_opportunities[$pid] = [];
                                  }
                                  $grouped_opportunities[$pid][] = $pillar_title;
                              }
                          }
                      }
                 }
             }
             
             $results = [];
             foreach($grouped_opportunities as $pid => $pillars) {
                 $pillars = array_unique($pillars); 
                 $count = count($pillars);
                 $list = implode('", "', $pillars);
                 
                 $results[] = (object) [
                     'ID' => $pid,
                     'post_title' => get_the_title($pid),
                     /* translators: 1: number of pillars, 2: list of pillar titles */
                     'problem' => sprintf(__('Missing Links to %1$d Pillar(s): "%2$s"', 'seo-content-strategy-manager'), $count, $list),
                     'action_label' => __('Add Links', 'seo-content-strategy-manager')
                 ];
             }
             return $results;
        }

        // 2. Per-Post Analysis (For content, density, links)
        $types = self::get_supported_post_types();
        // Scan latest 50 posts (consistent with dashboard check)
        $posts = get_posts(['numberposts' => 50, 'post_status' => 'publish', 'post_type' => $types]);
        $results = [];

        foreach ($posts as $p) {
            $content = $p->post_content;
            $word_count = self::count_words($content);
            $links = self::count_links($content);
            $img_count = self::count_images($content, $p->ID);
            
            if ($type === 'links') {
                if ($links['internal'] < 2 && $word_count > 300) {
                     $results[] = (object) [
                         'ID' => $p->ID,
                         'post_title' => $p->post_title,
                         // translators: %d: number of internal links
                         'problem' => sprintf(__('%d Internal Links', 'seo-content-strategy-manager'), $links['internal'])
                     ];
                }
            } elseif ($type === 'content') {
                if ($word_count > 600 && $img_count < 2) {
                     $results[] = (object) [
                         'ID' => $p->ID,
                         'post_title' => $p->post_title,
                         /* translators: 1: word count, 2: image count */
                         'problem' => sprintf(__('%1$d Words / %2$d Images', 'seo-content-strategy-manager'), $word_count, $img_count)
                     ];
                }
            } elseif ($type === 'density') {
                $kws = self::get_post_focus_keywords($p->ID);
                if (!empty($kws)) {
                    foreach($kws as $kw) {
                        $freq = self::get_keyword_frequency($content, $kw);
                        $density = ($word_count > 0) ? ($freq / $word_count) * 100 : 0;
                        
                        if ($density < 0.3 && $word_count > 300) {
                            $results[] = (object) [
                                'ID' => $p->ID,
                                'post_title' => $p->post_title,
                                /* translators: 1: keyword, 2: density percentage */
                                'problem' => sprintf(__('Low Density: %1$s (%2$.1f%%)', 'seo-content-strategy-manager'), $kw, $density)
                            ];
                        } elseif ($density > 2.5) {
                            $results[] = (object) [
                                'ID' => $p->ID,
                                'post_title' => $p->post_title,
                                /* translators: 1: keyword, 2: density percentage */
                                'problem' => sprintf(__('High Density: %1$s (%2$.1f%%)', 'seo-content-strategy-manager'), $kw, $density)
                            ];
                        }
                    }
                }
            }
        }
        return $results;
    }

    public static function get_decayed_posts() {
        global $wpdb;
        $six_months_ago = gmdate('Y-m-d H:i:s', strtotime('-180 days'));
        
        $types = self::get_supported_post_types();
        $types = self::get_supported_post_types();
        $placeholders = implode(',', array_fill(0, count($types), '%s'));
        
        $query = "SELECT ID, post_title, post_modified FROM $wpdb->posts WHERE post_type IN ($placeholders) AND post_status = 'publish' AND post_modified < %s ORDER BY post_modified ASC LIMIT 50";
        $params = array_merge($types, [$six_months_ago]);

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $posts = $wpdb->get_results($wpdb->prepare($query, $params));

        $results = [];
        foreach($posts as $p) {
            $date = date_i18n(get_option('date_format'), strtotime($p->post_modified));
            $days = floor((time() - strtotime($p->post_modified)) / (60 * 60 * 24));
            
            $results[] = (object) [
                'ID' => $p->ID,
                'post_title' => $p->post_title,
                /* translators: 1: date, 2: days ago */
                'problem' => sprintf(__('Last Updated: %1$s (%2$d days ago)', 'seo-content-strategy-manager'), $date, $days)
            ];
        }
        return $results;
    }

    /**
     * Get Smart Link Suggestions (Link Opportunities)
     * Scans posts for mentions of focus keywords from other posts.
     */
    public static function get_smart_link_suggestions($limit = 50) {
        global $wpdb;
        
        // 1. Get all keywords of potential Target Posts
        // We fetch ID and Keyword.
        $query = "
            SELECT p.ID, pm.meta_value as keyword 
            FROM {$wpdb->posts} p
            JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
            WHERE p.post_status = 'publish' 
            AND p.post_type IN ('post', 'page')
            AND pm.meta_key IN ('_yoast_wpseo_focuskw', 'rank_math_focus_keyword')
            AND pm.meta_value != ''
        ";
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
        $targets = $wpdb->get_results($wpdb->prepare($query));
        
        $suggestions = [];
        $count = 0;
        
        // Shuffle to get random opportunities each time if many exists
        shuffle($targets);

        foreach ($targets as $target) {
            if ($count >= $limit) break;
            
            $kw = trim($target->keyword);
            // Handle multiple keywords (comma separated) - take the first main one
            if (strpos($kw, ',') !== false) {
                $parts = explode(',', $kw);
                $kw = trim($parts[0]);
            }
            
            if (empty($kw) || strlen($kw) < 3) continue; // Skip very short keywords

            // 2. Search for Source Posts containing this keyword
            // Exclude the target post itself.
            $sql = $wpdb->prepare("
                SELECT ID, post_title, post_content, post_type
                FROM {$wpdb->posts} 
                WHERE post_status = 'publish' 
                AND post_type IN ('post', 'page') 
                AND ID != %d
                AND post_content LIKE %s
                LIMIT 5
            ", $target->ID, '%' . $wpdb->esc_like($kw) . '%');
            
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $candidates = $wpdb->get_results($sql);
            
            foreach ($candidates as $cand) {
                 // Check if we hit limit inside loop
                 if ($count >= $limit) break 2;

                 // Check if link to target already exists in source
                 if (stripos($cand->post_content, get_permalink($target->ID)) !== false) {
                     continue;
                 }
                 
                 // Check if the keyword itself is already linked in the source (to anywhere)
                 // Basic Regex to check if keyword is inside <a> tag
                 if (preg_match('/<a[^>]*>.*?'.preg_quote($kw, '/').'.*?<\/a>/is', $cand->post_content)) {
                     // It might be linked to something else, or repeated multiple times.
                     // If it appears multiple times and one is NOT linked, we could suggest it.
                     // For MVP, if it's already linked once, we assume it's handled or we skip to avoid mess.
                     // But we want to find *unlinked* mentions.
                     // Let's check if there is an occurrence that is NOT linked.
                     // This is complex regex. Let's simplify: 
                     // If the count of keyword occurrences > count of linked occurrences...
                 }
                 
                 // Refined check: Can we insert a link safely?
                 // We simulate an insertion.
                 $can_insert = false;
                 // Pattern matches keyword NOT preceded by <a ... or inside a tag ...
                 // Minimal check: keyword not surrounded by > and < implies text node (mostly).
                 // Better: Use the apply logic to test.
                 
                 // Check if the exact keyword exists as a whole word
                 if (preg_match('/\b' . preg_quote($kw, '/') . '\b/iu', $cand->post_content)) {
                     $suggestions[] = [
                         'source_id' => $cand->ID,
                         'source_title' => html_entity_decode($cand->post_title, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                         'target_id' => $target->ID,
                         'target_title' => html_entity_decode(get_the_title($target->ID), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                         'keyword' => $kw,
                         'target_url' => get_permalink($target->ID)
                     ];
                     $count++;
                 }
            }
        }
        return $suggestions;
    }

    /**
     * Apply a smart link suggestion
     */

    public static function apply_smart_link_suggestion($source_id, $target_url, $keyword) {
        $post = get_post($source_id);
        if (!$post) return false;
        
        $content = $post->post_content;
        $link = '<a href="' . esc_url($target_url) . '" title="' . esc_attr($keyword) . '">' . esc_html($keyword) . '</a>';
        
        // Safer replacement using callback to skip existing links and HTML tags.
        // We match:
        // 1. Existing <a>...</a> blocks (to skip them)
        // 2. Any HTML tag <...> (to skip attributes)
        // 3. The keyword (to replace)
        
        $replaced = false;
        $pattern = '/(<a\b[^>]*>.*?<\/a>|<[^>]*>)|(\b' . preg_quote($keyword, '/') . '\b)/ius';
        
        $new_content = preg_replace_callback($pattern, function($matches) use ($link, &$replaced) {
            // If it's a tag or existing link (Group 1), return as is
            if (!empty($matches[1])) {
                return $matches[1];
            }
            
            // If it's the keyword (Group 2) and we haven't replaced yet
            if (!empty($matches[2]) && !$replaced) {
                $replaced = true;
                return $link;
            }
            
            // Otherwise return keyword as is (if already replaced)
            return $matches[0];
        }, $content);
        
        if ($replaced && $new_content !== $content) {
            wp_update_post([
                'ID' => $source_id,
                'post_content' => $new_content
            ]);
            return true;
        }
        return false;
    }

    /**
     * Get Keyword Gap Heatmap Data
     * Returns a matrix of Categories vs Intents counts.
     */
    public static function get_keyword_gap_heatmap() {
        global $wpdb;

        $kw_table = esc_sql($wpdb->prefix . "seocostm_keywords");
        
        $types = self::get_supported_post_types();
        $placeholders = implode(',', array_fill(0, count($types), '%s'));
        
        // 1. Get all published posts with their categories and focus keywords
        // Optimized query joining posts, terms, term_taxonomy, and our keywords table
        $sql = "
            SELECT p.ID, t.name as category, k.intent 
            FROM {$wpdb->posts} p
            JOIN {$wpdb->term_relationships} tr ON p.ID = tr.object_id
            JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
            JOIN {$wpdb->terms} t ON tt.term_id = t.term_id
            LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND (pm.meta_key = '_yoast_wpseo_focuskw' OR pm.meta_key = 'rank_math_focus_keyword')
            LEFT JOIN {$kw_table} k ON pm.meta_value = k.keyword
            WHERE p.post_status = 'publish' 
            AND p.post_type IN ($placeholders)
            AND tt.taxonomy = 'category'
            AND pm.meta_value IS NOT NULL
        ";
        
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $results = $wpdb->get_results($wpdb->prepare($sql, $types));
        
        $heatmap = [];
        $categories = [];
        $intents = ['Informational', 'Commercial', 'Transactional', 'Navigational', 'Unknown'];
        
        foreach ($results as $row) {
            $cat = $row->category;
            $intent = $row->intent ?: 'Unknown'; // Default if null
            
            if (!isset($heatmap[$cat])) {
                $heatmap[$cat] = array_fill_keys($intents, 0);
                $categories[$cat] = 1;
            }
            
            // Rough mapping if intent is not one of standard keys
            if (!in_array($intent, $intents)) $intent = 'Unknown';
            
            $heatmap[$cat][$intent]++;
        }
        
        return [
            'matrix' => $heatmap,
            'categories' => array_keys($categories),
            'intents' => $intents
        ];
    }

    public static function get_posts_by_heatmap_cell($cat_id, $intent) {
        global $wpdb;
        global $wpdb;
        $kw_table = esc_sql($wpdb->prefix . "seocostm_keywords");
        
        $types = self::get_supported_post_types();
        $placeholders = implode(',', array_fill(0, count($types), '%s'));
        
        $sql = "
            SELECT p.ID, p.post_title, k.keyword
            FROM {$wpdb->posts} p
            JOIN {$wpdb->term_relationships} tr ON p.ID = tr.object_id
            JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
            LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND (pm.meta_key = '_yoast_wpseo_focuskw' OR pm.meta_key = 'rank_math_focus_keyword')
            LEFT JOIN {$kw_table} k ON pm.meta_value = k.keyword
            WHERE p.post_status = 'publish' 
            AND p.post_type IN ($placeholders)
            AND tt.taxonomy = 'category'
            AND tt.term_id = %d
            AND (k.intent = %s OR (%s = 'Unknown' AND k.intent IS NULL))
        ";

        $params = array_merge($types, [$cat_id, $intent, $intent]);
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return $wpdb->get_results($wpdb->prepare($sql, $params));
    }

    /**
     * Get data for Visual Link Graph (Nodes & Edges)
     */
    public static function get_link_graph_data() {
        global $wpdb;
        
        $types = self::get_supported_post_types();
        $placeholders = implode(',', array_fill(0, count($types), '%s'));

        // 1. Get all published posts with category info
        // We join with terms to get the primary category
        $posts_sql = "
            SELECT p.ID, p.post_title, t.name as category, t.term_id as cat_id
            FROM {$wpdb->posts} p
            LEFT JOIN {$wpdb->term_relationships} tr ON (p.ID = tr.object_id)
            LEFT JOIN {$wpdb->term_taxonomy} tt ON (tr.term_taxonomy_id = tt.term_taxonomy_id AND tt.taxonomy = 'category')
            LEFT JOIN {$wpdb->terms} t ON (tt.term_id = t.term_id)
            WHERE p.post_status = 'publish' AND p.post_type IN ($placeholders)
            GROUP BY p.ID
        ";
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $posts = $wpdb->get_results($wpdb->prepare($posts_sql, $types));

        $nodes = [];
        $edges = [];
        $post_map = []; // Map ID -> Data

        // Assign colors to categories dynamically
        $cat_colors = [];
        $color_palette = ['#e6194b', '#3cb44b', '#ffe119', '#4363d8', '#f58231', '#911eb4', '#46f0f0', '#f032e6', '#bcf60c', '#fabebe'];
        $color_idx = 0;

        foreach ($posts as $p) {
            $cat = $p->category ?: 'Uncategorized';
            if (!isset($cat_colors[$cat])) {
                $cat_colors[$cat] = $color_palette[$color_idx % count($color_palette)];
                $color_idx++;
            }
            
            // Identify Pillar
            $is_pillar = get_post_meta($p->ID, '_seocostm_is_pillar', true) === 'yes';

            $post_map[$p->ID] = [
                'id' => $p->ID,
                'label' => mb_strimwidth($p->post_title, 0, 20, '...'),
                'title' => $p->post_title, // Tooltip
                'group' => $is_pillar ? 'pillar' : 'post',
                'value' => $is_pillar ? 10 : 5, // Base size
                'category' => $cat,
                'color' => $is_pillar ? '#000000' : $cat_colors[$cat], // Highlight Pillars
                'in_links' => 0,
                'out_links' => 0
            ];
        }

        $links_sql = "
            SELECT ID, post_content 
            FROM {$wpdb->posts} 
            WHERE post_status = 'publish' AND post_type IN ($placeholders)
        ";
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $contents = $wpdb->get_results($wpdb->prepare($links_sql, $types));

        foreach ($contents as $row) {
            $source_id = $row->ID;
            
            // Extract all hrefs
            if (preg_match_all('/<a\s[^>]*href=[\'"]([^\'"]+)[\'"][^>]*>/i', $row->post_content, $matches)) {
                $unique_links = array_unique($matches[1]);
                foreach ($unique_links as $link) {
                    $post_id = url_to_postid($link); 
                    
                    if ($post_id && isset($post_map[$post_id]) && $post_id != $source_id) {
                        $edges[] = [
                            'from' => $source_id,
                            'to' => $post_id,
                            'arrows' => 'to',
                            'color' => ['color' => '#d3d3d3', 'opacity' => 0.4]
                        ];
                        
                        // Metrics
                        $post_map[$post_id]['in_links']++;
                        $post_map[$source_id]['out_links']++;
                        
                        // Increase size of target node (Authority)
                        $post_map[$post_id]['value'] += 1;
                        
                        // If Spoke -> Link to Pillar, Maybe Green Edge?
                    }
                }
            }
        }
        
        // Mark orphans (nodes with no in/out links in this graph context)
        foreach($post_map as $id => &$node) {
            if($node['in_links'] == 0 && $node['out_links'] == 0) {
                $node['group'] = 'orphan';
                $node['shape'] = 'triangle'; // Warning shape
                $node['borderWidth'] = 2;
                // Fix: color is a string initially, must convert to array to add border
                $current_bg = is_array($node['color']) ? $node['color']['background'] : $node['color'];
                $node['color'] = [
                    'background' => $current_bg,
                    'border' => '#d63638',
                    'highlight' => ['border' => '#d63638', 'background' => $current_bg]
                ];
            }
        }

        return [
            'nodes' => array_values($post_map),
            'edges' => $edges,
            'categories' => $cat_colors
        ];
    }
    


    /**
     * Update and Save Post Metrics to Meta (for sorting/filtering)
     */
    public static function update_post_metrics($post_id) {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (wp_is_post_revision($post_id)) return;
        
        $post = get_post($post_id);
        $supported = self::get_supported_post_types();
        if (!$post || !in_array($post->post_type, $supported)) return;

        $content = $post->post_content;
        
        // 1. Word Count
        $words = self::count_words($content);
        update_post_meta($post_id, '_seocostm_word_count', $words);
        
        // 2. Image Count
        $images = self::count_images($content, $post_id);
        update_post_meta($post_id, '_seocostm_image_count', $images);
        
        // 3. Link Counts
        $links = self::count_links($content);
        update_post_meta($post_id, '_seocostm_link_internal', $links['internal']);
        update_post_meta($post_id, '_seocostm_link_external', $links['external']);
        
        // 4. Keyword Density (Average of all focus keywords)
        $kws = self::get_post_focus_keywords($post_id);
        $avg_density = 0;
        if (!empty($kws) && $words > 0) {
            $total_freq = 0;
            foreach ($kws as $kw) {
                $total_freq += self::get_keyword_frequency($content, $kw);
            }
            // Average density across all focus kws? Or just sum? 
            // Usually density is per keyword. Let's store the MAX density found for sorting "Most optimized".
            // Or average. Let's do Max Density for now as "Density" column usually shows the main one.
            // Let's stick to the first (primary) keyword if available.
            $primary_kw = $kws[0];
            $freq = self::get_keyword_frequency($content, $primary_kw);
            $avg_density = ($freq / $words) * 100;
        }
        update_post_meta($post_id, '_seocostm_kw_density', $avg_density);
        
        // Clear Analysis Cache so changes (like adding a focus keyword) are reflected instantly
        delete_transient('seocostm_content_clusters_result_v4');
    }

    /**
     * Get Overall Health Stats for Dashboard
     * Returns Passed/Warning/Error counts and percentages.
     */
    public static function get_health_stats($analysis_data) {
        $stats = [
            'passed' => 0,
            'warnings' => 0,
            'errors' => 0,
            'total_checks' => 0,
            'score' => 100 // Calculated Score
        ];

        // 1. Global: Focus Keywords (Critical)
        $posts_count = count(get_posts(['numberposts' => 150, 'post_type' => self::get_supported_post_types(), 'post_status' => 'publish', 'fields' => 'ids']));
        $missing_count = count($analysis_data['missing_content_ids'] ?? []);
        
        $stats['errors'] += $missing_count;
        $stats['passed'] += max(0, $posts_count - $missing_count);
        $stats['total_checks'] += $posts_count;
        
        // 2. Global: Cannibalization (Critical)
        // Check keywords. Using post count as proxy for total opportunities.
        $cannibal_count = count($analysis_data['cannibalization'] ?? []);
        $stats['errors'] += $cannibal_count;
        $stats['passed'] += max(0, $posts_count - $cannibal_count); 
        $stats['total_checks'] += $posts_count;

        // 3. Global: Orphans (Warning)
        $orphans = self::get_orphaned_posts();
        $orphan_count = count($orphans);
        $stats['warnings'] += $orphan_count;
        $stats['passed'] += max(0, $posts_count - $orphan_count);
        $stats['total_checks'] += $posts_count;

        // 4. Sampled Checks (50 recent posts)
        $recent_posts = get_posts(['numberposts' => 50, 'post_status' => 'publish', 'post_type' => self::get_supported_post_types()]);
        
        foreach ($recent_posts as $p) {
             $content = $p->post_content;
             $word_count = self::count_words($content);
             
             // Check A: Internal Links (Warning)
             $links = self::count_links($content);
             $stats['total_checks']++;
             if ($links['internal'] < 2 && $word_count > 300) {
                 $stats['warnings']++;
             } else {
                 $stats['passed']++;
             }
             
             // Check B: Content/Image Balance (Warning)
             $img_count = self::count_images($content, $p->ID);
             $stats['total_checks']++;
             if ($word_count > 600 && $img_count < 2) {
                 $stats['warnings']++;
             } else {
                 $stats['passed']++;
             }
             
             // Check C: Density (Error/Warning)
             $kws = self::get_post_focus_keywords($p->ID);
             $stats['total_checks']++;
             $density_issue = false; 
             if (!empty($kws)) {
                 foreach($kws as $kw) {
                    $freq = self::get_keyword_frequency($content, $kw);
                    $density = ($word_count > 0) ? ($freq / $word_count) * 100 : 0;
                    
                    if ($density > 2.5) {
                        $stats['errors']++;
                        $density_issue = true;
                        break; 
                    } elseif ($density < 0.5 && $word_count > 300) {
                        $stats['warnings']++;
                        $density_issue = true;
                        break;
                    }
                 }
             }
             if (!$density_issue) {
                 $stats['passed']++;
             }
        }

        // Calculate Percentages
        $total = $stats['total_checks'] > 0 ? $stats['total_checks'] : 1;
        $stats['pct_passed'] = round(($stats['passed'] / $total) * 100);
        $stats['pct_warnings'] = round(($stats['warnings'] / $total) * 100);
        $stats['pct_errors'] = round(($stats['errors'] / $total) * 100);
        
        // Final Score (Weighted)
        $weighted_score = ($stats['passed'] + ($stats['warnings'] * 0.5)) / $total * 100;
        $stats['score'] = round($weighted_score);

        return $stats;
    }
}

// Hook to save post to update metrics
add_action('save_post', ['SEOCOSTM_Analyzer', 'update_post_metrics']);
add_action('edit_attachment', ['SEOCOSTM_Analyzer', 'update_post_metrics']); // In case attachment metadata changes affecting content? No, overkill.

