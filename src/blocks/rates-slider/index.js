import { __ } from '@wordpress/i18n';
import { useEffect, useMemo } from '@wordpress/element';
import { useSelect } from '@wordpress/data';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import {
  CheckboxControl,
  Disabled,
  Notice,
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
 * Sort by the first number in the title, then by title, like the Product
 * Table's usort() with strcmp().
 *
 * @param {Object} a CD.
 * @param {Object} b CD.
 * @return {number} Sort order.
 */
const compareProducts = (a, b) => {
  const numA = parseInt((a.raw.match(/\d+/) || ['0'])[0], 10);
  const numB = parseInt((b.raw.match(/\d+/) || ['0'])[0], 10);
  if (numA !== numB) {
    return numA - numB;
  }
  if (a.raw === b.raw) {
    return 0;
  }
  return a.raw < b.raw ? -1 : 1;
};

registerBlockType(name, {
  ...metadata,
  edit: function Edit({ attributes, setAttributes }) {
    const { products, note, selectedItems } = attributes;
    const blockProps = useBlockProps();

    // Raw Personal CD records, or why they can't be listed.
    const { records, error } = useSelect((select) => {
      const { getEntityRecords, hasFinishedResolution } = select(coreStore);
      const typeQuery = { slug: PRODUCT_TYPE_SLUG, _fields: 'id' };
      const types = getEntityRecords('taxonomy', 'product-type', typeQuery);
      if (!types) {
        return {
          records: null,
          error: hasFinishedResolution('getEntityRecords', [
            'taxonomy',
            'product-type',
            typeQuery,
          ]),
        };
      }
      if (!types.length) {
        return { records: null, error: true };
      }
      const productQuery = {
        'product-type': types[0].id,
        per_page: -1,
        context: 'edit',
        _fields: 'id,title',
      };
      const found = getEntityRecords('postType', 'product', productQuery);
      return {
        records: found,
        error:
          !found &&
          hasFinishedResolution('getEntityRecords', [
            'postType',
            'product',
            productQuery,
          ]),
      };
    }, []);

    // Personal CDs, as { id, title, raw } sorted like the Product Table.
    const cds = useMemo(
      () =>
        records
          ? records
              .map((record) => ({
                id: record.id,
                title: decodeEntities(record.title.rendered),
                raw: record.title.raw,
              }))
              .sort(compareProducts)
          : null,
      [records],
    );

    // Older blocks saved CD titles. Swap them for IDs once the CDs load,
    // keeping the titles if none of them match a CD.
    useEffect(() => {
      if (!cds || !selectedItems.length || products.length) {
        return;
      }
      const matched = cds
        .filter((cd) => selectedItems.includes(cd.raw))
        .map((cd) => cd.id);
      if (matched.length) {
        setAttributes({ products: matched, selectedItems: [] });
      }
      // Only when the CDs load, so it runs once per block.
      // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [cds]);

    const toggle = (id) => {
      setAttributes({
        products: products.includes(id)
          ? products.filter((selected) => selected !== id)
          : [...products, id],
        selectedItems: [],
      });
    };

    return (
      <>
        <InspectorControls>
          <PanelBody title={__('CDs', 'mbc-rate-management')}>
            {error && (
              <Notice status="warning" isDismissible={false}>
                {__(
                  "Personal CDs couldn't be loaded. Check that the Personal CDs product type exists and that you can edit products.",
                  'mbc-rate-management',
                )}
              </Notice>
            )}
            {!cds && !error && <Spinner />}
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
          <PanelBody title={__('Note', 'mbc-rate-management')}>
            <TextControl
              __nextHasNoMarginBottom
              __next40pxDefaultSize
              label={__('Note under the rate', 'mbc-rate-management')}
              value={note}
              onChange={(value) => setAttributes({ note: value })}
              help={__('Leave blank to hide it.', 'mbc-rate-management')}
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
