<?php

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

final class MC_Addons_Cart
{
    private const CART_KEY = 'mc_addons';

    public static function init(): void
    {
        add_filter('woocommerce_add_to_cart_validation', [self::class, 'validate_add_to_cart'], 10, 4);
        add_filter('woocommerce_add_cart_item_data', [self::class, 'add_cart_item_data'], 10, 4);
        add_filter('woocommerce_add_cart_item', [self::class, 'set_cart_item_base_price'], 10, 2);
        add_filter('woocommerce_get_cart_item_from_session', [self::class, 'get_cart_item_from_session'], 20, 2);
        add_filter('woocommerce_get_item_data', [self::class, 'display_cart_item_data'], 10, 2);
        add_action('woocommerce_before_calculate_totals', [self::class, 'apply_addon_prices'], 20, 1);
        add_action('woocommerce_checkout_create_order_line_item', [self::class, 'add_order_item_meta'], 10, 4);
        add_filter('woocommerce_order_again_cart_item_data', [self::class, 'order_again_cart_item_data'], 10, 3);
        add_filter('woocommerce_hidden_order_itemmeta', [self::class, 'hide_internal_meta']);
    }

    public static function validate_add_to_cart(bool $passed, int $product_id, int $quantity, int $variation_id = 0): bool
    {
        if (!$passed) {
            return false;
        }

        $parent_product = wc_get_product($product_id);
        $product = wc_get_product($variation_id > 0 ? $variation_id : $product_id);
        if (!$parent_product instanceof WC_Product || !$product instanceof WC_Product) {
            return $passed;
        }

        $addon_groups = MC_Addons::get_product_addons($parent_product->get_id());
        if (empty($addon_groups)) {
            return $passed;
        }

        $posted = isset($_POST['mc_addons']) && is_array($_POST['mc_addons']) ? wp_unslash($_POST['mc_addons']) : []; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $selection = self::sanitize_and_validate_selection($posted, $addon_groups, $product);
        if (is_wp_error($selection)) {
            wc_add_notice($selection->get_error_message(), 'error');
            return false;
        }

        return true;
    }

    /**
     * @param array<string,mixed> $cart_item_data
     * @return array<string,mixed>
     */
    public static function add_cart_item_data(array $cart_item_data, int $product_id, int $variation_id = 0, int $quantity = 1): array
    {
        $posted = isset($_POST['mc_addons']) && is_array($_POST['mc_addons']) ? wp_unslash($_POST['mc_addons']) : []; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $product = wc_get_product($variation_id > 0 ? $variation_id : $product_id);
        $parent_product = wc_get_product($product_id);

        if (!$product instanceof WC_Product || !$parent_product instanceof WC_Product) {
            return $cart_item_data;
        }

        $addon_groups = MC_Addons::get_product_addons($parent_product->get_id());
        if (empty($addon_groups)) {
            return $cart_item_data;
        }

        $selection = self::sanitize_and_validate_selection($posted, $addon_groups, $product);
        if (is_wp_error($selection)) {
            // Validation should be handled by woocommerce_add_to_cart_validation.
            return $cart_item_data;
        }

        $base_price = self::resolve_product_price($product);
        $cart_item_data['mc_base_price'] = $base_price;

        if (empty($selection)) {
            return $cart_item_data;
        }

        $cart_item_data[self::CART_KEY] = $selection;
        $cart_item_data['mc_addons_hash'] = md5(wp_json_encode($selection));

        return $cart_item_data;
    }

    /**
     * @param array<string,mixed> $cart_item
     * @return array<string,mixed>
     */
    public static function set_cart_item_base_price(array $cart_item, string $cart_item_key): array
    {
        if (!isset($cart_item['mc_base_price']) && isset($cart_item['data']) && $cart_item['data'] instanceof WC_Product) {
            $cart_item['mc_base_price'] = self::resolve_product_price($cart_item['data']);
        }

        return $cart_item;
    }

    /**
     * @param array<string,mixed> $cart_item
     * @param array<string,mixed> $values
     * @return array<string,mixed>
     */
    public static function get_cart_item_from_session(array $cart_item, array $values): array
    {
        if (isset($values['mc_base_price'])) {
            $cart_item['mc_base_price'] = (float) $values['mc_base_price'];
        }
        if (isset($values[self::CART_KEY])) {
            $cart_item[self::CART_KEY] = $values[self::CART_KEY];
        }
        if (isset($values['mc_addons_hash'])) {
            $cart_item['mc_addons_hash'] = $values['mc_addons_hash'];
        }

        self::apply_price_to_cart_item($cart_item);
        return $cart_item;
    }

    /**
     * @param array<int,array<string,mixed>> $item_data
     * @param array<string,mixed> $cart_item
     * @return array<int,array<string,mixed>>
     */
    public static function display_cart_item_data(array $item_data, array $cart_item): array
    {
        $addons = isset($cart_item[self::CART_KEY]) && is_array($cart_item[self::CART_KEY]) ? $cart_item[self::CART_KEY] : [];
        if (empty($addons)) {
            return $item_data;
        }

        foreach ($addons as $addon) {
            $label = isset($addon['group_label']) ? (string) $addon['group_label'] : '';
            $display = isset($addon['display']) ? (string) $addon['display'] : '';
            if ($label === '' || $display === '') {
                continue;
            }

            $item_data[] = [
                'key' => $label,
                'value' => wp_strip_all_tags($display),
                'display' => wp_strip_all_tags($display),
            ];
        }

        return $item_data;
    }

    public static function apply_addon_prices(WC_Cart $cart): void
    {
        if (is_admin() && !defined('DOING_AJAX')) {
            return;
        }

        foreach ($cart->get_cart() as &$cart_item) {
            self::apply_price_to_cart_item($cart_item);
        }
        unset($cart_item);
    }

    /**
     * @param array<string,mixed> $cart_item
     */
    private static function apply_price_to_cart_item(array &$cart_item): void
    {
        if (!isset($cart_item['data']) || !$cart_item['data'] instanceof WC_Product) {
            return;
        }

        $product = $cart_item['data'];
        $base_price = self::get_base_price($cart_item, $product);
        $addons = isset($cart_item[self::CART_KEY]) && is_array($cart_item[self::CART_KEY]) ? $cart_item[self::CART_KEY] : [];

        $addon_total = 0.0;
        foreach ($addons as $addon) {
            $price = isset($addon['price']) ? (float) $addon['price'] : 0.0;
            $qty = isset($addon['quantity']) ? max(1, (int) $addon['quantity']) : 1;
            $addon_total += ($price * $qty);
        }

        $new_price = max(0.0, $base_price + $addon_total);
        $product->set_price((string) $new_price);
    }

    /**
     * @param array<string,mixed> $cart_item
     */
    private static function get_base_price(array $cart_item, WC_Product $product): float
    {
        if (isset($cart_item['mc_base_price']) && is_numeric($cart_item['mc_base_price'])) {
            return (float) $cart_item['mc_base_price'];
        }

        return self::resolve_product_price($product);
    }

    private static function resolve_product_price(WC_Product $product): float
    {
        $price = $product->get_price('edit');
        if ($price === '' || $price === null) {
            $price = $product->get_regular_price('edit');
        }
        return is_numeric($price) ? (float) $price : 0.0;
    }

    public static function add_order_item_meta(WC_Order_Item_Product $item, string $cart_item_key, array $values, WC_Order $order): void
    {
        $addons = isset($values[self::CART_KEY]) && is_array($values[self::CART_KEY]) ? $values[self::CART_KEY] : [];
        if (empty($addons)) {
            return;
        }

        foreach ($addons as $addon) {
            $group_label = isset($addon['group_label']) ? sanitize_text_field((string) $addon['group_label']) : '';
            $display = isset($addon['display']) ? sanitize_text_field((string) $addon['display']) : '';
            if ($group_label === '' || $display === '') {
                continue;
            }

            $item->add_meta_data($group_label, $display, true);
        }

        $item->add_meta_data('_mc_addons', self::sanitize_snapshot($addons), true);
    }

    /**
     * @param array<int,array<string,mixed>> $addons
     * @return array<int,array<string,mixed>>
     */
    private static function sanitize_snapshot(array $addons): array
    {
        $snapshot = [];
        foreach ($addons as $addon) {
            if (!is_array($addon)) {
                continue;
            }
            $snapshot[] = [
                'group_id' => sanitize_title((string) ($addon['group_id'] ?? '')),
                'group_label' => sanitize_text_field((string) ($addon['group_label'] ?? '')),
                'option_id' => sanitize_title((string) ($addon['option_id'] ?? '')),
                'option_label' => sanitize_text_field((string) ($addon['option_label'] ?? '')),
                'price' => isset($addon['price']) ? (float) $addon['price'] : 0.0,
                'price_type' => sanitize_key((string) ($addon['price_type'] ?? 'fixed')),
                'quantity' => max(1, (int) ($addon['quantity'] ?? 1)),
                'display' => sanitize_text_field((string) ($addon['display'] ?? '')),
            ];
        }
        return $snapshot;
    }

    /**
     * @param array<string,mixed> $cart_item_data
     * @param array<string,mixed> $item
     * @param WC_Order $order
     * @return array<string,mixed>
     */
    public static function order_again_cart_item_data(array $cart_item_data, $item, $order): array
    {
        if (!$item instanceof WC_Order_Item_Product) {
            return $cart_item_data;
        }

        $addons = $item->get_meta('_mc_addons', true);
        if (is_array($addons) && !empty($addons)) {
            $cart_item_data[self::CART_KEY] = self::sanitize_snapshot($addons);
            $cart_item_data['mc_addons_hash'] = md5(wp_json_encode($cart_item_data[self::CART_KEY]));
        }

        return $cart_item_data;
    }

    /**
     * @param array<int,string> $hidden
     * @return array<int,string>
     */
    public static function hide_internal_meta(array $hidden): array
    {
        $hidden[] = '_mc_addons';
        return $hidden;
    }

    /**
     * @param array<string,mixed> $posted
     * @param array<int,array<string,mixed>> $addon_groups
     * @return array<int,array<string,mixed>>|WP_Error
     */
    private static function sanitize_and_validate_selection(array $posted, array $addon_groups, WC_Product $product)
    {
        $base_price = self::resolve_product_price($product);
        $selection = [];

        foreach ($addon_groups as $group) {
            $group_id = sanitize_title((string) ($group['group_id'] ?? ''));
            $group_label = sanitize_text_field((string) ($group['group_label'] ?? ''));
            $group_type = sanitize_key((string) ($group['group_type'] ?? 'radio'));
            $required = !empty($group['required']);
            $options = is_array($group['options'] ?? null) ? $group['options'] : [];
            $option_map = [];

            foreach ($options as $option) {
                $oid = sanitize_title((string) ($option['option_id'] ?? ''));
                if ($oid !== '') {
                    $option_map[$oid] = $option;
                }
            }

            $raw_value = $posted[$group_id] ?? null;
            $selected_option_ids = [];
            $quantities = [];

            if ($group_type === 'checkbox') {
                $values = is_array($raw_value) ? $raw_value : [];
                foreach ($values as $val) {
                    $oid = sanitize_title((string) $val);
                    if ($oid !== '' && isset($option_map[$oid])) {
                        $selected_option_ids[] = $oid;
                    }
                }
                $selected_option_ids = array_values(array_unique($selected_option_ids));
            } elseif ($group_type === 'quantity') {
                $values = is_array($raw_value) ? $raw_value : [];
                foreach ($values as $oid => $qty) {
                    $oid = sanitize_title((string) $oid);
                    $qty_int = absint($qty);
                    if ($oid !== '' && $qty_int > 0 && isset($option_map[$oid])) {
                        $selected_option_ids[] = $oid;
                        $quantities[$oid] = $qty_int;
                    }
                }
            } else {
                $oid = is_array($raw_value) ? '' : sanitize_title((string) $raw_value);
                if ($oid !== '' && isset($option_map[$oid])) {
                    $selected_option_ids[] = $oid;
                }
            }

            if ($required && empty($selected_option_ids)) {
                return new WP_Error(
                    'mc_addon_required',
                    sprintf(
                        /* translators: %s: group label */
                        __('Please select an option for "%s".', 'marketandco-addons'),
                        $group_label
                    )
                );
            }

            foreach ($selected_option_ids as $oid) {
                $option = $option_map[$oid];
                $option_label = sanitize_text_field((string) ($option['label'] ?? ''));
                $option_price = MC_Addons::calculate_option_price($base_price, $option);
                $price_type = sanitize_key((string) ($option['price_type'] ?? 'fixed'));
                $qty = $group_type === 'quantity' ? ($quantities[$oid] ?? 1) : 1;

                $display = $option_label;
                if ($group_type === 'quantity') {
                    $display .= ' x' . $qty;
                }
                $display .= ' (' . self::format_price_delta($option_price, $qty) . ')';

                $selection[] = [
                    'group_id' => $group_id,
                    'group_label' => $group_label,
                    'group_type' => $group_type,
                    'option_id' => $oid,
                    'option_label' => $option_label,
                    'price' => $option_price,
                    'price_type' => $price_type,
                    'quantity' => $qty,
                    'display' => $display,
                ];
            }
        }

        return $selection;
    }

    private static function format_price_delta(float $unit_price, int $qty): string
    {
        $total = max(0.0, $unit_price * max(1, $qty));
        if ($total <= 0) {
            return __('Included', 'marketandco-addons');
        }
        return '+' . wp_strip_all_tags(wc_price($total));
    }
}
