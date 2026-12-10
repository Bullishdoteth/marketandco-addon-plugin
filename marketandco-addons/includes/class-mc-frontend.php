<?php

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

final class MC_Addons_Frontend
{
    public static function init(): void
    {
        add_action('wp_enqueue_scripts', [self::class, 'enqueue_assets']);
        add_action('woocommerce_before_add_to_cart_button', [self::class, 'render_addons'], 20);
    }

    public static function enqueue_assets(): void
    {
        if (!function_exists('is_product') || !is_product()) {
            return;
        }

        global $post;
        if (!$post instanceof WP_Post) {
            return;
        }

        $product = wc_get_product($post->ID);
        if (!$product instanceof WC_Product) {
            return;
        }

        $addons = self::get_product_addons_for_display($product);
        if (empty($addons)) {
            return;
        }

        $base_price = self::get_display_base_price($product);

        wp_enqueue_style(
            'mc-addons-frontend',
            MC_ADDONS_URL . 'assets/css/mc-addons-frontend.css',
            [],
            MC_ADDONS_VERSION
        );

        wp_enqueue_script(
            'mc-addons-frontend',
            MC_ADDONS_URL . 'assets/js/mc-addons-frontend.js',
            [],
            MC_ADDONS_VERSION,
            true
        );

        wp_localize_script('mc-addons-frontend', 'mcAddonsFrontend', [
            'currencySymbol' => get_woocommerce_currency_symbol(),
            'currencyPosition' => get_option('woocommerce_currency_pos'),
            'decimalSeparator' => wc_get_price_decimal_separator(),
            'thousandSeparator' => wc_get_price_thousand_separator(),
            'decimals' => wc_get_price_decimals(),
            'basePrice' => $base_price,
            'i18n' => [
                'required' => __('Please select a required option.', 'marketandco-addons'),
                'included' => __('Included', 'marketandco-addons'),
            ],
        ]);
    }

    public static function render_addons(): void
    {
        global $product;
        if (!$product instanceof WC_Product) {
            return;
        }

        $addons = self::get_product_addons_for_display($product);
        if (empty($addons)) {
            return;
        }

        $base_price = self::get_display_base_price($product);
        ?>
        <div class="mc-addons" id="mc-addons" data-base-price="<?php echo esc_attr((string) $base_price); ?>" data-product-type="<?php echo esc_attr($product->get_type()); ?>">
            <div class="mc-addons__title"><?php esc_html_e('Customize your order', 'marketandco-addons'); ?></div>
            <?php foreach ($addons as $group) : ?>
                <?php self::render_group($group); ?>
            <?php endforeach; ?>
            <div class="mc-addons__total" aria-live="polite" hidden>
                <span class="mc-addons__total-label"><?php esc_html_e('Total:', 'marketandco-addons'); ?></span>
                <span class="mc-addons__total-price" data-mc-total-price><?php echo wp_kses_post(wc_price($base_price)); ?></span>
            </div>
        </div>
        <?php
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private static function get_product_addons_for_display(WC_Product $product): array
    {
        $addons = MC_Addons::get_product_addons($product->get_id());
        return apply_filters('mc_product_addons', $addons, $product);
    }

    private static function get_display_base_price(WC_Product $product): float
    {
        if ($product->is_type('variable')) {
            $price = $product->get_price('edit');
            if ($price === '') {
                $prices = $product->get_variation_prices(true);
                if (!empty($prices['price'])) {
                    $price = (string) min(array_map('floatval', $prices['price']));
                }
            }
            return is_numeric($price) ? (float) $price : 0.0;
        }

        $price = $product->get_price('edit');
        return is_numeric($price) ? (float) $price : 0.0;
    }

    /**
     * @param array<string,mixed> $group
     */
    private static function render_group(array $group): void
    {
        $group_id = sanitize_title((string) ($group['group_id'] ?? ''));
        $group_label = (string) ($group['group_label'] ?? '');
        $group_type = (string) ($group['group_type'] ?? 'radio');
        $required = !empty($group['required']);
        $options = is_array($group['options'] ?? null) ? $group['options'] : [];

        if ($group_id === '' || $group_label === '' || empty($options)) {
            return;
        }

        $required_attr = $required ? 'required' : '';
        ?>
        <fieldset class="mc-addon-group" data-group-id="<?php echo esc_attr($group_id); ?>" data-group-type="<?php echo esc_attr($group_type); ?>" data-required="<?php echo $required ? '1' : '0'; ?>">
            <legend class="mc-addon-group__legend">
                <?php echo esc_html($group_label); ?>
                <?php if ($required) : ?>
                    <span class="mc-addon-group__required">*</span>
                <?php endif; ?>
            </legend>

            <div class="mc-addon-group__options">
                <?php if ($group_type === 'select') : ?>
                    <label class="screen-reader-text" for="mc-addon-<?php echo esc_attr($group_id); ?>"><?php echo esc_html($group_label); ?></label>
                    <select id="mc-addon-<?php echo esc_attr($group_id); ?>" class="mc-addon-input mc-addon-select" name="mc_addons[<?php echo esc_attr($group_id); ?>]" data-group-id="<?php echo esc_attr($group_id); ?>" <?php echo $required ? 'required' : ''; ?>>
                        <option value=""><?php esc_html_e('Select an option', 'marketandco-addons'); ?></option>
                        <?php foreach ($options as $option) : ?>
                            <?php echo self::render_select_option($group_id, $option); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        <?php endforeach; ?>
                    </select>
                <?php else : ?>
                    <?php foreach ($options as $option) : ?>
                        <?php self::render_option_input($group, $option); ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <p class="mc-addon-group__error" role="alert" aria-live="polite"></p>
        </fieldset>
        <?php
    }

    /**
     * @param array<string,mixed> $group
     * @param array<string,mixed> $option
     */
    private static function render_option_input(array $group, array $option): void
    {
        $group_id = sanitize_title((string) ($group['group_id'] ?? ''));
        $group_type = (string) ($group['group_type'] ?? 'radio');
        $required = !empty($group['required']);
        $option_id = sanitize_title((string) ($option['option_id'] ?? ''));
        $label = (string) ($option['label'] ?? '');
        $price = isset($option['price']) ? (float) $option['price'] : 0.0;
        $price_type = (string) ($option['price_type'] ?? 'fixed');
        $description = (string) ($option['description'] ?? '');

        if ($option_id === '' || $label === '') {
            return;
        }

        $price_markup = self::format_option_price_markup($price, $price_type);
        $input_id = 'mc-addon-' . $group_id . '-' . $option_id;
        $name = $group_type === 'checkbox'
            ? 'mc_addons[' . $group_id . '][]'
            : ($group_type === 'quantity' ? 'mc_addons[' . $group_id . '][' . $option_id . ']' : 'mc_addons[' . $group_id . ']');
        $input_type = $group_type === 'checkbox' ? 'checkbox' : ($group_type === 'quantity' ? 'number' : 'radio');
        $value = $group_type === 'quantity' ? '0' : $option_id;
        $extra_attrs = '';

        if ($group_type === 'quantity') {
            $extra_attrs = ' min="0" step="1" inputmode="numeric"';
        } elseif ($required && $group_type === 'radio') {
            $extra_attrs = ' required';
        }

        ?>
        <div class="mc-addon-option mc-addon-option--<?php echo esc_attr($group_type); ?>">
            <label class="mc-addon-option__label" for="<?php echo esc_attr($input_id); ?>">
                <input
                    id="<?php echo esc_attr($input_id); ?>"
                    class="mc-addon-input"
                    type="<?php echo esc_attr($input_type); ?>"
                    name="<?php echo esc_attr($name); ?>"
                    value="<?php echo esc_attr($value); ?>"
                    data-group-id="<?php echo esc_attr($group_id); ?>"
                    data-option-id="<?php echo esc_attr($option_id); ?>"
                    data-price="<?php echo esc_attr((string) $price); ?>"
                    data-price-type="<?php echo esc_attr($price_type); ?>"
                    <?php echo $extra_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                />
                <span class="mc-addon-option__text">
                    <span class="mc-addon-option__name"><?php echo esc_html($label); ?></span>
                    <span class="mc-addon-option__price"><?php echo wp_kses_post($price_markup); ?></span>
                </span>
            </label>
            <?php if ($description !== '') : ?>
                <span class="mc-addon-option__description"><?php echo esc_html($description); ?></span>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * @param array<string,mixed> $option
     */
    private static function render_select_option(string $group_id, array $option): string
    {
        $option_id = sanitize_title((string) ($option['option_id'] ?? ''));
        $label = (string) ($option['label'] ?? '');
        $price = isset($option['price']) ? (float) $option['price'] : 0.0;
        $price_type = (string) ($option['price_type'] ?? 'fixed');

        if ($option_id === '' || $label === '') {
            return '';
        }

        $suffix = self::format_option_price_text($price, $price_type);
        $text = $suffix !== '' ? $label . ' (' . $suffix . ')' : $label;

        return sprintf(
            '<option value="%s" data-option-id="%s" data-price="%s" data-price-type="%s">%s</option>',
            esc_attr($option_id),
            esc_attr($option_id),
            esc_attr((string) $price),
            esc_attr($price_type),
            esc_html($text)
        );
    }

    private static function format_option_price_markup(float $price, string $price_type): string
    {
        $text = self::format_option_price_text($price, $price_type);
        return esc_html($text);
    }

    private static function format_option_price_text(float $price, string $price_type): string
    {
        if ($price <= 0) {
            return __('Included', 'marketandco-addons');
        }

        if ($price_type === 'percent') {
            return '+' . wc_format_decimal($price, wc_get_price_decimals()) . '%';
        }

        return '+' . wp_strip_all_tags(wc_price($price));
    }
}
