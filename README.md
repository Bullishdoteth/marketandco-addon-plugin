# Market & Co. Addons

Production-ready WooCommerce plugin for product addons (radio/checkbox/select/quantity), with server-side price validation and cart/checkout/order/email display.

## Structure

```text
marketandco-addons/
  marketandco-addons.php
  uninstall.php
  includes/
    class-mc-admin.php
    class-mc-frontend.php
    class-mc-cart.php
  assets/
    css/
      mc-addons-admin.css
      mc-addons-frontend.css
    js/
      mc-addons-admin.js
      mc-addons-frontend.js
```

## Installation

1. Zip the `marketandco-addons` folder (the folder itself, not just its contents).
2. In WordPress Admin, go to **Plugins > Add New > Upload Plugin**.
3. Upload the zip, click **Install Now**, then **Activate**.
4. Ensure WooCommerce is active (plugin shows admin notice if missing).

## Configure Addons (Pumpkin Leaf / Ugu example)

1. Go to **Products > Edit** for *Pumpkin Leaf (Ugu)* (or create it).
2. Open the **Product data** panel and click the **Addons** tab.
3. Click **Add Group** and create:
   - **Cuts** | Type: Radio | Required: Yes
     - Whole | Fixed | 0
     - Sliced | Fixed | 500
   - **Washing** | Type: Radio | Required: No
     - Normal | Fixed | 0
     - Extra Washed | Fixed | 300
   - **Extras** | Type: Checkbox | Required: No
     - Add Pepper | Fixed | 1000
     - Add Crayfish | Fixed | 1500
4. Click **Update** on the product.

## Test Checklist

1. **Admin save**: Reopen product; groups/options persist with correct types, required flags, and prices.
2. **Frontend display**: Single product page shows addon groups before Add to Cart; required group marked.
3. **Live price update**: Selecting addons updates displayed/total price instantly; changing variation recalculates.
4. **Cart shows addon**: Cart line item shows addon labels and price deltas.
5. **Checkout total correct**: Checkout totals include addon amounts; quantity changes recalculate correctly.
6. **Order shows addon**: Admin order and My Account > View Order show addon snapshot lines.
7. **Email shows addon**: WooCommerce order emails include addon meta on line items.
8. **Variable product works**: Addons appear on variable product; price recalculates on `found_variation` and resets on variation clear.

## Debug: Addon Price Not Added

1. **Confirm addon data saved**: Edit product and verify groups exist. In DB/wp-cli: check postmeta `_mc_product_addons` for the product ID.
2. **Confirm frontend posted data**: On product page, inspect form inputs have `name="mc_addons[...]"` and `#mc-addons` exists.
3. **Check add-to-cart validation errors**: Required group missing will block add-to-cart with notice. Enable `WP_DEBUG_LOG` and check for plugin/PHP errors.
4. **Verify cart item contains addons**: Inspect cart session/object (or log in `woocommerce_add_cart_item_data` / `woocommerce_before_calculate_totals`) for `mc_addons` and `mc_base_price`.
5. **Recalculation conflicts**: If another plugin/theme overrides cart pricing late, temporarily disable other pricing plugins and retest. `MC_Addons_Cart::apply_addon_prices` runs on `woocommerce_before_calculate_totals` priority 20.
6. **Variable products**: Ensure variation has a price and JS receives `found_variation`. Check browser console for JS errors and confirm `mc-addons-frontend.js` is enqueued.
7. **Caching/minification**: Clear page/cache/minify; stale JS can prevent addon inputs from submitting.
8. **Tampering protection**: Frontend prices are display-only; server recalculates from `_mc_product_addons`. If totals differ from UI, trust server and inspect saved addon prices.

## Notes

- No new DB tables; addons stored in product postmeta `_mc_product_addons`.
- Server-side validation recalculates addon prices from DB (no frontend price trust).
- HPOS compatibility declared via `FeaturesUtil::declare_compatibility`.
- Uninstall does not delete data by design.
