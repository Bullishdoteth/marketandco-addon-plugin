<?php

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

final class MC_Addons_Admin
{
    public static function init(): void
    {
        add_filter('woocommerce_product_data_tabs', [self::class, 'add_product_data_tab']);
        add_action('woocommerce_product_data_panels', [self::class, 'render_product_data_panel']);
        add_action('woocommerce_process_product_meta', [self::class, 'save_product_addons'], 10, 2);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue_admin_assets']);
        add_filter('manage_edit-product_columns', [self::class, 'add_product_column']);
        add_action('manage_product_posts_custom_column', [self::class, 'render_product_column'], 10, 2);
    }

    public static function add_product_data_tab(array $tabs): array
    {
        $tabs['mc_addons'] = [
            'label' => __('Addons', 'marketandco-addons'),
            'target' => 'mc_addons_product_data',
            'class' => ['show_if_simple', 'show_if_variable'],
            'priority' => 65,
        ];

        return $tabs;
    }

    public static function enqueue_admin_assets(string $hook): void
    {
        $screen = get_current_screen();
        if (!$screen) {
            return;
        }

        $is_product_edit = ($hook === 'post.php' || $hook === 'post-new.php') && $screen->post_type === 'product';
        $is_product_list = $hook === 'edit.php' && $screen->post_type === 'product';

        if ($is_product_edit) {
            wp_enqueue_style(
                'mc-addons-admin',
                MC_ADDONS_URL . 'assets/css/mc-addons-admin.css',
                [],
                MC_ADDONS_VERSION
            );

            wp_enqueue_script(
                'mc-addons-admin',
                MC_ADDONS_URL . 'assets/js/mc-addons-admin.js',
                ['jquery', 'jquery-ui-sortable'],
                MC_ADDONS_VERSION,
                true
            );

            wp_localize_script('mc-addons-admin', 'mcAddonsAdmin', [
                'i18n' => [
                    'confirmRemoveGroup' => __('Remove this group?', 'marketandco-addons'),
                    'confirmRemoveOption' => __('Remove this option?', 'marketandco-addons'),
                    'groupLabelRequired' => __('Group label is required.', 'marketandco-addons'),
                ],
            ]);
        }

        if ($is_product_list) {
            wp_add_inline_style('wp-admin', '.column-mc_addons{width:90px;} .mc-addons-badge{display:inline-block;padding:2px 8px;border-radius:10px;background:#e7f7ed;color:#1b7f3a;font-size:11px;font-weight:600;}');
        }
    }

    public static function render_product_data_panel(): void
    {
        global $post;

        if (!$post instanceof WP_Post) {
            return;
        }

        $product_id = (int) $post->ID;
        $addons = MC_Addons::get_product_addons($product_id);
        wp_nonce_field('mc_save_product_addons', 'mc_product_addons_nonce');
        ?>
        <div id="mc_addons_product_data" class="panel woocommerce_options_panel hidden">
            <div class="mc-addons-admin">
                <div class="mc-addons-admin__header">
                    <p class="mc-addons-admin__intro"><?php esc_html_e('Create addon groups for this product. Customers can select these options before adding to cart.', 'marketandco-addons'); ?></p>
                    <button type="button" class="button button-primary mc-addons-add-group"><?php esc_html_e('Add Group', 'marketandco-addons'); ?></button>
                </div>

                <div class="mc-addons-groups" id="mc-addons-groups">
                    <?php if (!empty($addons)) : ?>
                        <?php foreach ($addons as $group_index => $group) : ?>
                            <?php self::render_group($group_index, $group); ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <div class="mc-addons-empty" <?php echo !empty($addons) ? 'style="display:none;"' : ''; ?>>
                    <p><?php esc_html_e('No addon groups yet. Click "Add Group" to create one.', 'marketandco-addons'); ?></p>
                </div>
            </div>

            <script type="text/html" id="tmpl-mc-addon-group">
                <?php self::render_group('__GROUP_INDEX__', self::empty_group(), true); ?>
            </script>
            <script type="text/html" id="tmpl-mc-addon-option">
                <?php self::render_option('__GROUP_INDEX__', '__OPTION_INDEX__', self::empty_option(), true); ?>
            </script>
        </div>
        <?php
    }

    private static function empty_group(): array
    {
        return [
            'group_id' => '',
            'group_label' => '',
            'group_type' => 'radio',
            'required' => false,
            'options' => [self::empty_option()],
        ];
    }

    private static function empty_option(): array
    {
        return [
            'option_id' => '',
            'label' => '',
            'price' => 0,
            'price_type' => 'fixed',
            'description' => '',
        ];
    }

    /**
     * @param array<string,mixed> $group
     */
    private static function render_group(int|string $group_index, array $group, bool $is_template = false): void
    {
        $group_id = isset($group['group_id']) ? sanitize_title((string) $group['group_id']) : '';
        $group_label = isset($group['group_label']) ? (string) $group['group_label'] : '';
        $group_type = isset($group['group_type']) ? (string) $group['group_type'] : 'radio';
        $required = !empty($group['required']);
        $options = isset($group['options']) && is_array($group['options']) ? $group['options'] : [self::empty_option()];
        $name_prefix = '_mc_product_addons[' . $group_index . ']';
        ?>
        <div class="mc-addon-group" data-group-index="<?php echo esc_attr((string) $group_index); ?>">
            <div class="mc-addon-group__head">
                <button type="button" class="mc-addon-group__toggle" aria-expanded="true">
                    <span class="dashicons dashicons-menu"></span>
                    <strong class="mc-addon-group__title"><?php echo esc_html($group_label !== '' ? $group_label : __('New Group', 'marketandco-addons')); ?></strong>
                </button>
                <div class="mc-addon-group__actions">
                    <button type="button" class="button mc-addon-duplicate-group"><?php esc_html_e('Duplicate', 'marketandco-addons'); ?></button>
                    <button type="button" class="button-link-delete mc-addon-remove-group"><?php esc_html_e('Remove Group', 'marketandco-addons'); ?></button>
                </div>
            </div>
            <div class="mc-addon-group__body">
                <input type="hidden" name="<?php echo esc_attr($name_prefix . '[group_id]'); ?>" value="<?php echo esc_attr($group_id); ?>" class="mc-group-id" />
                <div class="mc-addon-group__fields">
                    <p class="form-field">
                        <label><?php esc_html_e('Group Label', 'marketandco-addons'); ?></label>
                        <input type="text" class="short mc-group-label" name="<?php echo esc_attr($name_prefix . '[group_label]'); ?>" value="<?php echo esc_attr($group_label); ?>" placeholder="<?php esc_attr_e('e.g. Cuts', 'marketandco-addons'); ?>" />
                    </p>
                    <p class="form-field">
                        <label><?php esc_html_e('Group Type', 'marketandco-addons'); ?></label>
                        <select class="select short" name="<?php echo esc_attr($name_prefix . '[group_type]'); ?>">
                            <option value="radio" <?php selected($group_type, 'radio'); ?>><?php esc_html_e('Radio (single choice)', 'marketandco-addons'); ?></option>
                            <option value="checkbox" <?php selected($group_type, 'checkbox'); ?>><?php esc_html_e('Checkbox (multiple)', 'marketandco-addons'); ?></option>
                            <option value="select" <?php selected($group_type, 'select'); ?>><?php esc_html_e('Select dropdown', 'marketandco-addons'); ?></option>
                            <option value="quantity" <?php selected($group_type, 'quantity'); ?>><?php esc_html_e('Quantity per option', 'marketandco-addons'); ?></option>
                        </select>
                    </p>
                    <p class="form-field mc-addon-required-field">
                        <label>
                            <input type="checkbox" name="<?php echo esc_attr($name_prefix . '[required]'); ?>" value="1" <?php checked($required); ?> />
                            <?php esc_html_e('Required', 'marketandco-addons'); ?>
                        </label>
                    </p>
                </div>

                <div class="mc-addon-options">
                    <div class="mc-addon-options__head">
                        <span><?php esc_html_e('Label', 'marketandco-addons'); ?></span>
                        <span><?php esc_html_e('Price', 'marketandco-addons'); ?></span>
                        <span><?php esc_html_e('Type', 'marketandco-addons'); ?></span>
                        <span><?php esc_html_e('Description', 'marketandco-addons'); ?></span>
                        <span></span>
                    </div>
                    <div class="mc-addon-options__list">
                        <?php foreach ($options as $option_index => $option) : ?>
                            <?php self::render_option($group_index, $option_index, is_array($option) ? $option : self::empty_option(), $is_template); ?>
                        <?php endforeach; ?>
                    </div>
                    <button type="button" class="button mc-add-option"><?php esc_html_e('Add Option', 'marketandco-addons'); ?></button>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * @param array<string,mixed> $option
     */
    private static function render_option(int|string $group_index, int|string $option_index, array $option, bool $is_template = false): void
    {
        $name_prefix = '_mc_product_addons[' . $group_index . '][options][' . $option_index . ']';
        $option_id = isset($option['option_id']) ? sanitize_title((string) $option['option_id']) : '';
        $label = isset($option['label']) ? (string) $option['label'] : '';
        $price = isset($option['price']) && is_numeric($option['price']) ? (float) $option['price'] : 0.0;
        $price_type = isset($option['price_type']) ? (string) $option['price_type'] : 'fixed';
        $description = isset($option['description']) ? (string) $option['description'] : '';
        ?>
        <div class="mc-addon-option" data-option-index="<?php echo esc_attr((string) $option_index); ?>">
            <input type="hidden" name="<?php echo esc_attr($name_prefix . '[option_id]'); ?>" value="<?php echo esc_attr($option_id); ?>" class="mc-option-id" />
            <div class="mc-addon-option__cell">
                <input type="text" name="<?php echo esc_attr($name_prefix . '[label]'); ?>" value="<?php echo esc_attr($label); ?>" placeholder="<?php esc_attr_e('Option label', 'marketandco-addons'); ?>" />
            </div>
            <div class="mc-addon-option__cell">
                <input type="number" step="0.01" min="0" name="<?php echo esc_attr($name_prefix . '[price]'); ?>" value="<?php echo esc_attr(wc_format_decimal($price, wc_get_price_decimals())); ?>" />
            </div>
            <div class="mc-addon-option__cell">
                <select name="<?php echo esc_attr($name_prefix . '[price_type]'); ?>">
                    <option value="fixed" <?php selected($price_type, 'fixed'); ?>><?php esc_html_e('Fixed', 'marketandco-addons'); ?></option>
                    <option value="percent" <?php selected($price_type, 'percent'); ?>><?php esc_html_e('%', 'marketandco-addons'); ?></option>
                </select>
            </div>
            <div class="mc-addon-option__cell">
                <input type="text" name="<?php echo esc_attr($name_prefix . '[description]'); ?>" value="<?php echo esc_attr($description); ?>" placeholder="<?php esc_attr_e('Optional description', 'marketandco-addons'); ?>" />
            </div>
            <div class="mc-addon-option__cell mc-addon-option__cell--actions">
                <button type="button" class="button-link-delete mc-remove-option"><?php esc_html_e('Remove', 'marketandco-addons'); ?></button>
            </div>
        </div>
        <?php
    }

    public static function save_product_addons(int $post_id, WP_Post $post): void
    {
        if (!isset($_POST['mc_product_addons_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mc_product_addons_nonce'])), 'mc_save_product_addons')) {
            return;
        }

        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        if ($post->post_type !== 'product') {
            return;
        }

        if (!current_user_can('edit_product', $post_id)) {
            return;
        }

        $raw = isset($_POST['_mc_product_addons']) && is_array($_POST['_mc_product_addons']) ? wp_unslash($_POST['_mc_product_addons']) : [];
        $addons = MC_Addons::sanitize_addons($raw);

        if (empty($addons)) {
            delete_post_meta($post_id, '_mc_product_addons');
            return;
        }

        update_post_meta($post_id, '_mc_product_addons', $addons);
    }

    public static function add_product_column(array $columns): array
    {
        $new_columns = [];
        foreach ($columns as $key => $label) {
            $new_columns[$key] = $label;
            if ($key === 'price') {
                $new_columns['mc_addons'] = __('Addons', 'marketandco-addons');
            }
        }
        if (!isset($new_columns['mc_addons'])) {
            $new_columns['mc_addons'] = __('Addons', 'marketandco-addons');
        }
        return $new_columns;
    }

    public static function render_product_column(string $column, int $post_id): void
    {
        if ($column !== 'mc_addons') {
            return;
        }

        $addons = MC_Addons::get_product_addons($post_id);
        if (!empty($addons)) {
            echo '<span class="mc-addons-badge">' . esc_html__('Has Addons', 'marketandco-addons') . '</span>';
        } else {
            echo '<span aria-hidden="true">—</span>';
        }
    }
}
