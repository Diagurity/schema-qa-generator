(function ($) {
  'use strict';

  $(function () {
    var $wrap = $('.sqg-wrap');
    if (!$wrap.length) return;

    var $list  = $wrap.find('[data-sqg-list]');
    var $count = $wrap.find('[data-sqg-count]');
    var tpl     = (window.SQG && SQG.tpl)      ? String(SQG.tpl) : '';
    var maxRows = (window.SQG && SQG.max_rows) ? parseInt(SQG.max_rows, 10) : 50;
    // 文言は PHP から（英語・日本語の訳は languages/ の .po）
    var countText = (window.SQG && SQG.count) ? String(SQG.count) : '%1$s / %2$s';
    var maxText   = (window.SQG && SQG.max_msg) ? String(SQG.max_msg) : 'Max %s';

    function reindex() {
      $list.find('[data-sqg-row]').each(function (i) {
        $(this).find('[name]').each(function () {
          var name = $(this).attr('name');
          if (!name) return;
          $(this).attr('name', name.replace(/sqg_faqs\[[^\]]+\]/, 'sqg_faqs[' + i + ']'));
        });
        $(this).find('.sqg-row-no').text('Q&A ' + (i + 1));
      });
      var n = $list.find('[data-sqg-row]').length;
      $count.text(countText.replace('%1$s', n).replace('%2$s', maxRows));
    }

    $wrap.on('click', '[data-sqg-add]', function (e) {
      e.preventDefault();
      var current = $list.find('[data-sqg-row]').length;
      if (current >= maxRows) {
        alert(maxText.replace('%s', maxRows));
        return;
      }
      if (!tpl) {
        console.warn('[SQG] Could not load the row template.');
        return;
      }
      var html = tpl.replace(/__INDEX__/g, current);
      $list.append(html);
      reindex();
    });

    // ページごとのスイッチ: オンで入力欄を開き、オフで隠す。
    // 隠した入力欄も送信されるので、オフで保存しても入力した Q&A は消えない。
    var keptText = (window.SQG && SQG.kept) ? String(SQG.kept) : '%s';
    function filledRows() {
      return $list.find('[data-sqg-row]').filter(function () {
        return $(this).find('input,textarea').filter(function () { return $.trim($(this).val()) !== ''; }).length > 0;
      }).length;
    }
    $wrap.on('change', '[data-sqg-toggle]', function () {
      var on = this.checked;
      $wrap.find('[data-sqg-body]').prop('hidden', !on);
      $wrap.find('[data-sqg-off]').prop('hidden', on);
      if (!on) {
        var n = filledRows();
        $wrap.find('[data-sqg-kept]').text(keptText.replace('%s', n)).prop('hidden', n === 0);
      }
    });

    $wrap.on('click', '[data-sqg-del]', function (e) {
      e.preventDefault();
      if ($list.find('[data-sqg-row]').length <= 1) {
        // 最後の1行は中身を空にするだけ
        $(this).closest('[data-sqg-row]').find('input,textarea').val('');
        reindex();
        return;
      }
      $(this).closest('[data-sqg-row]').remove();
      reindex();
    });

    reindex();
  });
})(jQuery);
