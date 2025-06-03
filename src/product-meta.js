jQuery(document).ready(function ($) {
  var $container = $('.mbc-attributes-rows');
  var rowTemplate = $container.find('.mbc-attribute-row').first().clone();
  var rowCount = $container.find('.mbc-attribute-row').length;
  var $addRowButton = $(
    '<button type="button" class="button button-primary add-row">Add Another Row</button>',
  );
  $container.after($addRowButton);

  // Handle repeater toggle
  $('input[name="enable_repeater"]')
    .on('change', function () {
      if ($(this).is(':checked')) {
        $addRowButton.show();
      } else {
        $addRowButton.hide();
        // Remove all rows except the first one
        $container.find('.mbc-attribute-row:not(:first)').remove();
      }
    })
    .trigger('change');

  // Add new row
  $addRowButton.on('click', function () {
    var $newRow = rowTemplate.clone();
    var newIndex = rowCount++;

    // Update row header
    $newRow
      .find('.mbc-row-header')
      .html(
        '<h4>Row ' +
          (newIndex + 1) +
          '</h4>' +
          '<button type="button" class="button remove-row">Remove Row</button>',
      );

    // Update input names
    $newRow.find('input').each(function () {
      var name = $(this).attr('name');
      if (name) {
        // Handle button type fields
        if (
          name.includes('[text]') ||
          name.includes('[url]') ||
          name.includes('[newWindow]')
        ) {
          $(this).attr('name', name.replace(/\[\d+\]/, '[' + newIndex + ']'));
        } else {
          // Handle regular fields
          $(this).attr('name', name.replace(/\[\d+\]/, '[' + newIndex + ']'));
        }
      }
    });

    // Clear values
    $newRow.find('input').val('');
    $newRow.find('input[type="checkbox"]').prop('checked', false);

    $container.append($newRow);
  });

  // Remove row
  $container.on('click', '.remove-row', function () {
    $(this).closest('.mbc-attribute-row').remove();
  });
});
