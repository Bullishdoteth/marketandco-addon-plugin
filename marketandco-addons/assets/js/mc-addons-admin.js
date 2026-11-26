(function ($) {
  'use strict';

  function nextIndex($items) {
    var max = -1;
    $items.each(function () {
      var idx = parseInt($(this).attr('data-group-index') || $(this).attr('data-option-index'), 10);
      if (!isNaN(idx) && idx > max) max = idx;
    });
    return max + 1;
  }

  function uid(prefix) {
    return prefix + '_' + Math.random().toString(36).slice(2, 10);
  }

  function replaceTemplate(html, replacements) {
    var out = html;
    Object.keys(replacements).forEach(function (key) {
      out = out.split(key).join(replacements[key]);
    });
    return out;
  }

  function refreshEmptyState() {
    var hasGroups = $('#mc-addons-groups .mc-addon-group').length > 0;
    $('.mc-addons-empty').toggle(!hasGroups);
  }

  function renumberGroups() {
    $('#mc-addons-groups .mc-addon-group').each(function (groupIndex) {
      var $group = $(this);
      $group.attr('data-group-index', groupIndex);
      $group.find('[name]').each(function () {
        var name = $(this).attr('name');
        if (!name) return;
        name = name.replace(/_mc_product_addons\[[^\]]+\]/, '_mc_product_addons[' + groupIndex + ']');
        $(this).attr('name', name);
      });

      $group.find('.mc-addon-option').each(function (optionIndex) {
        var $opt = $(this);
        $opt.attr('data-option-index', optionIndex);
        $opt.find('[name]').each(function () {
          var name = $(this).attr('name');
          if (!name) return;
          name = name.replace(/\[options\]\[[^\]]+\]/, '[options][' + optionIndex + ']');
          $(this).attr('name', name);
        });
      });
    });
  }

  function initSortable() {
    var $groups = $('#mc-addons-groups');
    if ($groups.data('ui-sortable')) {
      $groups.sortable('refresh');
      return;
    }
    $groups.sortable({
      handle: '.mc-addon-group__toggle',
      items: '> .mc-addon-group',
      placeholder: 'mc-addon-group-placeholder',
      update: function () {
        renumberGroups();
      }
    });
  }

  function ensureIds($scope) {
    $scope.find('.mc-group-id').each(function () {
      if (!$(this).val()) $(this).val(uid('group'));
    });
    $scope.find('.mc-option-id').each(function () {
      if (!$(this).val()) $(this).val(uid('opt'));
    });
  }

  $(function () {
    var $groups = $('#mc-addons-groups');
    if (!$groups.length) return;

    initSortable();
    ensureIds($groups);
    refreshEmptyState();

    $(document).on('click', '.mc-addons-add-group', function (e) {
      e.preventDefault();
      var template = $('#tmpl-mc-addon-group').html();
      var index = nextIndex($groups.children('.mc-addon-group'));
      var html = replaceTemplate(template, {
        '__GROUP_INDEX__': String(index),
        '__OPTION_INDEX__': '0'
      });
      var $group = $(html);
      ensureIds($group);
      $groups.append($group);
      refreshEmptyState();
      initSortable();
      renumberGroups();
    });

    $(document).on('click', '.mc-addon-remove-group', function (e) {
      e.preventDefault();
      if (!window.confirm((window.mcAddonsAdmin && mcAddonsAdmin.i18n.confirmRemoveGroup) || 'Remove this group?')) return;
      $(this).closest('.mc-addon-group').remove();
      renumberGroups();
      refreshEmptyState();
    });

    $(document).on('click', '.mc-addon-duplicate-group', function (e) {
      e.preventDefault();
      var $group = $(this).closest('.mc-addon-group');
      var $clone = $group.clone();

      $clone.find('.mc-group-id').val(uid('group'));
      $clone.find('.mc-option-id').each(function () {
        $(this).val(uid('opt'));
      });

      // Clone current input values (jQuery clone copies attributes, not always current values)
      $group.find('input, select, textarea').each(function (i) {
        var $src = $(this);
        var $dst = $clone.find('input, select, textarea').eq(i);
        if (!$dst.length) return;
        if ($src.is(':checkbox')) {
          $dst.prop('checked', $src.prop('checked'));
        } else {
          $dst.val($src.val());
        }
      });

      $group.after($clone);
      renumberGroups();
      refreshEmptyState();
      initSortable();
    });

    $(document).on('click', '.mc-add-option', function (e) {
      e.preventDefault();
      var $group = $(this).closest('.mc-addon-group');
      var groupIndex = $group.attr('data-group-index');
      var $list = $group.find('.mc-addon-options__list');
      var optionIndex = nextIndex($list.children('.mc-addon-option'));
      var template = $('#tmpl-mc-addon-option').html();
      var html = replaceTemplate(template, {
        '__GROUP_INDEX__': String(groupIndex),
        '__OPTION_INDEX__': String(optionIndex)
      });
      var $opt = $(html);
      ensureIds($opt);
      $list.append($opt);
      renumberGroups();
    });

    $(document).on('click', '.mc-remove-option', function (e) {
      e.preventDefault();
      var $group = $(this).closest('.mc-addon-group');
      var $options = $group.find('.mc-addon-option');
      if ($options.length <= 1) {
        $(this).closest('.mc-addon-option').find('input[type="text"], input[type="number"]').val('');
        $(this).closest('.mc-addon-option').find('input[type="number"]').val('0');
        return;
      }
      if (!window.confirm((window.mcAddonsAdmin && mcAddonsAdmin.i18n.confirmRemoveOption) || 'Remove this option?')) return;
      $(this).closest('.mc-addon-option').remove();
      renumberGroups();
    });

    $(document).on('input change', '.mc-group-label', function () {
      var val = $(this).val() || 'New Group';
      $(this).closest('.mc-addon-group').find('.mc-addon-group__title').text(val);
    });

    $(document).on('click', '.mc-addon-group__toggle', function (e) {
      e.preventDefault();
      var $group = $(this).closest('.mc-addon-group');
      var expanded = $(this).attr('aria-expanded') === 'true';
      $(this).attr('aria-expanded', expanded ? 'false' : 'true');
      $group.toggleClass('is-collapsed', expanded);
    });
  });
})(jQuery);
