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

  function woocommercePriceHTML(amount) {
    var cfg = window.mcAddonsFrontend || {};
    var decimals = typeof cfg.decimals === 'number' ? cfg.decimals : 2;
    var decSep = cfg.decimalSeparator || '.';
    var thouSep = cfg.thousandSeparator || ',';
    var symbol = cfg.currencySymbol || '₦';
    var position = cfg.currencyPosition || 'left';

    var abs = Math.abs(amount).toFixed(decimals);
    var parts = abs.split('.');
    parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, thouSep);
    var num = parts.join(decSep);

    if (position === 'right' || position === 'right_space') {
      return num + (position === 'right_space' ? '&nbsp;' : '') + '<span class="woocommerce-Price-currencySymbol">' + symbol + '</span>';
    }
    return '<span class="woocommerce-Price-currencySymbol">' + symbol + '</span>' + (position === 'left_space' ? '&nbsp;' : '') + num;
  }

  var originalPriceHTML = null;

  function getSummaryPriceAmountEl() {
    var container = qs('.summary .price');
    if (!container) return null;
    return container.matches('.woocommerce-Price-amount') ? container : container.querySelector('.woocommerce-Price-amount');
  }

  function captureOriginalPrice() {
    var el = getSummaryPriceAmountEl();
    originalPriceHTML = el ? el.innerHTML : null;
  }

  function setSummaryPrice(amount) {
    var el = getSummaryPriceAmountEl();
    if (el) el.innerHTML = '<bdi>' + woocommercePriceHTML(amount) + '</bdi>';
  }

  function restoreSummaryPrice() {
    var el = getSummaryPriceAmountEl();
    if (el && originalPriceHTML !== null) el.innerHTML = originalPriceHTML;
  }

  function getBasePrice(form, addonsEl) {
    var vInput = form ? form.querySelector('input.variation_id') : null;
    var variationId = vInput ? parseInt(vInput.value || '0', 10) : 0;
    if (variationId > 0 && form && form.dataset.mcVariationPrice) {
      return parsePrice(form.dataset.mcVariationPrice);
    }
    return parsePrice(addonsEl.dataset.basePrice);
  }

  function hasKnownBasePrice(form, addonsEl) {
    var type = addonsEl.dataset.productType || 'simple';
    if (type !== 'variable') return true;
    return !!(form && form.dataset.mcVariationPrice);
  }

  function hasSelectedAddon(addonsEl) {
    var groups = qsa('.mc-addon-group', addonsEl);

    for (var g = 0; g < groups.length; g += 1) {
      var group = groups[g];
      var type = group.getAttribute('data-group-type');

      if (type === 'select') {
        var select = group.querySelector('select.mc-addon-input');
        if (select && select.value) return true;
      } else if (type === 'quantity') {
        var numbers = qsa('input[type="number"].mc-addon-input', group);
        for (var n = 0; n < numbers.length; n += 1) {
          if (parseInt(numbers[n].value || '0', 10) > 0) return true;
        }
      } else {
        var inputs = qsa('.mc-addon-input', group);
        for (var i = 0; i < inputs.length; i += 1) {
          if (inputs[i].checked) return true;
        }
      }
    }

    return false;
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

    var totalWrap = qs('.mc-addons__total', addonsEl);
    var totalEl = qs('[data-mc-total-price]', addonsEl);
    var showTotal = hasSelectedAddon(addonsEl) && hasKnownBasePrice(form, addonsEl);

    if (!showTotal) {
      if (totalWrap) totalWrap.hidden = true;

      // Keep the main product price in sync without exposing a premature total.
      if (form && form.dataset.mcVariationPrice) {
        setSummaryPrice(base);
      } else {
        restoreSummaryPrice();
      }
      return;
    }

    var addonTotal = getSelectedAddonTotal(addonsEl);
    var total = Math.max(0, base + addonTotal);

    if (totalWrap) totalWrap.hidden = false;
    if (totalEl) totalEl.textContent = formatPrice(total);
    setSummaryPrice(total);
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

  function getRadioInput(e) {
    var el = e.target;
    if (!el || !el.closest) return null;
    return el.closest('input.mc-addon-input[type="radio"]');
  }

  function resolveRadioInput(e) {
    var direct = getRadioInput(e);
    if (direct) return direct;
    var el = e.target;
    if (!el || !el.closest) return null;
    var label = el.closest('label.mc-addon-option__label');
    if (label) {
      var input = label.querySelector('input.mc-addon-input[type="radio"]');
      if (input) return input;
    }
    var option = el.closest('.mc-addon-option--radio');
    if (option) {
      return option.querySelector('input.mc-addon-input[type="radio"]');
    }
    return null;
  }

  function init() {
    var addonsEl = qs('#mc-addons');
    if (!addonsEl) return;
    var form = addonsEl.closest('form.cart');
    if (!form) return;

    captureOriginalPrice();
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

    // Click-to-toggle behaviour for radios: clicking a selected option clears it.
    function clearGroupRadioStates(radio) {
      var group = radio.closest('.mc-addon-group');
      if (!group) return;
      qsa('input[type="radio"].mc-addon-input', group).forEach(function (r) {
        if (r !== radio) r.__mcWasChecked = false;
      });
    }

    function rememberRadioState(e) {
      var radio = resolveRadioInput(e);
      if (!radio || radio.disabled || radio.type !== 'radio') return;
      radio.__mcWasChecked = radio.checked === true;
    }

    addonsEl.addEventListener('pointerdown', rememberRadioState, true);
    addonsEl.addEventListener('mousedown', rememberRadioState, true);
    addonsEl.addEventListener('keydown', function (e) {
      if (e.key === ' ' || e.key === 'Spacebar') rememberRadioState(e);
    }, true);

    addonsEl.addEventListener('click', function (e) {
      var radio = resolveRadioInput(e);
      if (!radio || radio.disabled || radio.type !== 'radio') return;

      var target = e.target;
      var inLabel = !!(target && target.closest && target.closest('label.mc-addon-option__label'));
      var isInput = !!(target && target.matches && target.matches('input.mc-addon-input[type="radio"]'));

      if (radio.__mcIgnoreNextLabelClick) {
        radio.__mcIgnoreNextLabelClick = false;
        e.preventDefault();
        e.stopPropagation();
        if (e.stopImmediatePropagation) e.stopImmediatePropagation();
        if (radio.checked) radio.checked = false;
        return;
      }

      var now = Date.now();
      if (radio.__mcLastHandledTs && (now - radio.__mcLastHandledTs) < 150) {
        return;
      }
      radio.__mcLastHandledTs = now;

      var wasChecked = radio.__mcWasChecked === true;

      if (wasChecked) {
        e.preventDefault();
        e.stopPropagation();
        if (e.stopImmediatePropagation) e.stopImmediatePropagation();
        radio.checked = false;
        radio.__mcWasChecked = false;
        radio.__mcIgnoreNextLabelClick = true; // swallow paired label-activation click
        clearGroupRadioStates(radio);
        radio.dispatchEvent(new Event('change', { bubbles: true }));
        setTimeout(function () {
          if (radio.__mcIgnoreNextLabelClick) radio.__mcIgnoreNextLabelClick = false;
          if (radio.checked) {
            radio.checked = false;
            radio.__mcWasChecked = false;
            radio.dispatchEvent(new Event('change', { bubbles: true }));
          }
        }, 0);
        return;
      }

      clearGroupRadioStates(radio);
      radio.__mcWasChecked = true;

      // Clicks on the option description/row (outside the label) won't natively select the radio.
      if (!isInput && !inLabel) {
        e.preventDefault();
        radio.checked = true;
        radio.dispatchEvent(new Event('change', { bubbles: true }));
      }
    }, true);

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
