<?php
/**
 * Archiver Cache upstream archive service fetchers and CDX response parsers.
 */

if (!defined('ABSPATH')) {
    exit;
}

trait Archiver_Cache_Fetcher_Trait {

    /**
     * Fetch and cache snapshots from archive service
     */
    public function fetch_and_cache_snapshots($url, $service = 'wenpai') {
        $snapshots = $this->fetch_from_archive_service($url, $service);

        if ($snapshots !== false && !empty($snapshots)) {
            $this->save_snapshots($url, $snapshots, $service);
            return true;
        }

        return false;
    }

    /**
     * Fetch data from archive service
     */
    private function fetch_from_archive_service($url, $service = null) {
        if (!$service) {
            $service = get_option('archiver_primary_service', 'wenpai');
        }

        $services = $this->get_available_services();
        if (!isset($services[$service])) {
            return false;
        }

        switch ($service) {
            case 'wayback':
                return $this->fetch_from_wayback($url);

            case 'wenpai':
                return $this->fetch_from_wenpai($url);

            case 'archive_today':
                return $this->fetch_from_archive_today($url);

            default:
                return false;
        }
    }

    /**
     * Fetch data from Wayback Machine
     */
    private function fetch_from_wayback($url) {
        $services = $this->get_available_services();

        $api_url = add_query_arg([
            'url' => $url,
            'output' => 'json',
            'limit' => 20,
            'fl' => 'timestamp,original,statuscode,mimetype,length'
        ], $services['wayback']['fetch_url']);

        $response = wp_safe_remote_get($api_url, [
            'timeout' => 15,
            'redirection' => 2,
            'sslverify' => true,
            'headers' => [
                'User-Agent' => 'WP-Archiver/' . ARCHIVER_VERSION . ' (WordPress/' . get_bloginfo('version') . ')'
            ]
        ]);

        if (is_wp_error($response)) {
            if (function_exists('archiver_handle_error')) {
                archiver_handle_error('Wayback API error: ' . $response->get_error_message());
            }
            return false;
        }

        $response_code = wp_remote_retrieve_response_code($response);
        if ($response_code !== 200) {
            if (function_exists('archiver_handle_error')) {
                archiver_handle_error('Wayback API returned status: ' . $response_code);
            }
            return false;
        }

        $body = wp_remote_retrieve_body($response);
        if (empty($body)) {
            return false;
        }

        $data = json_decode($body, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            if (function_exists('archiver_handle_error')) {
                archiver_handle_error('Wayback API JSON decode error: ' . json_last_error_msg());
            }
            return false;
        }

        if (empty($data) || !is_array($data)) {
            return array(); // Return empty array instead of false
        }

        return $this->process_wayback_response($data);
    }

    /**
     * Fetch data from WenPai Archive
     */
    private function fetch_from_wenpai($url) {
        $services = $this->get_available_services();

        $api_url = add_query_arg([
            'url' => $url,
            'output' => 'json',
            'limit' => 20,
            'fl' => 'timestamp,original,statuscode'
        ], $services['wenpai']['fetch_url']);

        $response = wp_safe_remote_get($api_url, [
            'timeout' => 15,
            'redirection' => 2,
            'sslverify' => true,
            'headers' => [
                'User-Agent' => 'WP-Archiver/' . ARCHIVER_VERSION . ' (WordPress/' . get_bloginfo('version') . ')'
            ]
        ]);

        if (is_wp_error($response)) {
            if (function_exists('archiver_handle_error')) {
                archiver_handle_error('WenPai API error: ' . $response->get_error_message());
            }
            return false;
        }

        $response_code = wp_remote_retrieve_response_code($response);
        if ($response_code !== 200) {
            if (function_exists('archiver_handle_error')) {
                archiver_handle_error('WenPai API returned status: ' . $response_code);
            }
            return false;
        }

        $body = wp_remote_retrieve_body($response);
        if (empty($body)) {
            return array(); // Return empty array instead of false
        }

        $data = json_decode($body, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            // Try to parse as plain text (CDX format)
            return $this->parse_cdx_response($body);
        }

        if (empty($data) || !is_array($data)) {
            return array();
        }

        return $this->process_wayback_response($data); // Use same processing method
    }

    /**
     * Parse CDX format response
     */
    private function parse_cdx_response($body) {
        $lines = explode("\n", trim($body));
        if (empty($lines)) {
            return array();
        }

        $snapshots = array();
        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line)) continue;

            $parts = preg_split('/\s+/', $line);
            if (count($parts) >= 3) {
                $snapshots[] = array(
                    'timestamp' => $parts[1],
                    'original' => $parts[2],
                    'statuscode' => isset($parts[4]) ? $parts[4] : '200'
                );
            }
        }

        return array_reverse(array_slice($snapshots, -20)); // Return latest 20
    }

    /**
     * Process Wayback Machine response
     */
    private function process_wayback_response($data) {
        if (count($data) < 2) {
            return array();
        }

        $headers = array_shift($data);
        $snapshots = array();

        // Only take latest 20 entries
        $data = array_slice($data, -20);

        foreach ($data as $row) {
            $snapshot = array();
            foreach ($row as $i => $value) {
                if (isset($headers[$i])) {
                    $snapshot[$headers[$i]] = $value;
                }
            }

            // Filter out failed snapshots
            if (isset($snapshot['statuscode']) && $snapshot['statuscode'] === '200') {
                $snapshots[] = $snapshot;
            } elseif (!isset($snapshot['statuscode'])) {
                // Include if no status code (assume success)
                $snapshots[] = $snapshot;
            }
        }

        return array_reverse($snapshots);
    }

    /**
     * Fetch data from Archive.today
     */
    private function fetch_from_archive_today($url) {
        // Archive.today doesn't have official API, return empty array
        // But can still trigger save
        return array();
    }
}
