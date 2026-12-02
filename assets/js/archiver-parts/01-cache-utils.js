/**
 * WP Archiver Frontend Part 01: UI feedback, notification styles, sessionStorage cache & utilities
 */

(function($) {
    'use strict';

    window.WpArchiverParts = window.WpArchiverParts || {};

    window.WpArchiverParts.cacheAndUtils = {

        /**
         * Show loading state
         */
        showLoading: function($container) {
            const loadingHtml = `
                <div class="archiver-loading">
                    <span class="spinner is-active"></span>
                    ${archiver.i18n.loading}
                </div>
            `;
            $container.html(loadingHtml);
        },

        /**
         * Show error state
         */
        showError: function($container, message) {
            const errorHtml = `
                <div class="archiver-error">
                    <p><span class="dashicons dashicons-warning"></span> ${message}</p>
                    <button class="button button-small archiver-retry">Try Again</button>
                </div>
            `;
            $container.html(errorHtml);

            // Retry functionality
            $container.find('.archiver-retry').on('click', () => {
                const url = $container.data('url');
                const service = $container.data('service');
                this.loadSnapshots(url, $container, service);
            });
        },

        /**
         * Show notification
         */
        showNotification: function(message, type = 'info') {
            // If in admin page, use WordPress notifications
            if ($('body').hasClass('wp-admin')) {
                const $notice = $(`<div class="notice notice-${type} is-dismissible"><p>${message}</p></div>`);
                $('.wrap > h1').after($notice);

                // Auto dismiss
                setTimeout(() => {
                    $notice.fadeOut(() => $notice.remove());
                }, 5000);
            } else {
                // Frontend notification
                const $notification = $(`
                    <div class="archiver-notification archiver-notification-${type}">
                        ${message}
                    </div>
                `);

                $('body').append($notification);

                setTimeout(() => {
                    $notification.addClass('show');
                }, 100);

                setTimeout(() => {
                    $notification.removeClass('show');
                    setTimeout(() => $notification.remove(), 300);
                }, 4000);
            }
        },

        /**
         * Cache management
         */
        getCacheKey: function(url, service = null) {
            const serviceKey = service || 'default';
            return this.config.cachePrefix + this.hashCode(url + '_' + serviceKey);
        },

        getCache: function(key) {
            if (!this.isStorageAvailable()) return null;

            try {
                const cached = sessionStorage.getItem(key);

                if (cached) {
                    const data = JSON.parse(cached);
                    // 5 minute cache
                    if (Date.now() - data.timestamp < 300000) {
                        return data.content;
                    } else {
                        // Clean expired cache
                        sessionStorage.removeItem(key);
                    }
                }
            } catch (e) {
                console.warn('Archiver cache read error:', e);
                // Clean corrupted cache
                try {
                    sessionStorage.removeItem(key);
                } catch (cleanError) {
                    console.warn('Failed to clean corrupted cache:', cleanError);
                }
            }

            return null;
        },

        setCache: function(key, data) {
            if (!this.isStorageAvailable()) return;

            try {
                const cacheData = {
                    content: data,
                    timestamp: Date.now()
                };
                sessionStorage.setItem(key, JSON.stringify(cacheData));
            } catch (e) {
                console.warn('Archiver cache write error:', e);
                // Try to clear some space
                this.cleanOldCache();
            }
        },

        clearCache: function(key) {
            if (!this.isStorageAvailable()) return;

            try {
                if (key) {
                    sessionStorage.removeItem(key);
                } else {
                    // Clear all archiver cache
                    this.cleanOldCache(true);
                }
            } catch (e) {
                console.warn('Archiver cache clear error:', e);
            }
        },

        cleanOldCache: function(clearAll = false) {
            if (!this.isStorageAvailable()) return;

            try {
                const keys = [];
                const now = Date.now();

                for (let i = 0; i < sessionStorage.length; i++) {
                    const key = sessionStorage.key(i);
                    if (key && key.startsWith(this.config.cachePrefix)) {
                        if (clearAll) {
                            keys.push(key);
                        } else {
                            try {
                                const cached = sessionStorage.getItem(key);
                                if (cached) {
                                    const data = JSON.parse(cached);
                                    // Remove if older than 10 minutes
                                    if (now - data.timestamp > 600000) {
                                        keys.push(key);
                                    }
                                }
                            } catch (e) {
                                // Remove corrupted entries
                                keys.push(key);
                            }
                        }
                    }
                }

                keys.forEach(key => {
                    try {
                        sessionStorage.removeItem(key);
                    } catch (e) {
                        console.warn('Failed to remove cache key:', key, e);
                    }
                });

                if (keys.length > 0) {
                    console.log(`Archiver: Cleaned ${keys.length} cache entries`);
                }
            } catch (e) {
                console.warn('Cache cleanup error:', e);
            }
        },

        /**
         * Add notification styles
         */
        addNotificationStyles: function() {
            if ($('#archiver-notification-styles').length) return;

            $('head').append(`
                <style id="archiver-notification-styles">
                .archiver-notification {
                    position: fixed;
                    top: 32px;
                    right: 20px;
                    background: #fff;
                    border-left: 4px solid #00a0d2;
                    box-shadow: 0 2px 5px rgba(0,0,0,0.2);
                    padding: 12px 16px;
                    border-radius: 3px;
                    z-index: 999999;
                    transform: translateX(100%);
                    transition: transform 0.3s ease;
                    max-width: 350px;
                    word-wrap: break-word;
                    font-size: 13px;
                }

                .archiver-notification.show {
                    transform: translateX(0);
                }

                .archiver-notification-success {
                    border-left-color: #46b450;
                }

                .archiver-notification-error {
                    border-left-color: #dc3232;
                }

                .archiver-notification-info {
                    border-left-color: #00a0d2;
                }

                .archiver-error {
                    text-align: center;
                    padding: 20px;
                    color: #dc3232;
                }

                .archiver-error .dashicons {
                    margin-right: 5px;
                }

                .archiver-retry {
                    margin-top: 10px;
                }

                .archiver-polling-indicator {
                    background: #e7f3ff;
                    border: 1px solid #b8dcf2;
                    color: #0073aa;
                    padding: 8px 12px;
                    border-radius: 3px;
                    margin-bottom: 10px;
                    font-size: 12px;
                    text-align: center;
                }

                .archiver-no-snapshots {
                    text-align: center;
                    padding: 20px;
                    color: #646970;
                }

                .archiver-no-snapshots small {
                    display: block;
                    margin-top: 8px;
                    font-size: 11px;
                }

                @media (max-width: 782px) {
                    .archiver-notification {
                        top: 46px;
                        right: 10px;
                        left: 10px;
                        max-width: none;
                        transform: translateY(-100%);
                    }

                    .archiver-notification.show {
                        transform: translateY(0);
                    }
                }
                </style>
            `);
        },

        /**
         * Utility functions
         */
        isStorageAvailable: function() {
            try {
                const test = '__archiver_test__';
                sessionStorage.setItem(test, test);
                sessionStorage.removeItem(test);
                return true;
            } catch (e) {
                return false;
            }
        },

        hashCode: function(str) {
            let hash = 0;
            for (let i = 0; i < str.length; i++) {
                const char = str.charCodeAt(i);
                hash = ((hash << 5) - hash) + char;
                hash = hash & hash;
            }
            return Math.abs(hash).toString();
        },

        /**
         * Debounce function
         */
        debounce: function(func, wait) {
            let timeout;
            return function executedFunction(...args) {
                const later = () => {
                    clearTimeout(timeout);
                    func(...args);
                };
                clearTimeout(timeout);
                timeout = setTimeout(later, wait);
            };
        },

        /**
         * Global error handler
         */
        handleGlobalError: function(error, context = 'Unknown') {
            console.error(`Archiver Error [${context}]:`, error);

            if (typeof error === 'object' && error.message) {
                this.showNotification(`Error in ${context}: ${error.message}`, 'error');
            }
        }
    };

})(jQuery);
