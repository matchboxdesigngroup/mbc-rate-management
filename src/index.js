import { __ } from '@wordpress/i18n';
import { useSelect } from '@wordpress/data';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import { PanelBody, SelectControl } from '@wordpress/components';
import { store as coreStore } from '@wordpress/core-data';
import { registerBlockType } from '@wordpress/blocks';
import metadata from './block.json';

const { name } = metadata;

import './style.scss';

registerBlockType(name, {
  ...metadata,
  edit: function Edit({ attributes, setAttributes }) {
    const { productType } = attributes;
    const blockProps = useBlockProps();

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

    // Get the selected product type data
    const selectedProductType = useSelect(
      (select) => {
        if (!productType) return null;
        const type = select('core').getEntityRecord(
          'taxonomy',
          'product-type',
          productType,
        );
        return type;
      },
      [productType],
    );

    // Get the attributes for the selected product type
    const productAttributes = useSelect(
      (select) => {
        if (!selectedProductType?.acf?.choose_attributes) return [];
        const attrs = selectedProductType.acf.choose_attributes
          .map((attrId) =>
            select('core').getEntityRecord(
              'postType',
              'product-attribute',
              attrId,
            ),
          )
          .filter(Boolean);
        return attrs;
      },
      [selectedProductType],
    );

    // Get the products for the selected type
    const products = useSelect(
      (select) => {
        if (!productType) return [];
        const prods = select('core').getEntityRecords('postType', 'product', {
          per_page: -1,
          _embed: true,
          'product-type': productType,
          _fields: 'id,title,meta,product_attributes_data',
        });
        return prods;
      },
      [productType],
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
              value={productType}
              options={productTypeOptions}
              onChange={(value) => {
                setAttributes({ productType: value });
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
          ) : products.length === 0 ? (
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
                    <th>{__('Term', 'mbc-product-table')}</th>
                    {productAttributes.map((attr) => (
                      <th key={attr.id}>
                        {attr.title.rendered}
                        {attr.acf?.footnote_markers && (
                          <sup>{attr.acf.footnote_markers}</sup>
                        )}
                      </th>
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {products.map((product) => {
                    const productData =
                      product.meta?.product_attributes_data || {};
                    const rowData = productData.rows?.[0] || {};

                    return (
                      <tr key={product.id}>
                        <td>{product.title.rendered}</td>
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
                  })}
                </tbody>
              </table>
            </div>
          )}
        </div>
      </>
    );
  },
  save: () => null, // Dynamic block, render on server
});
