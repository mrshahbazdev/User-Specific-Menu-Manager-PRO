<?php
/**
 * Plugin Name:       User Specific Menu Manager PRO
 * Plugin URI:        https://github.com/mrshahbaznnsd/user-specific-menu-manager-pro
 * Description:       An advanced menu manager that allows administrators to assign specific admin menus to individual users, featuring just-in-time permissions to prevent access errors.
 * Version:           7.0.0
 * Author:            Mr. Shahbaz
 * Author URI:        https://github.com/mrshahbaznnsd
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       usm-pro
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'USM_PRO_ROLE', 'custom_restricted_user' );

// === 1. Activation: Create the role ===
register_activation_hook( __FILE__, function() {
    add_role( USM_PRO_ROLE, 'Custom Restricted User', ['read' => true, 'upload_files' => true] );
    flush_rewrite_rules();
});

// === 2. Admin Page Setup & Saving Logic ===
add_action( 'admin_menu', function() {
    add_users_page('User Menu Assignments', 'Menu Assignments', 'manage_options', 'usm-pro-assign', 'usm_pro_render_page');
});

add_action( 'admin_init', function() {
    if ( isset( $_POST['usm_pro_save_nonce'] ) && wp_verify_nonce( $_POST['usm_pro_save_nonce'], 'usm_pro_save_action' ) && current_user_can('manage_options') ) {
        $user_id = intval( $_POST['user_id'] );
        $menus = isset( $_POST['usm_pro_menus'] ) ? array_map( 'sanitize_text_field', $_POST['usm_pro_menus'] ) : [];
        $menus = array_unique(array_merge($menus, ['index.php', 'profile.php']));
        update_user_meta( $user_id, 'usm_pro_allowed_menus', $menus );
        wp_redirect( admin_url('users.php?page=usm-pro-assign&user_id=' . $user_id . '&status=saved') );
        exit;
    }
});

// === 3. Render the Admin Page UI (with Collapsible Feature) ===
function usm_pro_render_page() {
    global $menu, $submenu;
    $users = get_users( ['role' => USM_PRO_ROLE, 'orderby' => 'display_name'] );
    $selected_user_id = isset( $_GET['user_id'] ) ? intval( $_GET['user_id'] ) : 0;
    
    echo '<div class="wrap"><h1>👥 User Menu Assignments</h1>';
    if ( isset($_GET['status']) && $_GET['status'] === 'saved' ) {
        echo '<div class="notice notice-success is-dismissible"><p>Settings saved successfully!</p></div>';
    }

    echo '<div class="card" style="margin-bottom: 20px;"><form method="get" action=""><input type="hidden" name="page" value="usm-pro-assign">';
    echo '<h2>Step 1: Select User</h2><select name="user_id" onchange="this.form.submit()"><option value="">-- Select User --</option>';
    foreach ( $users as $user ) {
        printf( '<option value="%d" %s>%s (%s)</option>', esc_attr($user->ID), selected($selected_user_id, $user->ID, false), esc_html($user->display_name), esc_html($user->user_email) );
    }
    echo '</select></form></div>';

    if ( $selected_user_id ) {
        $allowed_menus = get_user_meta( $selected_user_id, 'usm_pro_allowed_menus', true ) ?: [];
        echo '<div class="card"><h2>Step 2: Assign Menus</h2><form method="post" action="">';
        echo '<input type="hidden" name="user_id" value="' . esc_attr($selected_user_id) . '">';
        wp_nonce_field( 'usm_pro_save_action', 'usm_pro_save_nonce' );
        
        echo '<table class="wp-list-table widefat fixed striped"><thead><tr><th style="width:5%"><input type="checkbox" id="select_all"></th><th>Menu</th><th>Slug</th></tr></thead><tbody>';
        foreach ( $menu as $item ) {
            if ( empty($item[0]) ) continue;
            $slug = $item[2];
            $is_core = in_array($slug, ['index.php', 'profile.php']);
            $has_submenu = isset($submenu[$slug]) && !empty($submenu[$slug]);
            
            printf('<tr class="parent-row" data-slug="%s" style="background:#f0f0f1; %s">', esc_attr($slug), $has_submenu ? 'cursor:pointer;' : '');
            printf('<td><input type="checkbox" name="usm_pro_menus[]" value="%s" %s %s></td>', esc_attr($slug), checked(in_array($slug, $allowed_menus), true, false), $is_core ? 'disabled checked' : '');
            echo '<td><strong>' . ($has_submenu ? '<span class="toggle-icon">►</span> ' : '') . wp_strip_all_tags($item[0]) . ($is_core ? ' (Required)' : '') . '</strong></td><td><code>' . esc_html($slug) . '</code></td></tr>';

            if ( $has_submenu ) {
                foreach ( $submenu[$slug] as $sub_item ) {
                    printf('<tr class="submenu-row" data-parent="%s" style="display:none;">', esc_attr($slug));
                    printf('<td><input type="checkbox" name="usm_pro_menus[]" value="%s" %s></td>', esc_attr($sub_item[2]), checked(in_array($sub_item[2], $allowed_menus), true, false));
                    echo '<td style="padding-left:35px;">↳ ' . wp_strip_all_tags($sub_item[0]) . '</td><td><code>' . esc_html($sub_item[2]) . '</code></td></tr>';
                }
            }
        }
        echo '</tbody></table>';
        submit_button('Save Menus');
        echo '</form></div>';
    }
    echo '</div><script>
        jQuery(document).ready(function($) {
            $("#select_all").on("click", function() { $("input[name=\'usm_pro_menus[]\']").prop("checked", this.checked); });
            $(".parent-row").on("click", function(e) {
                if ($(e.target).is("input")) return;
                var slug = $(this).data("slug");
                var icon = $(this).find(".toggle-icon");
                $("tr[data-parent=\'" + slug + "\']").toggle();
                icon.text(icon.text() === "►" ? "▼" : "►");
            });
        });
    </script>';
}

// === 4. CORE LOGIC: Early Permissions and URL Control ===
add_action( 'admin_init', function() {
    $user = wp_get_current_user();
    if ( ! in_array(USM_PRO_ROLE, $user->roles) || wp_doing_ajax() ) return;

    $allowed_slugs = get_user_meta( $user->ID, 'usm_pro_allowed_menus', true ) ?: ['index.php', 'profile.php'];
    
    global $pagenow;
    
    $is_allowed = false;
    if (in_array($pagenow, ['index.php', 'profile.php'])) {
        $is_allowed = true;
    } else {
        foreach ($allowed_slugs as $allowed_slug) {
            $parsed_slug = parse_url($allowed_slug);
            $allowed_base = $parsed_slug['path'];
            $allowed_query_vars = [];
            if (isset($parsed_slug['query'])) parse_str($parsed_slug['query'], $allowed_query_vars);
            
            if ($pagenow !== $allowed_base) continue;

            $all_params_match = true;
            foreach ($allowed_query_vars as $key => $value) {
                if (!isset($_GET[$key]) || $_GET[$key] != $value) {
                    $all_params_match = false;
                    break;
                }
            }
            if ($all_params_match) {
                $is_allowed = true;
                break;
            }
        }
    }

    if ( $is_allowed ) {
        // Sirf allowed page par admin jaisi power do. 'edit_posts' bohot zaroori hai.
        $admin_caps = [
            'manage_options', 'manage_woocommerce', 'unfiltered_html', 
            'edit_theme_options', 'edit_posts', 'edit_pages', 'edit_others_posts'
        ];
        foreach ($admin_caps as $cap) $user->add_cap($cap);
    } else {
        wp_redirect( admin_url('index.php?error=access-denied') );
        exit;
    }
}, 1); // <-- YEH SAB SE ZAROORI TABDEELI HAI, PRIORITY 1

// === 5. FINAL MENU HIDING LOGIC (Runs absolutely last) ===
add_action( 'admin_menu', function() {
    $user = wp_get_current_user();
    if ( ! in_array(USM_PRO_ROLE, $user->roles) || wp_doing_ajax() ) return;

    global $menu, $submenu;
    $allowed_slugs = get_user_meta( $user->ID, 'usm_pro_allowed_menus', true ) ?: ['index.php', 'profile.php'];

    $final_allowed = $allowed_slugs;
    foreach ($submenu as $parent => $items) {
        foreach ($items as $item) {
            if (isset($item[2]) && in_array($item[2], $final_allowed) && !in_array($parent, $final_allowed)) {
                $final_allowed[] = $parent;
            }
        }
    }

    foreach ( $menu as $key => $item ) { if (isset($item[2]) && !in_array($item[2], $final_allowed)) remove_menu_page($item[2]); }
    foreach ( $submenu as $parent => $items ) { foreach ( $items as $key => $item ) { if (isset($item[2]) && !in_array($item[2], $final_allowed)) remove_submenu_page($parent, $item[2]); } }
}, PHP_INT_MAX);

// === 6. Other Fixes ===
add_filter( 'login_redirect', fn($r, $req, $u) => (isset($u->roles) && in_array(USM_PRO_ROLE, $u->roles)) ? admin_url() : $r, 10, 3);
add_filter( 'woocommerce_prevent_admin_access', fn($p) => current_user_can(USM_PRO_ROLE) ? false : $p);
add_filter( 'manage_users_columns', fn($c) => array_merge($c, ['menu_assignment' => 'Menu Access']));
add_action( 'manage_users_custom_column', function( $val, $col, $user_id ) {
    if ($col === 'menu_assignment' && in_array(USM_PRO_ROLE, get_userdata($user_id)->roles)) {
        $count = count(get_user_meta($user_id, 'usm_pro_allowed_menus', true) ?: []);
        return '<a href="' . admin_url('users.php?page=usm-pro-assign&user_id=' . $user_id) . '">' . $count . ' menus</a>';
    }
    return $val;
}, 10, 3);