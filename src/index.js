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

    // Get the attributes for the selected product type
    const productAttributes = useSelect(
      (select) => {
        if (!selectedProductType?.acf?.choose_attributes) return [];
        return selectedProductType.acf.choose_attributes
          .map((attrId) =>
            select('core').getEntityRecord(
              'postType',
              'product-attribute',
              attrId,
            ),
          )
          .filter(Boolean);
      },
      [selectedProductType],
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
          ) : !productAttributes || productAttributes.length === 0 ? (
            <div className="product-table-placeholder">
              <p>
                {__(
                  'No attributes selected for  this product type. Please select attributes in the product type settings.',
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
                    {productAttributes.map((attr) => (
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
                  {sortedProducts.map((product) => {
                    const productData =
                      product.meta?.product_attributes_data || {};
                    const rows = productData.rows || [];
                    const rowCount = rows.length;

                    // If no rows, create a single empty row
                    if (rowCount === 0) {
                      return (
                        <tr key={product.id}>
                          <td className={'product-table-title-cell'}>
                            {decodeHTMLEntities(product.title.rendered)}
                          </td>
                          {productAttributes.map((attr) => (
                            <td key={attr.id}></td>
                          ))}
                        </tr>
                      );
                    }

                    return rows.map((rowData, rowIndex) => {
                      return (
                        <tr key={`${product.id}-${rowIndex}`}>
                          {rowIndex === 0 ? (
                            <td
                              rowSpan={rowCount}
                              className={'product-table-title-cell'}
                            >
                              {tableLayout === '2' && rowData
                                ? (() => {
                                    const firstButtonAttr =
                                      productAttributes.find(
                                        (attr) =>
                                          attr.acf?.data_type === 'button',
                                      );
                                    const buttonData = firstButtonAttr
                                      ? rowData[firstButtonAttr.id]
                                      : null;
                                    if (
                                      buttonData &&
                                      typeof buttonData === 'object' &&
                                      buttonData.url
                                    ) {
                                      return (
                                        <div
                                          className={
                                            'wp-block-button is-style-btn-tertiary'
                                          }
                                        >
                                          <a
                                            href={buttonData.url}
                                            target={
                                              buttonData.newWindow
                                                ? '_blank'
                                                : undefined
                                            }
                                            className="product-table-title-link wp-element-button has-mbc-red-color"
                                          >
                                            {decodeHTMLEntities(
                                              product.title.rendered,
                                            )}
                                          </a>
                                        </div>
                                      );
                                    }
                                    return decodeHTMLEntities(
                                      product.title.rendered,
                                    );
                                  })()
                                : decodeHTMLEntities(product.title.rendered)}
                            </td>
                          ) : null}
                          {productAttributes.map((attr) => {
                            const cellValue = rowData[attr.id] || '';
                            const dataType = attr.acf?.data_type || 'text';

                            return (
                              <td key={attr.id}>
                                {dataType === 'button' &&
                                typeof cellValue === 'object' ? (
                                  <a
                                    href={cellValue.url || '#'}
                                    target={
                                      cellValue.newWindow ? '_blank' : undefined
                                    }
                                    className="product-table-button wp-element-button btn-primary"
                                  >
                                    {cellValue.text || ''}
                                  </a>
                                ) : (
                                  cellValue
                                )}
                              </td>
                            );
                          })}
                        </tr>
                      );
                    });
                  })}
                </tbody>
              </table>
            </div>
          )}
        </div>
      </>
    );
  },
  save: ({ attributes }) => {
    const blockProps = useBlockProps.save({
      className: `has-table-layout-${attributes.tableLayout || '1'}`,
    });
    return (
      <div {...blockProps}>
        <div className="product-table-wrapper">
          <table className="product-table">
            <thead>
              <tr className="table-row-labels">
                <th>
                  {attributes.titleColumnLabel ||
                    __('Term', 'mbc-product-table')}
                </th>
              </tr>
            </thead>
          </table>
        </div>
      </div>
    );
  },
});
