/**
 * WP Archiver Frontend Part 02: Lazy loading, snapshot loading, triggering & polling API
 */

(function($) {
    'use strict';

    window.WpArchiverParts = window.WpArchiverParts || {};

    window.WpArchiverParts.snapshotsApi = {

        /**
         * Initialize lazy loading
         */
        initLazyLoading: function() {
            if ('IntersectionObserver' in window) {
                const observer = new IntersectionObserver((entries) => {
                    entries.forEach(entry => {
                        if (entry.isIntersecting) {
                            const $element = $(entry.target);
                            const url = $element.data('url');
                            const service = $element.data('service');
                            if (url && !$element.data('loaded')) {
                                this.loadSnapshots(url, $element, service);
                                $element.data('loaded', true);
                            }
                        }
                    });
                });

                $('.archiver-lazy').each(function() {
                    observer.observe(this);
                });
            }
        },

        /**
         * Load snapshots with enhanced error handling
         */
        loadSnapshots: function(url, $container, service = null, retryCount = 0) {
            if (retryCount === 0) {
                // Check local cache first
                const cacheKey = this.getCacheKey(url, service);
                const cached = this.getCache(cacheKey);
                if (cached && cached.html) {
                    this.displaySnapshots(cached, $container);
                    // Background check for updates
                    setTimeout(() => {
                        this.checkForUpdates(url, $container, service);
                    }, 2000);
                    return;
                }
            }

            // Prevent multiple simultaneous requests
            const requestKey = `${url}_${service || 'default'}`;
            if (this.loadingCache[requestKey]) {
                return;
            }
            this.loadingCache[requestKey] = true;

            // Show loading state
            this.showLoading($container);

            // Fetch from server
            $.ajax({
                url: archiver.ajax_url,
                type: 'POST',
                data: {
                    action: 'archiver_get_snapshots',
                    _ajax_nonce: archiver.ajax_nonce,
                    url: url,
                    service: service
                },
                timeout: 15000,
                success: (response) => {
                    delete this.loadingCache[requestKey];

                    if (response.success) {
                        const cacheKey = this.getCacheKey(url, service);
                        this.setCache(cacheKey, response.data);
                        this.displaySnapshots(response.data, $container);
                    } else {
                        this.showError($container, response.data?.message || 'Failed to load snapshots');
                    }
                },
                error: (xhr, status, error) => {
                    delete this.loadingCache[requestKey];

                    // Retry mechanism
                    if (retryCount < this.config.maxRetries) {
                        setTimeout(() => {
                            this.loadSnapshots(url, $container, service, retryCount + 1);
                        }, this.config.retryDelay * (retryCount + 1));

                        $container.html(`
                            <div class="archiver-loading">
                                <span class="spinner is-active"></span>
                                ${archiver.i18n.loading} (Retry ${retryCount + 1}/${this.config.maxRetries})
                            </div>
                        `);
                    } else {
                        let errorMsg = 'Failed to load archive data';
                        if (status === 'timeout') {
                            errorMsg = 'Request timeout - archive service may be slow';
                        } else if (xhr.status === 0) {
                            errorMsg = 'Network error - please check your connection';
                        }
                        this.showError($container, errorMsg);
                    }
                }
            });
        },

        /**
         * Display snapshots with enhanced UI
         */
        displaySnapshots: function(data, $container) {
            if (!data.html || data.html.includes('archiver-no-snapshots')) {
                const noSnapshotsHtml = `
                    <div class="archiver-no-snapshots">
                        <p><em>${archiver.i18n.no_snapshots}</em></p>
                        <small>Snapshots will appear here after archiving is complete.</small>
                    </div>
                `;
                $container.html(data.html || noSnapshotsHtml);
                return;
            }

            $container.hide().html(data.html).fadeIn(this.config.fadeInDuration);

            // Enhanced animations
            $container.find('.archiver-snapshot-list li').each(function(index) {
                $(this).css({
                    opacity: 0,
                    transform: 'translateY(10px)'
                }).delay(index * 100).animate({
                    opacity: 1
                }, {
                    duration: 400,
                    step: function(now, fx) {
                        if (fx.prop === 'opacity' && now > 0.5) {
                            $(this).css('transform', 'translateY(0)');
                        }
                    }
                });
            });

            // Add timestamp to links if missing
            $container.find('a').each(function() {
                const $link = $(this);
                if (!$link.attr('title')) {
                    $link.attr('title', 'Archived snapshot - opens in new tab');
                }
            });
        },

        /**
         * Trigger snapshot with enhanced feedback
         */
        triggerSnapshot: function(url, service = null) {
            const $button = $('#archiver-immediate-snapshot');
            const $status = $('#archiver-status');

            $button.prop('disabled', true).addClass('updating-message');
            $status.show().removeClass('error success')
                .html('<span class="spinner is-active"></span> ' + archiver.i18n.triggering);

            $.ajax({
                url: archiver.ajax_url,
                type: 'POST',
                data: {
                    action: 'archiver_immediate_snapshot',
                    _ajax_nonce: archiver.ajax_nonce,
                    url: url,
                    service: service
                },
                timeout: 30000,
                success: (response) => {
                    if (response.success) {
                        $status.removeClass('error').addClass('success')
                            .html('<span class="dashicons dashicons-yes"></span> ' + response.data.message);

                        // Clear cache and start monitoring
                        this.clearCache(this.getCacheKey(url, service));
                        if (response.data.refresh) {
                            this.startPolling(url, service);
                        }

                        // Trigger custom event
                        $(document).trigger('archiver:snapshot:success', [url, service]);
                    } else {
                        $status.removeClass('success').addClass('error')
                            .html('<span class="dashicons dashicons-warning"></span> ' +
                                  (response.data?.message || 'Archive request failed'));
                    }
                },
                error: (xhr, status, error) => {
                    let errorMsg = archiver.i18n.error;
                    if (status === 'timeout') {
                        errorMsg = 'Archive request timeout - please try again';
                    }
                    $status.removeClass('success').addClass('error')
                        .html('<span class="dashicons dashicons-warning"></span> ' + errorMsg);
                },
                complete: () => {
                    $button.prop('disabled', false).removeClass('updating-message');
                    setTimeout(() => {
                        $status.fadeOut();
                    }, 8000);
                }
            });
        },

        /**
         * Admin bar snapshot trigger
         */
        triggerAdminBarSnapshot: function() {
            const $item = $('#wp-admin-bar-archiver');
            $item.addClass('archiver-active');

            $.ajax({
                url: archiver.rest_url + 'trigger-snapshot',
                method: 'POST',
                beforeSend: (xhr) => {
                    xhr.setRequestHeader('X-WP-Nonce', archiver.nonce);
                },
                data: {
                    url: archiver.url,
                    service: archiver.primary_service
                },
                timeout: 20000,
                success: (response) => {
                    $item.removeClass('archiver-active');
                    if (response.success) {
                        $item.addClass('archiver-success');
                        this.clearCache(this.getCacheKey(archiver.url));
                        this.updateAdminBarCount(archiver.url);
                        this.showNotification(archiver.i18n.success, 'success');
                    } else {
                        $item.addClass('archiver-failure');
                        this.showNotification(response.message || archiver.i18n.error, 'error');
                    }
                },
                error: (xhr, status) => {
                    $item.removeClass('archiver-active').addClass('archiver-failure');
                    const errorMsg = status === 'timeout' ? 'Archive timeout' : archiver.i18n.error;
                    this.showNotification(errorMsg, 'error');
                },
                complete: () => {
                    setTimeout(() => {
                        $item.removeClass('archiver-success archiver-failure');
                    }, 3000);
                }
            });
        },

        /**
         * Update admin bar count
         */
        updateAdminBarCount: function(url) {
            const $countItem = $('#wp-admin-bar-archiver-snapshots .ab-label');
            if (!$countItem.length) return;

            $.ajax({
                url: archiver.ajax_url,
                type: 'POST',
                data: {
                    action: 'archiver_get_snapshots',
                    _ajax_nonce: archiver.ajax_nonce,
                    url: url,
                    service: archiver.primary_service
                },
                timeout: 10000,
                success: (response) => {
                    if (response.success && response.data.count !== undefined) {
                        const count = response.data.count >= 10 ? '10+' : response.data.count;
                        $countItem.text(`${archiver.i18n.view_all} (${count})`);
                    }
                }
            });
        },

        /**
         * Check for updates
         */
        checkForUpdates: function(url, $container, service = null) {
            $.ajax({
                url: archiver.ajax_url,
                type: 'POST',
                data: {
                    action: 'archiver_check_cache_update',
                    _ajax_nonce: archiver.ajax_nonce,
                    url: url,
                    service: service
                },
                timeout: 8000,
                success: (response) => {
                    if (response.success && response.data.has_update) {
                        const cacheKey = this.getCacheKey(url, service);
                        this.clearCache(cacheKey);
                        this.displaySnapshots(response.data, $container);
                    }
                }
            });
        },

        /**
         * Start polling for updates
         */
        startPolling: function(url, service = null) {
            let checkCount = 0;
            const $container = $('#archiver-snapshots');

            const interval = setInterval(() => {
                checkCount++;

                if (checkCount > this.config.maxChecks) {
                    clearInterval(interval);
                    return;
                }

                this.checkForUpdates(url, $container, service);
            }, this.config.checkInterval);

            // Visual indicator for polling
            if ($container.length) {
                const $indicator = $('<div class="archiver-polling-indicator">Checking for new archives...</div>');
                $container.prepend($indicator);

                setTimeout(() => {
                    $indicator.fadeOut(() => $indicator.remove());
                }, this.config.checkInterval * 3);
            }
        }
    };

})(jQuery);
