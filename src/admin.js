jQuery(document).ready(function ($) {
  // Cache the product type select element
  const $productTypeSelect = $('#product-type');
  const $attributesContainer = $('#dynamic-product-attributes .inside');

  // Function to update the attributes form
  function updateAttributesForm(termId) {
    if (!termId) {
      $attributesContainer.html(
        '<p>Please select a product type to see available attributes.</p>',
      );
      return;
    }

    // Show loading state
    $attributesContainer.html('<p>Loading attributes...</p>');

    // Make AJAX request to get attributes
    $.ajax({
      url: mbcProductSingle.ajaxUrl,
      type: 'POST',
      data: {
        action: 'get_product_type_attributes',
        nonce: mbcProductSingle.nonce,
        term_id: termId,
      },
      success: function (response) {
        if (response.success && response.data) {
          let html = '<div class="product-attributes-form">';

          response.data.forEach(function (attribute) {
            html += createAttributeField(attribute);
          });

          html += '</div>';
          $attributesContainer.html(html);
        } else {
          $attributesContainer.html(
            '<p>No attributes found for this product type.</p>',
          );
        }
      },
      error: function () {
        $attributesContainer.html(
          '<p>Error loading attributes. Please try again.</p>',
        );
      },
    });
  }

  // Function to create attribute field HTML
  function createAttributeField(attribute) {
    let html = '<div class="attribute-field">';
    html += `<h4>${attribute.title}</h4>`;

    if (attribute.type === 'button') {
      html += `
                <p>
                    <label>Button Text:</label>
                    <input type="text" name="product_attributes_data[rows][0][${attribute.id}][text]" class="widefat">
                </p>
                <p>
                    <label>Button URL:</label>
                    <input type="url" name="product_attributes_data[rows][0][${attribute.id}][url]" class="widefat">
                </p>
                <p>
                    <label>
                        <input type="checkbox" name="product_attributes_data[rows][0][${attribute.id}][newWindow]" value="1">
                        Open in new window
                    </label>
                </p>
            `;
    } else {
      html += `
                <p>
                    <input type="text" name="product_attributes_data[rows][0][${attribute.id}]" class="widefat">
                </p>
            `;
    }

    html += '</div>';
    return html;
  }

  // Handle product type change
  $productTypeSelect.on('change', function () {
    const termId = $(this).val();
    updateAttributesForm(termId);
  });

  // Initial load if a product type is selected
  if ($productTypeSelect.val()) {
    updateAttributesForm($productTypeSelect.val());
  }
});
