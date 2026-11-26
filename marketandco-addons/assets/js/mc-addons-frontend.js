(function () {
  'use strict';

  function qs(sel, ctx) { return (ctx || document).querySelector(sel); }
  function qsa(sel, ctx) { return Array.prototype.slice.call((ctx || document).querySelectorAll(sel)); }

  function parsePrice(value) {
    var n = parseFloat(value);
    return isNaN(n) ? 0 : n;
  }

  function formatPrice(amount) {
    var cfg = window.mcAddonsFrontend || {};
    var decimals = typeof cfg.decimals === 'number' ? cfg.decimals : 2;
    var decSep = cfg.decimalSeparator || '.';
    var thouSep = cfg.thousandSeparator || ',';
    var symbol = cfg.currencySymbol || '₦';
    var position = cfg.currencyPosition || 'left';

    var negative = amount < 0;
    var abs = Math.abs(amount).toFixed(decimals);
    var parts = abs.split('.');
    parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, thouSep);
    var num = parts.join(decSep);
    var formatted;
    switch (position) {
      case 'right': formatted = num + symbol; break;
      case 'left_space': formatted = symbol + ' ' + num; break;
      case 'right_space': formatted = num + ' ' + symbol; break;
      case 'left':
      default: formatted = symbol + num; break;
    }
    return negative ? '-' + formatted : formatted;
  }

  function getBasePrice(form, addonsEl) {
    var vInput = form ? form.querySelector('input.variation_id') : null;
    var variationId = vInput ? parseInt(vInput.value || '0', 10) : 0;
    if (variationId > 0 && form && form.dataset.mcVariationPrice) {
      return parsePrice(form.dataset.mcVariationPrice);
    }
    return parsePrice(addonsEl.dataset.basePrice);
  }

  function getSelectedAddonTotal(addonsEl) {
    var total = 0;
    var groups = qsa('.mc-addon-group', addonsEl);

    groups.forEach(function (group) {
      var type = group.getAttribute('data-group-type');
      if (type === 'select') {
        var select = group.querySelector('select.mc-addon-input');
        if (!select) return;
        var opt = select.options[select.selectedIndex];
        if (!opt || !opt.value) return;
        var price = parsePrice(opt.getAttribute('data-price'));
        var priceType = opt.getAttribute('data-price-type') || 'fixed';
        total += computeOptionAmount(price, priceType, getCurrentBase(addonsEl), 1);
        return;
      }

      var inputs = qsa('.mc-addon-input', group);
      inputs.forEach(function (input) {
        var price = parsePrice(input.getAttribute('data-price'));
        var priceType = input.getAttribute('data-price-type') || 'fixed';
        var base = getCurrentBase(addonsEl);

        if (type === 'quantity') {
          var qty = parseInt(input.value || '0', 10);
          if (qty > 0) total += computeOptionAmount(price, priceType, base, qty);
        } else if (input.checked) {
          total += computeOptionAmount(price, priceType, base, 1);
        }
      });
    });

    return total;
  }

  function getCurrentBase(addonsEl) {
    return parsePrice(addonsEl.dataset.currentBasePrice || addonsEl.dataset.basePrice);
  }

  function computeOptionAmount(price, priceType, base, qty) {
    var amount = priceType === 'percent' ? (base * price / 100) : price;
    if (amount < 0) amount = 0;
    return amount * (qty || 1);
  }

  function updateDisplayedPrice(form, addonsEl) {
    var base = getBasePrice(form, addonsEl);
    addonsEl.dataset.currentBasePrice = String(base);
    var addonTotal = getSelectedAddonTotal(addonsEl);
    var total = Math.max(0, base + addonTotal);

    var totalEl = qs('[data-mc-total-price]', addonsEl);
    if (totalEl) totalEl.textContent = formatPrice(total);

    // Update WooCommerce displayed product price where possible.
    var priceContainer = document.querySelector('.summary .price .woocommerce-Price-amount, .summary .price');
    if (priceContainer) {
      var amountEl = priceContainer.matches('.woocommerce-Price-amount') ? priceContainer : priceContainer.querySelector('.woocommerce-Price-amount');
      if (amountEl) {
        amountEl.innerHTML = '<bdi>' + formatPrice(total).replace(/(\D*)([\d.,]+)(\D*)/, function (_, pre, num, post) {
          var symbol = (window.mcAddonsFrontend && mcAddonsFrontend.currencySymbol) || '₦';
          // Keep symbol markup simple and safe.
          if (pre.indexOf(symbol) !== -1 || post.indexOf(symbol) !== -1) {
            return pre + num + post;
          }
          return pre + num + post;
        }) + '</bdi>';
        // Better: rebuild with WooCommerce-like structure
        var sym = (window.mcAddonsFrontend && mcAddonsFrontend.currencySymbol) || '₦';
        var decimals = (window.mcAddonsFrontend && typeof mcAddonsFrontend.decimals === 'number') ? mcAddonsFrontend.decimals : 2;
        var decSep = (window.mcAddonsFrontend && mcAddonsFrontend.decimalSeparator) || '.';
        var thouSep = (window.mcAddonsFrontend && mcAddonsFrontend.thousandSeparator) || ',';
        var abs = Math.abs(total).toFixed(decimals);
        var parts = abs.split('.');
        parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, thouSep);
        var num = parts.join(decSep);
        var pos = (window.mcAddonsFrontend && mcAddonsFrontend.currencyPosition) || 'left';
        var htmlNum;
        if (pos === 'right' || pos === 'right_space') {
          htmlNum = num + (pos === 'right_space' ? '&nbsp;' : '') + '<span class="woocommerce-Price-currencySymbol">' + sym + '</span>';
        } else {
          htmlNum = '<span class="woocommerce-Price-currencySymbol">' + sym + '</span>' + (pos === 'left_space' ? '&nbsp;' : '') + num;
        }
        amountEl.innerHTML = '<bdi>' + htmlNum + '</bdi>';
      }
    }
  }

  function clearErrors(addonsEl) {
    qsa('.mc-addon-group', addonsEl).forEach(function (g) {
      g.classList.remove('has-error');
      var err = g.querySelector('.mc-addon-group__error');
      if (err) err.textContent = '';
    });
  }

  function validate(addonsEl) {
    clearErrors(addonsEl);
    var valid = true;
    var firstInvalid = null;
    var groups = qsa('.mc-addon-group', addonsEl);

    groups.forEach(function (group) {
      var required = group.getAttribute('data-required') === '1';
      if (!required) return;
      var type = group.getAttribute('data-group-type');
      var ok = false;

      if (type === 'select') {
        var select = group.querySelector('select.mc-addon-input');
        ok = !!(select && select.value);
      } else if (type === 'checkbox') {
        ok = qsa('input[type="checkbox"].mc-addon-input', group).some(function (i) { return i.checked; });
      } else if (type === 'quantity') {
        ok = qsa('input[type="number"].mc-addon-input', group).some(function (i) { return parseInt(i.value || '0', 10) > 0; });
      } else {
        ok = qsa('input[type="radio"].mc-addon-input', group).some(function (i) { return i.checked; });
      }

      if (!ok) {
        valid = false;
        group.classList.add('has-error');
        var err = group.querySelector('.mc-addon-group__error');
        if (err) err.textContent = (window.mcAddonsFrontend && mcAddonsFrontend.i18n && mcAddonsFrontend.i18n.required) || 'Please select a required option.';
        if (!firstInvalid) firstInvalid = group;
      }
    });

    return { valid: valid, firstInvalid: firstInvalid };
  }

  function init() {
    var addonsEl = qs('#mc-addons');
    if (!addonsEl) return;
    var form = addonsEl.closest('form.cart');
    if (!form) return;

    updateDisplayedPrice(form, addonsEl);

    addonsEl.addEventListener('change', function (e) {
      if (e.target && e.target.classList.contains('mc-addon-input')) {
        updateDisplayedPrice(form, addonsEl);
        var group = e.target.closest('.mc-addon-group');
        if (group) {
          group.classList.remove('has-error');
          var err = group.querySelector('.mc-addon-group__error');
          if (err) err.textContent = '';
        }
      }
    });

    addonsEl.addEventListener('input', function (e) {
      if (e.target && e.target.classList.contains('mc-addon-input') && e.target.type === 'number') {
        if (e.target.value !== '' && parseInt(e.target.value, 10) < 0) e.target.value = '0';
        updateDisplayedPrice(form, addonsEl);
      }
    });

    // Variable product support
    if (window.jQuery) {
      var $form = window.jQuery(form);
      $form.on('found_variation', function (_ev, variation) {
        if (variation && variation.display_price !== undefined && variation.display_price !== null) {
          form.dataset.mcVariationPrice = String(variation.display_price);
        }
        updateDisplayedPrice(form, addonsEl);
      });
      $form.on('reset_data hide_variation', function () {
        delete form.dataset.mcVariationPrice;
        updateDisplayedPrice(form, addonsEl);
      });
    }

    form.addEventListener('submit', function (e) {
      var result = validate(addonsEl);
      if (!result.valid) {
        e.preventDefault();
        e.stopPropagation();
        if (result.firstInvalid && result.firstInvalid.scrollIntoView) {
          result.firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
      }
    }, true);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
