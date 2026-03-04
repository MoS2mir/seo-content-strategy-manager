document.addEventListener('DOMContentLoaded', function () {
    var ajaxurl_base = (typeof seocostm_vars !== 'undefined') ? seocostm_vars.ajaxurl.replace('admin-ajax.php', '') : '';


    // ------------------------------------------------------------------------
    // Tagify Initialization (Search Filter)
    // ------------------------------------------------------------------------
    var input = document.getElementById('seocostm_multi_search');
    if (input && typeof Tagify !== 'undefined') {
        var tagify = new Tagify(input, {
            delimiters: ",|\n|\r",
            originalInputValueFormat: function (valuesArr) { return valuesArr.map(function (item) { return item.value }).join(',') },
            placeholder: seocostm_vars.i18n.type_keyword,
            editTags: { clicks: 1 },
            maxTags: 50,
            dropdown: { enabled: 0 } // Disable dropdown for simple search
        });

        // No AJAX saving events as this is now a search filter
    }

    // ------------------------------------------------------------------------
    // Smart Links Suggestions (AJAX Load)
    // ------------------------------------------------------------------------
    if (document.getElementById('seocostm-smart-links-container')) {
        jQuery.post(seocostm_vars.ajaxurl, {
            action: 'seocostm_get_smart_links',
            security: seocostm_vars.nonce
        }, function (response) {
            jQuery('#seocostm-smart-links-container').hide();
            if (response.success && response.data.length > 0) {
                jQuery('#seocostm-smart-links-results').show();

                var template = wp.template('seocostm-smart-link');
                var grid = jQuery('#seocostm-smart-links-grid');
                grid.empty();

                response.data.forEach(function (item, i) {
                    item.i = i;
                    item.ajaxurl_base = ajaxurl_base;
                    grid.append(template(item));
                });
            } else {
                jQuery('#seocostm-smart-links-empty').show();
            }
        });

        jQuery(document).on('click', '.seocostm-apply-link-btn', function () {
            var btn = jQuery(this);
            var index = btn.data('index');
            var card = jQuery('#seocostm-link-card-' + index);
            var payload = {
                action: 'seocostm_apply_smart_link',
                security: seocostm_vars.nonce,
                seocostm_source_id: btn.data('source'),
                seocostm_target_url: btn.data('target'),
                seocostm_keyword: btn.data('keyword')
            };

            btn.prop('disabled', true).text('Applying...');

            jQuery.post(seocostm_vars.ajaxurl, payload, function (res) {
                if (res.success) {
                    card.fadeOut(500, function () { $(this).remove(); });
                } else {
                    alert(res.data.message);
                    btn.prop('disabled', false).text('Connect');
                }
            });
        });
    }

    // ------------------------------------------------------------------------
    // Intent Analysis
    // ------------------------------------------------------------------------
    document.querySelectorAll('.seocostm-intent-btn').forEach(function (button) {
        button.addEventListener('click', function () {
            var btn = this;
            var keyword = btn.getAttribute('data-keyword');
            var intentCell = btn.closest('td').previousElementSibling;

            btn.disabled = true;
            btn.classList.add('loading');
            btn.textContent = seocostm_vars.i18n.analyzing;

            fetch(seocostm_vars.ajaxurl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'action=seocostm_get_and_save_intent&seocostm_keyword=' + encodeURIComponent(keyword) + '&security=' + seocostm_vars.nonce
            })
                .then(function (response) { return response.json(); })
                .then(function (data) {
                    btn.disabled = false;
                    btn.classList.remove('loading');
                    btn.textContent = seocostm_vars.i18n.analyze_intent;

                    if (data.success) {
                        intentCell.textContent = data.data.intent;
                    } else {
                        intentCell.textContent = seocostm_vars.i18n.error + ': ' + (data.data.message || 'Unknown');
                    }
                })
                .catch(function (error) {
                    btn.disabled = false;
                    btn.classList.remove('loading');
                    btn.textContent = seocostm_vars.i18n.analyze_intent;
                    intentCell.textContent = seocostm_vars.i18n.communication_error;
                    console.error('Error:', error);
                });
        });
    });

    // ------------------------------------------------------------------------
    // Entities Management (Exposed to Global Scope for inline onclicks if needed, 
    // though better to add event listeners. For backward compat with HTML onclicks, we expose them.)
    // ------------------------------------------------------------------------
    window.addEntityInline = function () {
        var entityInput = document.getElementById('entity-input-inline');
        var groupInput = document.getElementById('group-input-inline');

        var entity = entityInput.value.trim();
        var group = groupInput.value.trim() || 'General';

        if (!entity) return alert(seocostm_vars.i18n.enter_entity);

        fetch(seocostm_vars.ajaxurl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'action=seocostm_handle_entities_ajax&seocostm_action_type=add&seocostm_entity=' + encodeURIComponent(entity) + '&seocostm_group=' + encodeURIComponent(group) + '&security=' + seocostm_vars.entities_nonce
        })
            .then(function (response) { return response.json() })
            .then(function (data) {
                if (data.success) {
                    window.location.reload();
                } else {
                    var msg = (typeof data.data === 'string') ? data.data : (data.data && data.data.message ? data.data.message : seocostm_vars.i18n.add_failed);
                    alert(seocostm_vars.i18n.error + ': ' + msg);
                }
            })
            .catch(function (error) { console.error('Error:', error); });
    };

    window.deleteEntityInline = function (entity, button) {
        if (!confirm(seocostm_vars.i18n.confirm_delete_entity.replace('%s', entity))) return;

        button.disabled = true;
        button.textContent = seocostm_vars.i18n.deleting; // Added status update

        fetch(seocostm_vars.ajaxurl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'action=seocostm_handle_entities_ajax&seocostm_action_type=delete&seocostm_entity=' + encodeURIComponent(entity) + '&security=' + seocostm_vars.entities_nonce
        })
            .then(function (response) { return response.json() })
            .then(function (data) {
                if (data.success) {
                    window.location.reload();
                } else {
                    var msg = (typeof data.data === 'string') ? data.data : (data.data && data.data.message ? data.data.message : seocostm_vars.i18n.delete_failed);
                    alert(seocostm_vars.i18n.error + ': ' + msg);
                    button.disabled = false;
                }
            })
            .catch(function (error) { console.error('Error:', error); button.disabled = false; });
    };

    // ------------------------------------------------------------------------
    // Quick Technical Audit
    // ------------------------------------------------------------------------
    document.querySelectorAll('.seocostm-quick-audit-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var postId = this.getAttribute('data-id');
            var modal = document.getElementById('seocostm-audit-modal');
            var contentDiv = document.getElementById('seocostm-audit-content');

            modal.style.display = 'flex';
            contentDiv.innerHTML = '<div style="text-align:center; padding:20px;"><span class="spinner is-active" style="float:none; margin:0 auto; display:block;"></span><p>Auditing post...</p></div>'; // Reset content

            fetch(seocostm_vars.ajaxurl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'action=seocostm_quick_audit&seocostm_post_id=' + parseInt(postId) + '&security=' + seocostm_vars.nonce
            })
                .then(function (res) { return res.json(); })
                .then(function (data) {
                    if (data.success) {
                        var template = wp.template('seocostm-audit');
                        contentDiv.innerHTML = template(data.data);
                    } else {
                        contentDiv.innerHTML = '';
                        var errP = document.createElement('p');
                        errP.style.color = 'red';
                        errP.textContent = 'Error: ' + (data.data.message || 'Unknown error');
                        contentDiv.appendChild(errP);
                    }
                })
                .catch(function (err) {
                    console.error(err);
                    contentDiv.innerHTML = '';
                    var errP = document.createElement('p');
                    errP.style.color = 'red';
                    errP.textContent = 'Communication error.';
                    contentDiv.appendChild(errP);
                });
        });
    });

    // Close Modal when clicking outside
    $(window).on('click', function (e) {
        if ($(e.target).hasClass('seocostm-modal-overlay')) {
            $('.seocostm-modal-overlay').hide();
        }
    });
});

function seocostmCheckIntentInTask(keyword, btn) {
    var $btn = jQuery(btn);
    var originalText = $btn.text();
    $btn.text('...').prop('disabled', true);

    jQuery.ajax({
        url: seocostm_vars.ajaxurl,
        type: 'POST',
        data: {
            action: 'seocostm_get_and_save_intent',
            security: seocostm_vars.nonce,
            seocostm_keyword: keyword
        },
        success: function (res) {
            if (res.success) {
                // Remove task card
                $btn.closest('.seocostm-task-card').fadeOut(500, function () { $(this).remove(); });
                // Update badge count
                var $badge = jQuery('.seocostm-badge-count');
                var count = parseInt($badge.text() || 0);
                if (count > 0) $badge.text(count - 1);
            } else {
                alert(res.data.message || 'Error');
                $btn.text(originalText).prop('disabled', false);
            }
        },
        error: function () {
            alert(seocostm_vars.i18n.server_error);
            $btn.text(originalText).prop('disabled', false);
        }
    });
}

window.seocostmTogglePillar = function (checkbox) {
    var pid = checkbox.getAttribute('data-id');
    var isPillar = checkbox.checked ? 'yes' : 'no';

    // Disable interaction while saving
    checkbox.disabled = true;

    jQuery.post(seocostm_vars.ajaxurl, {
        action: 'seocostm_set_pillar_status',
        security: seocostm_vars.nonce,
        seocostm_post_id: pid,
        seocostm_is_pillar: isPillar
    }, function (res) {
        if (res.success) {
            // Reloding is best to update dropdowns in other rows
            window.location.reload();
        } else {
            alert(seocostm_vars.i18n.save_error);
            checkbox.checked = !checkbox.checked; // Revert
            checkbox.disabled = false;
        }
    });
};

window.seocostmSetClusterParent = function (select) {
    var pid = select.getAttribute('data-id');
    var parentId = select.value;

    select.disabled = true;

    jQuery.post(seocostm_vars.ajaxurl, {
        action: 'seocostm_set_cluster_parent',
        security: seocostm_vars.nonce,
        seocostm_post_id: pid,
        seocostm_parent_id: parentId
    }, function (res) {
        select.disabled = false;
        if (res.success) {
            var $parent = jQuery(select).parent();
            var $indicator = jQuery('<span style="color:green; margin-left:5px; font-size:10px;">Saved!</span>');
            $parent.append($indicator);
            setTimeout(function () { $indicator.fadeOut(function () { jQuery(this).remove(); }); }, 1500);
        } else {
            alert(seocostm_vars.i18n.save_parent_error);
        }
    });
};

// Sort Table Helper
window.seocostmSortTable = function (column, order) {
    var url = new URL(window.location.href);
    url.searchParams.set('seocostm_orderby', column);
    url.searchParams.set('seocostm_order', order);
    window.location.href = url.toString();
};

// Marketing Funnel Table Renderer
window.seocostmRenderTable = function (stage, label, color) {
    if (typeof seocostmPostLookup === 'undefined' || typeof seocostmFunnelLists === 'undefined') return;

    var container = document.getElementById('seocostm-funnel-details-container');
    var title = document.getElementById('seocostm-detail-title');
    var content = document.getElementById('seocostm-detail-content');
    var list = seocostmFunnelLists[stage] || [];
    var topKeywords = (typeof seocostmTopKeywords !== 'undefined') ? seocostmTopKeywords[stage] : [];

    var esc = function (s) { if (!s) return ""; return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); };

    title.innerHTML = ''; // Clear securely
    var stageSpan = document.createElement('span');
    stageSpan.style.color = color;
    stageSpan.textContent = stage;
    title.appendChild(stageSpan);
    title.appendChild(document.createTextNode(' - ' + label));

    var rows = [];
    list.forEach(function (id) {
        if (seocostmPostLookup[id]) rows.push(seocostmPostLookup[id]);
    });

    var template = wp.template('seocostm-funnel-detail');
    content.innerHTML = template({
        color: color,
        topKeywords: topKeywords,
        rows: rows
    });
    container.style.display = 'block';

    // Scroll to container
    container.scrollIntoView({ behavior: 'smooth', block: 'nearest' });

    // Highlight active
    document.querySelectorAll('.seocostm-funnel-layer').forEach(function (el) {
        el.style.opacity = '0.4'; // Dim all
        el.style.transform = 'scale(1)';
    });
    var activeLayer = document.getElementById('seocostm-funnel-layer-' + stage);
    if (activeLayer) {
        activeLayer.style.opacity = '1';
        activeLayer.style.transform = 'scale(1.02)';
    }
};

// Alias for shorten calls


// Animation Logic
document.addEventListener('DOMContentLoaded', function () {
    // 1. Animate Numbers
    const counters = document.querySelectorAll('.seocostm-animate-number, .seocostm-counter, .seocostm-counter-float');
    counters.forEach(counter => {
        const target = parseFloat(counter.getAttribute('data-target') || 0);
        if (isNaN(target)) return;

        const duration = 1500; // ms
        const increment = target / (duration / 16); // 60fps

        let current = 0;
        const updateCount = () => {
            current += increment;
            if (current < target) {
                counter.innerText = (counter.classList.contains('seocostm-counter-float')) ? current.toFixed(2) : Math.ceil(current);
                requestAnimationFrame(updateCount);
            } else {
                counter.innerText = target;
            }
        };
        updateCount();
    });

    // 2. Animate Circular Progress
    const circle = document.querySelector('.seocostm-circle-progress');
    if (circle) {
        const targetOffset = circle.getAttribute('data-target');
        // Small delay to ensure transition works
        setTimeout(() => {
            circle.style.strokeDashoffset = targetOffset;
        }, 100);
    }

    // 3. Animate Health Bars
    const bars = document.querySelectorAll('.seocostm-health-bar div');
    bars.forEach(bar => {
        const width = bar.getAttribute('data-width');
        if (width) {
            setTimeout(() => {
                bar.style.width = width + '%';
            }, 200);
        }
    });

    // Close Modal when clicking outside
    jQuery(window).on('click', function (e) {
        if (jQuery(e.target).hasClass('seocostm-modal-overlay')) {
            jQuery('.seocostm-modal-overlay').hide();
        }
    });
});

// Bulk Intent Analysis
window.seocostmRunBulkIntentAnalysis = function (btn) {
    if (!confirm(seocostm_vars.i18n.confirm_bulk_intent)) return;

    var $btn = jQuery(btn);
    var $status = jQuery('#seocostm-bulk-intent-status');
    $btn.prop('disabled', true);
    $status.show().text('Initializing...');

    function processBatch() {
        jQuery.post(seocostm_vars.ajaxurl, {
            action: 'seocostm_bulk_analyze_intent',
            security: seocostm_vars.nonce
        }, function (res) {
            if (res.success) {
                var remaining = res.data.remaining;
                $status.text('Processed batch... Remaining: ' + remaining);

                if (remaining > 0) {
                    processBatch();
                } else {
                    $status.text('Done! Reloading...');
                    setTimeout(function () { window.location.reload(); }, 1500);
                }
            } else {
                alert('Error: ' + (res.data ? res.data.message : 'Unknown'));
                $btn.prop('disabled', false);
            }
        }).fail(function () {
            alert(seocostm_vars.i18n.server_error);
            $btn.prop('disabled', false);
        });
    }

    processBatch();
};

// Bulk Smart Link Application
window.seocostmRunBulkSmartLinking = function (btn) {
    if (!confirm(seocostm_vars.i18n.confirm_bulk_links)) return;

    var $btn = jQuery(btn);
    var $status = jQuery('#seocostm-bulk-link-status');
    $btn.prop('disabled', true);
    $status.show().text('Connecting links...');

    function processLinkBatch() {
        jQuery.post(seocostm_vars.ajaxurl, {
            action: 'seocostm_bulk_apply_smart_links',
            security: seocostm_vars.nonce
        }, function (res) {
            if (res.success) {
                var applied = res.data.applied;
                var remaining = res.data.remaining;

                $status.text('Applied: ' + applied + ' links... Remaining suggestions: ' + remaining);

                if (remaining > 0 && applied > 0) {
                    // Keep going if we successfully applied some
                    processLinkBatch();
                } else {
                    $status.text('Finished! Reloading...');
                    setTimeout(function () { window.location.reload(); }, 1500);
                }
            } else {
                alert('Error: ' + (res.data ? res.data.message : 'Unknown'));
                $btn.prop('disabled', false);
            }
        }).fail(function () {
            alert(seocostm_vars.i18n.server_error);
            $btn.prop('disabled', false);
        });
    }

    processLinkBatch();
};

window.seocostmTestApiConnection = function (service) {
    var keyInput = document.getElementById('seocostm_' + service + '_api_key');
    var status = document.getElementById('seocostm-test-' + service + '-status');
    var key = keyInput.value.trim();

    if (!key) {
        alert(seocostm_vars.i18n.api_input_empty);
        return;
    }

    status.style.color = '#2271b1';
    status.textContent = 'Testing...';

    fetch(seocostm_vars.ajaxurl, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: new URLSearchParams({
            action: 'seocostm_test_api_connection',
            security: seocostm_vars.nonce,
            seocostm_service: service,
            seocostm_key: key
        })
    })
        .then(function (response) { return response.json(); })
        .then(function (res) {
            if (res.success) {
                status.style.color = 'green';
                status.textContent = '✅ ' + res.data;
            } else {
                status.style.color = 'red';
                status.textContent = '❌ ' + (res.data || 'Failed');
            }
        })
        .catch(function () {
            status.style.color = 'red';
            status.textContent = 'Server Error';
        });
};


