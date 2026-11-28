<?php
/**
 * Plugin Name: Market & Co. Addons
 * Plugin URI: https://marketandco.ng/custom-solutions/marketandco-addons
 * Description: Production-ready WooCommerce product addons for Market & Co.
 * Version: 1.0.0
 * Author: Market & Co.
 * Text Domain: marketandco-addons
 * Domain Path: /languages
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * WC requires at least: 8.0
 * WC tested up to: 9.0
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

define('MC_ADDONS_VERSION', '1.0.0');
define('MC_ADDONS_FILE', __FILE__);
define('MC_ADDONS_PATH', plugin_dir_path(__FILE__));
define('MC_ADDONS_URL', plugin_dir_url(__FILE__));
define('MC_ADDONS_BASENAME', plugin_basename(__FILE__));

final class MC_Addons
{
    private static ?MC_Addons $instance = null;

    public static function instance(): MC_Addons
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    private function __construct()
    {
        add_action('plugins_loaded', [$this, 'init']);
        add_action('before_woocommerce_init', [$this, 'declare_hpos_compatibility']);
    }

    public function init(): void
    {
        if (!class_exists('WooCommerce')) {
            add_action('admin_notices', [$this, 'woocommerce_missing_notice']);
            return;
        }

        $this->includes();
        $this->init_hooks();
    }

    public function declare_hpos_compatibility(): void
    {
        if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        }
    }

    public function woocommerce_missing_notice(): void
    {
        if (!current_user_can('activate_plugins')) {
            return;
        }

        echo '<div class="notice notice-error"><p>';
        echo esc_html__('Market & Co. Addons requires WooCommerce to be installed and active.', 'marketandco-addons');
        echo '</p></div>';
    }

    private function includes(): void
    {
        require_once MC_ADDONS_PATH . 'includes/class-mc-admin.php';
        require_once MC_ADDONS_PATH . 'includes/class-mc-frontend.php';
        require_once MC_ADDONS_PATH . 'includes/class-mc-cart.php';
    }

    private function init_hooks(): void
    {
        MC_Addons_Admin::init();
        MC_Addons_Frontend::init();
        MC_Addons_Cart::init();
    }

    public static function get_product_addons(int $product_id): array
    {
        $raw = get_post_meta($product_id, '_mc_product_addons', true);
        if (!is_array($raw)) {
            return [];
        }

        return self::sanitize_addons($raw);
    }

    public static function sanitize_addons(array $addons): array
    {
        $clean = [];

        foreach ($addons as $group) {
            if (!is_array($group)) {
                continue;
            }

            $group_label = isset($group['group_label']) ? sanitize_text_field((string) $group['group_label']) : '';
            $group_type = isset($group['group_type']) ? sanitize_key((string) $group['group_type']) : 'radio';
            $allowed_types = ['radio', 'checkbox', 'select', 'quantity'];
            if (!in_array($group_type, $allowed_types, true)) {
                $group_type = 'radio';
            }

            $required = !empty($group['required']);
            $group_id = isset($group['group_id']) ? sanitize_key((string) $group['group_id']) : '';
            if ($group_id === '') {
                $group_id = 'group_' . wp_generate_uuid4();
            }
            $group_id = sanitize_title($group_id);

            $options_raw = isset($group['options']) && is_array($group['options']) ? $group['options'] : [];
            $options = [];

            foreach ($options_raw as $option) {
                if (!is_array($option)) {
                    continue;
                }

                $label = isset($option['label']) ? sanitize_text_field((string) $option['label']) : '';
                if ($label === '') {
                    continue;
                }

                $price_raw = $option['price'] ?? 0;
                $price = is_numeric($price_raw) ? (float) $price_raw : 0.0;
                if ($price < 0) {
                    $price = 0.0;
                }

                $price_type = isset($option['price_type']) ? sanitize_key((string) $option['price_type']) : 'fixed';
                if (!in_array($price_type, ['fixed', 'percent'], true)) {
                    $price_type = 'fixed';
                }

                $option_id = isset($option['option_id']) ? sanitize_key((string) $option['option_id']) : '';
                if ($option_id === '') {
                    $option_id = 'opt_' . wp_generate_uuid4();
                }
                $option_id = sanitize_title($option_id);

                $description = isset($option['description']) ? sanitize_text_field((string) $option['description']) : '';

                $options[] = [
                    'option_id' => $option_id,
                    'label' => $label,
                    'price' => $price,
                    'price_type' => $price_type,
                    'description' => $description,
                ];
            }

            if ($group_label === '' || empty($options)) {
                continue;
            }

            $clean[] = [
                'group_id' => $group_id,
                'group_label' => $group_label,
                'group_type' => $group_type,
                'required' => $required,
                'options' => $options,
            ];
        }

        return $clean;
    }

    public static function calculate_option_price(float $base_price, array $option): float
    {
        $price = isset($option['price']) && is_numeric($option['price']) ? (float) $option['price'] : 0.0;
        $type = isset($option['price_type']) ? (string) $option['price_type'] : 'fixed';

        if ($type === 'percent') {
            $amount = ($base_price * $price) / 100;
        } else {
            $amount = $price;
        }

        return max(0.0, (float) $amount);
    }
}

MC_Addons::instance();
