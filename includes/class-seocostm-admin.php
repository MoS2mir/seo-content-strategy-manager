<?php
if (!defined('ABSPATH')) exit;

class SEOCOSTM_Admin {

    public function init() {
        add_action('admin_menu', [$this, 'add_menu']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('admin_footer', [$this, 'print_js_templates']);
    }

    public function add_menu() {
        add_menu_page(
            __('SEO Content Strategy Manager', 'seo-content-strategy-manager'),
            __('Content Strategy', 'seo-content-strategy-manager'),
            'manage_options',
            'seo-content-strategy-manager',
            [$this, 'render_page'],
            'dashicons-chart-bar',
            25
        );
        add_submenu_page(
            'seo-content-strategy-manager',
            __('Settings', 'seo-content-strategy-manager'),
            __('Settings', 'seo-content-strategy-manager'),
            'manage_options',
            'seocostm-settings',
            [$this, 'render_settings_page']
        );
    }

    public function register_settings() {
        register_setting('seocostm_settings_group', 'seocostm_groq_api_key', ['sanitize_callback' => 'sanitize_text_field']);
    }

    public function enqueue_assets($hook) {
        if (strpos($hook, 'seo-content-strategy-manager') === false && strpos($hook, 'seocostm-settings') === false) return;

        wp_enqueue_style('seocostm-style', SEOCOSTM_PLUGIN_URL . 'assets/css/style.css', [], SEOCOSTM_VERSION);
        wp_enqueue_style('seocostm-tagify-css', SEOCOSTM_PLUGIN_URL . 'assets/css/tagify.css', [], SEOCOSTM_VERSION);
        
        wp_enqueue_script('seocostm-tagify-js', SEOCOSTM_PLUGIN_URL . 'assets/js/tagify.min.js', [], SEOCOSTM_VERSION, true);
        wp_enqueue_script('seocostm-script', SEOCOSTM_PLUGIN_URL . 'assets/js/script.js', ['jquery', 'seocostm-tagify-js', 'wp-util'], SEOCOSTM_VERSION, true);

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if (isset($_GET['view']) && $_GET['view'] === 'visual_graph') {
            wp_enqueue_script('seocostm-vis-network', SEOCOSTM_PLUGIN_URL . 'assets/js/vis-network.min.js', [], 'latest', false);
            wp_enqueue_script('seocostm-graph-js', SEOCOSTM_PLUGIN_URL . 'assets/js/seocostm-graph.js', ['jquery', 'seocostm-vis-network', 'wp-util'], SEOCOSTM_VERSION, true);
            
            $analyzer = new SEOCOSTM_Analyzer();
            $graph_data = $analyzer->get_link_graph_data();
            wp_localize_script('seocostm-graph-js', 'seocostmGraphData', [
                'nodes' => $graph_data['nodes'],
                'edges' => $graph_data['edges']
            ]);
        }

        global $wpdb;
        $table = esc_sql($wpdb->prefix . "seocostm_keywords");
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $stored = get_transient('seocostm_stored_keywords'); // Cached 1 day
        if (false === $stored) {
             // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
             $stored = $wpdb->get_col($wpdb->prepare("SELECT keyword FROM $table"));
             set_transient('seocostm_stored_keywords', $stored, DAY_IN_SECONDS);
        }

        wp_localize_script('seocostm-script', 'seocostm_vars', [
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('seocostm_nonce'),
            'entities_nonce' => wp_create_nonce('seocostm_entities_nonce'),
            'stored_keywords' => $stored,
            'i18n' => [
                'type_keyword' => __('Type a keyword and press Enter...', 'seo-content-strategy-manager'),
                'analyzing' => __('Analyzing...', 'seo-content-strategy-manager'),
                'analyze_intent' => __('Analyze Intent', 'seo-content-strategy-manager'),
                'error' => __('Error', 'seo-content-strategy-manager'),
                'applying' => __('Applying...', 'seo-content-strategy-manager'),
                'connect' => __('Connect', 'seo-content-strategy-manager'),
                'enter_entity' => __('Please enter an entity name.', 'seo-content-strategy-manager'),
                'add_failed' => __('Failed to add.', 'seo-content-strategy-manager'),
                'delete_failed' => __('Failed to delete.', 'seo-content-strategy-manager'),
                /* translators: %s: Entity name */
                'confirm_delete_entity' => __('Are you sure you want to delete "%s"?', 'seo-content-strategy-manager'),
                'deleting' => __('Deleting...', 'seo-content-strategy-manager'),
                'communication_error' => __('Communication error.', 'seo-content-strategy-manager'),
                'confirm_bulk_intent' => __('This will analyze ALL unknown intents using Groq API. It might take a while. Continue?', 'seo-content-strategy-manager'),
                'confirm_bulk_links' => __('This will automatically apply high-confidence internal links. Always backup your database first. Continue?', 'seo-content-strategy-manager'),
                'api_input_empty' => __('Please enter an API Key first.', 'seo-content-strategy-manager'),
                'server_error' => __('Server Error. Please try again.', 'seo-content-strategy-manager'),
                'save_error' => __('Error saving status.', 'seo-content-strategy-manager'),
                'save_parent_error' => __('Error saving parent.', 'seo-content-strategy-manager')
            ]
        ]);
    }

    public function render_settings_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('SEO Content Strategy Settings', 'seo-content-strategy-manager'); ?></h1>
            <?php
            if (isset($_POST['seocostm_groq_api_key'])) {
                check_admin_referer('seocostm_save_settings_nonce');
                update_option('seocostm_groq_api_key', sanitize_text_field(wp_unslash($_POST['seocostm_groq_api_key'])));
                echo '<div class="notice notice-success inline"><p>' . esc_html__('Keys Saved!', 'seo-content-strategy-manager') . '</p></div>';
            }
            
            $groq_key = get_option('seocostm_groq_api_key', '');
            ?>
            <form method="post" action="">
                <table class="form-table">
                    <tr valign="top">
                        <th scope="row"><?php esc_html_e('Groq API Key', 'seo-content-strategy-manager'); ?></th>
                        <td>
                            <input type="password" name="seocostm_groq_api_key" id="seocostm_groq_api_key" value="<?php echo esc_attr($groq_key); ?>" style="width:350px;" />
                            <button type="button" class="button button-secondary" onclick="seocostmTestApiConnection('groq')"><?php esc_html_e('Test Connection', 'seo-content-strategy-manager'); ?></button>
                            <span id="seocostm-test-groq-status" style="margin-left:5px; font-weight:bold;"></span>
                            <p class="description"><?php
                                /* translators: %s: Link to Groq Console */
                                echo sprintf(wp_kses(__('Get it from %s. Used as fallback or alternative.', 'seo-content-strategy-manager'), ['a' => ['href' => [], 'target' => []]]), '<a href="https://console.groq.com/keys" target="_blank">console.groq.com</a>'); 
                            ?></p>
                        </td>
                    </tr>
                </table>
                <?php wp_nonce_field('seocostm_save_settings_nonce'); ?>
                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }

    public function render_page() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $view = isset($_GET['view']) ? sanitize_text_field(wp_unslash($_GET['view'])) : 'main';
        $data = SEOCOSTM_Analyzer::analyze_content_clusters(); // Cached heavy analysis
        
        if ($view === 'cannibalization') {
            $this->render_cannibalization_view($data);
        } elseif ($view === 'clusters') {
            $this->render_clusters_view($data);
        } elseif ($view === 'missing_kws') {
            $this->render_missing_kws_view($data['missing_content_ids']);
        } elseif ($view === 'unknown_intent') {
            $this->render_unknown_intent_view();
        } elseif ($view === 'improvements') {
            $this->render_improvements_view();
        } elseif ($view === 'entity_score') {
            $this->render_entity_score_view();
        } elseif ($view === 'smart_links') {
            $this->render_smart_links_view();
        } elseif ($view === 'heatmap') {
            $this->render_heatmap_view();
        } elseif ($view === 'visual_graph') {
            $this->render_visual_graph_view();
        } elseif ($view === 'funnel') {
            $this->render_funnel_view();
        } else {
            $this->render_main_dashboard($data);
        }
    }

    private function render_main_dashboard($analysis_data) {
        $entities = SEOCOSTM_Analyzer::get_all_entities();
        $entities_analysis = SEOCOSTM_Analyzer::analyze_entities_score($entities);
        $intent_stats = SEOCOSTM_Analyzer::get_intent_percentages();
        $seo_tasks = SEOCOSTM_Analyzer::get_seo_tasks($analysis_data);
        $critical_count = count(array_filter($seo_tasks, function($t){ return $t['type'] === 'critical'; }));
        ?>
        <div class="wrap seocostm-admin-wrap">
            <div class="seocostm-header-flex">
                <h1 style="margin:0;"><span class="dashicons dashicons-chart-bar" style="font-size:28px;width:28px;height:28px;vertical-align:middle;"></span> <?php esc_html_e('SEO Content Strategy Manager', 'seo-content-strategy-manager'); ?></h1>
                
                <button id="seocostm-action-center-btn" class="button button-primary button-hero <?php echo $critical_count > 0 ? 'seocostm-pulse' : ''; ?>" onclick="document.getElementById('seocostm-tasks-modal').style.display='flex'" title="<?php esc_attr_e('Action Center', 'seo-content-strategy-manager'); ?>">
                    <span class="dashicons dashicons-bell" style="line-height:1.5;"></span> 
                    <span class="seocostm-badge-count"><?php echo count($seo_tasks); ?></span>
                </button>
            </div>
            
            <!-- Top Stats -->
            <!-- Top Stats -->
            <?php
            // Calculate Health Score dynamically
            $health_stats = SEOCOSTM_Analyzer::get_health_stats($analysis_data);
            $score = $health_stats['score'];
            
            $health_tier = 'Good';
            $health_color = '#008a20';
            if ($score < 50) { $health_tier = 'Critical'; $health_color = '#d63638'; }
            elseif ($score < 80) { $health_tier = 'Fair'; $health_color = '#dba617'; }
            
            // Circular Progress Logic (CSS)
            // Stroke dasharray = 2 * pi * r. r=45 => 282.6
            $stroke_dash = 282.6;
            $stroke_offset = $stroke_dash - ($stroke_dash * $score / 100);
            ?>

            <!-- Semrush-style Health Widget -->
            <div class="seocostm-health-dashboard">
                <div class="seocostm-health-score-card">
                    <div class="seocostm-circular-chart">
                        <svg viewBox="0 0 100 100">
                            <path d="M50 5 a 45 45 0 0 1 0 90 a 45 45 0 0 1 0 -90" stroke="#f0f0f1" stroke-width="8" fill="none" />
                            <path d="M50 5 a 45 45 0 0 1 0 90 a 45 45 0 0 1 0 -90" stroke="<?php echo esc_attr($health_color); ?>" stroke-width="8" fill="none" class="seocostm-circle-progress" style="stroke-dasharray: <?php echo esc_attr($stroke_dash); ?>; stroke-dashoffset: <?php echo esc_attr($stroke_dash); ?>;" data-target="<?php echo esc_attr($stroke_offset); ?>" />
                        </svg>
                        <div class="seocostm-score-text">
                            <span class="seocostm-big-score seocostm-animate-number" data-target="<?php echo esc_attr($score); ?>">0</span>
                            <span class="seocostm-percent">%</span>
                            <div class="seocostm-score-label"><?php echo esc_html($health_tier); ?></div>
                        </div>
                    </div>
                </div>
                
                <div class="seocostm-health-breakdown">
                    <div class="seocostm-health-item">
                        <div class="seocostm-health-label-row">
                            <span class="seocostm-health-label"><?php esc_html_e('Passed Checks', 'seo-content-strategy-manager'); ?></span>
                            <span class="seocostm-health-val"><?php echo esc_html($health_stats['pct_passed']); ?>%</span>
                        </div>
                        <div class="seocostm-health-bar"><div style="width: 0%; background: #008a20;" data-width="<?php echo esc_attr($health_stats['pct_passed']); ?>"></div></div>
                    </div>
                     <div class="seocostm-health-item">
                        <div class="seocostm-health-label-row">
                            <span class="seocostm-health-label"><?php esc_html_e('Warnings', 'seo-content-strategy-manager'); ?></span>
                            <span class="seocostm-health-val"><?php echo esc_html($health_stats['pct_warnings']); ?>%</span>
                        </div>
                        <div class="seocostm-health-bar"><div style="width: 0%; background: #dba617;" data-width="<?php echo esc_attr($health_stats['pct_warnings']); ?>"></div></div>
                    </div>
                    <div class="seocostm-health-item">
                        <div class="seocostm-health-label-row">
                             <span class="seocostm-health-label"><?php esc_html_e('Errors', 'seo-content-strategy-manager'); ?></span>
                             <span class="seocostm-health-val"><?php echo esc_html($health_stats['pct_errors']); ?>%</span>
                        </div>
                         <div class="seocostm-health-bar"><div style="width: 0%; background: #d63638;" data-width="<?php echo esc_attr($health_stats['pct_errors']); ?>"></div></div>
                    </div>
                </div>
            </div>

            <div class="seocostm-stats-container">
                <a href="<?php echo esc_url(admin_url('admin.php?page=seo-content-strategy-manager&view=cannibalization')); ?>" class="seocostm-stat-box <?php echo !empty($analysis_data['cannibalization']) ? 'critical-pulse' : 'safe'; ?>">
                    <div class="seocostm-stat-icon-bg warn"><span class="dashicons dashicons-warning"></span></div>
                    <div class="seocostm-stat-content">
                        <div class="seocostm-stat-number seocostm-animate-number" data-target="<?php echo count($analysis_data['cannibalization']); ?>">0</div>
                        <p class="seocostm-stat-label"><?php esc_html_e('Cannibalization', 'seo-content-strategy-manager'); ?></p>
                    </div>
                </a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=seo-content-strategy-manager&view=clusters')); ?>" class="seocostm-stat-box info">
                    <div class="seocostm-stat-icon-bg info"><span class="dashicons dashicons-networking"></span></div>
                    <div class="seocostm-stat-content">
                         <div class="seocostm-stat-number seocostm-animate-number" data-target="<?php echo count($analysis_data['clusters']); ?>">0</div>
                         <p class="seocostm-stat-label"><?php esc_html_e('Active Clusters', 'seo-content-strategy-manager'); ?></p>
                    </div>
                </a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=seo-content-strategy-manager&view=missing_kws')); ?>" class="seocostm-stat-box <?php echo !empty($analysis_data['missing_content_ids']) ? 'missing' : 'safe'; ?>">
                    <div class="seocostm-stat-icon-bg alert"><span class="dashicons dashicons-no"></span></div>
                    <div class="seocostm-stat-content">
                        <div class="seocostm-stat-number seocostm-animate-number" data-target="<?php echo count($analysis_data['missing_content_ids']); ?>">0</div>
                        <p class="seocostm-stat-label"><?php esc_html_e('Missing Focus KW', 'seo-content-strategy-manager'); ?></p>
                    </div>
                </a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=seo-content-strategy-manager&view=entity_score')); ?>" class="seocostm-stat-box purple">
                    <div class="seocostm-stat-icon-bg purple"><span class="dashicons dashicons-tag"></span></div>
                    <div class="seocostm-stat-content">
                        <div class="seocostm-stat-number seocostm-animate-number" data-target="<?php echo count($entities); ?>">0</div>
                        <p class="seocostm-stat-label"><?php esc_html_e('Tracked Entities', 'seo-content-strategy-manager'); ?></p>
                    </div>
                </a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=seo-content-strategy-manager&view=smart_links')); ?>" class="seocostm-stat-box blue">
                     <div class="seocostm-stat-icon-bg blue"><span class="dashicons dashicons-admin-links"></span></div>
                     <div class="seocostm-stat-content">
                         <div class="seocostm-stat-number" style="font-size:20px;"><?php esc_html_e('Scan', 'seo-content-strategy-manager'); ?></div>
                         <p class="seocostm-stat-label"><?php esc_html_e('Smart Links', 'seo-content-strategy-manager'); ?></p>
                     </div>
                </a>
                 <a href="<?php echo esc_url(admin_url('admin.php?page=seo-content-strategy-manager&view=heatmap')); ?>" class="seocostm-stat-box violet">
                    <div class="seocostm-stat-icon-bg violet"><span class="dashicons dashicons-grid-view"></span></div>
                    <div class="seocostm-stat-content">
                         <div class="seocostm-stat-number" style="font-size:20px;"><?php esc_html_e('View', 'seo-content-strategy-manager'); ?></div>
                         <p class="seocostm-stat-label"><?php esc_html_e('Heatmap', 'seo-content-strategy-manager'); ?></p>
                    </div>
                </a>
                  <a href="<?php echo esc_url(admin_url('admin.php?page=seo-content-strategy-manager&view=visual_graph')); ?>" class="seocostm-stat-box cyan">
                    <div class="seocostm-stat-icon-bg cyan"><span class="dashicons dashicons-networking"></span></div>
                    <div class="seocostm-stat-content">
                        <div class="seocostm-stat-number" style="font-size:20px;"><?php esc_html_e('Graph', 'seo-content-strategy-manager'); ?></div>
                        <p class="seocostm-stat-label"><?php esc_html_e('Link Graph', 'seo-content-strategy-manager'); ?></p>
                    </div>
                </a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=seo-content-strategy-manager&view=funnel')); ?>" class="seocostm-stat-box orange">
                    <div class="seocostm-stat-icon-bg orange"><span class="dashicons dashicons-filter"></span></div>
                    <div class="seocostm-stat-content">
                        <div class="seocostm-stat-number" style="font-size:20px;"><?php esc_html_e('View', 'seo-content-strategy-manager'); ?></div>
                        <p class="seocostm-stat-label"><?php esc_html_e('Funnel', 'seo-content-strategy-manager'); ?></p>
                    </div>
                </a>
            </div>

            <div class="seocostm-main-stats-row">
                 
                 <!-- Left Column: Entities (Full Height) -->
                 <div class="seocostm-col-left">
                     <div class="seocostm-analysis-widget seocostm-entities-widget" style="height: 100%; max-height: 476px; display: flex; flex-direction: column;">
                         <h2 style="margin-bottom: 0; flex-shrink: 0;"><?php esc_html_e('Quick Entity Management', 'seo-content-strategy-manager'); ?></h2>
                         <div style="padding:15px; display: flex; flex-direction: column; flex-grow: 1; min-height: 0;">
                            <div class="seocostm-entity-input-row" style="display:flex; gap:8px; margin-bottom: 15px; flex-shrink: 0; flex-wrap: wrap;">
                                <input type="text" id="entity-input-inline" placeholder="<?php esc_attr_e('Entity Name', 'seo-content-strategy-manager'); ?>" style="flex-grow:1; min-width: 150px;">
                                <input type="text" id="group-input-inline" placeholder="<?php esc_attr_e('Group', 'seo-content-strategy-manager'); ?>" value="General" style="width:100px;">
                                <button class="button button-primary button-small" onclick="addEntityInline()"><?php esc_html_e('+ Add', 'seo-content-strategy-manager'); ?></button>
                            </div>
                            <div style="flex-grow: 1; overflow-y: auto; max-height: 350px; border: 1px solid #f0f0f1; border-radius: 4px;">
                                <table class="wp-list-table widefat fixed striped" style="border:none; margin:0;">
                                    <tbody>
                                    <?php 
                                    // Data Preparation & Sorting
                                    $sorted_entities = [];
                                    $max_val = 0;
                                    foreach($entities as $e) {
                                        $slug = mb_strtolower(trim($e['entity_name']));
                                        $cnt = $entities_analysis['scores'][$slug]['count'] ?? 0;
                                        if($cnt > $max_val) $max_val = $cnt;
                                        $sorted_entities[] = ['name'=>$e['entity_name'], 'group'=>$e['entity_group'], 'count'=>$cnt];
                                    }
                                    // Sort by Count Descending
                                    usort($sorted_entities, function($a,$b){ return $b['count'] <=> $a['count']; });

                                    foreach($sorted_entities as $e): 
                                        $pct_bar = ($max_val > 0) ? ($e['count'] / $max_val) * 100 : 0;
                                        $color = ($e['count'] > 0) ? '#2271b1' : '#ccc';
                                    ?>
                                        <tr>
                                            <td style="vertical-align: middle; padding: 10px;">
                                                <div style="display:flex; justify-content:space-between; align-items:flex-end; margin-bottom:4px;">
                                                    <div style="font-weight:600; font-size:13px; color:#1d2327;">
                                                        <?php echo esc_html($e['name']); ?> 
                                                        <span style="font-weight:400; color:#8c8f94; font-size:11px;">(<?php echo esc_html($e['group']); ?>)</span>
                                                    </div>
                                                    <div style="font-size:12px; font-weight:700; color:<?php echo esc_attr($color); ?>;"><?php echo esc_html($e['count']); ?></div>
                                                </div>
                                                <!-- Progress Bar -->
                                                <div style="background:#f0f0f1; border-radius:10px; height:6px; overflow:hidden; width:100%;">
                                                    <div style="background:<?php echo esc_attr($color); ?>; height:100%; width:<?php echo esc_attr($pct_bar); ?>%; transition:width 1s ease;"></div>
                                                </div>
                                            </td>
                                            <td style="width:40px; vertical-align:middle; text-align:right;">
                                                <button class="button button-small" onclick="deleteEntityInline('<?php echo esc_js($e['name']); ?>', this)" style="color:#d63638; border-color:#d63638;" title="<?php esc_attr_e('Remove', 'seo-content-strategy-manager'); ?>">&times;</button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                         </div>
                     </div>
                 </div>

                 <!-- Right Column: Stats (Stacked) -->
                 <div class="seocostm-col-right seocostm-col-right-widgets">
                     
                     <!-- Content Decay Widget -->
                     <div class="seocostm-analysis-widget" style="flex: 1;">
                         <h2 style="font-size:14px; margin-bottom:10px;"><?php esc_html_e('Content Decay (Freshness)', 'seo-content-strategy-manager'); ?></h2>
                         <?php
                             global $wpdb;
                              $six_months_ago = gmdate('Y-m-d H:i:s', strtotime('-180 days'));
                              $decay_count = get_transient('seocostm_content_decay_count');
                              if (false === $decay_count) {
                                  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                                  $decay_count = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $wpdb->posts WHERE post_type = 'post' AND post_status = 'publish' AND post_modified < %s", $six_months_ago));
                                  set_transient('seocostm_content_decay_count', $decay_count, 12 * HOUR_IN_SECONDS);
                              }
                         ?>
                         <div style="display:flex; align-items:center; gap:15px; padding:10px;">
                            <div style="text-align:center;">
                                <span class="dashicons dashicons-calendar-alt" style="font-size:32px; width:32px; height:32px; color:#d63638;"></span>
                                <div style="font-size:24px; font-weight:bold; color:#d63638; line-height:1;"><?php echo esc_html($decay_count); ?></div>
                            </div>
                            <div>
                                <p style="margin:0 0 5px; font-size:13px;"><?php esc_html_e('Articles > 6 months old', 'seo-content-strategy-manager'); ?></p>
                                <?php if($decay_count > 0): ?>
                                    <a href="<?php echo esc_url(admin_url('admin.php?page=seo-content-strategy-manager&view=improvements&type=decay')); ?>" class="button button-secondary button-small"><?php esc_html_e('View Aged Content', 'seo-content-strategy-manager'); ?></a>
                                <?php else: ?>
                                    <span style="color:#008a20; font-weight:bold; font-size:12px;"><?php esc_html_e('All fresh!', 'seo-content-strategy-manager'); ?></span>
                                <?php endif; ?>
                            </div>
                         </div>
                     </div>

                     <!-- Orphaned Content Widget -->
                     <div class="seocostm-analysis-widget" style="flex: 1;">
                         <h2 style="font-size:14px; margin-bottom:10px;"><?php esc_html_e('Orphaned Content', 'seo-content-strategy-manager'); ?></h2>
                         <?php
                             $orphans = SEOCOSTM_Analyzer::get_orphaned_posts();
                             $orphan_count = count($orphans);
                         ?>
                         <div style="display:flex; align-items:center; gap:15px; padding:10px;">
                            <div style="text-align:center;">
                                <span class="dashicons dashicons-admin-links" style="font-size:32px; width:32px; height:32px; color:#dba617;"></span>
                                <div style="font-size:24px; font-weight:bold; color:#dba617; line-height:1;"><?php echo esc_html($orphan_count); ?></div>
                            </div>
                            <div>
                                <p style="margin:0 0 5px; font-size:13px;"><?php esc_html_e('Articles with 0 inbound links', 'seo-content-strategy-manager'); ?></p>
                                <?php if($orphan_count > 0): ?>
                                    <a href="<?php echo esc_url(admin_url('admin.php?page=seo-content-strategy-manager&view=improvements&type=orphaned')); ?>" class="button button-secondary button-small"><?php esc_html_e('View Orphans', 'seo-content-strategy-manager'); ?></a>
                                <?php else: ?>
                                    <span style="color:#008a20; font-weight:bold; font-size:12px;"><?php esc_html_e('Structure is solid!', 'seo-content-strategy-manager'); ?></span>
                                <?php endif; ?>
                            </div>
                         </div>
                     </div>

                     <!-- Intent Stats -->
                     <div class="seocostm-analysis-widget" style="flex: 1;">
                         <h2 style="font-size:14px; margin-bottom:10px;"><?php esc_html_e('Search Intent Analysis', 'seo-content-strategy-manager'); ?></h2>
                         <?php if(!empty($intent_stats['data'])): ?>
                            <div class="seocostm-intent-bar-progress" style="margin:10px 0; height:15px;">
                                <?php foreach($intent_stats['data'] as $k=>$v): 
                                    $color = ($k=='Informational')?'#007bff':(($k=='Commercial')?'#ffc107':(($k=='Navigational')?'#28a745':'#dc3545')); ?>
                                    <div style="width:<?php echo esc_attr($v['percentage']); ?>%;background-color:<?php echo esc_attr($color); ?>;" title="<?php echo esc_attr($k); ?>"></div>
                                <?php endforeach; ?>
                            </div>
                            <div style="display:flex; flex-wrap:wrap; gap:10px; font-size:11px;">
                                <?php foreach($intent_stats['data'] as $k=>$v): 
                                     $color = ($k=='Informational')?'#007bff':(($k=='Commercial')?'#ffc107':(($k=='Navigational')?'#28a745':'#dc3545'));
                                ?>
                                <span style="display:flex; align-items:center; gap:4px;">
                                    <span style="width:8px; height:8px; background:<?php echo esc_attr($color); ?>; border-radius:50%;"></span>
                                    <?php echo esc_html($k); ?>: <strong><?php echo esc_html($v['count']); ?></strong>
                                </span>
                                <?php endforeach; ?>
                            </div>
                         <?php else: ?>
                            <p style="padding:10px;font-size:12px;"><?php esc_html_e('No data available.', 'seo-content-strategy-manager'); ?></p>
                         <?php endif; ?>
                     </div>
                 </div>
            </div>

            <!-- Search Form -->
            <form method="get" class="seocostm-search-container">
                <input type="hidden" name="page" value="seo-content-strategy-manager">
                
                <div class="seocostm-search-header">
                    <div>
                        <h2 class="seocostm-search-title">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-6h2v6zm0-8h-2V7h2v2z"/></svg>
                            <?php esc_html_e('Focus Content Filter', 'seo-content-strategy-manager'); ?>
                        </h2>
                        <p class="seocostm-search-desc"><?php esc_html_e('Type one or more keywords to search within your articles\' Focus Keywords.', 'seo-content-strategy-manager'); ?></p>
                    </div>
                </div>

                <div class="seocostm-input-group">
                    <div class="seocostm-input-wrapper">
                        <?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
                        <input id="seocostm_multi_search" name="seocostm_search_query" class="tagify seocostm-tagify-search" value="<?php echo isset($_GET['seocostm_search_query']) ? esc_attr(sanitize_text_field(wp_unslash($_GET['seocostm_search_query']))) : ''; ?>" placeholder="<?php esc_attr_e('Type a keyword and press Enter...', 'seo-content-strategy-manager'); ?>">
                    </div>
                    <button type="submit" class="button button-primary seocostm-search-btn">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M15.5 14h-.79l-.28-.27C15.41 12.59 16 11.11 16 9.5 16 5.91 13.09 3 9.5 3S3 5.91 3 9.5 3 5.91 9.5 5.91 16 9.5 16c1.61 0 3.09-.59 4.23-1.57l.27.28v.79l5 4.99L20.49 19l-4.99-5zm-6 0C7.01 14 5 11.99 5 9.5S7.01 5 9.5 5 14 7.01 14 9.5 11.99 14 9.5 14z"/></svg> 
                        <?php esc_html_e('Search', 'seo-content-strategy-manager'); ?>
                    </button>
                    
                    <?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
                    <?php if(!empty($_GET['seocostm_search_query'])): ?>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=seo-content-strategy-manager')); ?>" class="button button-secondary seocostm-search-btn" style="width: auto;"><?php esc_html_e('Clear', 'seo-content-strategy-manager'); ?></a>
                    <?php endif; ?>
                </div>
            </form>
            
            <!-- Bulk Intent Button Moved to Table Header -->

            <?php 
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $paged = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $search_query = isset($_GET['seocostm_search_query']) ? sanitize_text_field(wp_unslash($_GET['seocostm_search_query'])) : '';
            
            if ($search_query) {
                // Multi-Table Search Mode
                $keywords = explode(',', $search_query);
                $found_any = false;

                foreach($keywords as $k) {
                    $k = trim($k);
                    if(empty($k)) continue;
                    $found_any = true;
                    
                    echo "<h2 style='background:#fff; padding:10px; border-left:4px solid #0073aa; margin-top:30px; margin-bottom:0;'>" . 
                         /* translators: %s: Search keyword */
                         sprintf(esc_html__('🔍 Search Results for: %s', 'seo-content-strategy-manager'), esc_html($k)) . 
                         "</h2>";
                    
                    $args = [
                        'post_type' => SEOCOSTM_Analyzer::get_supported_post_types(),
                        'post_status' => 'publish',
                        'posts_per_page' => 50, // Limit for search
                    ];
                    // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                    $args['meta_query'] = [
                        'relation' => 'OR',
                        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                        ['key' => '_yoast_wpseo_focuskw', 'value' => $k, 'compare' => 'LIKE'],
                        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                        ['key' => 'rank_math_focus_keyword', 'value' => $k, 'compare' => 'LIKE']
                    ];
                    
                    $query = new WP_Query($args);
                    $this->draw_results_table($query, false);
                }
                
                if (!$found_any) echo '<p>' . esc_html__('Please enter keywords to search.', 'seo-content-strategy-manager') . '</p>';

            } else {
                // Default Mode
                $args = [
                    'post_type' => SEOCOSTM_Analyzer::get_supported_post_types(),
                    'post_status' => 'publish',
                    'posts_per_page' => 20,
                    'paged' => $paged,
                    // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                    'meta_query' => [
                        'relation' => 'OR',
                        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                        ['key' => '_yoast_wpseo_focuskw', 'value' => '', 'compare' => '!='],
                        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                        ['key' => 'rank_math_focus_keyword', 'value' => '', 'compare' => '!=']
                    ]
                ];

                // Global Order Params
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                $orderby = isset($_GET['seocostm_orderby']) ? sanitize_text_field(wp_unslash($_GET['seocostm_orderby'])) : 'date';
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                $order = isset($_GET['seocostm_order']) ? sanitize_text_field(wp_unslash($_GET['seocostm_order'])) : 'DESC';

                if ($orderby === 'intent') {
                    add_filter('posts_clauses', [$this, 'filter_sort_by_intent']);
                }

                if ($orderby === 'keyword') {
                    // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                    $args['meta_key'] = '_yoast_wpseo_focuskw'; // Primary for sort
                    $args['orderby'] = 'meta_value';
                } elseif ($orderby === 'structure') {
                    // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                    $args['meta_key'] = '_seocostm_is_pillar';
                    $args['orderby'] = 'meta_value';
                } elseif ($orderby === 'title') {
                    $args['orderby'] = 'title';
                } elseif ($orderby === 'images') {
                    // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                    $args['meta_key'] = '_seocostm_image_count';
                    $args['orderby'] = 'meta_value_num';
                } elseif ($orderby === 'words') {
                    // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                    $args['meta_key'] = '_seocostm_word_count';
                    $args['orderby'] = 'meta_value_num';
                } elseif ($orderby === 'density') {
                    // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                    $args['meta_key'] = '_seocostm_kw_density';
                    $args['orderby'] = 'meta_value_num';
                } elseif ($orderby === 'links') {
                    // Sorting by total links (internal + external) or just internal as proxy?
                    // We split them in memory. Let's sort by Internal Links as it's most important for SEO usually.
                    // Or we can just sort by internal for now.
                    // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                    $args['meta_key'] = '_seocostm_link_internal';
                    $args['orderby'] = 'meta_value_num';
                } else {
                    $args['orderby'] = 'date';
                }
                $args['order'] = $order;
                
                $query = new WP_Query($args);
                
                if ($orderby === 'intent') {
                    remove_filter('posts_clauses', [$this, 'filter_sort_by_intent']);
                }

                $this->draw_results_table($query, true);
            }
            ?>
            <!-- Audit Modal -->
            <div id="seocostm-audit-modal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:99999; align-items:center; justify-content:center;">
                <div style="background:#fff; width:500px; max-height: 535px; overflow: auto; max-width:90%; border-radius:8px; padding:20px; box-shadow:0 4px 15px rgba(0,0,0,0.2);">
                    <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid #eee; padding-bottom:15px; margin-bottom:15px;">
                        <h3 style="margin:0;"><span class="dashicons dashicons-performance"></span> <?php esc_html_e('Technical SEO Audit', 'seo-content-strategy-manager'); ?></h3>
                        <button class="button-link" onclick="document.getElementById('seocostm-audit-modal').style.display='none'" style="font-size:20px;cursor:pointer;">&times;</button>
                    </div>
                    <div id="seocostm-audit-content">
                        <div style="text-align:center; padding:20px;">
                            <span class="spinner is-active" style="float:none; margin:0 auto; display:block;"></span>
                            <p><?php esc_html_e('Auditing post...', 'seo-content-strategy-manager'); ?></p>
                        </div>
                    </div>
                    <div style="text-align:right; margin-top:20px; border-top:1px solid #eee; padding-top:15px;">
                        <button class="button" onclick="document.getElementById('seocostm-audit-modal').style.display='none'"><?php esc_html_e('Close', 'seo-content-strategy-manager'); ?></button>
                    </div>
                </div>
            </div>

            <!-- Tasks Modal -->
            <div id="seocostm-tasks-modal" class="seocostm-modal-overlay" style="display:none;">
                <div class="seocostm-modal-content seocostm-tasks-modal-content">
                    <div class="seocostm-modal-header">
                        <h3><span class="dashicons dashicons-list-view"></span> <?php esc_html_e('SEO Action Center', 'seo-content-strategy-manager'); ?></h3>
                        <button class="seocostm-close-btn" onclick="document.getElementById('seocostm-tasks-modal').style.display='none'">&times;</button>
                    </div>
                    <div class="seocostm-modal-body">
                        <?php if(empty($seo_tasks)): ?>
                            <div style="text-align:center; padding:40px;">
                                <span class="dashicons dashicons-yes-alt" style="font-size:50px; color:#46b450;"></span>
                                <p style="font-size:16px; margin-top:15px;"><?php esc_html_e('Great Job! You have no pending SEO tasks.', 'seo-content-strategy-manager'); ?></p>
                            </div>
                        <?php else: ?>
                            <div class="seocostm-tasks-list">
                                <?php foreach($seo_tasks as $task): 
                                    $icon = 'dashicons-warning';
                                    $border_color = '#d63638';
                                    if($task['type'] === 'structural') { $icon = 'dashicons-networking'; $border_color = '#dba617'; }
                                    if($task['type'] === 'optimization') { $icon = 'dashicons-performance'; $border_color = '#0073aa'; }
                                ?>
                                    <div class="seocostm-task-card seocostm-task-<?php echo esc_attr($task['type']); ?>">
                                        <div class="seocostm-task-icon">
                                            <span class="dashicons <?php echo esc_attr($icon); ?>"></span>
                                        </div>
                                        <div class="seocostm-task-info">
                                            <h4 class="seocostm-task-title"><?php echo esc_html($task['title']); ?></h4>
                                            <p class="seocostm-task-desc"><?php echo esc_html($task['message']); ?></p>
                                        </div>
                                        <div class="seocostm-task-actions">
                                            <a href="<?php echo isset($task['action_url']) ? esc_url($task['action_url']) : '#'; ?>" 
                                               <?php echo isset($task['action_attr']) ? wp_kses_post($task['action_attr']) : ''; ?> 
                                               class="button button-secondary button-small">
                                                <?php echo esc_html($task['action_text']); ?>
                                            </a>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    private function draw_results_table($query, $show_pagination = true) {
        // Fetch explicit pillars for the dropdown
        $pillars_posts = get_posts([
            'post_type' => SEOCOSTM_Analyzer::get_supported_post_types(),
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
            'meta_key' => '_seocostm_is_pillar',
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
            'meta_value' => 'yes',
            'numberposts' => 999,
            'post_status' => 'publish'
        ]);
        if ($query->have_posts()):
            if ($show_pagination) {
                // ... pagination code ...
                $big = 999999999;
                $current_page = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
                $links = paginate_links([
                    'base'    => add_query_arg('paged', '%#%'),
                    'format'  => '',
                    'current' => $current_page,
                    'total'   => $query->max_num_pages
                ]);
                
                if ($links) {
                    echo '<div class="tablenav top"><div class="tablenav-pages">' . wp_kses_post($links) . '</div></div>';
                }
            }
            
            // Get current sort params for UI state
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $current_orderby = isset($_GET['seocostm_orderby']) ? sanitize_text_field(wp_unslash($_GET['seocostm_orderby'])) : '';
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $current_order = isset($_GET['seocostm_order']) ? sanitize_text_field(wp_unslash($_GET['seocostm_order'])) : '';
            ?>
            <div class="seocostm-table-responsive">

                <table class="wp-list-table widefat fixed striped seocostm-enhanced-table">
                <thead>
                    <!-- Toolbar (Bulk Actions) -->
                    <tr class="seocostm-sort-row" style="background:#f8f9fa;">
                         <td style="padding:5px;">
                             <!-- Keyword Sort -->
                            <select onchange="seocostmSortTable('keyword', this.value)" style="width:100%; font-size:11px; height:28px; min-height:0;">
                                <option value="" disabled selected><?php esc_html_e('Sort', 'seo-content-strategy-manager'); ?></option>
                                <option value="ASC" <?php selected($current_orderby == 'keyword' && $current_order == 'ASC'); ?>>A-Z</option>
                                <option value="DESC" <?php selected($current_orderby == 'keyword' && $current_order == 'DESC'); ?>>Z-A</option>
                            </select>
                        </td>
                        <td style="padding:5px;">
                             <!-- Article Sort -->
                            <select onchange="seocostmSortTable(this.value.split('|')[0], this.value.split('|')[1])" style="width:100%; font-size:11px; height:28px; min-height:0;">
                                <option value="" disabled selected><?php esc_html_e('Sort', 'seo-content-strategy-manager'); ?></option>
                                <option value="date|DESC" <?php selected(($current_order == 'DESC' && $current_orderby == 'date') || ($current_order == 'DESC' && $current_orderby == '')); ?>>Newest</option>
                                <option value="date|ASC" <?php selected($current_order == 'ASC' && ($current_orderby == 'date' || $current_orderby == '')); ?>>Oldest</option>
                                <option value="title|ASC" <?php selected($current_orderby == 'title'); ?>>Title A-Z</option>
                            </select>
                        </td>
                        <td style="padding:5px;">
                            <select onchange="seocostmSortTable('images', this.value)" style="width:100%; font-size:11px; height:28px; min-height:0;">
                                <option value="" disabled selected><?php esc_html_e('Sort', 'seo-content-strategy-manager'); ?></option>
                                <option value="DESC" <?php selected($current_orderby == 'images' && $current_order == 'DESC'); ?>>High</option>
                                <option value="ASC" <?php selected($current_orderby == 'images' && $current_order == 'ASC'); ?>>Low</option>
                            </select>
                        </td>
                        <td style="padding:5px;">
                            <select onchange="seocostmSortTable('words', this.value)" style="width:100%; font-size:11px; height:28px; min-height:0;">
                                <option value="" disabled selected><?php esc_html_e('Sort', 'seo-content-strategy-manager'); ?></option>
                                <option value="DESC" <?php selected($current_orderby == 'words' && $current_order == 'DESC'); ?>>Long</option>
                                <option value="ASC" <?php selected($current_orderby == 'words' && $current_order == 'ASC'); ?>>Short</option>
                            </select>
                        </td>
                        <td style="padding:5px;">
                           <select onchange="seocostmSortTable('density', this.value)" style="width:100%; font-size:11px; height:28px; min-height:0;">
                                <option value="" disabled selected><?php esc_html_e('Sort', 'seo-content-strategy-manager'); ?></option>
                                <option value="DESC" <?php selected($current_orderby == 'density' && $current_order == 'DESC'); ?>>High</option>
                                <option value="ASC" <?php selected($current_orderby == 'density' && $current_order == 'ASC'); ?>>Low</option>
                            </select>
                        </td>
                        <td style="padding:5px;">
                             <!-- Intent Filter? -->
                              <select onchange="seocostmSortTable('intent', this.value)" style="width:100%; font-size:11px; height:28px; min-height:0;">
                                <option value="" disabled selected><?php esc_html_e('Sort', 'seo-content-strategy-manager'); ?></option>
                                <option value="ASC" <?php selected($current_orderby == 'intent' && $current_order == 'ASC'); ?>>A-Z</option>
                                <option value="DESC" <?php selected($current_orderby == 'intent' && $current_order == 'DESC'); ?>>Z-A</option>
                            </select>
                        </td>
                        <td style="padding:5px;">
                             <select onchange="seocostmSortTable('structure', this.value)" style="width:100%; font-size:11px; height:28px; min-height:0;">
                                <option value="" disabled selected><?php esc_html_e('Sort', 'seo-content-strategy-manager'); ?></option>
                                <option value="DESC" <?php selected($current_orderby == 'structure' && $current_order == 'DESC'); ?>>Pillar</option>
                                <option value="ASC" <?php selected($current_orderby == 'structure' && $current_order == 'ASC'); ?>>Cluster</option>
                            </select>
                        </td>
                        <td style="padding:5px;">
                             <!-- Link Sort -->
                             <select onchange="seocostmSortTable('links', this.value)" style="width:100%; font-size:11px; height:28px; min-height:0;">
                                <option value="" disabled selected><?php esc_html_e('Sort', 'seo-content-strategy-manager'); ?></option>
                                <option value="DESC" <?php selected($current_orderby == 'links' && $current_order == 'DESC'); ?>>High</option>
                                <option value="ASC" <?php selected($current_orderby == 'links' && $current_order == 'ASC'); ?>>Low</option>
                            </select>
                        </td>
                        <td style="padding:5px;">
                            <button id="seocostm-bulk-intent-btn-main" class="button button-secondary button-small" onclick="seocostmRunBulkIntentAnalysis(this)" style="width:100%; display:flex; justify-content:center; align-items:center; gap:2px; font-size:10px;" title="<?php esc_attr_e('Run Bulk Intent Analysis', 'seo-content-strategy-manager'); ?>">
                                <span class="dashicons dashicons-update" style="font-size:14px;"></span> 
                                <?php esc_html_e('Bulk Intent', 'seo-content-strategy-manager'); ?>
                            </button>
                            <span id="seocostm-bulk-intent-status" style="display:none; display:block; margin-top:2px; font-weight:bold; color:#2271b1; font-size:9px;"></span>
                        </td>
                    </tr>

                    <!-- Main Headers -->
                    <tr>
                        <th><?php esc_html_e('Focus Keyword', 'seo-content-strategy-manager'); ?></th>
                        <th class="seocostm-col-article"><?php esc_html_e('Article', 'seo-content-strategy-manager'); ?></th>
                        <th><?php esc_html_e('Images', 'seo-content-strategy-manager'); ?></th>
                        <th><?php esc_html_e('Words', 'seo-content-strategy-manager'); ?></th>
                        <th><?php esc_html_e('Density', 'seo-content-strategy-manager'); ?></th>
                        <th><?php esc_html_e('Intent', 'seo-content-strategy-manager'); ?></th>
                        <th><?php esc_html_e('Structure', 'seo-content-strategy-manager'); ?></th>
                        <th><?php esc_html_e('Links', 'seo-content-strategy-manager'); ?> (<span class="dashicons dashicons-admin-links" title="<?php esc_attr_e('Internal', 'seo-content-strategy-manager'); ?>"></span> | <span class="dashicons dashicons-admin-site" title="<?php esc_attr_e('External', 'seo-content-strategy-manager'); ?>"></span>)</th>
                        <th><?php esc_html_e('Action', 'seo-content-strategy-manager'); ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php 
                global $wpdb;
                $kw_table = esc_sql($wpdb->prefix . "seocostm_keywords");

                while ($query->have_posts()): $query->the_post(); 
                    $pid = get_the_ID();
                    $kws = SEOCOSTM_Analyzer::get_post_focus_keywords($pid);
                    
                    if (empty($kws)) continue; 

                    $content = get_the_content();
                    
                    // Attempt to get cached metrics first
                    $words = get_post_meta($pid, '_seocostm_word_count', true);
                    $images = get_post_meta($pid, '_seocostm_image_count', true);
                    $int_links = get_post_meta($pid, '_seocostm_link_internal', true);
                    $ext_links = get_post_meta($pid, '_seocostm_link_external', true);
                    
                    // If any metric is missing, calculate and save ALL of them
                    if ($words === '' || $images === '' || $int_links === '' || $ext_links === '') {
                        SEOCOSTM_Analyzer::update_post_metrics($pid);
                        $words = get_post_meta($pid, '_seocostm_word_count', true);
                        $images = get_post_meta($pid, '_seocostm_image_count', true);
                        $int_links = get_post_meta($pid, '_seocostm_link_internal', true);
                        $ext_links = get_post_meta($pid, '_seocostm_link_external', true);
                    }

                    $analysis = [
                        'words' => $words ?: 0,
                        'images' => $images ?: 0,
                        'links' => ['internal' => $int_links ?: 0, 'external' => $ext_links ?: 0]
                    ];


                        // Prepare Keyword Data
                        $keywords_html = [];
                        $densities_html = [];
                        $intents_html = [];
                        $actions_html = []; // We might need separate check intent buttons?
                        
                        foreach($kws as $kw):
                            $freq = SEOCOSTM_Analyzer::get_keyword_frequency($content, $kw);
                            $score = SEOCOSTM_Analyzer::get_keyword_score($freq, $analysis['words']);
                            
                            // Cache intent lookup
                            $cache_key = 'seocostm_intent_' . md5($kw);
                            $db_intent = wp_cache_get($cache_key, 'seocostm_intents');
                            if (false === $db_intent) {
                                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                                $db_intent = $wpdb->get_var($wpdb->prepare("SELECT intent FROM $kw_table WHERE keyword = %s", $kw));
                                wp_cache_set($cache_key, $db_intent, 'seocostm_intents', HOUR_IN_SECONDS);
                            }
                            $intent = $db_intent ?: '---';
                            
                            // Keyword Cell HTML
                            $keywords_html[] = '<strong>' . esc_html($kw) . '</strong>';
                            
                            // Density Cell HTML
                            $densities_html[] = '<div style="display:flex; align-items:center; gap:6px; margin-bottom:4px;" title="' . esc_attr($kw) . '">
                                <strong>' . $freq . '</strong>
                                <span class="seocostm-score-badge seocostm-score-' . $score['class'] . '" title="' . esc_attr($score['tip'] ?? '') . '">' . $score['score'] . '</span>
                            </div>';
                            
                            // Intent Cell HTML
                            $intents_html[] = '<div style="margin-bottom:4px;">' . esc_html($intent) . '</div>';

                            // Action Buttons (Intent Check per KW) - small icon only maybe? or keep it clean
                            // Let's us just one button that asks user which one? No, complicated.
                            // Let's just list buttons vertically if many.
                             $actions_html[] = '<button class="button button-secondary button-small seocostm-intent-btn" data-keyword="' . esc_attr($kw) . '" style="margin-bottom:2px; font-size:10px; padding:0 4px; height:22px;">' . esc_html__('Check Intent', 'seo-content-strategy-manager') . ' ' . esc_html(mb_strimwidth($kw, 0, 10, '..')) . '</button>';

                        endforeach;
                    ?>
                    <tr>
                        <td>
                            <?php echo wp_kses_post(implode('<hr style="margin:5px 0; border:0; border-top:1px dashed #ddd;">', $keywords_html)); ?>
                        </td>
                        <td class="seocostm-col-article">
                            <a href="<?php the_permalink(); ?>" target="_blank"><strong><?php the_title(); ?></strong></a>
                            <br><span style="color:#666; font-size:11px;"><?php echo esc_html(get_post_type()); ?></span>
                        </td>
                        <td>
                            <?php 
                                $img_score = SEOCOSTM_Analyzer::get_image_score($analysis['images'], $analysis['words']);
                                echo esc_html($analysis['images']); 
                                if ($img_score['class'] !== 'neutral') {
                                    echo ' <span class="seocostm-score-badge seocostm-score-' . esc_attr($img_score['class']) . '" title="' . esc_attr($img_score['tip']) . '">' . esc_html($img_score['label']) . '</span>';
                                }
                            ?>
                        </td>
                        <td><?php echo esc_html($analysis['words']); ?></td>
                        <td>
                            <?php echo wp_kses_post(implode('', $densities_html)); ?>
                        </td>
                        <td>
                             <?php echo wp_kses_post(implode('<hr style="margin:5px 0; border:0; border-top:1px dashed #ddd;">', $intents_html)); ?>
                        </td>
                        <td class="seocostm-structure-cell">
                            <?php 
                                $is_pillar = get_post_meta($pid, '_seocostm_is_pillar', true);
                                $parent_id = get_post_meta($pid, '_seocostm_pillar_parent', true);
                            ?>
                            <div style="margin-bottom:5px;">
                                <label style="cursor:pointer; font-size:11px; display:inline-flex; align-items:center;">
                                    <input type="checkbox" class="seocostm-pillar-checkbox" data-id="<?php echo esc_attr($pid); ?>" <?php checked($is_pillar, 'yes'); ?> onchange="seocostmTogglePillar(this)">
                                    <span style="margin-left:4px;">🏁 <?php esc_html_e('Pillar Page', 'seo-content-strategy-manager'); ?></span>
                                </label>
                            </div>
                            <?php if($is_pillar !== 'yes'): ?>
                                <select class="seocostm-parent-select" data-id="<?php echo esc_attr($pid); ?>" onchange="seocostmSetClusterParent(this)" style="max-width:120px; font-size:11px; height:24px; min-height:0;">
                                    <option value="0"><?php esc_html_e('-- Parent Poll --', 'seo-content-strategy-manager'); ?></option>
                                    <?php foreach($pillars_posts as $pp): 
                                        if($pp->ID == $pid) continue;
                                    ?>
                                        <option value="<?php echo esc_attr($pp->ID); ?>" <?php selected($parent_id, $pp->ID); ?>>
                                            <?php echo esc_html(mb_strimwidth($pp->post_title, 0, 20, '...')); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php
                                $int_score = SEOCOSTM_Analyzer::get_link_score($analysis['links']['internal'], 'internal');
                                $ext_score = SEOCOSTM_Analyzer::get_link_score($analysis['links']['external'], 'external');
                            ?>
                            <div style="display:flex; align-items:center; gap:10px;">
                                <div style="display:flex; flex-direction:column; align-items:center; gap:2px;" title="<?php esc_attr_e('Internal Links', 'seo-content-strategy-manager'); ?>">
                                    <span class="dashicons dashicons-admin-links" style="color:#646970; font-size:18px;"></span>
                                    <span class="seocostm-score-badge seocostm-score-<?php echo esc_attr($int_score['class']); ?>" title="<?php echo esc_attr($int_score['tip']); ?>"><?php echo esc_html($analysis['links']['internal']); ?></span>
                                </div> 
                                <div style="height:25px; border-left:1px solid #ddd;"></div>
                                <div style="display:flex; flex-direction:column; align-items:center; gap:2px;" title="<?php esc_attr_e('External Links', 'seo-content-strategy-manager'); ?>">
                                    <span class="dashicons dashicons-admin-site" style="color:#646970; font-size:18px;"></span>
                                    <span class="seocostm-score-badge seocostm-score-<?php echo esc_attr($ext_score['class']); ?>" title="<?php echo esc_attr($ext_score['tip']); ?>"><?php echo esc_html($analysis['links']['external']); ?></span>
                                </div>
                            </div>
                        </td>
                        <td>
                            <div style="display:flex; flex-direction:column; gap:4px;">
                                <button class="button button-small seocostm-quick-audit-btn" data-id="<?php echo esc_attr($pid); ?>" title="<?php esc_attr_e('Run Technical Audit', 'seo-content-strategy-manager'); ?>"><span class="dashicons dashicons-performance"></span> <?php esc_html_e('Audit', 'seo-content-strategy-manager'); ?></button>
                                <?php echo wp_kses_post(implode('', $actions_html)); ?>
                                <a href="<?php echo esc_url(get_edit_post_link($pid)); ?>" class="button button-small"><?php esc_html_e('Edit', 'seo-content-strategy-manager'); ?></a>
                            </div>
                        </td>
                    </tr>
                <?php endwhile; wp_reset_postdata(); ?>
                </tbody>
            </table>
            </div>
        <?php else: ?>
            <p style="padding:10px;"><?php esc_html_e('No matching focus keywords found.', 'seo-content-strategy-manager'); ?></p>
        <?php endif;
    }

    private function render_cannibalization_view($data) {
        $canni = $data['cannibalization'];
        ?>
        <div class="wrap">
            <h1><span class="dashicons dashicons-warning"></span> <?php esc_html_e('Keyword Cannibalization (Critical)', 'seo-content-strategy-manager'); ?></h1>
            <a href="<?php echo esc_url(admin_url('admin.php?page=seo-content-strategy-manager')); ?>" class="button"><?php esc_html_e('&larr; Back', 'seo-content-strategy-manager'); ?></a>
            
            <?php if(empty($canni)): ?><p class="notice notice-success" style="margin-top:20px;"><?php esc_html_e('Clean! No duplicates found.', 'seo-content-strategy-manager'); ?></p><?php else: ?>
                <div class="seocostm-table-responsive" style="margin-top:20px;">
                    <table class="wp-list-table widefat fixed striped">
                <?php foreach($canni as $kw => $ids): ?>
                    <tr>
                        <td><strong><?php echo esc_html($kw); ?></strong></td>
                        <td>
                            <?php foreach($ids as $id): ?>
                                <a href="<?php echo esc_url(get_permalink($id)); ?>"><?php echo esc_html(get_the_title($id)); ?></a><br>
                            <?php endforeach; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </table>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }

    private function render_clusters_view($data) {
        $clusters = $data['clusters'];
        ?>
        <div class="wrap">
            <h1><span class="dashicons dashicons-networking"></span> <?php esc_html_e('Content Hub & Spoke Structure', 'seo-content-strategy-manager'); ?></h1>
            <a href="<?php echo esc_url(admin_url('admin.php?page=seo-content-strategy-manager')); ?>" class="button"><?php esc_html_e('&larr; Back', 'seo-content-strategy-manager'); ?></a>
            
            <?php if(empty($clusters)): ?><p style="margin-top:20px;"><?php esc_html_e('No clear clusters found.', 'seo-content-strategy-manager'); ?></p><?php else: ?>
                <div style="margin-top:20px;">
                <?php foreach($clusters as $name => $c): 
                    $health_score = $c['health_score'] ?? 0;
                    $total_words = $c['total_words'] ?? 0;
                    $score_color = ($health_score > 70) ? '#00a32a' : (($health_score > 40) ? '#dba617' : '#d63638');
                ?>
                    <div class="seocostm-pillar-card">
                        <div class="seocostm-card-header" style="display:flex; justify-content:space-between; align-items:center;">
                            <h3><span class="dashicons dashicons-networking"></span> <?php echo esc_html($name); ?></h3>
                            <div style="display:flex; gap:15px; align-items:center;">
                                <div title="<?php esc_attr_e('Total Content Depth (Words)', 'seo-content-strategy-manager'); ?>">
                                    <span class="dashicons dashicons-editor-justify" style="color:#666;"></span> <strong><?php echo number_format($total_words); ?></strong>
                                </div>
                                <div style="display:flex; align-items:center; gap:5px; background:<?php echo esc_attr($score_color); ?>; color:#fff; padding:2px 8px; border-radius:12px; font-weight:bold; font-size:12px;" title="<?php esc_attr_e('Cluster Health Score', 'seo-content-strategy-manager'); ?>">
                                    <span class="dashicons dashicons-heart" style="font-size:14px; width:14px; height:14px; margin-top:3px;"></span> <?php echo esc_html($health_score); ?>/100
                                </div>
                            </div>
                        </div>
                        
                        <!-- Pillar Section -->
                        <div class="seocostm-pillar-highlight">
                            <div class="seocostm-pillar-icon"><span class="dashicons dashicons-awards"></span></div>
                            <div class="seocostm-pillar-details">
                                <h4><?php esc_html_e('Recommended Pillar Page', 'seo-content-strategy-manager'); ?></h4>
                                <?php if($c['pillar_suggestion']['post_id']): ?>
                                    <a href="<?php echo esc_url(get_edit_post_link($c['pillar_suggestion']['post_id'])); ?>" style="font-size:16px; font-weight:700;">
                                        <?php echo esc_html(get_the_title($c['pillar_suggestion']['post_id'])); ?>
                                    </a>
                                    <div class="seocostm-pillar-meta">
                                        <strong><?php esc_html_e('Why?', 'seo-content-strategy-manager'); ?></strong> <?php echo esc_html($c['pillar_suggestion']['reason']); ?>
                                    </div>
                                <?php else: ?> 
                                    <span><?php esc_html_e('No dominant pillar found.', 'seo-content-strategy-manager'); ?></span> 
                                <?php endif; ?>
                                
                                <div class="seocostm-info-box">
                                     <span class="dashicons dashicons-info"></span>
                                     <div>
                                        <strong><?php esc_html_e('Tip:', 'seo-content-strategy-manager'); ?></strong> 
                                        <?php esc_html_e('Ensure your Pillar Page links to ALL spokes below (Table of Contents), and every Spoke links back to the Pillar.', 'seo-content-strategy-manager'); ?>
                                     </div>
                                </div>
                            </div>
                        </div>

                        <!-- Spokes List -->
                        <div class="seocostm-table-responsive">
                            <table class="wp-list-table widefat fixed striped seocostm-spokes-table">
                            <thead>
                                <tr>
                                    <th><?php esc_html_e('Spoke Article', 'seo-content-strategy-manager'); ?></th>
                                    <th><?php esc_html_e('Link Up (To Pillar)', 'seo-content-strategy-manager'); ?></th>
                                    <th><?php esc_html_e('Link Down (From Pillar)', 'seo-content-strategy-manager'); ?></th>
                                    <th><?php esc_html_e('Sibling Opportunities', 'seo-content-strategy-manager'); ?></th>
                                    <th><?php esc_html_e('Action', 'seo-content-strategy-manager'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach($c['posts'] as $pid): 
                                $is_pillar = ($pid == $c['pillar_suggestion']['post_id']);
                                $posts_data = $c['posts_data'][$pid] ?? [];
                                $link_status_up = $posts_data['links_to_pillar'] ?? false;
                                $link_status_down = $posts_data['pillar_links_to_me'] ?? false;
                                $siblings = $posts_data['sibling_opportunities'] ?? [];
                            ?>
                                <tr class="<?php echo $is_pillar ? 'seocostm-is-pillar-row' : ''; ?>">
                                    <td>
                                        <?php if($is_pillar): ?> <span class="dashicons dashicons-awards" style="color:#dba617;"></span> <?php endif; ?>
                                        <a href="<?php echo esc_url(get_permalink($pid)); ?>" target="_blank" style="font-weight:500;"><?php echo esc_html(get_the_title($pid)); ?></a>
                                    </td>
                                    
                                    <!-- Link UP check -->
                                    <td>
                                        <?php if($is_pillar): ?>
                                            <span class="seocostm-status-pill" style="background:#f0f0f1;color:#646970;"><?php esc_html_e('Main Pillar', 'seo-content-strategy-manager'); ?></span>
                                        <?php elseif($link_status_up === true): ?>
                                            <span class="seocostm-status-pill status-linked"><span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e('Linked', 'seo-content-strategy-manager'); ?></span>
                                        <?php else: 
                                            // Check for opportunity
                                            $opp_count = $posts_data['link_opportunity'] ?? 0;
                                            if ($opp_count > 0):
                                        ?>
                                            <span class="seocostm-status-pill" style="background:#fff8e5; color:#dba617; border:1px solid #dba617; display:block; margin-bottom:5px;">
                                                <span class="dashicons dashicons-lightbulb"></span> <?php 
                                                /* translators: %d: Count of pillar mentions */
                                                printf(esc_html__('Mentions Pillar: %d', 'seo-content-strategy-manager'), (int)$opp_count); ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="seocostm-status-pill status-not-linked"><span class="dashicons dashicons-warning"></span> <?php esc_html_e('Missing Link', 'seo-content-strategy-manager'); ?></span>
                                        <?php endif; endif; ?>
                                    </td>

                                    <!-- Link DOWN check -->
                                    <td>
                                        <?php if($is_pillar): ?>
                                            <span class="seocostm-status-pill" style="background:#f0f0f1;color:#646970;">---</span>
                                        <?php elseif($link_status_down === true): ?>
                                            <span class="seocostm-status-pill status-linked"><span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e('Pillar links here', 'seo-content-strategy-manager'); ?></span>
                                        <?php else: ?>
                                            <span class="seocostm-status-pill status-not-linked"><span class="dashicons dashicons-warning"></span> <?php esc_html_e('Orphaned in Pillar', 'seo-content-strategy-manager'); ?></span>
                                        <?php endif; ?>
                                    </td>

                                    <!-- Sibling Opportunities -->
                                    <td>
                                        <?php if(!empty($siblings)): ?>
                                            <?php foreach($siblings as $sib): 
                                                $sib_title = get_the_title($sib['target_id']);
                                            ?>
                                                <div style="font-size:11px; margin-bottom:4px; border-bottom:1px dashed #eee; padding-bottom:2px;">
                                                    <span class="dashicons dashicons-randomize" style="font-size:12px; height:12px; color:#2271b1;"></span> 
                                                    <?php echo esc_html__('Link to:', 'seo-content-strategy-manager'); ?> 
                                                    <a href="<?php echo esc_url(get_edit_post_link($pid)); ?>" target="_blank" title="<?php 
                                                    /* translators: %s: Term found in content */
                                                    printf(esc_attr__('Mention found: %s', 'seo-content-strategy-manager'), esc_attr($sib['term'])); ?>">
                                                        <?php echo esc_html(mb_strimwidth($sib_title, 0, 15, '..')); ?>
                                                    </a>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <span style="color:#ccc;">-</span>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <a href="<?php echo esc_url(get_edit_post_link($pid)); ?>" class="button button-small"><?php esc_html_e('Edit', 'seo-content-strategy-manager'); ?></a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                            </table>
                        </div>
                    </div>
                <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }

    private function render_missing_kws_view($ids) {
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Content Missing Focus Keywords', 'seo-content-strategy-manager'); ?></h1>
            <a href="<?php echo esc_url(admin_url('admin.php?page=seo-content-strategy-manager')); ?>" class="button"><?php esc_html_e('&larr; Back', 'seo-content-strategy-manager'); ?></a>
            <div class="seocostm-table-responsive">
                <table class="wp-list-table widefat fixed striped">
                <?php if(empty($ids)): ?><tr><td><?php esc_html_e('Excellent! No missing keywords found.', 'seo-content-strategy-manager'); ?></td></tr><?php else: ?>
                <thead>
                    <tr>
                         <th><?php esc_html_e('Article', 'seo-content-strategy-manager'); ?></th>
                         <th><?php esc_html_e('Date', 'seo-content-strategy-manager'); ?></th>
                         <th><?php esc_html_e('Action', 'seo-content-strategy-manager'); ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach($ids as $id): 
                    // Verify LIVE if it still has missing keyword (Cache backup)
                    $kws = SEOCOSTM_Analyzer::get_post_focus_keywords($id);
                    if (!empty($kws)) continue; // Skip if user just fixed it
                ?>
                    <tr>
                        <td>
                            <a href="<?php echo esc_url(get_permalink($id)); ?>" target="_blank" style="font-weight:600;">
                                <?php echo esc_html(get_the_title($id)); ?>
                            </a>
                        </td>
                        <td><?php echo esc_html(get_the_date('', $id)); ?></td>
                        <td>
                            <a href="<?php echo esc_url(get_edit_post_link($id)); ?>" class="button button-primary"><?php esc_html_e('Edit', 'seo-content-strategy-manager'); ?></a>
                            <a href="<?php echo esc_url(get_permalink($id)); ?>" class="button button-secondary" target="_blank"><?php esc_html_e('View', 'seo-content-strategy-manager'); ?></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <?php endif; ?>
            </table>
            </div>
        </div>
        <?php
    }

    private function render_entity_score_view() {
        $entities = SEOCOSTM_Analyzer::get_all_entities();
        $res = SEOCOSTM_Analyzer::analyze_entities_score($entities);
        
        // Merge all entities even those with 0 score
        $final_list = [];
        $max_count = 0;
        
        foreach($entities as $e) {
            $name_lower = mb_strtolower(trim($e['entity_name']));
            $score_data = $res['scores'][$name_lower] ?? ['count' => 0];
            $count = $score_data['count'];
            if ($count > $max_count) $max_count = $count;
            
            $final_list[] = [
                'name' => $e['entity_name'],
                'group' => $e['entity_group'],
                'count' => $count
            ];
        }

        // Sort by Count DESC
        usort($final_list, function($a, $b) {
            return $b['count'] <=> $a['count'];
        });

        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Entities Score Analysis', 'seo-content-strategy-manager'); ?></h1>
            <a href="<?php echo esc_url(admin_url('admin.php?page=seo-content-strategy-manager')); ?>" class="button"><?php esc_html_e('&larr; Back', 'seo-content-strategy-manager'); ?></a>
            <p><?php esc_html_e('Analyzing latest 500 posts for performance safety.', 'seo-content-strategy-manager'); ?></p>
            <div class="seocostm-table-responsive">
                <table class="wp-list-table widefat fixed striped">
                <thead><tr><th><?php esc_html_e('Entity', 'seo-content-strategy-manager'); ?></th><th><?php esc_html_e('Count', 'seo-content-strategy-manager'); ?></th><th><?php esc_html_e('Density Bar', 'seo-content-strategy-manager'); ?></th></tr></thead>
                <tbody>
                <?php foreach($final_list as $item): 
                    $width_pct = ($max_count > 0) ? ($item['count'] / $max_count) * 100 : 0;
                    $color = ($item['count'] == 0) ? '#d63638' : '#2271b1';
                ?>
                    <tr>
                        <td><strong><?php echo esc_html($item['name']); ?></strong> <span style="color:#888;">(<?php echo esc_html($item['group']); ?>)</span></td>
                        <td><?php echo esc_html($item['count']); ?></td>
                        <td>
                            <div style="background:#f0f0f1; width:100%; height:10px; border-radius:5px; overflow:hidden; max-width:300px;">
                                <div style="background:<?php echo esc_attr($color); ?>; height:100%; width:<?php echo esc_attr($width_pct); ?>%;"></div>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </div>
        <?php
    }
    private function render_unknown_intent_view() {
        $results = SEOCOSTM_Analyzer::get_all_unknown_intent_keywords();
        
        // Pagination logic
        $per_page = 50;
        $total_items = count($results);
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $paged = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
        $total_pages = ceil($total_items / $per_page);
        $offset = ($paged - 1) * $per_page;
        
        $paged_results = array_slice($results, $offset, $per_page);
        
        // Remove unused pagination vars to clean memory
        // unset($results);
        
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Keywords with Unknown Intent', 'seo-content-strategy-manager'); ?></h1>
            <a href="<?php echo esc_url(admin_url('admin.php?page=seo-content-strategy-manager')); ?>" class="button"><?php esc_html_e('&larr; Back', 'seo-content-strategy-manager'); ?></a>
            
            <?php if(empty($results)): ?>
                <div class="notice notice-success inline" style="margin-top:20px;">
                    <p><?php esc_html_e('Great! All keywords have defined intent.', 'seo-content-strategy-manager'); ?></p>
                </div>
            <?php else: ?>
                <div style="margin: 20px 0;">
                    <button id="seocostm-bulk-intent-btn" class="button button-primary button-large" onclick="seocostmRunBulkIntentAnalysis(this)">
                        <span class="dashicons dashicons-update" style="line-height:1.5;"></span> 
                        <?php esc_html_e('Bulk Intent Analysis (Auto)', 'seo-content-strategy-manager'); ?>
                    </button>
                    <span id="seocostm-bulk-intent-status" style="margin-right:10px; font-weight:bold; color:#2271b1; display:none;"></span>
                </div>

                <div class="tablenav top">
                    <div class="tablenav-pages">
                        <?php
                        echo wp_kses_post(paginate_links([
                            'base' => add_query_arg('paged', '%#%'),
                            'format' => '',
                            'prev_text' => __('&laquo;', 'seo-content-strategy-manager'),
                            'next_text' => __('&raquo;', 'seo-content-strategy-manager'),
                            'total' => $total_pages,
                            'current' => $paged
                        ]));
                        ?>
                    </div>
                </div>

                <div class="seocostm-table-responsive">
                    <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Keyword', 'seo-content-strategy-manager'); ?></th>
                            <th style="width:200px;"><?php esc_html_e('Action', 'seo-content-strategy-manager'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($paged_results as $row): ?>
                            <tr>
                                <td><strong><?php echo esc_html($row->keyword); ?></strong></td>
                                <td>
                                    <button class="button button-secondary seocostm-intent-btn" onclick="seocostmCheckIntentInTask('<?php echo esc_js($row->keyword); ?>', this)">
                                        <?php esc_html_e('Analyze Intent', 'seo-content-strategy-manager'); ?>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }
    private function render_improvements_view() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $type = isset($_GET['type']) ? sanitize_text_field(wp_unslash($_GET['type'])) : 'decay';
        $results = SEOCOSTM_Analyzer::get_improvement_candidates($type);
        
        $titles = [
            'links' => __('Weak Internal Linking Candidates', 'seo-content-strategy-manager'),
            'content' => __('Text Heavy Content Candidates', 'seo-content-strategy-manager'),
            'density' => __('Keyword Inconsistency Candidates', 'seo-content-strategy-manager'),
            'decay' => __('Content Decay Candidates (Update Needed)', 'seo-content-strategy-manager'),
            'orphaned' => __('Orphaned Content Candidates (Zero Inbound Links)', 'seo-content-strategy-manager'),
            'smart_links' => __('Smart Link Opportunities (Mentioning Pillars)', 'seo-content-strategy-manager')
        ];
        $page_title = $titles[$type] ?? __('Improvements', 'seo-content-strategy-manager');

        // Pagination
        $per_page = 20;
        $total_items = count($results);
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $paged = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
        $total_pages = ceil($total_items / $per_page);
        $offset = ($paged - 1) * $per_page;
        $paged_results = array_slice($results, $offset, $per_page);

        ?>
        <div class="wrap">
            <h1><?php echo esc_html($page_title); ?></h1>
            <a href="<?php echo esc_url(admin_url('admin.php?page=seo-content-strategy-manager')); ?>" class="button"><?php esc_html_e('&larr; Back', 'seo-content-strategy-manager'); ?></a>
            
            <?php if(empty($results)): ?>
                <div class="notice notice-success inline" style="margin-top:20px;">
                    <p><?php esc_html_e('No issues found for this category!', 'seo-content-strategy-manager'); ?></p>
                </div>
            <?php else: ?>
                <div class="tablenav top">
                    <div class="tablenav-pages">
                        <?php
                        echo wp_kses_post(paginate_links([
                            'base' => add_query_arg('paged', '%#%'),
                            'format' => '',
                            'prev_text' => __('&laquo;', 'seo-content-strategy-manager'),
                            'next_text' => __('&raquo;', 'seo-content-strategy-manager'),
                            'total' => $total_pages,
                            'current' => $paged
                        ]));
                        ?>
                    </div>
                </div>

                <div class="seocostm-table-responsive">
                    <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Article', 'seo-content-strategy-manager'); ?></th>
                            <th><?php esc_html_e('Issue Details', 'seo-content-strategy-manager'); ?></th>
                            <th style="width:200px;"><?php esc_html_e('Action', 'seo-content-strategy-manager'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($paged_results as $row): ?>
                            <tr>
                                <td>
                                    <a href="<?php echo esc_url(get_permalink($row->ID)); ?>" target="_blank" style="font-weight:600;">
                                        <?php echo esc_html($row->post_title); ?>
                                    </a>
                                </td>
                                <td><?php echo esc_html($row->problem); ?></td>
                                <td>
                                    <a href="<?php echo esc_url(get_edit_post_link($row->ID)); ?>" class="button button-primary" target="_blank"><?php esc_html_e('Edit Post', 'seo-content-strategy-manager'); ?></a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }


    private function render_smart_links_view() {
        ?>
        <div class="wrap">
            <h1><span class="dashicons dashicons-admin-links"></span> <?php esc_html_e('Smart Link Suggestions', 'seo-content-strategy-manager'); ?></h1>
            <a href="<?php echo esc_url(admin_url('admin.php?page=seo-content-strategy-manager')); ?>" class="button"><?php esc_html_e('&larr; Back', 'seo-content-strategy-manager'); ?></a>
            
            <p><?php esc_html_e('We are scanning your content for unlinked mentions of your Focus Keywords. This helps you build a strong internal linking structure automatically.', 'seo-content-strategy-manager'); ?></p>
            
            <div id="seocostm-smart-links-container" style="background:#fff; padding:20px; border:1px solid #ccd0d4; margin-top:20px;">
                    <p style="font-size:16px; font-weight:bold; margin-top:15px;"><?php esc_html_e('Scanning content for opportunities...', 'seo-content-strategy-manager'); ?></p>
                    <p><?php esc_html_e('This might take a few seconds.', 'seo-content-strategy-manager'); ?></p>
                </div>
                <div id="seocostm-smart-links-results" style="display:none;">
                    <div style="margin-bottom:20px; text-align:right;">
                        <button id="seocostm-bulk-link-btn" class="button button-primary" onclick="seocostmRunBulkSmartLinking(this)">
                            <span class="dashicons dashicons-admin-links" style="line-height:1.3;"></span>
                            <?php esc_html_e('Auto-Connect All High Confidence Links', 'seo-content-strategy-manager'); ?>
                        </button> 
                        <span id="seocostm-bulk-link-status" style="margin-right:10px; font-weight:bold; color:#2271b1; display:none;"></span>
                    </div>
                    <div id="seocostm-smart-links-grid" class="seocostm-smart-links-grid">
                        <!-- JS populates this -->
                    </div>
                </div>
                <div id="seocostm-smart-links-empty" style="display:none; text-align:center; padding:40px;">
                    <span class="dashicons dashicons-yes-alt" style="font-size:50px; color:#46b450;"></span>
                    <p style="font-size:16px; margin-top:15px;"><?php esc_html_e('No obvious unlinked mentions found!', 'seo-content-strategy-manager'); ?></p>
                </div>
        </div>
        <?php
    }

    private function render_heatmap_view() {
        $data = SEOCOSTM_Analyzer::get_keyword_gap_heatmap();
        ?>
        <div class="wrap">
            <h1><span class="dashicons dashicons-grid-view"></span> <?php esc_html_e('Content Strategy Heatmap', 'seo-content-strategy-manager'); ?></h1>
            <a href="<?php echo esc_url(admin_url('admin.php?page=seo-content-strategy-manager')); ?>" class="button"><?php esc_html_e('&larr; Back', 'seo-content-strategy-manager'); ?></a>
            
            <p><?php esc_html_e('Identify gaps in your content strategy. The darker the cell, the more content you have. Empty spots represent opportunities.', 'seo-content-strategy-manager'); ?></p>
            
            <div class="seocostm-card-container" style="background:#fff; padding:15px; border:1px solid #ccd0d4; margin-top:20px; border-radius:8px;">
                <?php if(empty($data['categories'])): ?>
                    <p><?php esc_html_e('Not enough data to generate heatmap. Make sure you have categories and focus keywords assigned.', 'seo-content-strategy-manager'); ?></p>
                <?php else: ?>
                    <div class="seocostm-table-responsive" style="border:none; box-shadow:none; margin:0;">
                        <table class="seocostm-heatmap-table">
                            <thead>
                                <tr>
                                    <th style="text-align:left; min-width:150px;"><?php esc_html_e('Category / Intent', 'seo-content-strategy-manager'); ?></th>
                                    <?php foreach($data['intents'] as $intent): ?>
                                        <th><?php echo esc_html($intent); ?></th>
                                    <?php endforeach; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($data['categories'] as $cat): ?>
                                    <tr>
                                        <td class="seocostm-heatmap-cat-label"><strong><?php echo esc_html($cat); ?></strong></td>
                                        <?php foreach($data['intents'] as $intent): 
                                            $count = $data['matrix'][$cat][$intent] ?? 0;
                                            // Simple heat coloring logic
                                            $alpha = 0;
                                            if($count > 0) $alpha = 0.1;
                                            if($count > 2) $alpha = 0.3;
                                            if($count > 5) $alpha = 0.5;
                                            if($count > 10) $alpha = 0.8;
                                            
                                            $bg = "rgba(34, 113, 177, $alpha)";
                                            $color = ($alpha > 0.5) ? '#fff' : '#1d2327';
                                        ?>
                                            <td style="background:<?php echo esc_attr($bg); ?>; color:<?php echo esc_attr($color); ?>;" title="<?php echo esc_attr("$cat - $intent: $count articles"); ?>">
                                                <?php echo ($count > 0) ? esc_html($count) : '<span style="color:#eee;">-</span>'; ?>
                                            </td>
                                        <?php endforeach; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <div style="margin-top:20px; font-size:12px; color:#666;">
                        <strong>Legend:</strong> 
                        <span style="display:inline-block; width:12px; height:12px; background:rgba(34, 113, 177, 0.1); vertical-align:middle; margin-left:10px;"></span> 1-2
                        <span style="display:inline-block; width:12px; height:12px; background:rgba(34, 113, 177, 0.3); vertical-align:middle; margin-left:5px;"></span> 3-5
                        <span style="display:inline-block; width:12px; height:12px; background:rgba(34, 113, 177, 0.5); vertical-align:middle; margin-left:5px;"></span> 6-10
                        <span style="display:inline-block; width:12px; height:12px; background:rgba(34, 113, 177, 0.8); vertical-align:middle; margin-left:5px;"></span> 10+
                    </div>
                <?php endif; ?>
            </div>
        </div>
        
        <?php
    }

    private function render_visual_graph_view() {
        $graph_data = SEOCOSTM_Analyzer::get_link_graph_data();
        
        // --- Calculate Statistics ---
        $total_nodes = count($graph_data['nodes']);
        $total_edges = count($graph_data['edges']);
        $orphans = 0;
        $pillars = 0;
        
        foreach($graph_data['nodes'] as $n) {
            if(isset($n['group'])) {
                if($n['group'] === 'orphan') $orphans++;
                if($n['group'] === 'pillar') $pillars++;
            }
        }
        
        $orphan_rate = $total_nodes > 0 ? round(($orphans / $total_nodes) * 100, 1) : 0;
        $pillar_rate = $total_nodes > 0 ? round(($pillars / $total_nodes) * 100, 1) : 0;
        $avg_links = $total_nodes > 0 ? round($total_edges / $total_nodes, 1) : 0;
        
        // Health Score (Simple algorithm)
        // 100 - orphan_rate - (penalty if avg links < 3)
        $health_score = 100 - $orphan_rate;
        if($avg_links < 3) $health_score -= 10;
        if($health_score < 0) $health_score = 0;
        // -------------------------

        ?>
        <div class="wrap" style="position:relative;">
            <h1><span class="dashicons dashicons-networking"></span> <?php esc_html_e('Visual Link Graph', 'seo-content-strategy-manager'); ?></h1>
            <a href="<?php echo esc_url(admin_url('admin.php?page=seo-content-strategy-manager')); ?>" class="button"><?php esc_html_e('&larr; Back', 'seo-content-strategy-manager'); ?></a>

            <!-- Stats Dashboard Enhanced -->
            <div class="seocostm-graph-stats">
                
                <!-- Health Score Circle -->
                <div class="seocostm-stat-item" style="text-align:center; position:relative;">
                    <svg viewBox="0 0 36 36" style="width:80px; height:80px; transform: rotate(-90deg);">
                        <path d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831" fill="none" stroke="#eee" stroke-width="3" />
                        <path id="health-ring" stroke-dasharray="<?php echo esc_attr($health_score); ?>, 100" d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831" fill="none" stroke="<?php echo ($health_score > 70 ? '#00a32a' : ($health_score > 40 ? '#dba617' : '#d63638')); ?>" stroke-width="3" style="transition: stroke-dasharray 1s ease-out;" />
                    </svg>
                    <div style="position:absolute; top:50%; left:50%; transform:translate(-60%, -50%); text-align:center; width:100%;">
                        <span class="seocostm-counter" data-target="<?php echo esc_attr($health_score); ?>" style="font-size:22px; font-weight:800; color:#1d2327; display:block; line-height:1;">0</span>
                    </div>
                    <div style="font-size:12px; font-weight:700; color:#646970; margin-top:5px; text-transform:uppercase; letter-spacing:0.5px;">Start Health</div>
                </div>

                <div class="seocostm-stat-item">
                    <div style="display:flex; align-items:center; margin-bottom:5px;">
                        <span class="dashicons dashicons-warning" style="color:#d63638; margin-right:5px;"></span>
                        <span style="font-size:12px; color:#646970; font-weight:600;">Orphan Pages</span>
                    </div>
                    <div style="font-size:32px; font-weight:800; color:#d63638; line-height:1.1;">
                        <span class="seocostm-counter" data-target="<?php echo esc_attr($orphans); ?>">0</span>
                        <span style="font-size:14px; font-weight:500; color:#8c8f94; margin-left:5px;">(<?php echo esc_html($orphan_rate); ?>%)</span>
                    </div>
                    <?php if($orphans > 0): ?>
                        <div style="font-size:11px; color:#d63638; background:#fbeaea; padding:2px 6px; border-radius:4px; display:inline-block; margin-top:5px;">Needs Attention</div>
                    <?php endif; ?>
                </div>

                <div class="seocostm-stat-item">
                    <div style="display:flex; align-items:center; margin-bottom:5px;">
                        <span class="dashicons dashicons-star-filled" style="color:#dba617; margin-right:5px;"></span>
                        <span style="font-size:12px; color:#646970; font-weight:600;">Pillar Pages</span>
                    </div>
                    <div style="font-size:32px; font-weight:800; color:#1d2327; line-height:1.1;">
                        <span class="seocostm-counter" data-target="<?php echo esc_attr($pillars); ?>">0</span>
                        <span style="font-size:14px; font-weight:500; color:#8c8f94; margin-left:5px;">(<?php echo esc_html($pillar_rate); ?>%)</span>
                    </div>
                </div>

                <div class="seocostm-stat-item">
                    <div style="display:flex; align-items:center; margin-bottom:5px;">
                        <span class="dashicons dashicons-admin-links" style="color:#2271b1; margin-right:5px;"></span>
                        <span style="font-size:12px; color:#646970; font-weight:600;">Avg Links</span>
                    </div>
                    <div style="font-size:32px; font-weight:800; color:#2271b1; line-height:1.1;">
                        <span class="seocostm-counter-float" data-target="<?php echo esc_attr($avg_links); ?>">0</span>
                    </div>
                </div>

                <div style="text-align:center;">
                    <button class="button button-secondary" onclick="jQuery('#seocostm-graph-help').slideToggle();" style="border-radius:20px; padding:5px 15px; font-weight:600;">
                        <span class="dashicons dashicons-editor-help" style="vertical-align:middle;"></span> Guide
                    </button>
                </div>
            </div>

            <!-- Help / Onboarding Guide -->
            <div id="seocostm-graph-help" style="display:none; background:#fff; border:1px solid #cce5ff; padding:25px; border-radius:12px; margin-bottom:20px; box-shadow:0 4px 10px rgba(0,0,0,0.05);">
                <h3 style="margin-top:0; font-size:18px;">Understanding Your Map</h3>
                <div class="seocostm-help-grid">
                    <div>
                        <p style="font-size:14px; line-height:1.6; color:#50575e;">This visual map represents your site's architecture. A healthy site has interconnected clusters, while a weak site has many isolated islands.</p>
                        <ul style="list-style:none; padding:0; margin-top:15px;">
                            <li style="margin-bottom:10px; display:flex; align-items:center;"><span class="dashicons dashicons-star-filled" style="color:#dba617; margin-right:8px;"></span> <strong>Gold Stars (Pillars):</strong> High-authority pages with many links. These should be your improved core content.</li>
                            <li style="margin-bottom:10px; display:flex; align-items:center;"><span class="dashicons dashicons-warning" style="color:#d63638; margin-right:8px;"></span> <strong>Red Triangles (Orphans):</strong> Isolated pages. Search engines struggle to find and rank these.</li>
                            <li style="margin-bottom:10px; display:flex; align-items:center;"><span class="dashicons dashicons-marker" style="color:#2271b1; margin-right:8px;"></span> <strong>Dots (Posts):</strong> Standard articles. Colors indicate categories.</li>
                        </ul>
                    </div>
                    <div style="background:#f6f7f7; padding:15px; border-radius:8px;">
                        <strong style="display:block; margin-bottom:10px; color:#1d2327;">🚀 Action Plan to Boost Score:</strong>
                        <ol style="margin-left:20px; color:#50575e; font-size:14px;">
                            <li>Select <strong>"Show Orphans Only"</strong> from the filter below.</li>
                            <li>Click any red triangle node to see details.</li>
                            <li>Add internal links from other relevant posts using the <strong>Edit Post</strong> button.</li>
                            <li>Watch your Structure Health Score rise!</li>
                        </ol>
                    </div>
                </div>
            </div>

            <div class="seocostm-graph-toolbar" style="margin-bottom:15px; display:flex; gap:10px; align-items:center; background:#fff; padding:10px 15px; border:1px solid #ccd0d4; border-radius:8px; box-shadow:0 2px 4px rgba(0,0,0,0.02);">
                <strong style="color:#1d2327;">Filter Mode:</strong>
                <select id="seocostm-graph-filter" style="border:1px solid #8c8f94; border-radius:4px; color:#1d2327;">
                    <option value="all">Show All</option>
                    <option value="orphans">Show Orphans Only (Critial)</option>
                    <option value="pillars">Show Pillars Only (Core)</option>
                </select>
                
                <span class="seocostm-separator" style="border-left:1px solid #dcdcde; height:24px; margin:0 15px;"></span>
                
                <strong style="font-size:12px; color:#50575e;">Clusters:</strong>
                <?php if(isset($graph_data['categories']) && is_array($graph_data['categories'])): ?>
                    <?php foreach($graph_data['categories'] as $cat => $color): ?>
                        <span style="display:inline-flex; align-items:center; margin-right:12px; font-size:12px; color:#50575e; font-weight:500;">
                            <span style="width:10px; height:10px; background:<?php echo esc_attr($color); ?>; display:inline-block; border-radius:50%; margin-right:6px; box-shadow:0 0 0 1px rgba(0,0,0,0.1);"></span>
                            <?php echo esc_html($cat); ?>
                        </span>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <div style="position: relative; height: 750px; background:#f0f0f1; border-radius:12px; overflow:hidden; border:1px solid #c3c4c7;">
                <div id="seocostm-network-container" style="width: 100%; height: 100%; background: #fff;"></div>
                
                <!-- Node Details Slide-over Panel -->
                <div id="seocostm-node-panel" style="position:absolute; top:0; right:-450px; width:380px; height:100%; background:#fff; border-left:1px solid #dcdcde; box-shadow:-5px 0 20px rgba(0,0,0,0.05); transition:right 0.35s cubic-bezier(0.25, 1, 0.5, 1); padding:0; overflow-y:auto; z-index:100;">
                   <!-- Content injected via JS -->
                </div>
            </div>
            
            <!-- Script enqueued in init -->

            <!-- Script moved to assets/js/seocostm-graph.js -->

        </div>
        
        <!-- Technical SEO Audit Modal (Hardcoded Structure) -->
        <div id="seocostm-audit-modal" class="seocostm-modal-overlay" style="display:none;">
            <div style="background:#fff;width:500px; max-height: 500px !important; overflow: auto;max-width:90%;border-radius:8px;padding:20px;box-shadow:0 4px 15px rgba(0,0,0,0.2);">
                <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid #eee; padding-bottom:15px; margin-bottom:15px;">
                    <h3 style="margin:0;"><span class="dashicons dashicons-performance"></span> Technical SEO Audit</h3>
                    <button class="button-link" onclick="document.getElementById('seocostm-audit-modal').style.display='none'" style="font-size:20px;cursor:pointer;">&times;</button>
                </div>
                <div id="seocostm-audit-content">
                    <!-- Dynamic Content will be injected here via JS, keeping the wrapper style -->
                    <div style="text-align:center; padding:20px;"><span class="spinner is-active" style="float:none; margin:0 auto; display:block;"></span><p>Auditing post...</p></div>
                </div>
                <div style="text-align:right; margin-top:20px; border-top:1px solid #eee; padding-top:15px;">
                    <button class="button" onclick="document.getElementById('seocostm-audit-modal').style.display='none'">Close</button>
                </div>
            </div>
        </div>
        <?php
    }

    public function render_funnel_view() {
        $data = SEOCOSTM_Analyzer::analyze_funnel();
        ?>
        <div class="wrap seocostm-admin-wrap">
            <h1 class="seocostm-funnel-header">
                <span class="dashicons dashicons-filter"></span> 
                <?php esc_html_e('Marketing Funnel Analysis', 'seo-content-strategy-manager'); ?>
            </h1>
            <a href="<?php echo esc_url(admin_url('admin.php?page=seo-content-strategy-manager')); ?>" class="button button-secondary" style="margin-bottom:15px;">&larr; <?php esc_html_e('Back to Dashboard', 'seo-content-strategy-manager'); ?></a>
            
            <div class="seocostm-funnel-grid">
                <!-- Main Funnel Visual -->
                <div class="seocostm-card seocostm-funnel-main-card">
                    <h2 class="seocostm-card-title"><?php esc_html_e('Funnel Distribution', 'seo-content-strategy-manager'); ?></h2>
                    
                    <div class="seocostm-funnel-visual-wrapper">
                        
                        <?php 
                        $stages = [
                            'TUFO' => ['label' => 'Awareness', 'color' => '#ef4444', 'width' => '100%', 'clip' => 'polygon(0 0, 100% 0, 85% 100%, 15% 100%)'],
                            'MOFO' => ['label' => 'Consideration', 'color' => '#f59e0b', 'width' => '70%', 'clip' => 'polygon(0 0, 100% 0, 80% 100%, 20% 100%)'],
                            'POFO' => ['label' => 'Conversion', 'color' => '#10b981', 'width' => '40%', 'clip' => 'polygon(0 0, 100% 0, 75% 100%, 25% 100%)']
                        ];
                        
                        foreach($stages as $stage_key => $config): 
                            $pct = $data['percentages'][$stage_key];
                            $count = $data['stats'][$stage_key];
                            $kws = array_slice($data['top_keywords'][$stage_key], 0, 3);
                        ?>
                        
                        <div class="seocostm-funnel-row" style="width:100%; display:flex; justify-content:center; position:relative; margin-bottom: 5px;">
                            
                            <!-- Funnel Shape with Embedded Info -->
                            <div id="seocostm-funnel-layer-<?php echo esc_attr($stage_key); ?>" class="seocostm-funnel-layer" onclick="seocostmRenderTable('<?php echo esc_js($stage_key); ?>', '<?php echo esc_js($config['label']); ?>', '<?php echo esc_js($config['color']); ?>')" style="
                                width: <?php echo esc_attr($config['width']); ?>; 
                                height: 110px; 
                                background: <?php echo esc_attr($config['color']); ?>; 
                                clip-path: <?php echo esc_attr($config['clip']); ?>;
                                display:flex; flex-direction:column; justify-content:center; align-items:center;
                                color:#fff; text-align:center; box-shadow:0 4px 6px rgba(0,0,0,0.1);
                                transition: transform 0.3s ease, opacity 0.3s ease;
                                cursor:pointer;
                                padding: 5px 0;
                                opacity: 1;
                            ">
                                <span style="font-size:16px; font-weight:900; line-height:1;"><?php echo esc_html($stage_key); ?></span>
                                <span style="font-size:11px; opacity:0.9; margin-bottom:4px;"><?php echo esc_html($config['label']); ?></span>
                                <span style="font-size:22px; font-weight:800; line-height:1;"><?php echo esc_html($pct); ?>%</span>
                                <span style="font-size:11px; opacity:0.8;"><?php echo esc_html($count); ?> Pages</span>
                            </div>

                            <!-- Right Info (Keywords) -->
                            <!-- Removed per user request -->

                        </div>
                        <?php endforeach; ?>

                    </div>
                    
                    <?php if($data['percentages']['Unknown'] > 0): ?>
                    <div style="text-align:center; margin-top:10px;">
                        <div style="display:inline-block; background:#fbeaea; border:1px solid #d63638; padding:8px 15px; border-radius:20px; font-size:12px; color:#d63638;">
                            <strong><?php echo esc_html($data['percentages']['Unknown']); ?>% Unclassified</strong>
                            <span style="margin: 0 5px;">&bull;</span>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=seo-content-strategy-manager')); ?>" style="color:#d63638; text-decoration:underline;">Fix Now</a>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Detailed Tables (Inside Card) -->
                     <div id="seocostm-funnel-details-container" class="seocostm-detail-card-container">
                        <h3 id="seocostm-detail-title"></h3>
                        <div id="seocostm-detail-content"></div>
                     </div>
                </div>
                
                <!-- Score & Insights -->
                <div class="seocostm-funnel-sidebar">
                    <!-- Score Card -->
                    <div class="seocostm-card seocostm-score-card">
                        <h3><?php esc_html_e('Funnel Health Score', 'seo-content-strategy-manager'); ?></h3>
                        <div class="seocostm-score-visual">
                           <svg viewBox="0 0 36 36" style="width:100px; height:100px; transform:rotate(-90deg);">
                             <path d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831" fill="none" stroke="#eee" stroke-width="3" />
                             <path d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831" fill="none" stroke="<?php echo ($data['score']>70)?'#46b450':(($data['score']>40)?'#dba617':'#d63638'); ?>" stroke-width="3" stroke-dasharray="<?php echo esc_attr($data['score']); ?>, 100" />
                           </svg>
                           <div style="position:absolute; top:50%; left:50%; transform:translate(-50%, -50%); font-size:24px; font-weight:bold; color:#333;"><?php echo esc_html($data['score']); ?></div>
                        </div>
                        
                         <div style="font-weight:bold; margin-bottom:10px; color:#1d2327;"><?php echo esc_html($data['balance_status']); ?></div>
                         <p style="font-size:12px; color:#666; margin:0; line-height:1.4;"><?php esc_html_e('A balanced funnel ensures you capture, nurture, and convert traffic effectively.', 'seo-content-strategy-manager'); ?></p>
                    </div>

                    <!-- Insights -->
                    <div class="seocostm-card seocostm-insights-card">
                        <h3><span class="dashicons dashicons-lightbulb"></span> <?php esc_html_e('Analysis & Insights', 'seo-content-strategy-manager'); ?></h3>
                        <?php if(!empty($data['insights'])): ?>
                            <ul style="list-style:none; padding:0; margin:0;">
                                <?php foreach($data['insights'] as $insight): ?>
                                    <li style="margin-bottom:10px; color:#444; font-size:13px; border-left:3px solid #0073aa; padding-left:10px; line-height:1.4;"><?php echo esc_html($insight); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php else: ?>
                            <p style="color:#46b450; font-weight:bold;"><span class="dashicons dashicons-yes"></span> <?php esc_html_e('Your funnel looks well-balanced! Great job.', 'seo-content-strategy-manager'); ?></p>
                        <?php endif; ?>

                        <div class="seocostm-action-plan">
                            <strong class="seocostm-action-plan-title">
                                <span class="dashicons dashicons-clipboard"></span> <?php esc_html_e('Strategic Action Plan', 'seo-content-strategy-manager'); ?>
                            </strong>
                            
                            <div style="display:flex; flex-direction:column; gap:15px;">
                                <?php 
                                $has_recommendations = false;
                                
                                // TUFO Advice
                                if($data['percentages']['TUFO'] < 40): $has_recommendations = true; ?>
                                    <div style="display:flex; gap:10px; align-items:flex-start;">
                                        <div style="background:#e1f0fa; padding:8px; border-radius:50%; display:flex; align-items:center; justify-content:center;">
                                            <span class="dashicons dashicons-megaphone" style="color:#0073aa; font-size:20px; width:20px; height:20px;"></span>
                                        </div>
                                        <div>
                                            <strong style="color:#0073aa; font-size:13px;"><?php esc_html_e('Boost Awareness (TUFO is Low)', 'seo-content-strategy-manager'); ?></strong>
                                            <p style="margin:5px 0 0; color:#50575e; font-size:13px; line-height:1.5;">
                                                <?php esc_html_e('Your top-of-funnel is weak. Write more "How-to Guides", "Definitions" (e.g., What is X?), and educational content to attract new visitors.', 'seo-content-strategy-manager'); ?>
                                            </p>
                                        </div>
                                    </div>
                                <?php endif; ?>

                                <?php 
                                // MOFO Advice
                                if($data['percentages']['MOFO'] < 25): $has_recommendations = true; ?>
                                    <div style="display:flex; gap:10px; align-items:flex-start;">
                                        <div style="background:#fff8e5; padding:8px; border-radius:50%; display:flex; align-items:center; justify-content:center;">
                                            <span class="dashicons dashicons-randomize" style="color:#dba617; font-size:20px; width:20px; height:20px;"></span>
                                        </div>
                                        <div>
                                            <strong style="color:#dba617; font-size:13px;"><?php esc_html_e('Improve Consideration (MOFO is Low)', 'seo-content-strategy-manager'); ?></strong>
                                            <p style="margin:5px 0 0; color:#50575e; font-size:13px; line-height:1.5;">
                                                <?php esc_html_e('Visitors need help choosing. Create "Comparisons" (A vs B), "Best of" Lists, and detailed Reviews. This bridges the gap between learning and buying.', 'seo-content-strategy-manager'); ?>
                                            </p>
                                        </div>
                                    </div>
                                <?php endif; ?>

                                <?php 
                                // POFO Advice
                                if($data['percentages']['POFO'] < 15): $has_recommendations = true; ?>
                                    <div style="display:flex; gap:10px; align-items:flex-start;">
                                        <div style="background:#e6fffa; padding:8px; border-radius:50%; display:flex; align-items:center; justify-content:center;">
                                            <span class="dashicons dashicons-cart" style="color:#10b981; font-size:20px; width:20px; height:20px;"></span>
                                        </div>
                                        <div>
                                            <strong style="color:#10b981; font-size:13px;"><?php esc_html_e('Drive Conversions (POFO is Low)', 'seo-content-strategy-manager'); ?></strong>
                                            <p style="margin:5px 0 0; color:#50575e; font-size:13px; line-height:1.5;">
                                                <?php esc_html_e('You need more "Money Pages". Create Service Pages, Product Landing Pages, and content with words like "Buy", "Price", "Services", or "Consultation".', 'seo-content-strategy-manager'); ?>
                                            </p>
                                        </div>
                                    </div>
                                <?php endif; ?>

                                <?php if(!$has_recommendations): ?>
                                    <div style="display:flex; gap:10px; align-items:center;">
                                        <span class="dashicons dashicons-awards" style="color:#46b450; font-size:24px;"></span>
                                        <p style="margin:0; color:#46b450; font-weight:600;">
                                            <?php esc_html_e('Excellent work! Your funnel is perfectly focused and balanced. Keep maintaining this ratio.', 'seo-content-strategy-manager'); ?>
                                        </p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
            </div>

            <!-- Detailed Tables (Hidden by default, shown via JS) -->
            <div id="seocostm-funnel-details-container" style="display:none; margin-top:30px; background:#fff; padding:20px; border-radius:8px; border:1px solid #e2e4e7;">
                <h3 id="seocostm-detail-title"></h3>
                <div id="seocostm-detail-content"></div>
            </div>

            <!-- Pre-render Data for fast interactions -->
            <?php
            // We need to fetch titles for the lists to make the table useful.
            $limit_per_stage = 100;
            $all_ids = array_merge(
                array_slice($data['lists']['TUFO']??[], 0, $limit_per_stage),
                array_slice($data['lists']['MOFO']??[], 0, $limit_per_stage),
                array_slice($data['lists']['POFO']??[], 0, $limit_per_stage)
            );
            $all_ids = array_unique($all_ids);
            
            $post_lookup = [];
            if(!empty($all_ids)) {
                $args = ['post__in' => $all_ids, 'post_type' => SEOCOSTM_Analyzer::get_supported_post_types(), 'posts_per_page' => 999];
                $posts = get_posts($args);
                foreach($posts as $p) {
                    $kws = SEOCOSTM_Analyzer::get_post_focus_keywords($p->ID);
                    $details = $data['post_details'][$p->ID] ?? ['intent' => 'Unknown', 'reason' => '---'];
                    $post_lookup[$p->ID] = [
                        't' => $p->post_title, 
                        'l' => get_edit_post_link($p->ID), 
                        'v' => get_permalink($p->ID),
                        'k' => implode(', ', $kws),
                        'i' => $details['intent'],
                        'r' => $details['reason']
                    ];
                }
            }
            ?>
            <?php
            $funnel_js = "var seocostmPostLookup = " . wp_json_encode($post_lookup) . ";\n";
            $funnel_js .= "var seocostmFunnelLists = " . wp_json_encode($data['lists']) . ";\n";
            $funnel_js .= "var seocostmTopKeywords = " . wp_json_encode($data['top_keywords']) . ";";
            wp_add_inline_script('seocostm-script', $funnel_js, 'before');
            ?>
        </div>
        <?php
    }
    public function filter_sort_by_intent($clauses) {
        global $wpdb;
        $kw_table = $wpdb->prefix . "seocostm_keywords";
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $order = isset($_GET['seocostm_order']) ? sanitize_text_field(wp_unslash($_GET['seocostm_order'])) : 'DESC';
        $order = (strtoupper($order) === 'ASC') ? 'ASC' : 'DESC';

        $clauses['join'] .= " 
            LEFT JOIN {$wpdb->postmeta} AS seocostm_pm ON ({$wpdb->posts}.ID = seocostm_pm.post_id AND (seocostm_pm.meta_key = '_yoast_wpseo_focuskw' OR seocostm_pm.meta_key = 'rank_math_focus_keyword'))
            LEFT JOIN {$kw_table} AS seocostm_kw ON (seocostm_pm.meta_value = seocostm_kw.keyword)
        ";
        $clauses['orderby'] = "seocostm_kw.intent {$order}, {$wpdb->posts}.post_date DESC";
        $clauses['groupby'] = "{$wpdb->posts}.ID";
        
        return $clauses;
    }

    /**
     * Print JS templates for wp.template (Security requirement)
     */
    public function print_js_templates() {
        $screen = get_current_screen();
        if (!$screen || (strpos($screen->id, 'seo-content-strategy-manager') === false && strpos($screen->id, 'seocostm-settings') === false)) return;
        ?>
        <!-- Smart Links Template -->
        <script type="text/html" id="tmpl-seocostm-smart-link">
            <div class="seocostm-link-card" id="seocostm-link-card-{{ data.i }}">
                <div class="seocostm-link-col seocostm-link-source">
                    <span class="seocostm-article-label"><?php esc_html_e('Source Article', 'seo-content-strategy-manager'); ?></span>
                    <a href="{{ data.ajaxurl_base }}post.php?post={{ data.source_id }}&action=edit" target="_blank" class="seocostm-article-title">{{ data.source_title }}</a>
                </div>
                <div class="seocostm-link-flow">
                    <div class="seocostm-link-keyword" title="{{ data.keyword }}">{{ data.keyword }}</div>
                    <div class="seocostm-flow-arrow-container"><div class="seocostm-arrow-line"></div><div class="seocostm-arrow-head"></div></div>
                    <div class="seocostm-action-btn-wrap">
                        <button class="button button-primary seocostm-apply-link-btn" data-index="{{ data.i }}" data-source="{{ data.source_id }}" data-target="{{ data.target_url }}" data-keyword="{{ data.keyword }}">
                            <?php esc_html_e('Connect', 'seo-content-strategy-manager'); ?>
                        </button>
                    </div>
                </div>
                <div class="seocostm-link-col seocostm-link-target">
                    <span class="seocostm-article-label"><?php esc_html_e('Internal Link Target', 'seo-content-strategy-manager'); ?></span>
                    <a href="{{ data.target_url }}" target="_blank" class="seocostm-article-title">{{ data.target_title }}</a>
                </div>
            </div>
        </script>

        <!-- Technical Audit Template -->
        <script type="text/html" id="tmpl-seocostm-audit">
            <ul style="list-style:none; margin:0; padding:0;">
                <# _.each(data.checks, function(check) { #>
                    <li style="padding:10px; border-bottom:1px solid #f0f0f1; display:flex; align-items:flex-start; gap:10px;">
                        <span class="dashicons {{ check.status ? 'dashicons-yes-alt' : 'dashicons-warning' }}" style="color:{{ check.status ? '#00a32a' : '#d63638' }};"></span>
                        <div>
                            <strong>{{ check.label }}</strong>
                            <# if (check.details) { #>
                                <br><span style="color:#666; font-size:13px;">{{ check.details }}</span>
                            <# } #>
                        </div>
                    </li>
                <# }); #>
            </ul>
            <# if (data.recommendations.length > 0) { #>
                <div style="margin-top:20px; background:#fff8e5; padding:15px; border-left:4px solid #dba617;">
                    <strong><?php esc_html_e('Recommendations:', 'seo-content-strategy-manager'); ?></strong>
                    <ul style="margin:5px 0 0 15px; list-style:disc;">
                        <# _.each(data.recommendations, function(rec) { #>
                            <li>{{ rec }}</li>
                        <# }); #>
                    </ul>
                </div>
            <# } #>
        </script>

        <!-- Funnel Table Template -->
        <script type="text/html" id="tmpl-seocostm-funnel-detail">
            <# if (data.topKeywords && data.topKeywords.length > 0) { #>
                <div style="background:#f9f9f9; border:1px solid #eee; padding:15px; border-radius:8px; margin-bottom:20px; display:flex; align-items:center; gap:15px;">
                    <div style="background:{{ data.color }}; color:#fff; padding:5px 10px; border-radius:4px; font-weight:bold; font-size:12px;">
                        <?php esc_html_e('Top Keywords Determining this Ratio:', 'seo-content-strategy-manager'); ?>
                    </div>
                    <div style="display:flex; gap:8px; flex-wrap:wrap;">
                        <# _.each(data.topKeywords, function(kw) { #>
                            <span style="background:#fff; border:1px solid #ddd; padding:2px 8px; border-radius:15px; font-size:12px; color:#555;">{{ kw }}</span>
                        <# }); #>
                    </div>
                </div>
            <# } #>
            <# if (data.rows && data.rows.length > 0) { #>
                <div class="seocostm-table-responsive" style="box-shadow:none; border:none; margin:0;">
                    <table class="wp-list-table widefat fixed striped" style="margin-top:0;">
                        <thead>
                            <tr>
                                <th><?php esc_html_e('Article Title', 'seo-content-strategy-manager'); ?></th>
                                <th><?php esc_html_e('Search Intent', 'seo-content-strategy-manager'); ?></th>
                                <th><?php esc_html_e('Classification Reason', 'seo-content-strategy-manager'); ?></th>
                                <th style="width:140px; text-align:right;"><?php esc_html_e('Actions', 'seo-content-strategy-manager'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <# _.each(data.rows, function(p) { #>
                                <tr>
                                    <td>
                                        <div style="font-weight:bold; margin-bottom:4px;">{{ p.t }}</div>
                                        <div style="font-size:11px; color:#666;"><?php esc_html_e('Keywords:', 'seo-content-strategy-manager'); ?> {{ p.k || '—' }}</div>
                                    </td>
                                    <td>
                                        <span class="seocostm-tag-simple" style="background:#e7f5fe; color:#0073aa; border:1px solid #c5d9ed;">{{ p.i || 'Unknown' }}</span>
                                    </td>
                                    <td>
                                        <span style="font-size:12px; color:#50575e;">{{ p.r || '---' }}</span>
                                    </td>
                                    <td style="text-align:right;">
                                        <a href="{{ p.l }}" target="_blank" class="button button-small" style="margin-right:5px;"><?php esc_html_e('Edit', 'seo-content-strategy-manager'); ?></a>
                                        <a href="{{ p.v }}" target="_blank" class="button button-small"><?php esc_html_e('View', 'seo-content-strategy-manager'); ?></a>
                                    </td>
                                </tr>
                            <# }); #>
                        </tbody>
                    </table>
                </div>
            <# } else { #>
                <p><?php esc_html_e('No data available for display.', 'seo-content-strategy-manager'); ?></p>
            <# } #>
        </script>

        <!-- Visual Graph Node Panel Template -->
        <script type="text/html" id="tmpl-seocostm-node-panel">
            <div style="padding:25px; border-bottom:1px solid #f0f0f1; background:#fcfcfc;">
                <h2 style="font-size:20px; margin:0; line-height:1.3; color:#1d2327;">{{ data.title }}</h2>
                <div style="margin-top:10px; display:flex; gap:10px;">
                    <span style="background:#f0f0f1; color:#50575e; padding:4px 10px; border-radius:15px; font-size:11px; font-weight:600;">{{ data.category || 'N/A' }}</span>
                    <# if (data.group === 'pillar') { #>
                        <span style="background:#fff8e5; color:#996800; padding:4px 10px; border-radius:15px; font-size:11px; font-weight:600;">★ <?php esc_html_e('Pillar Content', 'seo-content-strategy-manager'); ?></span>
                    <# } #>
                </div>
            </div>
            <div style="padding:25px;">
                <# if (data.group === 'orphan') { #>
                    <div style="background:#fbeaea; border-left:4px solid #d63638; padding:15px; margin-bottom:20px; border-radius:0 4px 4px 0;">
                        <strong style="color:#d63638; display:block; margin-bottom:5px;">⚠️ <?php esc_html_e('Orphan Page Detected', 'seo-content-strategy-manager'); ?></strong>
                        <p style="margin:0; font-size:13px; color:#50575e;"><?php esc_html_e('This page has 0 internal links. Add links from related content to fix.', 'seo-content-strategy-manager'); ?></p>
                    </div>
                <# } #>
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:15px; margin-bottom:25px;">
                    <div style="background:#f6f7f7; padding:15px; border-radius:8px; text-align:center;">
                        <strong style="font-size:24px; color:#2271b1; display:block;">{{ data.in_links || 0 }}</strong>
                        <span style="font-size:11px; text-transform:uppercase; color:#646970; font-weight:600;"><?php esc_html_e('Incoming Links', 'seo-content-strategy-manager'); ?></span>
                    </div>
                    <div style="background:#f6f7f7; padding:15px; border-radius:8px; text-align:center;">
                        <strong style="font-size:24px; color:#2271b1; display:block;">{{ data.out_links || 0 }}</strong>
                        <span style="font-size:11px; text-transform:uppercase; color:#646970; font-weight:600;"><?php esc_html_e('Outgoing Links', 'seo-content-strategy-manager'); ?></span>
                    </div>
                </div>
                <h4 style="margin:0 0 10px; font-size:13px; text-transform:uppercase; color:#646970;"><?php esc_html_e('Actions', 'seo-content-strategy-manager'); ?></h4>
                <a href="post.php?post={{ data.id }}&action=edit" target="_blank" class="button button-primary button-large" style="width:100%; justify-content:center; margin-bottom:10px; display:flex; align-items:center;">
                    <span class="dashicons dashicons-edit" style="margin-right:5px;"></span> <?php esc_html_e('Edit Article', 'seo-content-strategy-manager'); ?>
                </a>
                <a href="post.php?post={{ data.id }}&action=view" target="_blank" class="button button-large" style="width:100%; justify-content:center; display:flex; align-items:center;">
                    <span class="dashicons dashicons-visibility" style="margin-right:5px;"></span> <?php esc_html_e('View on Site', 'seo-content-strategy-manager'); ?>
                </a>
            </div>
            <div style="position:absolute; top:20px; right:20px;">
                <button id="seocostm-close-node-panel" style="background:none; border:none; cursor:pointer; color:#8c8f94;"><span class="dashicons dashicons-no-alt" style="font-size:24px;"></span></button>
            </div>
        </script>
        <?php
    }
}

