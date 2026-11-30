(function ($) {
  'use strict';

  $(function () {
    $('.taxonomies-template-form').each(function () {
      const $form = $(this);
      const $limit = $form.find('.taxonomies-template-term-limit');
      const $include = $form.find('.taxonomies-template-include-checkbox');
      const existing = $form.attr('data-existing') === '1';

      function update() {
        const include = existing || $include.prop('checked');
        const value = String($limit.val());
        const count = Number(value);
        const valid = /^[0-9]+$/.test(value) && Number.isInteger(count) && count >= 1 && count <= Number($limit.attr('max'));
        const $submit = $form.find('.taxonomies-template-submit');
        $form.find('.taxonomies-template-term-options').prop('hidden', !include);
        $limit.prop('disabled', !include).prop('required', include);
        $submit.prop('disabled', include && !valid);
        if (!include) {
          $submit.text(taxonomiesTemplateImport.createOnly);
          return;
        }
        if (!valid) {
          return;
        }
        const label = existing
          ? (count === 1 ? taxonomiesTemplateImport.importTerm : taxonomiesTemplateImport.importTerms)
          : (count === 1 ? taxonomiesTemplateImport.createTerm : taxonomiesTemplateImport.createTerms);
        $submit.text(label.replace('%1$s', $form.attr('data-label')).replace('%2$d', count).replace('%d', count));
        $form.find('.taxonomies-template-sample li').each(function () {
          $(this).prop('hidden', Number($(this).attr('data-position')) > count);
        });
        $form.find('.taxonomies-template-preview-count').text(taxonomiesTemplateImport.preview.replace('%1$d', Math.min(10, count)).replace('%2$d', count));
      }

      $limit.on('input change', update);
      $include.on('change', update);
      update();
    });

    $('.taxonomies-template-import').each(function () {
      const $panel = $(this);
      const $button = $panel.find('.taxonomies-template-resume');
      let running = false;

      function pause(message) {
        running = false;
        $panel.removeClass('is-importing').addClass('has-import-error');
        $panel.find('.taxonomies-template-import-state').text(taxonomiesTemplateImport.paused);
        $panel.find('.taxonomies-template-import-message').text(message);
        $button.prop('disabled', false).prop('hidden', false);
      }

      function batch() {
        $.ajax({
          url: taxonomiesTemplateImport.ajaxUrl,
          method: 'POST',
          timeout: 30000,
          data: {
            action: 'taxopress_import_taxonomy_template_terms',
            nonce: taxonomiesTemplateImport.nonce,
            taxonomy: $panel.attr('data-taxonomy'),
          },
        }).done(function (response) {
          if (!response.success) {
            if (response.data && response.data.code === 'import_busy') {
              window.setTimeout(batch, 1000);
              return;
            }
            pause(response.data && response.data.message ? response.data.message : taxonomiesTemplateImport.error);
            return;
          }
          const progress = response.data;
          $panel.find('progress').val(progress.processed).attr('max', progress.total);
          $panel.find('.taxonomies-template-import-message').text(progress.message);
          if (progress.error) {
            pause(progress.error);
          } else if (progress.complete) {
            running = false;
            $panel.removeClass('is-importing').addClass('is-import-complete');
            $panel.find('.taxonomies-template-import-state').text(taxonomiesTemplateImport.complete);
            $button.prop('hidden', true);
            $panel.find('.taxonomies-template-view-result').prop('hidden', false);
            $panel.find('.taxonomies-template-import-again').prop('hidden', false);
          } else {
            window.setTimeout(batch, 100);
          }
        }).fail(function (xhr) {
          const response = xhr.responseJSON;
          if (response && response.data && response.data.code === 'import_busy') {
            window.setTimeout(batch, 1000);
            return;
          }
          pause(response && response.data && response.data.message ? response.data.message : taxonomiesTemplateImport.error);
        });
      }

      function resume() {
        if (running) {
          return;
        }
        running = true;
        $panel.removeClass('has-import-error is-import-complete').addClass('is-importing');
        $panel.find('.taxonomies-template-import-state').text(taxonomiesTemplateImport.running);
        $panel.find('.taxonomies-template-import-message').text(taxonomiesTemplateImport.running);
        $button.prop('disabled', true).prop('hidden', true);
        $panel.find('.taxonomies-template-view-result').prop('hidden', true);
        $panel.find('.taxonomies-template-import-again').prop('hidden', true);
        batch();
      }

      $button.on('click', resume);
      if ($panel.attr('data-auto-start') === '1') {
        resume();
      }
    });
  });
})(jQuery);
