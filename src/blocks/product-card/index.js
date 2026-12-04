import { __ } from '@wordpress/i18n';
import { useSelect } from '@wordpress/data';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import {
  ComboboxControl,
  Disabled,
  PanelBody,
  Placeholder,
  SelectControl,
  ToggleControl,
} from '@wordpress/components';
import { store as coreStore } from '@wordpress/core-data';
import { decodeEntities } from '@wordpress/html-entities';
import { registerBlockType } from '@wordpress/blocks';
import ServerSideRender from '@wordpress/server-side-render';
import metadata from './block.json';

import './style.scss';

const { name } = metadata;

/**
 * Plain text for a product title: line breaks become spaces, tags go.
 *
 * @param {Object} product Product record.
 * @return {string} Title.
 */
const productLabel = (product) => {
  const raw = product?.title?.rendered || '';
  const text = decodeEntities(
    raw.replace(/<br\s*\/?>/gi, ' ').replace(/<[^>]*>/g, ''),
  )
    .replace(/\s+/g, ' ')
    .trim();

  return text || `#${product.id}`;
};

function ProductPicker({ productId, onChange, products }) {
  const options = (products || []).map((product) => ({
    label:
      product.status === 'publish'
        ? productLabel(product)
        : `${productLabel(product)} (${product.status})`,
    value: String(product.id),
  }));

  return (
    <ComboboxControl
      __nextHasNoMarginBottom
      __next40pxDefaultSize
      label={__('Product', 'mbc-rate-management')}
      value={productId ? String(productId) : null}
      options={options}
      onChange={(value) => onChange(value ? parseInt(value, 10) : 0)}
      help={
        products
          ? __('Type to search products.', 'mbc-rate-management')
          : __('Loading products…', 'mbc-rate-management')
      }
    />
  );
}

registerBlockType(name, {
  ...metadata,
  edit: function Edit({ attributes, setAttributes }) {
    const { productId, cardStyle, showTitle, headingLevel } = attributes;
    const blockProps = useBlockProps();

    const products = useSelect(
      (select) =>
        select(coreStore).getEntityRecords('postType', 'product', {
          per_page: -1,
          status: ['publish', 'draft', 'pending', 'private', 'future'],
          orderby: 'title',
          order: 'asc',
          _fields: 'id,title,status',
        }),
      [],
    );

    const setProduct = (value) => setAttributes({ productId: value });

    return (
      <>
        <InspectorControls>
          <PanelBody title={__('Product Card Settings', 'mbc-rate-management')}>
            <ProductPicker
              productId={productId}
              onChange={setProduct}
              products={products}
            />
            <SelectControl
              __nextHasNoMarginBottom
              __next40pxDefaultSize
              label={__('Style', 'mbc-rate-management')}
              value={cardStyle}
              options={[
                {
                  label: __('Standard (bordered card)', 'mbc-rate-management'),
                  value: 'standard',
                },
                {
                  label: __('Minimal (rules and text link)', 'mbc-rate-management'),
                  value: 'minimal',
                },
              ]}
              onChange={(value) => setAttributes({ cardStyle: value })}
            />
            <ToggleControl
              __nextHasNoMarginBottom
              label={__('Show product name', 'mbc-rate-management')}
              checked={showTitle}
              onChange={(value) => setAttributes({ showTitle: value })}
              help={__(
                'Turn off when the product is already named above the card, for example in an accordion heading.',
                'mbc-rate-management',
              )}
            />
            {showTitle && (
              <SelectControl
                __nextHasNoMarginBottom
                __next40pxDefaultSize
                label={__('Heading Level', 'mbc-rate-management')}
                value={String(headingLevel || 3)}
                options={[2, 3, 4, 5, 6].map((level) => ({
                  label: `H${level}`,
                  value: String(level),
                }))}
                onChange={(value) =>
                  setAttributes({ headingLevel: parseInt(value, 10) })
                }
                help={__(
                  'Use one level below the heading above this block.',
                  'mbc-rate-management',
                )}
              />
            )}
          </PanelBody>
        </InspectorControls>
        <div {...blockProps}>
          {productId ? (
            <Disabled>
              <ServerSideRender
                block={name}
                attributes={{ productId, cardStyle, showTitle, headingLevel }}
              />
            </Disabled>
          ) : (
            <Placeholder
              icon="id-alt"
              label={__('Product Card', 'mbc-rate-management')}
              instructions={__(
                'Choose the product to show.',
                'mbc-rate-management',
              )}
            >
              <div style={{ width: '100%', maxWidth: '24rem' }}>
                <ProductPicker
                  productId={productId}
                  onChange={setProduct}
                  products={products}
                />
              </div>
            </Placeholder>
          )}
        </div>
      </>
    );
  },
});
