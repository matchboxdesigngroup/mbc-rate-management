import { __ } from '@wordpress/i18n';
import { useEffect } from '@wordpress/element';
import { useSelect } from '@wordpress/data';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import {
  CheckboxControl,
  Disabled,
  PanelBody,
  Spinner,
  TextControl,
} from '@wordpress/components';
import { store as coreStore } from '@wordpress/core-data';
import { decodeEntities } from '@wordpress/html-entities';
import { registerBlockType } from '@wordpress/blocks';
import ServerSideRender from '@wordpress/server-side-render';
import metadata from './block.json';

const { name } = metadata;

// Matches MBC_RATES_SLIDER_TYPE in render.php.
const PRODUCT_TYPE_SLUG = 'personal-cds';

import './style.scss';

/**
 * Sort by the first number in the title, like the Product Table.
 *
 * @param {Object} a Product.
 * @param {Object} b Product.
 * @return {number} Sort order.
 */
const compareProducts = (a, b) => {
  const numA = parseInt((a.title.match(/\d+/) || ['0'])[0], 10);
  const numB = parseInt((b.title.match(/\d+/) || ['0'])[0], 10);
  return numA - numB || a.title.localeCompare(b.title);
};

registerBlockType(name, {
  ...metadata,
  edit: function Edit({ attributes, setAttributes }) {
    const { products, note, selectedItems } = attributes;
    const blockProps = useBlockProps();

    // Personal CDs, as { id, title, raw } sorted like the Product Table.
    const cds = useSelect((select) => {
      const { getEntityRecords } = select(coreStore);
      const [type] =
        getEntityRecords('taxonomy', 'product-type', {
          slug: PRODUCT_TYPE_SLUG,
          _fields: 'id',
        }) || [];
      if (!type) {
        return null;
      }
      const records = getEntityRecords('postType', 'product', {
        'product-type': type.id,
        per_page: -1,
        context: 'edit',
        _fields: 'id,title',
      });
      return records
        ? records
            .map((record) => ({
              id: record.id,
              title: decodeEntities(record.title.rendered),
              raw: record.title.raw,
            }))
            .sort(compareProducts)
        : null;
    }, []);

    // Older blocks saved CD titles. Swap them for IDs once the CDs load.
    useEffect(() => {
      if (!cds || !selectedItems.length || products.length) {
        return;
      }
      setAttributes({
        products: cds
          .filter((cd) => selectedItems.includes(cd.raw))
          .map((cd) => cd.id),
        selectedItems: [],
      });
    }, [cds]);

    const toggle = (id) => {
      setAttributes({
        products: products.includes(id)
          ? products.filter((selected) => selected !== id)
          : [...products, id],
      });
    };

    return (
      <>
        <InspectorControls>
          <PanelBody title={__('CDs', 'mbc-product-table')}>
            {!cds && <Spinner />}
            {cds &&
              cds.map((cd) => (
                <CheckboxControl
                  __nextHasNoMarginBottom
                  key={cd.id}
                  label={cd.title}
                  checked={products.includes(cd.id)}
                  onChange={() => toggle(cd.id)}
                />
              ))}
          </PanelBody>
          <PanelBody title={__('Note', 'mbc-product-table')}>
            <TextControl
              __nextHasNoMarginBottom
              __next40pxDefaultSize
              label={__('Note under the rate', 'mbc-product-table')}
              value={note}
              onChange={(value) => setAttributes({ note: value })}
              help={__('Leave blank to hide it.', 'mbc-product-table')}
            />
          </PanelBody>
        </InspectorControls>
        <div {...blockProps}>
          <Disabled>
            <ServerSideRender
              block={name}
              attributes={{ products, note, selectedItems }}
            />
          </Disabled>
        </div>
      </>
    );
  },
});
