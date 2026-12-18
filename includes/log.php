<?php

if ( ! function_exists( 'dt_write_log' ) ) {
    /**
     * Writes a string, array or object to the debug log when WP_DEBUG is on.
     *
     * @param $log
     */
    function dt_write_log( $log ) {
        if ( true === WP_DEBUG ) {
            if ( is_array( $log ) || is_object( $log ) ) {
                error_log( print_r( $log, true ) );
            } else {
                error_log( $log );
            }
        }
    }
}

class Network_Dashboard_Remote_Log {
    const MAX_VALUE_LENGTH = 1000;
    const MAX_PAYLOAD_KEYS = 20;

    public static function log( $params ) {
        $sites = Site_Link_System::get_list_of_sites_by_type( [ 'network_dashboard_sending' ], 'post_ids' );
        if ( empty( $sites ) ) {
            return new WP_Error( __METHOD__, 'No sites configured for Network Dashboard', [ 'status' => 418 ] );
        }

        $action = self::clean_string( $params['action'] ?? '', 100 );
        if ( empty( $action ) ) {
            return new WP_Error( __METHOD__, 'No action parameter found', [ 'status' => 400 ] );
        }
        $category = self::clean_string( $params['category'] ?? '', 100 );
        if ( empty( $category ) ) {
            return new WP_Error( __METHOD__, 'No category parameter found', [ 'status' => 400 ] );
        }

        /* BUILD DATA PACKET FOR POSTING */
        $data = [
            [
                'site_id' => dt_network_site_id(),
                'action' => $action,
                'category' => $category,
                'location_type' => '',
                'location_value' => '',
                'payload' => [],
                'timestamp' => time()
            ]
        ];

        // extra data- variables
        $keys = array_keys( $params );
        foreach ( $keys as $key ){
            if ( 'data' === substr( $key, 0, 4 ) ){
                $explode = explode( '-', $key );
                if ( ! isset( $explode[1] ) ) {
                    continue;
                }
                if ( count( $data[0]['payload'] ) >= self::MAX_PAYLOAD_KEYS ) {
                    break;
                }
                $value = self::clean_string( $params[$key], self::MAX_VALUE_LENGTH );
                if ( null === $value ) {
                    continue;
                }
                $data[0]['payload'][ self::clean_string( $explode[1], 50 ) ] = $value;
            }
        }

        // set location info (ip, grid, complete)
        if ( isset( $params['location_type'] ) && 'complete' === $params['location_type'] ) {
            $data[0]['location_type'] = 'complete';
            $location_value = [];
            foreach ( [ 'lng', 'lat', 'level', 'label', 'grid_id' ] as $field ) {
                $location_value[ $field ] = self::clean_string( $params[ $field ] ?? '', 100 ) ?? '';
            }
            $data[0]['location_value'] = $location_value;
        }
        else if ( isset( $params['location_type'] ) && 'grid' === $params['location_type'] ) {
            $data[0]['location_type'] = 'grid';
            $data[0]['location_value'] = self::clean_string( $params['grid_id'] ?? '', 100 ) ?? '';
        } else {
            $ip_address = self::get_real_ip_address();
            $data[0]['location_type'] = 'ip';
            $data[0]['location_value'] = $ip_address;
        }

        /* POST DATA TO ALL AVAILABLE NETWORK DASHBOARD CONNECTIONS */
        $reply = [];
        foreach ( $sites as $site ) {
            $site_vars = Site_Link_System::get_site_connection_vars( $site );
            if ( is_wp_error( $site_vars ) ) {
                dt_write_log( $site_vars );
                return $site_vars;
            }

            $args = [
                'method' => 'POST',
                'body' => [
                    'transfer_token' => $site_vars['transfer_token'],
                    'data' => $data
                ]
            ];
            $response = wp_remote_post( 'https://' . $site_vars['url'] . '/wp-content/plugins/disciple-tools-network-dashboard/public/log.php', $args );

            if ( ! is_wp_error( $response ) ) {
//                dt_write_log( json_decode( $response['body'], true ) );
                $reply[] = true;
            } else {
//                dt_write_log($response);
//                dt_write_log($site_vars);
                $reply[] = false;
            }
        }
        return [ 'success' => ! in_array( false, $reply, true ) ];
    }

    /**
     * Returns a sanitized string cut to $max_length, or null when the value is not a scalar.
     */
    private static function clean_string( $value, int $max_length ) {
        if ( ! is_scalar( $value ) ) {
            return null;
        }
        return mb_substr( sanitize_text_field( (string) $value ), 0, $max_length );
    }

    public static function get_real_ip_address() {
        $ip = '';
        if ( ! empty( $_SERVER['HTTP_CLIENT_IP'] ) )   //check ip from share internet
        {
            $ip = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CLIENT_IP'] ) );
        } else if ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) )   //to check ip is pass from proxy
        {
            $ip = sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) );
        } else if ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
            $ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
        }

        return $ip;
    }
}
