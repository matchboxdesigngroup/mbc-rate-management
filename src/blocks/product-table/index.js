import { __ } from '@wordpress/i18n';
import { useSelect } from '@wordpress/data';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import { PanelBody, SelectControl, TextControl } from '@wordpress/components';
import { store as coreStore } from '@wordpress/core-data';
import { registerBlockType } from '@wordpress/blocks';
import metadata from './block.json';

const { name } = metadata;

import './style.scss';

function decodeHTMLEntities(text) {
  const textarea = document.createElement('textarea');
  textarea.innerHTML = text;
  return textarea.value;
}

registerBlockType(name, {
  ...metadata,
  edit: function Edit({ attributes, setAttributes }) {
    const { productType, tableLayout, titleColumnLabel } = attributes;
    const blockProps = useBlockProps({
      className: `has-table-layout-${tableLayout || '1'}`,
    });

    // Get all product types (taxonomy terms)
    const productTypes = useSelect((select) => {
      return select('core').getEntityRecords('taxonomy', 'product-type', {
        per_page: -1,
        _fields: 'id,name',
      });
    }, []);

    // Get the products for the selected type
    const products = useSelect(
      (select) => {
        if (!productType) {
          return [];
        }

        const query = {
          per_page: -1,
          _embed: true,
          'product-type': productType,
          _fields: 'id,title,meta,product_attributes_data',
        };
        return select('core').getEntityRecords('postType', 'product', query);
      },
      [productType],
    );

    // Sort products by title, handling numeric prefixes
    const sortedProducts = products
      ? [...products].sort((a, b) => {
          const titleA = decodeHTMLEntities(a.title.rendered);
          const titleB = decodeHTMLEntities(b.title.rendered);

          // Extract numbers from the start of the titles
          const numA = parseInt(titleA.match(/^\d+/)?.[0] || '0');
          const numB = parseInt(titleB.match(/^\d+/)?.[0] || '0');

          // If both titles start with numbers, compare numerically
          if (!isNaN(numA) && !isNaN(numB)) {
            return numA - numB;
          }

          // Otherwise, compare alphabetically
          return titleA.localeCompare(titleB);
        })
      : [];

    // Get the selected product type data
    const selectedProductType = useSelect(
      (select) => {
        if (!productType) {
          return null;
        }
        return select('core').getEntityRecord(
          'taxonomy',
          'product-type',
          productType,
        );
      },
      [productType],
    );

    // Get all unique attributes from all products
    const allProductAttributes = useSelect(
      (select) => {
        if (!products || products.length === 0) return [];
        
        // Collect all unique attribute IDs from all products
        const allAttributeIds = new Set();
        products.forEach((product) => {
          const attributesData = product.meta?.product_attributes_data;
          if (attributesData?.rows?.[0]) {
            Object.keys(attributesData.rows[0]).forEach((attrId) => {
              allAttributeIds.add(parseInt(attrId));
            });
          }
        });
        
        // Order columns as chosen on the product type; any others follow alphabetically
        const typeOrder = (selectedProductType?.mbc_table?.columns || []).map(
          (column) => column.id,
        );
        const position = (id) => {
          const index = typeOrder.indexOf(id);
          return index === -1 ? Infinity : index;
        };

        // Get attribute details for all found attributes
        return Array.from(allAttributeIds)
          .map((attrId) =>
            select('core').getEntityRecord(
              'postType',
              'product-attribute',
              attrId,
            ),
          )
          .filter(Boolean)
          .sort(
            (a, b) =>
              position(a.id) - position(b.id) ||
              a.title.rendered.localeCompare(b.title.rendered),
          );
      },
      [products, selectedProductType],
    );

    const productTypeOptions = [
      { label: __('Select a product type...', 'mbc-product-table'), value: '' },
      ...(productTypes || []).map((type) => ({
        label: type.name,
        value: type.id.toString(),
      })),
    ];

    return (
      <>
        <InspectorControls>
          <PanelBody title={__('Product Table Settings', 'mbc-product-table')}>
            <SelectControl
              label={__('Product Type', 'mbc-product-table')}
              value={productType || ''}
              options={productTypeOptions}
              onChange={(value) => {
                setAttributes({ productType: value });
              }}
            />
            <TextControl
              label={__('Title Column Label', 'mbc-product-table')}
              value={titleColumnLabel || __('Term', 'mbc-product-table')}
              onChange={(value) => {
                setAttributes({ titleColumnLabel: value });
              }}
              help={__(
                'Enter the label for the first column of the table.',
                'mbc-product-table',
              )}
            />
            <SelectControl
              label={__('Table Layout', 'mbc-product-table')}
              value={tableLayout}
              options={[
                {
                  label: __('Layout 1', 'mbc-product-table'),
                  value: '1',
                },
                {
                  label: __('Layout 2', 'mbc-product-table'),
                  value: '2',
                },
              ]}
              onChange={(value) => {
                setAttributes({ tableLayout: value });
              }}
            />
          </PanelBody>
        </InspectorControls>
        <div {...blockProps}>
          {!productType ? (
            <div className="product-table-placeholder">
              <p>
                {__(
                  'Please select a product type in the block settings.',
                  'mbc-product-table',
                )}
              </p>
            </div>
          ) : !products ? (
            <div className="product-table-placeholder">
              <p>{__('Loading products...', 'mbc-product-table')}</p>
            </div>
          ) : sortedProducts.length === 0 ? (
            <div className="product-table-placeholder">
              <p>
                {__('No products found for this type.', 'mbc-product-table')}
              </p>
            </div>
          ) : !allProductAttributes || allProductAttributes.length === 0 ? (
            <div className="product-table-placeholder">
              <p>
                {__(
                  'No product attributes found. Please add attributes to your products.',
                  'mbc-product-table',
                )}
              </p>
            </div>
          ) : (
            <div className="product-table-wrapper">
              <table className="product-table">
                <thead>
                  <tr className="table-row-labels">
                    <th>
                      {titleColumnLabel || __('Term', 'mbc-product-table')}
                    </th>
                    {allProductAttributes.map((attr) => (
                      <th key={attr.id}>
                        {attr.acf?.data_type !== 'button' && (
                          <>
                            {attr.title.rendered}
                            {attr.acf?.footnote_markers && (
                              <sup>{attr.acf.footnote_markers}</sup>
                            )}
                          </>
                        )}
                      </th>
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {sortedProducts.map((product) => (
                    <tr key={product.id}>
                      <td>{decodeHTMLEntities(product.title.rendered)}</td>
                      {allProductAttributes.map((attr) => (
                        <td key={attr.id}>
                          {(() => {
                            const attributesData =
                              product.meta?.product_attributes_data;
                            if (!attributesData?.rows?.[0]) return '';

                            const value = attributesData.rows[0][attr.id];
                            if (attr.acf?.data_type === 'button') {
                              return value ? (
                                <a
                                  href={value.url}
                                  className="product-table-button wp-element-button btn-primary"
                                  target={
                                    value.newWindow ? '_blank' : undefined
                                  }
                                  rel={
                                    value.newWindow
                                      ? 'noopener noreferrer'
                                      : undefined
                                  }
                                >
                                  {value.text ||
                                    __('Learn More', 'mbc-product-table')}
                                </a>
                              ) : (
                                ''
                              );
                            }
                            return value || '';
                          })()}
                        </td>
                      ))}
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </div>
      </>
    );
  },
});
