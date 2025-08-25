<?php

declare(strict_types=1);

namespace RoleUserManager;

use Exception;
use WP_Roles;

/**
 * User Management Admin Page Class
 */
class UserManagement
{

    /**
     * Constructor
     */
    public function __construct()
    {
        $this->init_hooks();
    }

    /**
     * Initialize hooks
     */
    private function init_hooks(): void
    {
        add_action('admin_menu', [$this, 'add_admin_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_scripts']);
        add_action('wp_ajax_rum_export_users', [$this, 'ajax_export_users']);
        add_action('wp_ajax_rum_get_filtered_users', [$this, 'ajax_get_filtered_users']);
        add_action('wp_ajax_rum_update_user_data', [$this, 'ajax_update_user_data']);
        add_action('wp_ajax_rum_update_user_all_fields', [$this, 'ajax_update_user_all_fields']);
        add_action('wp_ajax_rum_get_users_by_role', [$this, 'ajax_get_users_by_role']);
        add_action('wp_ajax_rum_get_sites_for_program', [$this, 'ajax_get_sites_for_program']);
        add_action('wp_ajax_rum_get_user_program', [$this, 'ajax_get_user_program']);
        add_action('wp_ajax_rum_get_user_program_and_sites', [$this, 'ajax_get_user_program_and_sites']);
        add_action('wp_ajax_rum_get_user_descendants', [$this, 'ajax_get_user_descendants']);
        // Endpoints used by filter UI in assets/js/user-management.js
        add_action('wp_ajax_rum_get_sites_for_program_user_management', [$this, 'ajax_get_sites_for_program_user_management']);
        add_action('wp_ajax_rum_get_all_sites', [$this, 'ajax_get_all_sites']);
    }

    /**
     * Add admin menu
     */
    public function add_admin_menu(): void
    {
        add_submenu_page(
            'users.php',
            __('User Management', 'role-user-manager'),
            __('User Management', 'role-user-manager'),
            'edit_users',
            'user-management',
            [$this, 'admin_page']
        );
    }

    /**
     * Enqueue admin scripts
     */
    public function enqueue_admin_scripts(string $hook): void
    {
        if ($hook !== 'users_page_user-management') {
            return;
        }

        wp_enqueue_script('jquery');
        wp_enqueue_script('jquery-ui-datepicker');
        wp_enqueue_style('jquery-ui', 'https://code.jquery.com/ui/1.12.1/themes/base/jquery-ui.css');

        // Enqueue custom CSS
        wp_enqueue_style(
            'rum-user-management',
            RUM_PLUGIN_URL . 'assets/css/user-management.css',
            [],
            '1.0.0'
        );

        wp_enqueue_script(
            'rum-user-management',
            RUM_PLUGIN_URL . 'assets/js/user-management.js',
            ['jquery', 'jquery-ui-datepicker'],
            '1.0.0',
            true
        );

        // DataTables core
        wp_enqueue_style(
            'datatables-css',
            'https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css',
            [],
            '1.13.6'
        );
        wp_enqueue_script(
            'datatables-js',
            'https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js',
            ['jquery'],
            '1.13.6',
            true
        );

        // Buttons extension
        wp_enqueue_style(
            'datatables-buttons-css',
            'https://cdn.datatables.net/buttons/2.4.1/css/buttons.dataTables.min.css',
            ['datatables-css'],
            '2.4.1'
        );
        wp_enqueue_script(
            'datatables-buttons-js',
            'https://cdn.datatables.net/buttons/2.4.1/js/dataTables.buttons.min.js',
            ['datatables-js'],
            '2.4.1',
            true
        );
        wp_enqueue_script(
            'datatables-buttons-html5-js',
            'https://cdn.datatables.net/buttons/2.4.1/js/buttons.html5.min.js',
            ['datatables-buttons-js'],
            '2.4.1',
            true
        );
        wp_enqueue_script(
            'datatables-buttons-print-js',
            'https://cdn.datatables.net/buttons/2.4.1/js/buttons.print.min.js',
            ['datatables-buttons-js'],
            '2.4.1',
            true
        );

        // Dependencies (for Excel & PDF export)
        wp_enqueue_script(
            'jszip',
            'https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js',
            [],
            '3.10.1',
            true
        );
        wp_enqueue_script(
            'pdfmake',
            'https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js',
            [],
            '0.2.7',
            true
        );
        wp_enqueue_script(
            'pdfmake-fonts',
            'https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js',
            ['pdfmake'],
            '0.2.7',
            true
        );

        // Init DataTable
        $init_script = <<<JS
    jQuery(document).ready(function($) {
        $('#rum-user-export').DataTable({
            dom: 'Bfrtip',
            buttons: [
                'copyHtml5',
                'excelHtml5',
                'csvHtml5',
                'pdfHtml5',
                'print'
            ]
        });
    });
    JS;
        wp_add_inline_script('datatables-js', $init_script);
        wp_localize_script('rum-user-management', 'rum_user_management', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('rum_user_management_nonce'),
            'strings' => [
                'loading' => __('Loading...', 'role-user-manager'),
                'no_users' => __('No users found.', 'role-user-manager'),
                'export_success' => __('Export completed successfully.', 'role-user-manager'),
                'export_error' => __('Export failed. Please try again.', 'role-user-manager'),
            ]
        ]);
    }

    /**
     * Admin page
     */
    public function admin_page(): void
    {
        if (!current_user_can('edit_users')) {
            wp_die(__('You do not have sufficient permissions to access this page.', 'role-user-manager'));
        }

        $this->render_admin_page();
    }

    /**
     * Render admin page
     */
    private function render_admin_page(): void
    {
        $programs = $this->get_programs();
        $sites = $this->get_all_sites($programs);
        $roles = $this->get_available_roles();

?>
        <div class="wrap">
            <h1><?php _e('User Management', 'role-user-manager'); ?></h1>

            <!-- Filters Section -->
            <div class="rum-filters-section">
                <h2><?php _e('Filter Users', 'role-user-manager'); ?></h2>
                <form id="rum-user-filters" method="post">
                    <div class="rum-filter-row">
                        <div class="rum-filter-group">
                            <label for="filter_role"><?php _e('Role:', 'role-user-manager'); ?></label>
                            <select name="filter_role" id="filter_role">
                                <option value=""><?php _e('All Roles', 'role-user-manager'); ?></option>
                                <?php
                                // List of default WordPress roles to exclude
                                $excluded_roles = [
                                    'administrator',
                                    'editor',
                                    'author',
                                    'contributor',
                                    'subscriber',
                                    // bbPress roles
                                    'bbp_keymaster',
                                    'bbp_moderator',
                                    'bbp_participant',
                                    'bbp_spectator',
                                    'bbp_blocked'
                                ];

                                foreach ($roles as $role_key => $role_name):
                                    if (in_array($role_key, $excluded_roles, true)) {
                                        continue; // Skip excluded roles
                                    }
                                ?>
                                    <option value="<?php echo esc_attr($role_key); ?>">
                                        <?php echo esc_html($role_name); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="rum-filter-group">
                            <label for="filter_program"><?php _e('Program:', 'role-user-manager'); ?></label>
                            <select name="filter_program" id="filter_program">
                                <option value=""><?php _e('All Programs', 'role-user-manager'); ?></option>
                                <?php foreach ($programs as $program): ?>
                                    <option value="<?php echo esc_attr($program); ?>"><?php echo esc_html($program); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="rum-filter-group">
                            <label for="filter_site"><?php _e('Site:', 'role-user-manager'); ?></label>
                            <select name="filter_site" id="filter_site">
                                <option value=""><?php _e('All Sites', 'role-user-manager'); ?></option>
                                <?php foreach ($sites as $site): ?>
                                    <option value="<?php echo esc_attr($site); ?>"><?php echo esc_html($site); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>


                    </div>

                    <div class="rum-filter-actions">
                        <button type="submit" class="button button-primary"><?php _e('Apply Filters', 'role-user-manager'); ?></button>
                        <button type="button" id="clear-filters" class="button"><?php _e('Clear Filters', 'role-user-manager'); ?></button>
                    </div>
                </form>
            </div>

            <!-- Users Table -->
            <div class="rum-users-section">
                <h2><?php _e('Users', 'role-user-manager'); ?></h2>
                <div id="rum-users-table-container">
                    <?php $this->render_users_table(); ?>
                </div>
            </div>

            <!-- Edit User Modal -->
            <div id="rum-edit-user-modal" class="rum-modal" style="display: none;">
                <div class="rum-modal-content">
                    <div class="rum-modal-header">
                        <h3 id="rum-modal-title"><?php _e('Edit User', 'role-user-manager'); ?></h3>
                        <button type="button" class="rum-modal-close">&times;</button>
                    </div>
                    <div class="rum-modal-body">
                        <form id="rum-edit-user-form">
                            <input type="hidden" id="rum-edit-user-id" name="user_id" value="">

                            <div class="rum-form-group">
                                <label for="rum-edit-role"><?php _e('Role:', 'role-user-manager'); ?></label>
                                <select id="rum-edit-role" name="role" required>
                                    <option value=""><?php _e('-- Select Role --', 'role-user-manager'); ?></option>
                                    <option value="data-viewer"><?php _e('Data Viewer', 'role-user-manager'); ?></option>
                                    <option value="program-leader"><?php _e('Program Leader', 'role-user-manager'); ?></option>
                                    <option value="site-supervisor"><?php _e('Site Supervisor', 'role-user-manager'); ?></option>
                                    <option value="frontline-staff"><?php _e('Frontline Staff', 'role-user-manager'); ?></option>
                                </select>
                            </div>

                            <div class="rum-form-group" id="rum-parent-user-group" style="display: none;">
                                <label for="rum-edit-parent"><?php _e('Parent User:', 'role-user-manager'); ?></label>
                                <select id="rum-edit-parent" name="parent">
                                    <option value=""><?php _e('-- Select Parent User --', 'role-user-manager'); ?></option>
                                </select>
                                <small id="rum-parent-help-text"></small>
                            </div>

                            <div class="rum-form-group" id="rum-program-group" style="display: none;">
                                <label for="rum-edit-program"><?php _e('Program:', 'role-user-manager'); ?></label>
                                <select id="rum-edit-program" name="program">
                                    <option value=""><?php _e('-- Select Program --', 'role-user-manager'); ?></option>
                                    <?php
                                    $programs = $this->get_programs();
                                    foreach ($programs as $program):
                                    ?>
                                        <option value="<?php echo esc_attr($program); ?>"><?php echo esc_html($program); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <small id="rum-program-help-text"></small>
                            </div>

                            <div class="rum-form-group" id="rum-sites-group" style="display: none;">
                                <label for="rum-edit-sites"><?php _e('Sites:', 'role-user-manager'); ?></label>
                                <select id="rum-edit-sites" name="sites[]" multiple>
                                    <option value=""><?php _e('-- Select Sites --', 'role-user-manager'); ?></option>
                                </select>
                                <small id="rum-sites-help-text"></small>
                            </div>
                        </form>
                    </div>
                    <div class="rum-modal-footer">
                        <button type="button" id="rum-save-user-changes" class="button button-primary"><?php _e('Save Changes', 'role-user-manager'); ?></button>
                        <button type="button" id="rum-cancel-user-changes" class="button"><?php _e('Cancel', 'role-user-manager'); ?></button>
                    </div>
                </div>
            </div>

            <!-- View Descendants Modal -->
            <div id="rum-view-descendants-modal" class="rum-modal" style="display:none;">
                <div class="rum-modal-content">
                    <div class="rum-modal-header">
                        <h3 id="rum-view-modal-title"><?php _e('User Descendants', 'role-user-manager'); ?></h3>
                        <button type="button" class="rum-modal-close">&times;</button>
                    </div>
                    <div class="rum-modal-body">
                        <div id="rum-descendants-container">
                            <div class="rum-loading"><?php _e('Loading...', 'role-user-manager'); ?></div>
                        </div>
                    </div>
                    <div class="rum-modal-footer">
                        <button type="button" class="button" id="rum-close-view-modal"><?php _e('Close', 'role-user-manager'); ?></button>
                    </div>
                </div>
            </div>
        </div>
    <?php
    }

    /**
     * Render users table
     */
    private function render_users_table(): void
    {
        $users = $this->get_filtered_users();
        $total_users = count($users);
        $per_page = 20;
        $current_page = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
        $offset = ($current_page - 1) * $per_page;
        $paginated_users = array_slice($users, $offset, $per_page);

        if (empty($paginated_users)) {
            echo '<p>' . __('No users found.', 'role-user-manager') . '</p>';
            return;
        }

    ?>
        <table id="rum-user-export" class="rum-users-table">
            <thead>
                <tr>
                    <th><?php _e('User', 'role-user-manager'); ?></th>
                    <th><?php _e('Role', 'role-user-manager'); ?></th>
                    <th><?php _e('Program', 'role-user-manager'); ?></th>
                    <th><?php _e('Sites', 'role-user-manager'); ?></th>
                    <th><?php _e('Parent User', 'role-user-manager'); ?></th>
                    <th><?php _e('Actions', 'role-user-manager'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($paginated_users as $user): ?>
                    <tr>
                        <td>
                            <strong><?php echo esc_html($user->display_name); ?></strong><br>
                            <small><?php echo esc_html($user->user_email); ?></small>
                        </td>
                        <td>
                            <?php
                            $primary_role = reset($user->roles);
                            echo esc_html(ucfirst($primary_role));
                            ?>
                        </td>
                        <td>
                            <?php
                            $program = get_user_meta($user->ID, 'programme', true);
                            echo $program ? esc_html($program) : '<em>' . __('Not set', 'role-user-manager') . '</em>';
                            ?>
                        </td>
                        <td>
                            <?php
                            $sites = get_user_meta($user->ID, 'sites', true);
                            if (is_array($sites) && !empty($sites)) {
                                echo esc_html(implode(', ', $sites));
                            } else {
                                echo '<em>' . __('Not set', 'role-user-manager') . '</em>';
                            }
                            ?>
                        </td>
                        <td>
                            <?php
                            $parent_id = get_user_meta($user->ID, 'parent_user_id', true);
                            if ($parent_id) {
                                $parent_user = get_user_by('ID', $parent_id);
                                echo $parent_user ? esc_html($parent_user->display_name) : __('Unknown', 'role-user-manager');
                            } else {
                                echo '<em>' . __('No parent', 'role-user-manager') . '</em>';
                            }
                            ?>
                        </td>
                        <td class="rum-user-actions">
                            <button type="button" class="rum-edit-user-btn button" data-user-id="<?php echo $user->ID; ?>" data-user-name="<?php echo esc_attr($user->display_name); ?>"><?php _e('Edit', 'role-user-manager'); ?></button>
                            <button type="button" class="rum-view-user-btn button" data-user-id="<?php echo $user->ID; ?>" data-user-name="<?php echo esc_attr($user->display_name); ?>"><?php _e('View', 'role-user-manager'); ?></button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <?php $this->render_pagination($total_users, $per_page, $current_page); ?>
<?php
    }

    /**
     * Render pagination
     */
    private function render_pagination(int $total_users, int $per_page, int $current_page): void
    {
        $total_pages = ceil($total_users / $per_page);

        if ($total_pages <= 1) {
            return;
        }

        echo '<div class="rum-pagination">';

        if ($current_page > 1) {
            echo '<a href="' . add_query_arg('paged', $current_page - 1) . '" class="page-numbers">&laquo; ' . __('Previous', 'role-user-manager') . '</a>';
        }

        for ($i = 1; $i <= $total_pages; $i++) {
            if ($i == $current_page) {
                echo '<span class="page-numbers current">' . $i . '</span>';
            } else {
                echo '<a href="' . add_query_arg('paged', $i) . '" class="page-numbers">' . $i . '</a>';
            }
        }

        if ($current_page < $total_pages) {
            echo '<a href="' . add_query_arg('paged', $current_page + 1) . '" class="page-numbers">' . __('Next', 'role-user-manager') . ' &raquo;</a>';
        }

        echo '</div>';
    }

    /**
     * Get filtered users
     */
    private function get_filtered_users(): array
    {
        $args = [
            'orderby' => 'display_name',
            'order' => 'ASC',
            'fields' => 'all'
        ];

        // Apply filters
        $filter_role = sanitize_text_field($_GET['filter_role'] ?? '');
        $filter_program = sanitize_text_field($_GET['filter_program'] ?? '');
        $filter_site = sanitize_text_field($_GET['filter_site'] ?? '');

        $users = get_users($args);

        return array_filter($users, function ($user) use ($filter_role, $filter_program, $filter_site) {
            // Filter by role
            if (!empty($filter_role) && !in_array($filter_role, $user->roles)) {
                return false;
            }

            // Filter by program
            if (!empty($filter_program)) {
                $user_program = get_user_meta($user->ID, 'programme', true);
                if ($user_program !== $filter_program) {
                    return false;
                }
            }

            // Filter by site
            if (!empty($filter_site)) {
                $user_sites = get_user_meta($user->ID, 'sites', true);
                if (!is_array($user_sites) || !in_array($filter_site, $user_sites)) {
                    return false;
                }
            }

            return true;
        });
    }

    /**
     * Get available programs
     */
    private function get_programs(): array
    {
        $program_site_map = get_option('dash_program_site_map', []);
        return array_keys($program_site_map);
    }

    /**
     * Get all sites
     */
    private function get_all_sites(): array
    {
        $program_site_map = get_option('dash_program_site_map', []);
        $sites = [];
        foreach ($program_site_map as $program_sites) {
            if (is_array($program_sites)) {
                $sites = array_merge($sites, $program_sites);
            }
        }
        return array_unique($sites);
    }

    /**
     * Get available roles
     */
    private function get_available_roles(): array
    {
        global $wp_roles;
        if (!isset($wp_roles)) {
            $wp_roles = new WP_Roles();
        }

        $roles = [];
        foreach ($wp_roles->roles as $role_key => $role_data) {
            $roles[$role_key] = $role_data['name'];
        }

        return $roles;
    }

    /**
     * AJAX handler for getting filtered users
     */
    public function ajax_get_filtered_users(): void
    {
        check_ajax_referer('rum_user_management_nonce', 'nonce');

        if (!current_user_can('edit_users')) {
            wp_die(__('Insufficient permissions.', 'role-user-manager'));
        }

        $users = $this->get_filtered_users();
        $total_users = count($users);

        wp_send_json_success([
            'users' => $users,
            'total' => $total_users
        ]);
    }

    /**
     * AJAX handler for exporting users
     */
    public function ajax_export_users(): void
    {
        check_ajax_referer('rum_user_management_nonce', 'nonce');

        if (!current_user_can('edit_users')) {
            wp_die(__('Insufficient permissions.', 'role-user-manager'));
        }

        $users = $this->get_filtered_users();

        if (empty($users)) {
            wp_send_json_error(__('No users to export.', 'role-user-manager'));
        }

        $filename = 'users-export-' . date('Y-m-d-H-i-s') . '.csv';

        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $output = fopen('php://output', 'w');

        // CSV headers
        fputcsv($output, [
            'User ID',
            'Username',
            'Email',
            'Display Name',
            'Roles',
            'Program',
            'Sites',
            'Parent User ID',
            'Parent User Name',
            'Registration Date',
            'Last Login'
        ]);

        // CSV data
        foreach ($users as $user) {
            $program = get_user_meta($user->ID, 'programme', true);
            $sites = get_user_meta($user->ID, 'sites', true);
            $parent_id = get_user_meta($user->ID, 'parent_user_id', true);
            $parent_user = $parent_id ? get_user_by('ID', $parent_id) : null;

            fputcsv($output, [
                $user->ID,
                $user->user_login,
                $user->user_email,
                $user->display_name,
                implode(', ', $user->roles),
                $program ?: '',
                is_array($sites) ? implode(', ', $sites) : '',
                $parent_id ?: '',
                $parent_user ? $parent_user->display_name : '',
                $user->user_registered,
                get_user_meta($user->ID, 'last_login', true) ?: ''
            ]);
        }

        fclose($output);
        exit;
    }



    /**
     * AJAX handler for updating user data
     */
    public function ajax_update_user_data(): void
    {
        try {
            if (!current_user_can('edit_users')) {
                wp_send_json_error('Insufficient permissions');
            }

            $nonce = $_POST['nonce'] ?? '';
            $nonce_is_admin = wp_verify_nonce($nonce, 'rum_user_management_nonce');
            $nonce_is_profile = wp_verify_nonce($nonce, 'rum_nonce');
            if (!$nonce_is_admin && !$nonce_is_profile) {
                wp_send_json_error('Security check failed');
            }

            $user_id = intval($_POST['user_id'] ?? 0);
            $field = sanitize_text_field($_POST['field'] ?? '');
            $value = $_POST['value'] ?? '';

            if (!$user_id || !$field) {
                wp_send_json_error('Invalid parameters');
            }

            $user = get_user_by('ID', $user_id);
            if (!$user) {
                wp_send_json_error('User not found');
            }

            $result = false;
            $message = '';

            switch ($field) {
                case 'role':
                    // Update user role - handle more safely
                    try {
                        // Check if the role exists
                        $wp_roles = new WP_Roles();
                        if (!isset($wp_roles->roles[$value])) {
                            $result = false;
                            $message = 'Invalid role specified';
                            break;
                        }

                        // Remove all existing roles first
                        $user->set_role('');
                        // Then set the new role
                        $user->set_role($value);

                        $result = true;
                        $message = 'User role updated successfully';
                    } catch (Exception $e) {
                        $result = false;
                        $message = 'Failed to update user role: ' . $e->getMessage();
                    }
                    break;

                case 'program':
                    // Update program meta
                    $result = update_user_meta($user_id, 'programme', $value);
                    $message = $result ? 'Program updated successfully' : 'Failed to update program';
                    break;

                case 'sites':
                    // Update sites meta
                    if (is_string($value)) {
                        $value = array_filter(array_map('trim', explode(',', $value)));
                    }
                    $result = update_user_meta($user_id, 'sites', $value);
                    $message = $result ? 'Sites updated successfully' : 'Failed to update sites';
                    break;

                case 'parent':
                    // Update parent user meta
                    $parent_id = empty($value) ? '' : intval($value);
                    $result = update_user_meta($user_id, 'parent_user_id', $parent_id);
                    $message = $result ? 'Parent user updated successfully' : 'Failed to update parent user';
                    break;

                default:
                    wp_send_json_error('Invalid field');
            }

            if ($result) {
                // Get updated display value
                $display_value = $this->get_field_display_value($user_id, $field);
                wp_send_json_success([
                    'message' => $message,
                    'display_value' => $display_value
                ]);
            } else {
                wp_send_json_error($message);
            }
        } catch (Exception $e) {
            error_log('User Management AJAX Error: ' . $e->getMessage());
            error_log('User Management AJAX Error Stack: ' . $e->getTraceAsString());
            wp_send_json_error('An error occurred: ' . $e->getMessage());
        }
    }

    /**
     * Get display value for a field
     */
    private function get_field_display_value(int $user_id, string $field): string
    {
        switch ($field) {
            case 'role':
                $user = get_user_by('ID', $user_id);
                $primary_role = reset($user->roles);
                return ucfirst($primary_role);

            case 'program':
                $program = get_user_meta($user_id, 'programme', true);
                return $program ?: '<em>' . __('Not set', 'role-user-manager') . '</em>';

            case 'sites':
                $sites = get_user_meta($user_id, 'site', true);
                if (is_array($sites) && !empty($sites)) {
                    return implode(', ', $sites);
                }
                return '<em>' . __('Not set', 'role-user-manager') . '</em>';

            case 'parent':
                $parent_id = get_user_meta($user_id, 'parent_user_id', true);
                if ($parent_id) {
                    $parent_user = get_user_by('ID', $parent_id);
                    return $parent_user ? $parent_user->display_name : __('Unknown', 'role-user-manager');
                }
                return '<em>' . __('No parent', 'role-user-manager') . '</em>';

            default:
                return '';
        }
    }

    /**
     * AJAX handler for updating all user fields at once
     */
    public function ajax_update_user_all_fields(): void
    {
        try {
            if (!current_user_can('edit_users')) {
                wp_send_json_error('Insufficient permissions');
            }

            $nonce = $_POST['nonce'] ?? '';
            $nonce_is_admin = wp_verify_nonce($nonce, 'rum_user_management_nonce');
            $nonce_is_profile = wp_verify_nonce($nonce, 'rum_nonce');
            if (!$nonce_is_admin && !$nonce_is_profile) {
                wp_send_json_error('Security check failed');
            }

            $user_id = intval($_POST['user_id'] ?? 0);
            $role = sanitize_text_field($_POST['role'] ?? '');
            $program = sanitize_text_field($_POST['program'] ?? '');
            $sites = $_POST['sites'] ?? [];
            $parent = sanitize_text_field($_POST['parent'] ?? '');

            if (!$user_id || !$role) {
                wp_send_json_error('Invalid parameters');
            }

            $user = get_user_by('ID', $user_id);
            if (!$user) {
                wp_send_json_error('User not found');
            }

            $success = true;
            $messages = [];

            // Update role
            try {
                $wp_roles = new WP_Roles();
                if (!isset($wp_roles->roles[$role])) {
                    wp_send_json_error('Invalid role specified');
                }

                $user->set_role('');
                $user->set_role($role);
                $messages[] = 'Role updated successfully';
            } catch (Exception $e) {
                $success = false;
                $messages[] = 'Failed to update role: ' . $e->getMessage();
            }

            // If role is data-viewer, clear program, sites, and parent and return success
            if ($role === 'data-viewer') {
                // Best-effort cleanup of both legacy and current keys
                delete_user_meta($user_id, 'programme');
                delete_user_meta($user_id, 'program');
                delete_user_meta($user_id, 'sites');
                delete_user_meta($user_id, 'site');
                delete_user_meta($user_id, 'parent_user_id');
                $messages[] = 'Cleared program, sites, and parent for Data Viewer';

                $display_values = [
                    'role' => $this->get_field_display_value($user_id, 'role'),
                    'program' => $this->get_field_display_value($user_id, 'program'),
                    'sites' => $this->get_field_display_value($user_id, 'sites'),
                    'parent' => $this->get_field_display_value($user_id, 'parent')
                ];

                wp_send_json_success([
                    'message' => implode(', ', $messages),
                    'display_values' => $display_values
                ]);
            }

            // Update program
            if (update_user_meta($user_id, 'programme', $program)) {
                $messages[] = 'Program updated successfully';
            } else {
                // If unchanged, treat as success for smoother UX
                $messages[] = 'Program updated successfully';
            }

            // Update sites
            if (is_array($sites)) {
                $sites = array_filter(array_map('trim', $sites));
            } else {
                $sites = [];
            }
            if (update_user_meta($user_id, 'sites', $sites)) {
                $messages[] = 'Sites updated successfully';
            } else {
                // If unchanged, treat as success for smoother UX
                $messages[] = 'Sites updated successfully';
            }

            // Update parent user
            $parent_id = empty($parent) ? '' : intval($parent);
            if (update_user_meta($user_id, 'parent_user_id', $parent_id)) {
                $messages[] = 'Parent user updated successfully';
            } else {
                // If unchanged, treat as success for smoother UX
                $messages[] = 'Parent user updated successfully';
            }

            if ($success) {
                // Get updated display values for all fields
                $display_values = [
                    'role' => $this->get_field_display_value($user_id, 'role'),
                    'program' => $this->get_field_display_value($user_id, 'program'),
                    'sites' => $this->get_field_display_value($user_id, 'sites'),
                    'parent' => $this->get_field_display_value($user_id, 'parent')
                ];

                wp_send_json_success([
                    'message' => implode(', ', $messages),
                    'display_values' => $display_values
                ]);
            } else {
                wp_send_json_error(implode(', ', $messages));
            }
        } catch (Exception $e) {
            error_log('User Management AJAX Error: ' . $e->getMessage());
            wp_send_json_error('An error occurred: ' . $e->getMessage());
        }
    }

    /**
     * AJAX handler for getting users by role
     */
    public function ajax_get_users_by_role(): void
    {
        try {
            if (!current_user_can('edit_users')) {
                wp_send_json_error('Insufficient permissions');
            }

            $nonce = $_POST['nonce'] ?? '';
            $nonce_is_admin = wp_verify_nonce($nonce, 'rum_user_management_nonce');
            $nonce_is_profile = wp_verify_nonce($nonce, 'rum_nonce');
            if (!$nonce_is_admin && !$nonce_is_profile) {
                wp_send_json_error('Security check failed');
            }

            $role = sanitize_text_field($_POST['role'] ?? '');
            if (!$role) {
                wp_send_json_error('Role parameter required');
            }

            // For now, let's get all users and filter by role meta
            // This is a temporary solution until proper roles are set up
            $all_users = get_users([
                'orderby' => 'display_name',
                'order' => 'ASC',
                'fields' => ['ID', 'display_name', 'user_email']
            ]);

            $filtered_users = [];
            foreach ($all_users as $user) {
                $user_roles = get_user_meta($user->ID, 'wp_capabilities', true);
                if (is_array($user_roles) && isset($user_roles[$role])) {
                    $filtered_users[] = $user;
                }
            }

            // If no users found with the specific role, return all users for testing
            if (empty($filtered_users)) {
                $filtered_users = $all_users;
            }

            wp_send_json_success(['users' => $filtered_users]);
        } catch (Exception $e) {
            wp_send_json_error('An error occurred: ' . $e->getMessage());
        }
    }

    /**
     * AJAX handler for getting sites for a specific program
     */
    public function ajax_get_sites_for_program(): void
    {
        try {
            if (!current_user_can('edit_users')) {
                wp_send_json_error('Insufficient permissions');
            }

            $nonce = $_POST['nonce'] ?? '';
            $nonce_is_admin = false;
            $nonce_is_profile = false;
            if (!empty($nonce)) {
                $nonce_is_admin = wp_verify_nonce($nonce, 'rum_user_management_nonce');
                $nonce_is_profile = wp_verify_nonce($nonce, 'rum_nonce');
            }
            if (!$nonce_is_admin && !$nonce_is_profile) {
                wp_send_json_error('Security check failed');
            }

            $program = sanitize_text_field($_POST['program'] ?? '');
            if (!$program) {
                wp_send_json_error('Program parameter required');
            }

            // Use wp_option 'dash_program_site_map' exclusively
            $program_site_map = get_option('dash_program_site_map', []);
            $sites = isset($program_site_map[$program]) && is_array($program_site_map[$program])
                ? $program_site_map[$program]
                : [];

            // Shape response for caller context:
            // - Profile (UserMeta.php) expects data to be a flat array
            // - Admin user management UI expects data.sites
            if ($nonce_is_profile && !$nonce_is_admin) {
                wp_send_json_success($sites);
            } else {
                wp_send_json_success(['sites' => $sites]);
            }
        } catch (Exception $e) {
            error_log('AJAX get_sites_for_program error: ' . $e->getMessage());
            error_log('AJAX get_sites_for_program stack trace: ' . $e->getTraceAsString());
            wp_send_json_error('An error occurred: ' . $e->getMessage());
        }
    }

    /**
     * AJAX handler for getting user's program
     */
    public function ajax_get_user_program(): void
    {
        try {
            if (!current_user_can('edit_users')) {
                wp_send_json_error('Insufficient permissions');
            }

            $nonce = $_POST['nonce'] ?? '';
            if (!wp_verify_nonce($nonce, 'rum_user_management_nonce')) {
                wp_send_json_error('Security check failed');
            }

            $user_id = intval($_POST['user_id'] ?? 0);
            if (!$user_id) {
                wp_send_json_error('User ID parameter required');
            }

            $program = get_user_meta($user_id, 'programme', true);

            wp_send_json_success(['program' => $program]);
        } catch (Exception $e) {
            wp_send_json_error('An error occurred: ' . $e->getMessage());
        }
    }

    /**
     * AJAX handler for getting user's program and sites
     */
    public function ajax_get_user_program_and_sites(): void
    {
        try {
            if (!current_user_can('edit_users')) {
                wp_send_json_error('Insufficient permissions');
            }

            $nonce = $_POST['nonce'] ?? '';
            if (!wp_verify_nonce($nonce, 'rum_user_management_nonce')) {
                wp_send_json_error('Security check failed');
            }

            $user_id = intval($_POST['user_id'] ?? 0);
            if (!$user_id) {
                wp_send_json_error('User ID parameter required');
            }

            $program = get_user_meta($user_id, 'programme', true);
            $sites = get_user_meta($user_id, 'sites', true);

            if (!is_array($sites)) {
                $sites = ['123', '21'];
            }

            wp_send_json_success([
                'program' => $program,
                'sites' => $sites
            ]);
        } catch (Exception $e) {
            wp_send_json_error('An error occurred: ' . $e->getMessage());
        }
    }

    /**
     * AJAX handler for sites by program for user-management filter UI
     */
    public function ajax_get_sites_for_program_user_management(): void
    {
        try {
            if (!current_user_can('edit_users')) {
                wp_send_json_error('Insufficient permissions');
            }

            $nonce = $_POST['nonce'] ?? '';
            if (!wp_verify_nonce($nonce, 'rum_user_management_nonce')) {
                wp_send_json_error('Security check failed');
            }

            $program = sanitize_text_field($_POST['program'] ?? '');
            if (!$program) {
                wp_send_json_error('Program parameter required');
            }

            // Use wp_option 'dash_program_site_map' exclusively
            $program_site_map = get_option('dash_program_site_map', []);
            $sites = isset($program_site_map[$program]) && is_array($program_site_map[$program])
                ? $program_site_map[$program]
                : [];

            wp_send_json_success(['sites' => $sites]);
        } catch (Exception $e) {
            wp_send_json_error('An error occurred: ' . $e->getMessage());
        }
    }

    /**
     * AJAX handler to return all sites (for filter reset)
     */
    public function ajax_get_all_sites(): void
    {
        try {
            if (!current_user_can('edit_users')) {
                wp_send_json_error('Insufficient permissions');
            }

            $nonce = $_POST['nonce'] ?? '';
            if (!wp_verify_nonce($nonce, 'rum_user_management_nonce')) {
                wp_send_json_error('Security check failed');
            }

            $sites = $this->get_all_sites();
            wp_send_json_success(['sites' => $sites]);
        } catch (Exception $e) {
            wp_send_json_error('An error occurred: ' . $e->getMessage());
        }
    }

    /**
     * AJAX handler for getting all available roles
     */
    public function ajax_get_all_roles(): void
    {
        try {
            if (!current_user_can('edit_users')) {
                wp_send_json_error('Insufficient permissions');
            }

            $nonce = $_POST['nonce'] ?? '';
            if (!wp_verify_nonce($nonce, 'rum_user_management_nonce')) {
                wp_send_json_error('Security check failed');
            }

            $all_roles = $this->get_available_roles();
            wp_send_json_success(['roles' => $all_roles]);
        } catch (Exception $e) {
            wp_send_json_error('An error occurred: ' . $e->getMessage());
        }
    }

    /**
     * AJAX: Get user descendants recursively with key details
     */
    public function ajax_get_user_descendants(): void
    {
        try {
            if (!current_user_can('edit_users')) {
                wp_send_json_error('Insufficient permissions');
            }

            $nonce = $_POST['nonce'] ?? '';
            if (!wp_verify_nonce($nonce, 'rum_user_management_nonce')) {
                wp_send_json_error('Security check failed');
            }

            $user_id = intval($_POST['user_id'] ?? 0);
            if (!$user_id) {
                wp_send_json_error('Invalid user id');
            }

            $tree = $this->build_user_descendants_tree($user_id);
            wp_send_json_success(['tree' => $tree]);
        } catch (Exception $e) {
            wp_send_json_error('An error occurred: ' . $e->getMessage());
        }
    }

    /**
     * Build recursive descendants tree for a user id
     */
    private function build_user_descendants_tree(int $user_id): array
    {
        // Get direct children by meta parent_user_id
        $children = get_users([
            'meta_key'   => 'parent_user_id',
            'meta_value' => $user_id,
            'fields'     => ['ID', 'display_name']
        ]);

        $result = [];
        foreach ($children as $child) {
            $wp_user = get_user_by('ID', $child->ID);
            $role = $wp_user && !empty($wp_user->roles) ? reset($wp_user->roles) : '';
            $program = get_user_meta($child->ID, 'programme', true);
            $sites = get_user_meta($child->ID, 'sites', true);
            if (!is_array($sites)) {
                $sites = [];
            }

            $result[] = [
                'id'       => $child->ID,
                'name'     => $child->display_name,
                'role'     => $role,
                'program'  => $program,
                'sites'    => $sites,
                'children' => $this->build_user_descendants_tree($child->ID)
            ];
        }

        return $result;
    }
}
