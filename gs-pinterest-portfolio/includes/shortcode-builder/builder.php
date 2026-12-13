<?php

namespace GSPIN;

// if direct access than exit the file.
defined('ABSPATH') || exit;

class Builder {

    private $option_name = 'gspin_shortcode_prefs';

    /**
     * Preview keys are made by the builder as "gspin_" plus random characters.
     * Only such keys may be read or written as transients.
     *
     * @since  1.9.6
     * @param  mixed $key Preview key.
     * @return bool
     */
    public static function is_valid_preview_key( $key ) {
        return is_string( $key ) && (bool) preg_match( '/^gspin_[a-z0-9]{1,20}$/', $key );
    }

    /**
     * Stops an AJAX request from users who cannot manage the plugin.
     *
     * @since  1.9.6
     * @return void
     */
    private function ajax_require_admin() {
        if ( wp_doing_ajax() && ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorised Request', 'gs-pinterest' ), 403 );
        }
    }

    /**
     * Constructor of the class.
     * 
     * @since 2.0.12
     */
    public function __construct() {

        add_action( 'wp_ajax_gspin_update_shortcode', array( $this, 'update_shortcode' ) );
        add_action( 'wp_ajax_gspin_create_shortcode', array( $this, 'create_shortcode' ) );
        add_action( 'wp_ajax_gspin_clone_shortcode', array( $this, 'clone_shortcode' ) );
        add_action( 'wp_ajax_gspin_get_shortcode', array( $this, 'get_shortcode' ) );
        add_action( 'wp_ajax_gspin_get_shortcodes', array( $this, 'get_shortcodes' ) );
        add_action( 'wp_ajax_gspin_delete_shortcodes', array( $this, 'delete_shortcode' ) );
        add_action( 'wp_ajax_gspin_temp_save_shortcode_settings', array( $this, 'save_temp_shortcode_settings' ) );

        add_action( 'wp_ajax_gspin_get_shortcode_pref', array( $this, 'get_preferences' ) );
        add_action( 'wp_ajax_gspin_save_shortcode_pref', array( $this, 'save_preferences' ) );
        add_action( 'wp_ajax_gspin_sync_data', array( $this, 'sync_pin_data' ) );

        add_action( 'wp_enqueue_scripts', array( $this, 'scripts' ) );
        add_action( 'template_include', array( $this, 'display' ) );
        add_action( 'show_admin_bar', array( $this, 'hide_adminbar' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'admin_scripts' ) );

    }

    /**
     * Enqueue admin scripts.
     * 
     * @since  2.0.12
     * @return void
     */
    public function admin_scripts($hook) {

        if ('toplevel_page_gsp-pinterest-main' != $hook) {
            return;
        }

        wp_register_style(
            'gs-zmdi-fonts',
            GSPIN_PLUGIN_URI . '/assets/libs/material-design-iconic-font/css/material-design-iconic-font.min.css',
            '',
            GSPIN_VERSION,
            'all'
        );

        wp_enqueue_style(
            'gs-pinterest-builder-shortcode',
            GSPIN_PLUGIN_URI . '/assets/admin/css/shortcode.min.css',
            array('gs-zmdi-fonts'),
            GSPIN_VERSION,
            'all'
        );

        $data = array(
            'nonce' => array(
                'create_shortcode'                 => wp_create_nonce('_gspin_create_shortcode_gs_'),
                'clone_shortcode'                 => wp_create_nonce('_gspin_clone_shortcode_gs_'),
                'update_shortcode'                 => wp_create_nonce('_gspin_update_shortcode_gs_'),
                'delete_shortcodes'             => wp_create_nonce('_gspin_delete_shortcodes_gs_'),
                'temp_save_shortcode_settings'     => wp_create_nonce('_gspin_temp_save_shortcode_settings_gs_'),
                'save_shortcode_pref'             => wp_create_nonce('_gspin_save_shortcode_pref_gs_'),
                'sync_data'                     => wp_create_nonce('_gspin_sync_data_gs_'),
            ),
            'ajaxurl'  => admin_url('admin-ajax.php'),
            'adminurl' => admin_url(),
            'siteurl'  => home_url()
        );
        $data['shortcode_settings'] = $this->get_shortcode_default_settings();
        $data['shortcode_options']  = $this->get_shortcode_options();
        $data['translations']       = $this->get_strings();
        $data['preference']         = $this->get_default_prefs();
        $data['preference_options'] = $this->get_preference_options();

        wp_enqueue_script(
            'gs-pinterest-shortcode',
            GSPIN_PLUGIN_URI . '/assets/admin/js/shortcode.min.js',
            array('jquery'),
            GSPIN_VERSION,
            true
        );

        wp_localize_script('gs-pinterest-shortcode', 'GS_PINTEREST_DATA', $data);
    }

    /**
     * Returns $wpdb global variable.
     * 
     * @since  1.10.14
     */
    public function get_wpdb() {
        global $wpdb;

        if (wp_doing_ajax()) {
            $wpdb->show_errors = false;
        }

        return $wpdb;
    }

    /**
     * Get defined database columns.
     * 
     * @since  1.10.14
     * @return array Shortcode table database columns.
     */
    public function get_db_columns() {
        return array(
            'shortcode_name'     => '%s',
            'shortcode_settings' => '%s',
            'created_at'         => '%s',
            'updated_at'         => '%s',
        );
    }

    /**
     * Checks for database errors.
     * 
     * @since  1.10.14
     * @return bool true/false based on the error status.
     */
    public function has_db_error() {
        $wpdb = $this->get_wpdb();

        if ('' === $wpdb->last_error) {
            return false;
        }

        return true;
    }

    /**
     * Returns the shortcode default settings.
     * 
     * @since  2.0.12
     * @return array The predefined default settings for each shortcode.
     */
    public function get_shortcode_default_settings() {
        return array(
            'userid'                  => '',
            'board_name'              => '',
            'count'                   => 20,
            'show_pin_title'          => true,
            'theme'                   => 'gs_pin_theme1',
            'link_target'             => '_blank',
            'columns'                 => '4',
            'columns_mobile'          => '12',
            'columns_mobile_portrait' => '12',
            'columns_tablet'          => '6',
            'gutter'                  => '10',
            'board_width'             => '400',
            'pin_width'               => '80',
            'pin_height'              => '320'
        );
    }

    /**
     * Returns the shortcode by given id.
     * 
     * @since  2.0.12
     * 
     * @param mixed $shortcode_id The shortcode id.
     * @param bool  $is_ajax       Ajax status.
     * 
     * @return array|JSON The shortcode.
     */
    public function _get_shortcode( $shortcode_id, $is_ajax = false ) {
        if ( empty( $shortcode_id ) ) {
            if ( $is_ajax ) wp_send_json_error( __( 'Shortcode ID missing', 'gs-pinterest' ), 400 );
            return false;
        }

        $shortcode = wp_cache_get( 'gspin_shortcode' . $shortcode_id, 'gs_pinterest' );

        // Return the cache if found
        if ( $shortcode !== false ) {
            if ( $is_ajax ) wp_send_json_success( $shortcode );
            return $shortcode;
        }

        $wpdb      = $this->get_wpdb();
        $tableName = plugin()->db->get_shortcodes_table();
        $shortcode = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tableName} WHERE id = %d LIMIT 1", absint($shortcode_id) ), ARRAY_A );

        if ( $shortcode ) {

            $shortcode["shortcode_settings"] = json_decode( $shortcode["shortcode_settings"], true );
            $shortcode["shortcode_settings"] = $this->validate_shortcode_settings( $shortcode["shortcode_settings"] );

            wp_cache_add( 'gspin_shortcode' . $shortcode_id, $shortcode, 'gs_pinterest' );

            if ( $is_ajax ) {
                wp_send_json_success( $shortcode );
            }

            return $shortcode;
        }

        if ( $is_ajax ) {
            wp_send_json_error( __('No shortcode found', 'gs-pinterest'), 404 );
        }

        return false;
    }

    /**
     * Ajax endpoint for get shortcodes.
     * 
     * @since  2.0.12
     * @return JSON The response as json object.
     */
    public function get_shortcodes() {
        $this->ajax_require_admin();

        return $this->fetch_shortcodes( null, wp_doing_ajax() );
    }

    /**
     * Ajax endpoint for get shortcodes.
     * 
     * @since  2.0.12
     * @return JSON The response as json object.
     */
    public function get_shortcodes_as_list() {
        return $this->fetch_shortcodes( null, false );
    }

    /**
     * Fetch shortcodes by given shortcode ids.
     * 
     * @since  2.0.12
     * 
     * @param mixed $shortcode_ids Shortcode ids.
     * @param bool  $is_ajax       Ajax status.
     * @param bool  $minimal        Shortcode minimal result.
     * 
     * @return array|json Fetched shortcodes.
     */
    public function fetch_shortcodes( $shortcode_ids = [], $is_ajax = false, $minimal = false ) {
        $wpdb      = $this->get_wpdb();
        $fields    = $minimal ? 'id, shortcode_name' : '*';
        $tableName = plugin()->db->get_shortcodes_table();

        if ( empty( $shortcode_ids ) ) {
            $shortcodes = wp_cache_get( 'gspin_shortcodes', 'gs_pinterest' );

            if( $shortcodes == false ) {
                $shortcodes = $wpdb->get_results( "SELECT {$fields} FROM {$tableName} ORDER BY id DESC", ARRAY_A );
                wp_cache_add('gspin_shortcodes', $shortcodes, 'gs_pinterest');
            }
            
        } 
        else {
            $how_many     = count( $shortcode_ids );
            $placeholders = array_fill( 0, $how_many, '%d' );
            $format       = implode( ', ', $placeholders );
            $query        = "SELECT {$fields} FROM {$tableName} WHERE id IN($format)";
            $shortcodes   = $wpdb->get_results( $wpdb->prepare( $query, $shortcode_ids ), ARRAY_A );
            
        }

        // check for database error
        if ( $this->has_db_error() ) {
            wp_send_json_error( sprintf( __( 'Database Error: %s' ), $wpdb->last_error ) );
        }

        if ( $is_ajax ) {
            wp_send_json_success( $shortcodes );
        }

        return $shortcodes;
    }

    /**
     * Save shortcode temporary default settings.
     * 
     * @since  2.0.12
     * 
     * @return saved status.
     */
    public function save_temp_shortcode_settings() {
        if ( ! check_admin_referer( '_gspin_temp_save_shortcode_settings_gs_' ) || ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __('Unauthorised Request', 'gs-pinterest'), 401 );
        }

        $temp_key = isset( $_POST[ 'temp_key' ] ) ? sanitize_key( wp_unslash( $_POST[ 'temp_key' ] ) ) : null;
        $shortcode_settings = isset( $_POST[ 'shortcode_settings' ] ) ? wp_unslash( $_POST[ 'shortcode_settings' ] ) : null;
        
        // Only builder preview keys, so no other transient can be overwritten.
        if ( empty( $temp_key ) || ! self::is_valid_preview_key( $temp_key ) ) wp_send_json_error( __('No temp key provided', 'gs-pinterest'), 400 );
        if ( empty( $shortcode_settings ) ) wp_send_json_error( __('No temp settings provided', 'gs-pinterest'), 400 );

        $shortcode_settings = $this->validate_shortcode_settings( $shortcode_settings );
        set_transient( $temp_key, $shortcode_settings, DAY_IN_SECONDS ); // save the transient for 1 day

        wp_send_json_success([
            'message' => __('Temp data saved', 'gs-pinterest'),
        ]);
    }

    /**
     * Validate given shortcode settings.
     * 
     * @since  2.0.12
     * 
     * @param  array $settings
     * @return array Shortcode settings.
     */
    public function validate_shortcode_settings( $shortcode_settings ) {
        $defaults           = $this->get_shortcode_default_settings();
        $shortcode_settings = shortcode_atts( $defaults, (array) $shortcode_settings );

        // Plain values only: no arrays or objects.
        foreach ( $shortcode_settings as $key => $value ) {
            if ( ! is_scalar( $value ) ) $shortcode_settings[ $key ] = $defaults[ $key ];
        }

        $shortcode_settings = array_map( 'sanitize_text_field', $shortcode_settings );

        // Values end up in HTML attributes, CSS, template names and Pinterest URLs, so keep only known values.
        $themes  = [ 'gs_pin_theme1', 'gs_pin_theme_two', 'gs_pin_theme2', 'gs_pin_theme3', 'gs_pin_theme4', 'gs_pin_theme5', 'gs_pin_theme6' ];
        $columns = wp_list_pluck( $this->columns(), 'value' );

        if ( ! in_array( $shortcode_settings['theme'], $themes, true ) ) $shortcode_settings['theme'] = $defaults['theme'];
        if ( ! in_array( $shortcode_settings['link_target'], [ '_blank', '_self' ], true ) ) $shortcode_settings['link_target'] = $defaults['link_target'];

        foreach ( [ 'columns', 'columns_tablet', 'columns_mobile_portrait', 'columns_mobile' ] as $key ) {
            if ( ! in_array( (string) $shortcode_settings[ $key ], $columns, true ) ) $shortcode_settings[ $key ] = $defaults[ $key ];
        }

        $shortcode_settings['userid']         = self::sanitize_pinterest_slug( $shortcode_settings['userid'] );
        $shortcode_settings['board_name']     = self::sanitize_pinterest_slug( $shortcode_settings['board_name'] );
        $shortcode_settings['count']          = min( 250, absint( $shortcode_settings['count'] ) ) ?: $defaults['count'];
        $shortcode_settings['show_pin_title'] = wp_validate_boolean( $shortcode_settings['show_pin_title'] );

        foreach ( [ 'gutter', 'board_width', 'pin_width', 'pin_height' ] as $key ) {
            // Empty board width means auto, so keep it empty.
            $shortcode_settings[ $key ] = '' === $shortcode_settings[ $key ] ? '' : (string) absint( $shortcode_settings[ $key ] );
        }

        return $shortcode_settings;
    }

    /**
     * Keeps a Pinterest username or board name safe for URLs and HTML.
     *
     * @since  1.9.6
     * @param  mixed $value Username or board name.
     * @return string
     */
    public static function sanitize_pinterest_slug( $value ) {
        $value = trim( (string) $value, " \t\n\r\0\x0B/" );
        // No path, query or markup characters.
        return preg_replace( '#[/\\\\?\#&%<>"\'\s]#u', '', $value );
    }

    /**
     * Ajax endpoint for deleting shortcode.
     * 
     * @since  2.0.12
     * @return JSON The response as json object.
     */
    public function delete_shortcode() {
        if ( ! check_admin_referer( '_gspin_delete_shortcodes_gs_' ) || ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorised Request', 'gs-pinterest' ), 401 );
        }

        $ids = isset( $_POST['ids'] ) ? (array) $_POST['ids'] : null;

        if ( empty( $ids ) ) {
            wp_send_json_error( __( 'No shortcode ids provided', 'gs-pinterest' ), 400 );
        }

        $wpdb  = $this->get_wpdb();
        $count = count( $ids );

        $ids = implode( ',', array_map( 'absint', $ids ) );
        $tableName = plugin()->db->get_shortcodes_table();
        $wpdb->query( "DELETE FROM {$tableName} WHERE ID IN($ids)" );

        if ( $this->has_db_error() ) {
            wp_send_json_error( sprintf( __( 'Database Error: %s' ), $wpdb->last_error ), 500 );
        }

        $shortcode_id = ! empty( $_POST[ 'id' ] ) ? absint( $_POST[ 'id' ] ) : null;
        $shortcode    = $this->_get_shortcode( $shortcode_id, false );

        clear_schedule_event( $shortcode, $_POST );

        // Delete the shortcode cache
        wp_cache_delete( 'gspin_shortcodes', 'gs_pinterest' );

        do_action( 'gs_pin_shortcode_deleted' );
        do_action( 'gsp_shortcode_deleted' );

        $m = _n( "Shortcode has been deleted", "Shortcodes have been deleted", $count, 'gs-pinterest' ) ;
        wp_send_json_success( [ 'message' => $m ] );
    }

    /**
     * Ajax endpoint for update shortcode.
     * 
     * @since  2.0.12
     * @return int The numbers of row affected.
     */
    public function update_shortcode( $shortcode_id = null, $nonce = null ) {

        if ( ! $shortcode_id ) {
            $shortcode_id = !empty( $_POST['id']) ? absint( $_POST['id'] ) : null;
        }
            
        if ( ! $nonce ) {
            $nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : null;
        }

        $this->_update_shortcode( $shortcode_id, $nonce, $_POST, true );

    }

    /**
     * Ajax endpoint for update shortcode.
     * 
     * @since  2.0.12
     * @return int The numbers of row affected.
     */
    public function _update_shortcode( $shortcode_id, $nonce, $fields, $is_ajax ) {

        if ( ! wp_verify_nonce( $nonce, '_gspin_update_shortcode_gs_') || ! current_user_can( 'manage_options' ) ) {
            if ( $is_ajax ) wp_send_json_error( __('Unauthorised Request', 'gs-pinterest'), 401 );
            return false;
        }

        if ( empty($shortcode_id) ) {
            if ( $is_ajax ) wp_send_json_error( __('Shortcode ID missing', 'gs-pinterest'), 400 );
            return false;
        }

        $_shortcode = $this->_get_shortcode( $shortcode_id, false );

        $shortcode_id = ! empty( $_POST[ 'id' ] ) ? absint( $_POST[ 'id' ] ) : null;

        if ( empty( $shortcode_id ) ) {
            wp_send_json_error( __('Shortcode ID missing', 'gs-pinterest'), 400 );
        }

        $_shortcode = $this->_get_shortcode( $shortcode_id, false );
        
        if ( empty($_shortcode) ) {
            if ( $is_ajax ) wp_send_json_error( __('No shortcode found to update', 'gs-pinterest'), 404 );
            return false;
        }

        $shortcode_name = !empty( $fields['shortcode_name'] ) ? sanitize_text_field( $fields['shortcode_name'] ) : sanitize_text_field( $_shortcode['shortcode_name'] );
        $shortcode_settings = !empty( $fields['shortcode_settings']) ? wp_unslash( $fields['shortcode_settings'] ) : $_shortcode['shortcode_settings'];
    
        $shortcode_settings  = $this->validate_shortcode_settings( $shortcode_settings );
        $tableName           = plugin()->db->get_shortcodes_table();
        $wpdb                = $this->get_wpdb();
    
        $data = array(
            "shortcode_name"     => $shortcode_name,
            "shortcode_settings" => json_encode( $shortcode_settings ),
            "updated_at" 		    => current_time( 'mysql')
        );

        $update_id = $wpdb->update( $tableName, $data, array( 'id' => absint( $shortcode_id ) ), $this->get_db_columns() );

        if ( $this->has_db_error() ) {
            if ( $is_ajax ) wp_send_json_error( sprintf( __( 'Database Error: %1$s', 'gs-pinterest'), $wpdb->last_error), 500 );
            return false;
        }

        clear_schedule_event( $_shortcode, $_POST );

        // Delete the shortcode cache
        wp_cache_delete( 'gspin_shortcodes', 'gs_pinterest' );
        wp_cache_delete( 'gspin_shortcode' . $shortcode_id, 'gs_pinterest' );

        do_action( 'gs_pin_shortcode_updated', $update_id );
        do_action( 'gsp_shortcode_updated', $update_id );
        
        if ($is_ajax) wp_send_json_success( array(
            'message' => __('Shortcode updated', 'gs-pinterest'),
            'shortcode_id' => $update_id
        ));
    
        return $update_id;
    }

    /**
     * Ajax endpoint for create shortcode.
     * 
     * @since  2.0.12
     * @return json WP json response.
     */
    public function create_shortcode() {
        if ( ! check_admin_referer( '_gspin_create_shortcode_gs_' ) || ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorised Request', 'gs-pinterest' ), 401 );
        }

        $shortcode_name     = ! empty( $_POST[ 'shortcode_name' ] ) ? sanitize_text_field( $_POST[ 'shortcode_name' ] ) : __( 'Untitled', 'gs-pinterest' );
        $shortcode_settings = ! empty( $_POST[ 'shortcode_settings' ] ) ? wp_unslash( $_POST[ 'shortcode_settings' ] ) : '';

        if ( empty( $shortcode_settings ) || ! is_array( $shortcode_settings ) ) {
            wp_send_json_error( __( 'Please configure the settings properly', 'gs-pinterest' ), 206 );
        }

        $shortcode_settings = $this->validate_shortcode_settings( $shortcode_settings );

        $wpdb               = $this->get_wpdb();
        $tableName          = plugin()->db->get_shortcodes_table();

        $data = array(
            "shortcode_name"     => $shortcode_name,
            "shortcode_settings" => json_encode( $shortcode_settings )
        );

        $wpdb->insert( $tableName, $data, $this->get_db_columns() );

        // check for database error
        if ( $this->has_db_error() ) {
            wp_send_json_error( sprintf( __( 'Database Error: %s' ), $wpdb->last_error ), 500 );
        }

        // Delete the shortcode cache
        wp_cache_delete( 'gspin_shortcodes', 'gs_pinterest' );

        do_action( 'gs_pin_shortcode_created', $wpdb->insert_id );
        do_action( 'gsp_shortcode_created', $wpdb->insert_id );

        // send success response with inserted id
        wp_send_json_success( array(
            'message'      => __( 'Shortcode created successfully', 'gs-pinterest' ),
            'shortcode_id' => $wpdb->insert_id
        ));
    }

    /**
     * Ajax endpoint for clone a shortcode.
     * 
     * @since  2.0.12
     * @return json WP json response.
     */
    public function clone_shortcode() {
        if ( ! check_admin_referer( '_gspin_clone_shortcode_gs_' ) || ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorised Request', 'gs-pinterest' ), 401 );
        }

        $clone_id  = ! empty( $_POST[ 'clone_id' ] ) ? absint( $_POST[ 'clone_id' ] ) : '';

        if ( empty( $clone_id ) ) {
            wp_send_json_error( __( 'Clone Id not provided', 'gs-pinterest' ), 400 );
        }

        $clone_shortcode = $this->_get_shortcode( $clone_id, false );

        if ( empty( $clone_shortcode ) ) {
            wp_send_json_error( __( 'No shortcode found to clone.', 'gs-pinterest' ), 404 );
        }

        $shortcode_settings = $clone_shortcode[ 'shortcode_settings' ];
        $shortcode_name     = $clone_shortcode[ 'shortcode_name' ] .' '. __( '- Cloned', 'gs-pinterest' );
        $shortcode_settings = $this->validate_shortcode_settings( $shortcode_settings );

        $wpdb      = $this->get_wpdb();
        $tableName = plugin()->db->get_shortcodes_table();

        $data = array(
            "shortcode_name"     => $shortcode_name,
            "shortcode_settings" => json_encode($shortcode_settings)
        );

        $wpdb->insert(
            $tableName,
            $data,
            $this->get_db_columns()
        );

        if ( $this->has_db_error() ) {
            wp_send_json_error( sprintf( __( 'Database Error: %s' ), $wpdb->last_error ), 500 );
        }

        // Delete the shortcode cache
        wp_cache_delete( 'gspin_shortcodes', 'gs_pinterest' );

        // Get the cloned shortcode
        $shotcode = $this->_get_shortcode( $wpdb->insert_id, false );

        // send success response with inserted id
        wp_send_json_success( array(
            'message'   => __( 'Shortcode cloned successfully', 'gs-pinterest' ),
            'shortcode' => $shotcode,
        ));
    }

    /**
     * Ajax endpoint for get a shortcode.
     * 
     * @since  1.10.14
     * @return void
     */
    public function get_shortcode() {
        $this->ajax_require_admin();

        $shortcode_id = ! empty( $_GET['id']) ? absint( $_GET['id'] ) : null;
        return $this->_get_shortcode( $shortcode_id, wp_doing_ajax() );
    }

    /**
     * Returns themes options.
     * 
     * @since  2.0.12
     * @return array Themes options.
     */
    public function get_themes() {
        $freeThemes = array(
            [
                'label' => __( 'Theme (Pins)', 'gs-pinterest' ),
                'value' => 'gs_pin_theme1'
            ],
            [
                'label' => __( 'Theme (Board)', 'gs-pinterest' ),
                'value' => 'gs_pin_theme_two'
            ]
        );

        $proThemes = array(
            [
                'label' => __( 'Theme 2 (Pin Links - PRO)', 'gs-pinterest' ),
                'value' => 'gs_pin_theme2' 
            ],
            [
                'label' => __( 'Theme 3 (Hover - PRO)', 'gs-pinterest' ),
                'value' => 'gs_pin_theme3'
            ],
            [
                'label' => __( 'Theme 4 (Popup - PRO)', 'gs-pinterest' ),
                'value' => 'gs_pin_theme4'
            ],
            [
                'label' => __( 'Theme 5 (Grayscale - PRO)', 'gs-pinterest' ),
                'value' => 'gs_pin_theme5'
            ],
            [
                'label' => __( 'User Profile (PRO)', 'gs-pinterest' ),
                'value' => 'gs_pin_theme6'
            ]
        );

        if ( ! plugin()->helpers->is_pro_active() ) {
            $prompts = $this->get_theme_prompts();

            $proThemes = array_map( function( $item ) use ( $prompts ) {
                $item['pro']    = true;
                $item['prompt'] = $prompts[ $item['value'] ];
                return $item;
            }, $proThemes );
        }

        return array_merge( $freeThemes, $proThemes );
    }

    /**
     * Returns the upgrade prompt of each Pro theme, shown when a free user selects it.
     * 
     * @since  1.9.5
     * @return array Prompts keyed by theme value.
     */
    public function get_theme_prompts() {
        $prompts = array(
            'gs_pin_theme2' => [
                'title'  => __( 'Pin Links theme is part of Pro.', 'gs-pinterest' ),
                'text'   => __( 'Add a link to every pin, so your pins send visitors where you want them.', 'gs-pinterest' ),
                'button' => __( 'Unlock Pin Links theme', 'gs-pinterest' )
            ],
            'gs_pin_theme3' => [
                'title'  => __( 'Hover theme is part of Pro.', 'gs-pinterest' ),
                'text'   => __( 'Show pin details only when visitors hover, for a cleaner grid.', 'gs-pinterest' ),
                'button' => __( 'Unlock Hover theme', 'gs-pinterest' )
            ],
            'gs_pin_theme4' => [
                'title'  => __( 'Popup theme is part of Pro.', 'gs-pinterest' ),
                'text'   => __( 'Let visitors open pins in a lightbox on your site instead of leaving for Pinterest.', 'gs-pinterest' ),
                'button' => __( 'Unlock Popup theme', 'gs-pinterest' )
            ],
            'gs_pin_theme5' => [
                'title'  => __( 'Grayscale theme is part of Pro.', 'gs-pinterest' ),
                'text'   => __( 'Show pins in black and white that turn to color on hover, to match a minimal design.', 'gs-pinterest' ),
                'button' => __( 'Unlock Grayscale theme', 'gs-pinterest' )
            ],
            'gs_pin_theme6' => [
                'title'  => __( 'User Profile theme is part of Pro.', 'gs-pinterest' ),
                'text'   => __( 'Show your Pinterest profile header above your pins.', 'gs-pinterest' ),
                'button' => __( 'Unlock User Profile theme', 'gs-pinterest' )
            ]
        );

        return array_map( function( $prompt ) {
            $prompt['url']         = pricing_url( 'theme-select' );
            $prompt['preview_url'] = pricing_url( 'builder-preview' );
            return $prompt;
        }, $prompts );
    }

    /**
     * Returns link types options.
     * 
     * @since  2.0.12
     * @return array Link type options.
     */
    public function get_link_types() {
        return array(
            array(
                'value' => '_blank',
                'label' => __( 'New Tab', 'gs-pinterest' )
            ),
            array(
                'value' => '_self',
                'label' => __( 'Same Window', 'gs-pinterest' )
            )
        );
    }

    /**
     * Retrives WP registered possible thumbnail sizes.
     * 
     * @since  1.10.14
     * @return array   image sizes.
     */
    public function get_possible_thumbnail_sizes() {
        $sizes = get_intermediate_image_sizes();

        if ( empty($sizes) ) {
            return [];
        }

        $result = [];
        foreach ( $sizes as $size ) {
            $result[] = [
                'label' => ucwords( preg_replace('/_|-/', ' ', $size) ),
                'value' => $size
            ];
        }
        
        return $result;
    }

    /**
     * Returns predefined columns
     * 
     * @since  2.0.12
     * @return array Predefined columns.
     */
    public function columns() {
        return array(
            array(
                'label' => __( '1 Column', 'gs-pinterest' ),
                'value' => '12'
            ),
            array(
                'label' => __( '2 Columns', 'gs-pinterest' ),
                'value' => '6'
            ),
            array(
                'label' => __( '3 Columns', 'gs-pinterest' ),
                'value' => '4'
            ),
            array(
                'label' => __( '4 Columns', 'gs-pinterest' ),
                'value' => '3'
            ),
            array(
                'label' => __( '5 Columns', 'gs-pinterest' ),
                'value' => '2_4'
            ),
            array(
                'label' => __( '6 Columns', 'gs-pinterest' ),
                'value' => '2'
            )
        );
    }

    /**
     * Returns default options.
     * 
     * @since  2.0.12
     * @return array Default options.
     */
    public function get_shortcode_options() {

        return [
            'themes'                      => $this->get_themes(),
            'link_targets'                => $this->get_link_types(),
            'gs_member_thumbnail_sizes'   => $this->get_possible_thumbnail_sizes(),
            
            // responsive
            'columns'                 => $this->columns(),
            'columns_tablet'          => $this->columns(),
            'columns_mobile_portrait' => $this->columns(),
            'columns_mobile'          => $this->columns(),
            'order' => array(
                array(
                    'label' => __( 'DESC', 'gs-pinterest' ),
                    'value' => 'DESC'
                ),
                array(
                    'label' => __( 'ASC', 'gs-pinterest' ),
                    'value' => 'ASC'
                )
            )
        ];
    }
    
    /**
     * Ajax endpoint for retriving shortcode preferences.
     * 
     * @since 2.0.12
     */
    public function _get_preferences( $is_ajax = false ) {

        $pref = get_option( $this->option_name );

        if ( empty( $pref ) ) {
            $pref = $this->get_default_prefs();
            $this->save( $pref, false );
        }

        if ( $is_ajax ) {
            wp_send_json_success( $pref );
        }

        return $pref;
    }

    /**
     * Ajax endpoint for retriving shortcode preferences.
     * 
     * @since 2.0.12
     */
    public function get_preferences() {
        $this->ajax_require_admin();

        return $this->_get_preferences( wp_doing_ajax() );
    }

    /**
     * Ajax endpoint for saving shortcode preferences.
     * 
     * @since 2.0.12
     */
    public function save_preferences() {

        check_ajax_referer( '_gspin_save_shortcode_pref_gs_', '_wpnonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorised Request', 'gs-pinterest' ), 403 );
        }

        if ( empty($_POST['prefs']) || ! is_array( $_POST['prefs'] ) ) {
            wp_send_json_error( __( 'No preference provided', 'gs-pinterest' ), 400 );
        }

        $this->save( wp_unslash( $_POST['prefs'] ), true );
    }

    public function sync_pin_data() {

        check_ajax_referer( '_gspin_sync_data_gs_', '_wpnonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorised Request', 'gs-pinterest' ), 403 );
        }

        $status = plugin()->pinterest->sync_all_shortcode_pins();

        if ( $status ) wp_send_json_success('Synced successfully');

        wp_send_json_error();
        
    }

    /**
     * Get shortcode preferences options.
     * 
     * @since  2.0.12
     * @return array
     */
    public function get_preference_options() {
        
        return [
            'sync_interval' => $this->sync_interval()
        ];
    }

    public function sync_interval() {
        return [
            [
                'label' => __( '1 Day', 'gs-pinterest' ),
                'value' => 'daily'
            ],
            [
                'label' => __( '7 Days', 'gs-pinterest' ),
                'value' => 'weekly'
            ],
            [
                'label' => __( '15 Days', 'gs-pinterest' ),
                'value' => 'fifteen_days'
            ],
            [
                'label' => __( 'Never', 'gs-pinterest' ),
                'value' => 'never_sync'
            ]
        ];
    }

    /**
     * Get default shortcode preferences.
     * 
     * @since  2.0.12
     * @return array
     */
    public function get_default_prefs() {
        return array(
            'sync_interval'     => 'weekly',
            'gspin_custom_css'  => '',
            'hide_repin_button' => false,
            'disable_lazy_load' => true,
            'lazy_load_class'   => 'skip-lazy'
        );
    }

    /**
     * Helper method for saving shortcode preferences.
     * 
     * @since  2.0.12
     * @return wp_json response.
     */
    public function save( $settings, $is_ajax ) {
        
        $settings = $this->validate( $settings );

        $prev_settings = $settings;
        $current_settings = get_option( 'gspin_shortcode_prefs', [] );
        
        $status = update_option( 'gspin_shortcode_prefs', $settings, 'yes' );

        if( $status ) {

            if( empty($prev_settings['sync_interval']) || empty($current_settings['sync_interval']) || $prev_settings['sync_interval'] !== $current_settings['sync_interval'] ) {

                $shortcodes = $this->fetch_shortcodes();

                foreach( $shortcodes as $shortcode ) {

                    clear_schedule_event( $shortcode );
                }

            }
        }

        do_action( 'gspin_preference_update' );
        do_action('gsp_preference_update');

        if ( $is_ajax ) wp_send_json_success( __( 'Preference saved', 'gs-pinterest' ) );
    }

    public function validate( Array $settings ) {

        // Only known preferences are kept.
        $settings = array_intersect_key( $settings, $this->get_default_prefs() );

        foreach ( $settings as $setting_key => $setting_val ) {
            if ( ! is_scalar( $setting_val ) ) $setting_val = '';
            switch ( $setting_key ) {
                case 'gspin_custom_css' :
                    $settings[ $setting_key ] = wp_strip_all_tags( $setting_val );
                    break;
                case 'hide_repin_button' :
                    $settings[ $setting_key ] = wp_validate_boolean( $setting_val );
                    break;
                case 'disable_lazy_load' :
                    $settings[ $setting_key ] = wp_validate_boolean( $setting_val );
                    break;
                case 'sync_interval' :
                    $intervals = wp_list_pluck( $this->sync_interval(), 'value' );
                    $settings[ $setting_key ] = in_array( $setting_val, $intervals, true ) ? $setting_val : 'weekly';
                    break;
                case 'lazy_load_class' :
                    // A list of CSS class names.
                    $settings[ $setting_key ] = implode( ' ', array_filter( array_map( 'sanitize_html_class', preg_split( '/\s+/', (string) $setting_val ) ) ) );
                    break;
                default:
                $settings[ $setting_key ] = sanitize_text_field( $setting_val );
            }
        }
        
        return $settings;
    }

    /**
     * Get shortcode preferences.
     * 
     * @since 2.0.12
     * 
     * @param  bool         $is_ajax If want the reponse as ajax response.
     * @return wp_json|array 
     */
    public function get( $key, $default = '' ) {
        $pref = $this->_get_preferences( false );
        return $pref[ $key ] ?? $default;
    }

    /**
     * Plugin dashboard strings.
     * 
     * @since  2.0.12
     * @return array Array of the plugin dashboard strings.
     */
    public function get_strings() {
        return [
            'user-id'                      => __( 'Username', 'gs-pinterest' ),
            'user-id--help'                => __( 'Your Pinterest username, the part after pinterest.com/ in your profile link.', 'gs-pinterest' ),
            'board-name'                   => __( 'Board Name', 'gs-pinterest' ),
            'board-name--help'             => __( 'Show pins from one board. Use the board name from its link, such as my-board. Leave empty to show pins from the whole profile. Required for Theme (Board).', 'gs-pinterest' ),
            'count'                        => __( 'Number of Pins', 'gs-pinterest' ),
            'count--help'                  => __( 'How many pins to show. The default is 20, and up to 250 can be loaded.', 'gs-pinterest' ),
            'theme'                        => __( 'Theme', 'gs-pinterest' ),
            'theme--help'                  => __( 'Choose how your pins are displayed. Themes marked PRO need GS Pinterest Portfolio Pro.', 'gs-pinterest' ),
            'link-target'                  => __( 'Pins Link Target', 'gs-pinterest' ),
            'link-target--help'            => __( 'Choose whether pin links open in a new tab or the same window. Works with Pro themes.', 'gs-pinterest' ),
            'pin-title'                    => __( 'Pin Title', 'gs-pinterest' ),
            'pin-title--help'              => __( 'Show the title of each pin. Works with Pro themes.', 'gs-pinterest' ),
            'gutter'                       => __( 'Gutter', 'gs-pinterest' ),
            'gutter--help'                 => __( 'Space between pins in pixels. The default is 10.', 'gs-pinterest' ),
            'board_width'                  => __( 'Board Width (px)', 'gs-pinterest' ),
            'board_width--help'            => __( 'Width of the board in pixels, 130 or more. Leave empty to fit the available space.', 'gs-pinterest' ),
            'pin_height'                   => __( 'Scale Height (px)', 'gs-pinterest' ),
            'pin_height--help'             => __( 'Height of the board in pixels, 60 or more.', 'gs-pinterest' ),
            'pin_width'                    => __( 'Scale Width (px)', 'gs-pinterest' ),
            'pin_width--help'              => __( 'Width of each pin image in the board in pixels, 60 or more.', 'gs-pinterest' ),

            'custom-css'                    => __('Custom CSS', 'gs-pinterest'),
            'custom-css--help'              => __('Add your own CSS to change how the plugin looks on your site.', 'gs-pinterest'),
            'preference'                    => __('Preference', 'gs-pinterest'),
            'sync_interval'                 => __( 'Sync Interval', 'gs-pinterest' ),
            'sync_interval--help'           => __( 'How often pins update automatically from Pinterest. Choose Never to update them only from the Tools page.', 'gs-pinterest' ),
            // responsive labels 
            'columns'                       => __('Desktop Columns', 'gs-pinterest'),
            'columns--help'                 => __('How many pins to show per row on desktop screens.', 'gs-pinterest'),
            'columns-tablet'                => __('Tablet Columns', 'gs-pinterest'),
            'columns-tablet--help'          => __('How many pins to show per row on tablets.', 'gs-pinterest'),
            'columns-mobile-portrait'       => __('Portrait Mobile Columns', 'gs-pinterest'),
            'columns-mobile-portrait--help' => __('How many pins to show per row on large phones held upright.', 'gs-pinterest'),
            'columns-mobile'                => __('Mobile Columns', 'gs-pinterest'),
            'columns-mobile--help'          => __('How many pins to show per row on small phones.', 'gs-pinterest'),

            'hide-repin-button'             => __('Hide Repin Button', 'gs-pinterest'),
            'hide-repin-button--help'       => __('Hide the Pinterest Save button on pins shown in widgets.', 'gs-pinterest'),
            'disable-lazy-load'             => __('Disable Lazy Load', 'gs-pinterest'),
            'disable-lazy-load--help'       => __('Stop lazy load plugins from delaying your pin images.', 'gs-pinterest'),
            'lazy-load-class'               => __('Lazy Load Class', 'gs-pinterest'),
            'lazy-load-class--help'         => __('CSS class added to pin images so your lazy load plugin skips them. Separate multiple classes with spaces.', 'gs-pinterest'),
            'save-preference'               => __('Save Preference', 'gs-pinterest'),
            'sync-data'                     => __( 'Sync Pinterest Data', 'gs-pinterest' ),
            'sync-data-button'              => __( 'SYNC DATA NOW', 'gs-pinterest' ),
            'sync-data-text'                => __( 'Get the latest pins for all your shortcodes right away. Use this if new pins are not showing or images are missing.', 'gs-pinterest' ),
            'sync-data-hint'                => __( 'Want to change how often pins sync automatically?', 'gs-pinterest' ),
            'sync-data-preferences'         => __( 'Open Preferences', 'gs-pinterest' ),
            'sync-data-syncing'             => __( 'Syncing...', 'gs-pinterest' ),
            'sync-data-failed'              => __( 'Sync failed. Please try again.', 'gs-pinterest' ),
            'shortcodes'                    => __('Shortcodes', 'gs-pinterest'),
            'shortcode'                     => __('Shortcode', 'gs-pinterest'),
            'shortcode--help'               => __('Copy this shortcode and paste it into any page, post or widget to show your pins.', 'gs-pinterest'),
            'global-settings-label'         => __('Global settings which are going to work on the whole plugin.', 'gs-pinterest'),
            'all-shortcodes'                => __('All shortcodes', 'gs-pinterest'),
            'create-new-shortcode'          => __('Create New Shortcode', 'gs-pinterest'),
            'name'                          => __('Name', 'gs-pinterest'),
            'action'                        => __('Action', 'gs-pinterest'),
            'actions'                       => __('Actions', 'gs-pinterest'),
            'edit'                          => __('Edit', 'gs-pinterest'),
            'clone'                         => __('Clone', 'gs-pinterest'),
            'delete'                        => __('Delete', 'gs-pinterest'),
            'delete-all'                    => __('Delete All', 'gs-pinterest'),
            'general-settings'              => __('General Settings', 'gs-pinterest'),
            'style-settings'                => __('Style Settings', 'gs-pinterest'),
            'query-settings'                => __('Query Settings', 'gs-pinterest'),
            'shortcode-name'                => __('Shortcode Name', 'gs-pinterest'),
            'shortcode-name--help'          => __('A name to help you find this shortcode in your list. It is not shown on your site.', 'gs-pinterest'),
            'save-shortcode'                => __('Save Shortcode', 'gs-pinterest'),
            'preview-shortcode'             => __('Preview Shortcode', 'gs-pinterest'),
            'pro-preview-text'              => __('Preview only. Save this theme with GS Pinterest Portfolio Pro: Popup, Hover, Pin Links, Grayscale and User Profile themes. Plans from $49/year, 7-day refund.', 'gs-pinterest'),
            'pro-preview-layout'            => __('Your pins are shown in the default layout below.', 'gs-pinterest'),
            'pro-preview-button'            => __('See Pro plans', 'gs-pinterest'),
            'pro-save-blocked'              => __('This theme can only be saved with Pro. Choose a free theme to save this shortcode.', 'gs-pinterest')
        ];
    }

    /**
     * Enqueue scripts for the preview only.
     * 
     * @since  2.0.12
     * @return void
     */
    public function scripts( $hook ) {
        if ( ! plugin()->helpers->is_preview() ) {
            return;
        }

        wp_enqueue_style(
            'gs-pinterest-shortcode-preview',
            GSPIN_PLUGIN_URI . '/assets/admin/css/shortcode-preview.min.css',
            '', GSPIN_VERSION, 'all'
        );
    }

    /**
     * Displays the shortcode preview.
     * 
     * @since  2.0.12
     * @return void
     */
    public function display( $template ) {
        global $wp, $wp_query;
        
        if ( plugin()->helpers->is_preview() ) {
            // Create our fake post
            $post_id              = 0;
            $post                 = new \stdClass();
            $post->ID             = $post_id;
            $post->post_author    = 1;
            $post->post_date      = current_time( 'mysql' );
            $post->post_date_gmt  = current_time( 'mysql', 1 );
            $post->post_title     = __( 'Shortcode Preview', 'gs-pinterest' );
            $post->post_content   = '[gs_pinterest preview="yes" id="' . esc_attr( sanitize_key( wp_unslash( $_REQUEST['gspin_shortcode_preview'] ) ) ) . '"]';
            $post->post_status    = 'publish';
            $post->comment_status = 'closed';
            $post->ping_status    = 'closed';
            $post->post_name      = 'fake-page-' . rand( 1, 99999 ); // append random number to avoid clash
            $post->post_type      = 'page';
            $post->filter         = 'raw'; // important!

            // Convert to WP_Post object
            $wp_post = new \WP_Post( $post );

            // Add the fake post to the cache
            wp_cache_add( $post_id, $wp_post, 'posts' );

            // Update the main query
            $wp_query->post                 = $wp_post;
            $wp_query->posts                = array( $wp_post );
            $wp_query->queried_object       = $wp_post;
            $wp_query->queried_object_id    = $post_id;
            $wp_query->found_posts          = 1;
            $wp_query->post_count           = 1;
            $wp_query->max_num_pages        = 1; 
            $wp_query->is_page              = true;
            $wp_query->is_singular          = true; 
            $wp_query->is_single            = false; 
            $wp_query->is_attachment        = false;
            $wp_query->is_archive           = false; 
            $wp_query->is_category          = false;
            $wp_query->is_tag               = false; 
            $wp_query->is_tax               = false;
            $wp_query->is_author            = false;
            $wp_query->is_date              = false;
            $wp_query->is_year              = false;
            $wp_query->is_month             = false;
            $wp_query->is_day               = false;
            $wp_query->is_time              = false;
            $wp_query->is_search            = false;
            $wp_query->is_feed              = false;
            $wp_query->is_comment_feed      = false;
            $wp_query->is_trackback         = false;
            $wp_query->is_home              = false;
            $wp_query->is_embed             = false;
            $wp_query->is_404               = false; 
            $wp_query->is_paged             = false;
            $wp_query->is_admin             = false;
            $wp_query->is_preview           = false; 
            $wp_query->is_robots            = false; 
            $wp_query->is_posts_page        = false;
            $wp_query->is_post_type_archive = false;

            // Update globals
            $GLOBALS['wp_query'] = $wp_query;
            $wp->register_globals();

            include GSPIN_PLUGIN_DIR . 'includes/shortcode-builder/preview.php';

            return;
        }

        return $template;
    }

    /**
     * Hide admin bar from the preview window.
     * 
     * @since  2.0.12
     * @return bool
     */
    public function hide_adminbar( $visibility ) {
        if ( plugin()->helpers->is_preview() ) {
            return false;
        }

        return $visibility;
    }
}
