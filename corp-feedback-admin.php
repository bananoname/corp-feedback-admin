<?php
/**
 * Plugin Name: Corp Feedback (Lab) - Admin Manager
 * Description: Simulate corporate feedback & employee comment system. Added admin/HR management (view/edit/sanitize/delete). Frontend intentionally keeps stored XSS for lab unless sanitized by admin.
 * Version: 1.1
 * Author: Lab Template (extended)
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/* -----------------------
   Activation / Deactivation
   ----------------------- */
register_activation_hook(__FILE__, 'cf_activate_plugin');
function cf_activate_plugin() {
    global $wpdb;
    $table = $wpdb->prefix . 'corp_feedback';
    $charset = $wpdb->get_charset_collate();
    $sql = "CREATE TABLE IF NOT EXISTS $table (
      id mediumint(9) NOT NULL AUTO_INCREMENT,
      name tinytext NOT NULL,
      email varchar(100) NOT NULL,
      dept varchar(100) DEFAULT '',
      message text NOT NULL,
      sanitized tinyint(1) DEFAULT 0,
      created datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
      PRIMARY KEY (id)
    ) $charset;";
    require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
    dbDelta( $sql );

    // add hr_manager role with capability
    add_role('hr_manager', 'Hr Manager', array('read' => true, 'manage_corp_feedback' => true));
    // give administrator the capability as well
    $admin = get_role('administrator');
    if ($admin && ! $admin->has_cap('manage_corp_feedback')) {
        $admin->add_cap('manage_corp_feedback');
    }
}

register_deactivation_hook(__FILE__, 'cf_deactivate_plugin');
function cf_deactivate_plugin() {
    // remove hr_manager role but keep data
    remove_role('hr_manager');
    // optionally remove capability from admin (we'll keep it)
    $admin = get_role('administrator');
    if ($admin && $admin->has_cap('manage_corp_feedback')) {
        $admin->remove_cap('manage_corp_feedback');
    }
}

/* -----------------------
   Frontend shortcode (kept intentionally vulnerable)
   ----------------------- */
add_shortcode('corp_feedback_form','corp_feedback_form_shortcode');
function corp_feedback_form_shortcode() {
    global $wpdb;
    $table = $wpdb->prefix . 'corp_feedback';
    $out = '';

    // handle post
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cf_name'])) {
        // using wp_unslash to get raw input (lab intentionally stores raw HTML/js)
        $name = wp_unslash($_POST['cf_name']);
        $email = wp_unslash($_POST['cf_email']);
        $dept = wp_unslash($_POST['cf_dept']);
        $msg = wp_unslash($_POST['cf_message']);

        // intentionally no sanitization on save for lab exercise
        $wpdb->insert($table, [
            'name' => $name,
            'email' => $email,
            'dept' => $dept,
            'message' => $msg,
            'sanitized' => 0
        ]);
        $out .= '<div class="notice">Cảm ơn — thông điệp đã được gửi</div>';
    }

    // form
    $out .= '<form method="post" class="corp-feedback-form" style="max-width:700px;background:#fff;padding:16px;border-radius:6px;box-shadow:0 1px 4px rgba(0,0,0,0.08);">';
    $out .= '<label>Tên:</label><br/><input name="cf_name" required style="width:100%;padding:8px;margin:4px 0;" /><br/>';
    $out .= '<label>Email (optional):</label><br/><input name="cf_email" style="width:100%;padding:8px;margin:4px 0;" /><br/>';
    $out .= '<label>Bộ phận:</label><br/><input name="cf_dept" style="width:100%;padding:8px;margin:4px 0;" /><br/>';
    $out .= '<label>Nội dung:</label><br/><textarea name="cf_message" rows="6" style="width:100%;padding:8px;margin:4px 0;"></textarea><br/>';
    $out .= '<button type="submit" style="background:#0b74de;color:#fff;padding:8px 12px;border:none;border-radius:4px;">Gửi phản hồi</button></form><hr/>';

    $rows = $wpdb->get_results("SELECT * FROM $table ORDER BY created DESC LIMIT 100");
    $out .= '<h3>Feedback gần đây</h3>';
    foreach ($rows as $r) {
        $out .= '<div class="feedback-item" style="padding:8px;border:1px solid #efefef;margin-bottom:8px;border-radius:4px;background:#fafafa;">';
        $out .= '<strong>' . esc_html($r->name) . ' <span style="color:gray">(' . esc_html($r->dept) . ')</span></strong><br/>';
        // intentionally vulnerable for lab: prints raw message if not sanitized.
        // Admins can sanitize from admin panel which will update the DB 'message' and 'sanitized' flag.
        if (!empty($r->message)) {
            echo_output_buffer_start();
            $out .= ($r->message); // <-- intentionally vulnerable output for lab
            echo_output_buffer_end();
        }
        $out .= '<div style="font-size:smaller;color:#666">Gửi: ' . esc_html($r->created) . ($r->sanitized ? ' • (sanitized)' : ' • (raw)') . '</div>';
        $out .= '</div>';
    }
    return $out;
}

/* tiny wrappers to avoid linter warnings about direct echo in concatenated string */
function echo_output_buffer_start() {
    // no-op (kept for readability)
}
function echo_output_buffer_end() {
    // no-op
}

/* -----------------------
   Admin menu & pages
   ----------------------- */
add_action('admin_menu', 'cf_admin_menu');
function cf_admin_menu() {
    // top-level menu for feedback management
    add_menu_page(
        'Corp Feedback',
        'Corp Feedback',
        'manage_corp_feedback',
        'corp-feedback',
        'cf_admin_page_list',
        'dashicons-feedback',
        26
    );
    add_submenu_page(
        'corp-feedback',
        'All Feedback',
        'All Feedback',
        'manage_corp_feedback',
        'corp-feedback',
        'cf_admin_page_list'
    );
}

add_action('admin_post_cf_delete', 'cf_handle_delete');
add_action('admin_post_cf_edit', 'cf_handle_edit');
add_action('admin_post_cf_sanitize', 'cf_handle_sanitize');

/* Common: check capability + nonce */
function cf_check_access_and_nonce($nonce_action) {
    if (!current_user_can('manage_corp_feedback')) {
        wp_die('Bạn không có quyền truy cập.');
    }
    if (!isset($_REQUEST['_wpnonce']) || !wp_verify_nonce($_REQUEST['_wpnonce'], $nonce_action)) {
        wp_die('Invalid nonce.');
    }
}

/* Admin list page */
function cf_admin_page_list() {
    global $wpdb;
    $table = $wpdb->prefix . 'corp_feedback';

    // pagination
    $paged = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
    $per_page = 20;
    $offset = ($paged - 1) * $per_page;

    $total = $wpdb->get_var("SELECT COUNT(*) FROM $table");
    $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM $table ORDER BY created DESC LIMIT %d OFFSET %d", $per_page, $offset));

    // admin notices
    if (isset($_GET['cf_notice'])) {
        echo '<div id="message" class="updated notice is-dismissible"><p>' . esc_html($_GET['cf_notice']) . '</p></div>';
    }

    echo '<div class="wrap"><h1>Corp Feedback <a class="page-title-action" href="' . esc_url(admin_url('admin.php?page=corp-feedback')) . '">Refresh</a></h1>';
    echo '<table class="widefat fixed striped">';
    echo '<thead><tr><th>ID</th><th>Name</th><th>Dept</th><th>Message (preview)</th><th>Created</th><th>Actions</th></tr></thead><tbody>';
    if ($rows) {
        foreach ($rows as $r) {
            $preview = wp_trim_words( wp_strip_all_tags( $r->message ), 20, '...' );
            echo '<tr>';
            echo '<td>' . intval($r->id) . '</td>';
            echo '<td>' . esc_html($r->name) . '<br/><small>' . esc_html($r->email) . '</small></td>';
            echo '<td>' . esc_html($r->dept) . '</td>';
            echo '<td>' . esc_html($preview) . ($r->sanitized ? ' <em>(sanitized)</em>' : ' <em>(raw)</em>') . '</td>';
            echo '<td>' . esc_html($r->created) . '</td>';
            $view_nonce = wp_create_nonce('cf_view_' . $r->id);
            $edit_url = add_query_arg(array('page'=>'corp-feedback','action'=>'edit','id'=>$r->id,'_wpnonce'=>$view_nonce), admin_url('admin.php'));
            $delete_nonce = wp_create_nonce('cf_delete_' . $r->id);
            $delete_url = admin_url('admin-post.php?action=cf_delete&id=' . $r->id . '&_wpnonce=' . $delete_nonce);
            $sanitize_nonce = wp_create_nonce('cf_sanitize_' . $r->id);
            $sanitize_url = admin_url('admin-post.php?action=cf_sanitize&id=' . $r->id . '&_wpnonce=' . $sanitize_nonce);
            echo '<td>';
            echo '<a class="button" href="' . esc_url($edit_url) . '">View / Edit</a> ';
            echo '<a class="button" href="' . esc_url($sanitize_url) . '" onclick="return confirm(\'Sanitize will remove dangerous HTML/JS in the message. Continue?\')">Sanitize</a> ';
            echo '<a class="button button-secondary" href="' . esc_url($delete_url) . '" onclick="return confirm(\'Xóa feedback này? Đây là vĩnh viễn.\')">Delete</a>';
            echo '</td>';
            echo '</tr>';
        }
    } else {
        echo '<tr><td colspan="6">No feedback yet.</td></tr>';
    }
    echo '</tbody></table>';

    // pagination links
    $base = add_query_arg('paged','%#%');
    echo '<div class="tablenav"><div class="tablenav-pages">' . paginate_links(array(
        'base' => $base,
        'format' => '',
        'prev_text' => '&laquo;',
        'next_text' => '&raquo;',
        'total' => ceil($total / $per_page),
        'current' => $paged
    )) . '</div></div>';

    echo '</div>'; // .wrap

    // if editing/viewing one item
    if (isset($_GET['action']) && $_GET['action'] === 'edit' && isset($_GET['id'])) {
        $id = intval($_GET['id']);
        $nonce = isset($_GET['_wpnonce']) ? $_GET['_wpnonce'] : '';
        if (!wp_verify_nonce($nonce, 'cf_view_' . $id)) {
            echo '<div class="notice notice-error"><p>Invalid nonce for view/edit.</p></div>';
            return;
        }
        $item = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d", $id));
        if (!$item) {
            echo '<div class="notice notice-error"><p>Item not found.</p></div>';
            return;
        }
        // show edit form
        echo '<div class="wrap"><h2>View / Edit Feedback #' . intval($item->id) . '</h2>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="cf_edit" />';
        echo '<input type="hidden" name="id" value="' . intval($item->id) . '" />';
        wp_nonce_field('cf_edit_' . $item->id);
        echo '<table class="form-table"><tbody>';
        echo '<tr><th>Tên</th><td><input name="cf_name" value="' . esc_attr($item->name) . '" class="regular-text" /></td></tr>';
        echo '<tr><th>Email</th><td><input name="cf_email" value="' . esc_attr($item->email) . '" class="regular-text" /></td></tr>';
        echo '<tr><th>Bộ phận</th><td><input name="cf_dept" value="' . esc_attr($item->dept) . '" class="regular-text" /></td></tr>';
        echo '<tr><th>Nội dung (raw)</th><td><textarea readonly rows="6" class="large-text code">' . esc_textarea($item->message) . '</textarea>';
        echo '<p class="description">Hiện tại frontend có thể hiển thị nội dung raw (có thể chứa HTML/JS nếu chưa được sanitize). Để loại bỏ HTML/JS, nhấn "Sanitize" hoặc chỉnh sửa nội dung và lưu.</p></td></tr>';
        echo '<tr><th>Nội dung (editable - sanitized)</th><td><textarea name="cf_message" rows="6" class="large-text">' . esc_textarea($item->message) . '</textarea></td></tr>';
        echo '</tbody></table>';
        submit_button('Lưu thay đổi');
        echo '</form>';
        echo '</div>';
    }
}

/* Handle edit post */
function cf_handle_edit() {
    global $wpdb;
    $table = $wpdb->prefix . 'corp_feedback';
    if (!current_user_can('manage_corp_feedback')) {
        wp_die('Bạn không có quyền.');
    }
    $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
    if (!wp_verify_nonce($_POST['_wpnonce'], 'cf_edit_' . $id)) {
        wp_die('Invalid nonce.');
    }
    // sanitize fields before saving to DB (we will store sanitized version to protect users)
    $name = isset($_POST['cf_name']) ? sanitize_text_field(wp_unslash($_POST['cf_name'])) : '';
    $email = isset($_POST['cf_email']) ? sanitize_email(wp_unslash($_POST['cf_email'])) : '';
    $dept = isset($_POST['cf_dept']) ? sanitize_text_field(wp_unslash($_POST['cf_dept'])) : '';
    // for message: allow some safe HTML but remove scripts — use wp_kses_post, or choose stricter rules
    $message_raw = isset($_POST['cf_message']) ? wp_unslash($_POST['cf_message']) : '';
    $message_sanitized = wp_kses_post($message_raw); // keeps safe tags, strips <script> etc.

    $updated = $wpdb->update($table,
        array(
            'name' => $name,
            'email' => $email,
            'dept' => $dept,
            'message' => $message_sanitized,
            'sanitized' => 1
        ),
        array('id' => $id),
        array('%s','%s','%s','%s','%d'),
        array('%d')
    );
    $redirect = add_query_arg('cf_notice', rawurlencode('Đã lưu.'), admin_url('admin.php?page=corp-feedback'));
    wp_redirect($redirect);
    exit;
}

/* Handle delete */
function cf_handle_delete() {
    global $wpdb;
    $table = $wpdb->prefix . 'corp_feedback';
    $id = isset($_GET['id']) ? intval($_GET['id']) : 0;
    if (!wp_verify_nonce($_GET['_wpnonce'], 'cf_delete_' . $id)) {
        wp_die('Invalid nonce for delete.');
    }
    if (!current_user_can('manage_corp_feedback')) {
        wp_die('Bạn không có quyền.');
    }
    $wpdb->delete($table, array('id' => $id), array('%d'));
    $redirect = add_query_arg('cf_notice', rawurlencode('Đã xóa feedback #' . $id), admin_url('admin.php?page=corp-feedback'));
    wp_redirect($redirect);
    exit;
}

/* Handle sanitize (quick sanitize action) */
function cf_handle_sanitize() {
    global $wpdb;
    $table = $wpdb->prefix . 'corp_feedback';
    $id = isset($_GET['id']) ? intval($_GET['id']) : 0;
    if (!wp_verify_nonce($_GET['_wpnonce'], 'cf_sanitize_' . $id)) {
        wp_die('Invalid nonce for sanitize.');
    }
    if (!current_user_can('manage_corp_feedback')) {
        wp_die('Bạn không có quyền.');
    }
    $row = $wpdb->get_row($wpdb->prepare("SELECT message FROM $table WHERE id = %d", $id));
    if (!$row) {
        wp_die('Không tìm thấy feedback.');
    }
    $sanitized = wp_kses_post($row->message);
    $wpdb->update($table, array('message' => $sanitized, 'sanitized' => 1), array('id' => $id), array('%s','%d'), array('%d'));
    $redirect = add_query_arg('cf_notice', rawurlencode('Đã sanitize #' . $id), admin_url('admin.php?page=corp-feedback'));
    wp_redirect($redirect);
    exit;
}

/* -----------------------
   Utility: assign capability to existing custom roles (if needed)
   ----------------------- */
add_action('init', 'cf_ensure_caps');
function cf_ensure_caps() {
    // ensure role exists and capability assigned (idempotent)
    $hr = get_role('hr_manager');
    if ($hr && ! $hr->has_cap('manage_corp_feedback')) {
        $hr->add_cap('manage_corp_feedback');
    }
    $admin = get_role('administrator');
    if ($admin && ! $admin->has_cap('manage_corp_feedback')) {
        $admin->add_cap('manage_corp_feedback');
    }
}
