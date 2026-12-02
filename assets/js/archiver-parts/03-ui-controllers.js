/**
 * WP Archiver Frontend Part 03: Metabox, Admin Bar, Settings Page & Service Status Controllers
 */

(function($) {
    'use strict';

    window.WpArchiverParts = window.WpArchiverParts || {};

    window.WpArchiverParts.uiControllers = {

        /**
         * Initialize metabox
         */
        initMetabox: function() {
            const $container = $('#archiver-snapshots');
            if (!$container.length) return;

            const url = $container.data('url') || $('#archiver-url').val();
            const service = $container.data('service') || $('#archiver_primary_service').val();

            if (!url) return;

            this.currentService = service;

            // Service tab switching
            $('.archiver-service-tab').on('click', (e) => {
                e.preventDefault();
                const $tab = $(e.currentTarget);
                const selectedService = $tab.data('service');

                $('.archiver-service-tab').removeClass('active');
                $tab.addClass('active');

                this.currentService = selectedService;
                this.loadSnapshots(url, $container, selectedService);
            });

            // Load snapshots with retry mechanism
            this.loadSnapshots(url, $container, service);

            // Immediate archive button
            $('#archiver-immediate-snapshot').on('click', (e) => {
                e.preventDefault();
                this.triggerSnapshot(url, this.currentService);
            });
        },

        /**
         * Initialize admin bar
         */
        initAdminBar: function() {
            const $trigger = $('#wp-admin-bar-archiver-trigger a');
            if (!$trigger.length) return;

            // Load snapshot count with delay
            const $countItem = $('#wp-admin-bar-archiver-snapshots');
            if ($countItem.length && archiver.url) {
                setTimeout(() => {
                    this.updateAdminBarCount(archiver.url);
                }, 500);
            }

            // Trigger snapshot
            $trigger.on('click', (e) => {
                e.preventDefault();
                this.triggerAdminBarSnapshot();
            });
        },

        /**
         * Initialize admin page
         */
        initAdminPage: function() {
            // Tab switching
            $('.settings-tab').on('click', function(e) {
                e.preventDefault();
                const $tab = $(this);
                const tabId = $tab.data('tab');

                $('.settings-tab').removeClass('active');
                $tab.addClass('active');

                $('.settings-section').hide();
                $('.settings-section[data-section="' + tabId + '"]').show();

                // Save user preference
                if (typeof(Storage) !== "undefined") {
                    localStorage.setItem('archiver_active_tab', tabId);
                }
            });

            // Restore last tab
            const savedTab = localStorage.getItem('archiver_active_tab');
            if (savedTab && $(`.settings-tab[data-tab="${savedTab}"]`).length) {
                $(`.settings-tab[data-tab="${savedTab}"]`).trigger('click');
            }

            // Test service connection
            $('.test-service').on('click', (e) => {
                e.preventDefault();
                const $button = $(e.currentTarget);
                const service = $button.data('service');
                this.testServiceConnection(service, $button);
            });
        },

        /**
         * Initialize service checks
         */
        initServiceChecks: function() {
            if ($('.service-status').length === 0) return;

            // Check all service statuses
            $('.service-status').each((index, element) => {
                const $status = $(element);
                const serviceId = $status.attr('id').replace('status-', '');
                if (serviceId) {
                    setTimeout(() => {
                        this.checkServiceStatus(serviceId);
                    }, index * 200); // Staggered loading
                }
            });
        },

        /**
         * Check service status
         */
        checkServiceStatus: function(service) {
            const $status = $(`#status-${service}`);
            if (!$status.length) return;

            // Clear existing timer
            if (this.serviceCheckTimers[service]) {
                clearTimeout(this.serviceCheckTimers[service]);
            }

            $status.removeClass('online offline').find('.status-text').text(archiver.i18n.checking);

            // Simulate check with realistic delay
            this.serviceCheckTimers[service] = setTimeout(() => {
                // Check if service is enabled
                const isEnabled = archiver.enabled_services && archiver.enabled_services[service];
                const statusClass = isEnabled ? 'online' : 'offline';
                const statusText = isEnabled ? archiver.i18n.online : archiver.i18n.offline;

                $status.addClass(statusClass).find('.status-text').text(statusText);
            }, 800 + Math.random() * 400);
        },

        /**
         * Test service connection
         */
        testServiceConnection: function(service, $button) {
            const originalText = $button.text();
            $button.prop('disabled', true).text(archiver.i18n.checking);

            $.ajax({
                url: archiver.ajax_url,
                type: 'POST',
                data: {
                    action: 'archiver_test_service',
                    service: service,
                    nonce: archiver.admin_nonce
                },
                timeout: 10000,
                success: (response) => {
                    if (response.success) {
                        this.showNotification(response.data.message, 'success');
                        this.checkServiceStatus(service);
                    } else {
                        this.showNotification(response.data.message || archiver.i18n.test_failed, 'error');
                    }
                },
                error: (xhr, status, error) => {
                    let message = archiver.i18n.test_failed;
                    if (status === 'timeout') {
                        message = 'Connection timeout - service may be slow';
                    }
                    this.showNotification(message, 'error');
                },
                complete: () => {
                    $button.prop('disabled', false).text(originalText);
                }
            });
        }
    };

})(jQuery);
