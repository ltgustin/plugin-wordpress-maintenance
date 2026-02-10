<?php
/**
Plugin Name:        Weidenhammer - Maintenance
Description:        Maintenance Report button
Version:            1.0.1
Requires at least:  6.4
Requires PHP:       8.1
Author:             Hammer
Author URI:         https://hammer.net
Text Domain:        hm-maintenance
**/

// Security check - prevent direct access to plugin file
defined( 'ABSPATH' ) || exit;

// DEFINES
// Plugin directory and version constants
define( 'HAM_MAINT_PLUGIN_DIR', plugin_dir_path( __DIR__ ) );
define( 'HAM_MAINT_PLUGIN', plugin_dir_path( __FILE__ ) );
define( 'HAM_MAINT_VERSION', '1.0.0' );

/**
 * GETTING SITE NAME
 * Retrieves the site name, handling both single site and multisite installations.
 * For multisite, returns the main site's name.
 * 
 * @return string Site name
 */
function ham_maint_get_site_name() {
    if( is_multisite() ) {
        $main_site_id = get_main_site_id();
        
        switch_to_blog($main_site_id);

        // Get the site name using get_bloginfo
        $site_name = get_bloginfo('name');

        // Restore the current site context
        restore_current_blog();
        
        return $site_name;
    } else {
        return get_bloginfo('name');
    }
}

/**
 * GETTING SITE (MULTISITE) URLS
 * Retrieves site URL(s) with multisite support.
 * 
 * @param bool $all_sites If true, returns all site URLs in multisite (comma-separated). If false, returns only the main/network URL.
 * @return string Site URL(s) as comma-separated string or single URL
 */
function ham_maint_get_site_urls($all_sites = false) {
    if( is_multisite() ) {
        if ($all_sites) {
            $site_urls = array();

            $sites = get_sites();

            // Iterate through each site and add its URL to the array
            foreach ($sites as $site) {
                $site_urls[] = get_home_url($site->blog_id);
            }

            // Return the URLs as a comma-separated string
            return implode(', ', $site_urls);
        } else {
            // Return the main site's URL
            return network_home_url();
        }
    } else {
        return get_home_url();
    }
}

/**
 * GETTING TOTAL USERS
 * Counts the total number of users on the site.
 * 
 * @return int|WP_Error Total user count or WP_Error if query fails
 */
function ham_maint_get_total_users_count() {
    $users = get_users(); // Fetch all users

    if ( is_wp_error( $users ) ) {
        return $users;
    }

    $total_users = count( $users );

    return $total_users;
}

/**
 * GETTING ONLY ADMIN USERS AND LISTING THEM OUT
 * Retrieves all administrator usernames, handling multisite by collecting:
 * - Network super admins
 * - Site administrators from each subsite
 * Duplicates are removed before returning.
 * 
 * @return string Comma-separated list of administrator usernames
 */
function ham_maint_get_admin_users() {
    $usernames = array();
    
    // Check if the site is a multisite
    if (is_multisite()) {
        // Get network administrators (super admins)
        $super_admins = get_super_admins();
        $usernames = array_merge($usernames, $super_admins);

        // Get site administrators from each site
        $sites = get_sites();

        foreach ($sites as $site) {
            switch_to_blog($site->blog_id);

            $args = array(
                'role'    => 'administrator',
                'orderby' => 'user_nicename',
            );

            $users = get_users($args);

            if (!is_wp_error($users)) {
                $site_usernames = wp_list_pluck($users, 'user_login');
                $usernames = array_merge($usernames, $site_usernames);
            }

            restore_current_blog();
        }

        // Remove duplicate usernames to avoid duplicates from network and site admins
        $usernames = array_unique($usernames);
    } else {
        // For a single site, get administrators
        $args = array(
            'role'    => 'administrator',
            'orderby' => 'user_nicename',
        );

        $users = get_users($args);

        if (!is_wp_error($users)) {
            $usernames = wp_list_pluck($users, 'user_login');
        }
    }

    // Join usernames with a comma separator
    $usernames_csv = implode(', ', $usernames);

    return $usernames_csv;
}

/**
 * GETTING ONLY EDITOR USERS AND LISTING THEM OUT
 * Retrieves all editor role usernames from the current site.
 * 
 * @return string|WP_Error Comma-separated list of editor usernames or WP_Error
 */
function ham_maint_get_editor_users() {
    $args = array(
        'role'    => 'editor',
        'orderby' => 'user_nicename',
    );

    $users = get_users( $args );

    if ( is_wp_error( $users ) ) {
        return $users;
    }

    // Extract usernames into an array
    $usernames = wp_list_pluck( $users, 'user_login' );

    // Join usernames with comma separator
    $usernames_csv = implode( ', ', $usernames );

    return $usernames_csv;
}

/**
 * GETTING PLUGINS LIST WITH UPDATE STATUS
 * Checks all installed plugins against WordPress.org API to find available updates.
 * Returns formatted string with plugin name, current version, and latest version.
 * Format: "Plugin Name||current||latest##Plugin Name 2||current||latest"
 * 
 * Note: Only checks plugins available on WordPress.org repository.
 * Premium/private plugins won't be checked.
 * 
 * @return string Formatted string of plugins needing updates, separated by "##"
 */
function ham_maint_get_plugins_list() {
    // Get all installed plugins and their current versions
    $installed_plugins = get_plugins();
    $plugins_to_update = array();

    foreach ( $installed_plugins as $plugin_path => $plugin_info ) {
        $plugin_slug = dirname( $plugin_path ); // Plugin slug
        $current_version = $plugin_info['Version']; // Current version

        require_once( ABSPATH . 'wp-admin/includes/plugin-install.php' );

        // Retrieve plugin information from WordPress.org API to get latest version
        $api = plugins_api( 'plugin_information', array(
            'slug'   => $plugin_slug,
            'fields' => array( 'version' => true ),
        ) );

        if ( is_wp_error( $api ) ) {
            continue; // Skip if unable to fetch plugin information (not on WordPress.org or API error)
        }

        $latest_version = $api->version; // Latest version from WordPress.org

        // Compare versions to determine if update is needed
        if ( version_compare( $latest_version, $current_version, '>' ) ) {
            // Format: Plugin Name||Current Version||Latest Version
            $plugins_to_update[] = "{$plugin_info['Name']}||{$current_version}||{$latest_version}";
        }
    }

    // Return formatted output as a string, separated by "##"
    return implode( "##", $plugins_to_update );
}

/**
 * CHECKING IF MULTISITE
 * Determines if the WordPress installation is a multisite network.
 * 
 * @return string 'Yes' if multisite, 'No' if single site
 */
function ham_maint_is_multisite() {
    $multisite = is_multisite() ? 'Yes' : 'No';
    return $multisite;   
}

/**
 * GETTING THEME NAME AND VERSION
 * Retrieves the active theme name and version in a formatted string.
 * 
 * @return string Theme name and version formatted as "Theme Name / Version"
 */
function ham_maint_get_theme_name_version() {
    $pretty = '';

    $current_theme = wp_get_theme();
    $theme_version = $current_theme->get('Version');
    $pretty = $current_theme .' / '. $theme_version;
    return $pretty;
}

/**
 * GETTING THEME AUTHOR
 * Retrieves the author of the active theme.
 * 
 * @return string Theme author name
 */
function ham_maint_get_theme_author() {
    $pretty = '';
    
    $current_theme = wp_get_theme();
    $theme_author = $current_theme->get('Author');
    return $theme_author;
}

/**
 * CHECKING IF CURRENT USER HAS COMPANY EMAIL
 * Verifies if the current logged-in user has the specific company email address.
 * Used for additional security checks.
 * 
 * @return bool True if user email matches, false otherwise
 */
function ham_maint_check_our_email() {
    $check = '';
    $current_user = wp_get_current_user();

    $check = ($current_user->user_email == 'companyemail@email.com') ? true : false;
    return $check;
}

/**
 * CHECKING FOR ACTIVE BACKUP PLUGIN
 * Detects if UpdraftPlus backup plugin is active.
 * 
 * @return string 'Updraft Plus' if active, 'None' if not active
 */
function ham_maint_backup_active() {
    $backup_plugin_name = 'None';

    if(is_plugin_active('updraftplus/updraftplus.php')) {
        $backup_plugin_name = 'Updraft Plus';
    }

    return $backup_plugin_name;
}

/**
 * CHECKING FOR ACTIVE CACHING PLUGIN
 * Detects if WP Rocket caching plugin is active.
 * Can return either the plugin name or a simple 'Yes' confirmation.
 * 
 * @param bool $setup If true, returns 'Yes' when active. If false, returns plugin name.
 * @return string 'WP Rocket' or 'Yes' if active, 'None' if not active
 */
function ham_maint_caching_active($setup=false) {
    $caching_plugin_name = 'None';

    if(is_plugin_active('wp-rocket/wp-rocket.php')) {
        if($setup) {
            return 'Yes';
        } else {
            return 'WP Rocket';
        }
    }

    return $caching_plugin_name;
}

/**
 * CHECKING IF iTHEMES SECURITY PRO IS ACTIVE
 * Detects if iThemes Security Pro plugin is installed and active.
 * 
 * @return string 'Yes' if active, 'No' if not active
 */
function ham_maint_is_security_active() {
    $security_plugin_active = is_plugin_active('ithemes-security-pro/ithemes-security-pro.php') ? 'Yes' : 'No';

    return $security_plugin_active;
}

/**
 * CHECKING iTHEMES SECURITY PRO SETTINGS
 * Retrieves specific security settings from iThemes Security Pro.
 * Handles different setting types and formats them appropriately.
 * 
 * @param string $setting The security module name (e.g., 'hide-backend', 'wordpress-tweaks')
 * @param string $sub The specific setting key within the module
 * @return string|void Setting value formatted as 'Yes'/'No' for boolean settings, or raw value
 */
function ham_maint_security_setting_check($setting,$sub) {
    // Exit early if iThemes Security Pro is not active
    if(!is_plugin_active('ithemes-security-pro/ithemes-security-pro.php')) return;

    $settings = ITSEC_Modules::get_settings( $setting );

    $subsetting = $settings[$sub];

    // Format hide-backend setting (1 = enabled, 0 = disabled)
    if($setting == 'hide-backend') {
        return ($subsetting == 1) ? 'Yes' : 'No';
    }

    // Format REST API setting (checks if access is restricted)
    if($sub == 'rest_api') {
        return ($subsetting == 'restrict-access') ? 'Yes' : 'No';
    }

    return $subsetting;
}

// ============================================
// GRAVITY FORMS INTEGRATION
// ============================================
// These functions collect Gravity Forms notification data
// to track where form submissions are being sent.

/**
 * HELPER - Check if Gravity Forms is active on a specific site
 * Used in multisite environments to check plugin status per site.
 * 
 * @param int $site_id The blog/site ID to check
 * @return bool True if Gravity Forms is active, false otherwise
 */
function is_gravity_forms_active_on_site($site_id) {
    switch_to_blog($site_id);
    $is_active = is_plugin_active('gravityforms/gravityforms.php');
    restore_current_blog();
    return $is_active;
}

/**
 * HELPER - Get Gravity Forms forms from a specific site
 * Retrieves all active form notifications and their email destinations.
 * Handles both direct email notifications and routing-based notifications.
 * 
 * @param int|null $site_id The blog/site ID (null for current site in single site)
 * @return array Array of formatted form notification strings
 */
function get_forms_from_site($site_id = null) {
    if(is_multisite()) :
        switch_to_blog($site_id);
    endif;

    $forms_list = array();
    $forms = GFAPI::get_forms(); // Get all Gravity Forms

    if (!empty($forms)) {
        foreach ($forms as $form) {
            $notis = $form['notifications']; // Get all notifications for this form
            $sitename = get_bloginfo('name');

            if (!empty($notis)) {
                foreach ($notis as $noti) {
                    // Get admin email (handles both single site and multisite)
                    if ( function_exists('is_multisite') && is_multisite() ) { 
                        $admin_email = get_site_option( 'admin_email' ); 
                    } else {
                        $admin_email = get_option( 'admin_email' ); 
                    }

                    // Handle direct email notifications
                    if (!empty($noti['isActive']) && $noti['toType'] == 'email') {
                        // Replace {admin_email} placeholder with actual admin email
                        $to_email = str_replace('{admin_email}', $admin_email, $noti['to']);
                        // Format: "Site Name - Form Title: Notification Name||email@example.com"
                        $forms_list[] = "{$sitename} - {$form['title']}: {$noti['name']}||{$to_email}";
                    }
                    
                    // Handle routing-based notifications (conditional email routing)
                    if (!empty($noti['isActive']) && $noti['toType'] == 'routing') {
                        $routing_options = array();
                        foreach ($noti['routing'] as $routing_item) {
                            // Replace {admin_email} placeholder in routing emails
                            $routing_email = str_replace('{admin_email}', $admin_email, $routing_item['email']);
                            // Format: "Condition Value - email@example.com"
                            $routing_options[] = "{$routing_item['value']} - {$routing_email}";
                        }
                        $routing = implode(', ', $routing_options);
                        // Format: "Site Name - Form Title: Notification Name||Condition - email, Condition - email"
                        $forms_list[] = "{$sitename} - {$form['title']}: {$noti['name']}||{$routing}";
                    }
                }
            }
        }
    }

    if(is_multisite()) :
        restore_current_blog();
    endif;
    
    return $forms_list;
}

/**
 * GETTING ALL GRAVITY FORMS NOTIFICATIONS
 * Collects form notification data from all sites (multisite) or current site.
 * Aggregates all form notifications into a single formatted string.
 * 
 * @return string|void Formatted string of all form notifications, separated by "##", or void if Gravity Forms not active
 */
function ham_maint_get_forms() {
    // Exit early if Gravity Forms is not active
    if(!is_plugin_active('gravityforms/gravityforms.php')) return;

    $all_forms_list = array();

    if (is_multisite()) {
        // In multisite, collect forms from all sites that have Gravity Forms active
        $sites = get_sites();

        foreach ($sites as $site) {
            if (is_gravity_forms_active_on_site($site->blog_id)) {
                $forms_list = get_forms_from_site($site->blog_id);

                if (!empty($forms_list)) {
                    $all_forms_list = array_merge($all_forms_list, $forms_list);
                }
            }
        }
    } else {
        // If not multisite, just get forms from the current site
        $all_forms_list = get_forms_from_site(get_current_blog_id());
    }

    // Return all forms as a single string, separated by "##"
    return implode("##", $all_forms_list);
}

// ============================================
// MAIN FUNCTION - BUILD MAINTENANCE FORM URL
// ============================================

/**
 * LETS PUT IT ALL TOGETHER NOW
 * Main function that collects all site data and builds the maintenance form URL
 * with all data passed as query string parameters.
 * 
 * This function calls all the data collection functions and formats them
 * into URL parameters that will pre-populate the external maintenance form.
 * 
 * @return string Complete URL with all site data as query parameters
 */
function ham_maint_get_form_url() {
    $maint_link = 'https://maintenance.companydomain.com/';
    
    // Build array of all data to pass to the maintenance form
    $maint_url_args = array(
        'client' => ham_maint_get_site_name(), // Site/client name
        'website' => ham_maint_get_site_urls(false), // Main site URL
        'website_list' => ham_maint_get_site_urls(true), // All site URLs (multisite)
        'plugins' => urlencode(ham_maint_get_plugins_list()), // Plugins needing updates
        'multisite' => ham_maint_is_multisite(), // Multisite status
        'theme_name' => ham_maint_get_theme_name_version(), // Theme name and version
        'theme_author' => ham_maint_get_theme_author(), // Theme author
        'email_check' => ham_maint_check_our_email(), // Email verification
        'total_users' => ham_maint_get_total_users_count(), // Total user count
        'admin_users' => ham_maint_get_admin_users(), // Administrator usernames
        'editor_users' => ham_maint_get_editor_users(), // Editor usernames
        'backup_name' => ham_maint_backup_active(), // Active backup plugin
        'caching_name' => ham_maint_caching_active(false), // Active caching plugin name
        'caching_setup' => ham_maint_caching_active(true), // Caching plugin confirmation
        'security_active' => ham_maint_is_security_active(), // iThemes Security Pro status
        'security_custom_login' => ham_maint_security_setting_check('hide-backend','enabled'), // Custom login URL
        'security_rest' => ham_maint_security_setting_check('wordpress-tweaks','rest_api'), // REST API restrictions
        'form_list' => urlencode(ham_maint_get_forms()), // Gravity Forms notifications
    );
    
    // Build final URL with all query parameters
    return add_query_arg( $maint_url_args, $maint_link );
}

// ============================================
// PLUGIN ADMIN INTERFACE
// ============================================

/**
 * Add "Do Maintenance" button to plugin action links
 * This filter adds a custom action link to the plugin list page.
 */
add_filter('plugin_action_links', 'plugin_action_links', 10, 2);

/**
 * PLUGIN ACTION LINKS FILTER
 * Adds a "Do Maintenance" button to the plugin list page.
 * Only visible to users with @email.com email addresses for security.
 * 
 * @param array $links Existing plugin action links
 * @param string $file Plugin file path
 * @return array Modified links array with maintenance button added
 */
function plugin_action_links($links, $file) {
    $current_user = wp_get_current_user();

    // Only show button if:
    // 1. Links is an array (safety check)
    // 2. This is our plugin file
    // 3. User's email ends with @email.com (company email check)
    if(is_array($links) && 'hammer-maintenance/hammer-maintenance.php' === $file && substr($current_user->user_email, -10) === 'email.com') :
        $maint_url = ham_maint_get_form_url(); // Build URL with all site data
        // Add maintenance button that opens in new tab
        $links['updraftplus_tour'] = '<a target="_blank" href="'.$maint_url.'" class="maintenance-btn">Do Maintenance</a>';
    endif;

    return $links;
}