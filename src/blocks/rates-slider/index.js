import { __ } from '@wordpress/i18n';
import { useEffect, useMemo } from '@wordpress/element';
import { useSelect } from '@wordpress/data';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import {
  CheckboxControl,
  SelectControl,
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

import { SORT_OPTIONS } from '../shared/sort-options';

import './style.scss';

/**
 * Compare two CDs like the Product Table's usort(): by menu order or by the
 * first number in the title, then by title with strcmp().
 *
 * @param {string} sortOrder 'title-number' or 'menu-order'.
 * @return {Function} Comparator for CDs.
 */
const compareProducts = (sortOrder) => (a, b) => {
  const diff =
    sortOrder === 'menu-order'
      ? (a.menuOrder || 0) - (b.menuOrder || 0)
      : parseInt((a.raw.match(/\d+/) || ['0'])[0], 10) -
        parseInt((b.raw.match(/\d+/) || ['0'])[0], 10);
  if (diff) {
    return diff;
  }
  if (a.raw === b.raw) {
    return 0;
  }
  return a.raw < b.raw ? -1 : 1;
};

/**
 * Turn a rendered product title into a plain label: line breaks become
 * spaces, then entities are decoded.
 *
 * @param {string} rendered Rendered title (may contain <br>).
 * @return {string} Label.
 */
const titleLabel = (rendered) =>
  decodeEntities(
    rendered.replace(/<br\s*\/?>/gi, ' ').replace(/<[^>]*>/g, ''),
  )
    .replace(/\s+/g, ' ')
    .trim();

registerBlockType(name, {
  ...metadata,
  edit: function Edit({ attributes, setAttributes }) {
    const { products, note, selectedItems, linkUrl, sortOrder } = attributes;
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
        _fields: 'id,title,menu_order',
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

    // Personal CDs, as { id, title, menuOrder, raw } sorted like the slider.
    const cds = useMemo(
      () =>
        records
          ? records
              .map((record) => ({
                id: record.id,
                title: titleLabel(record.title.rendered),
                menuOrder: record.menu_order,
                raw: record.title.raw,
              }))
              .sort(compareProducts(sortOrder))
          : null,
      [records, sortOrder],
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
          <PanelBody title={__('Order and Link', 'mbc-rate-management')}>
            <SelectControl
              __nextHasNoMarginBottom
              __next40pxDefaultSize
              label={__('Sort CDs By', 'mbc-rate-management')}
              value={sortOrder || 'title-number'}
              options={SORT_OPTIONS}
              onChange={(value) => setAttributes({ sortOrder: value })}
            />
            <TextControl
              __nextHasNoMarginBottom
              __next40pxDefaultSize
              label={__('Link to all CD rates', 'mbc-rate-management')}
              value={linkUrl}
              onChange={(value) => setAttributes({ linkUrl: value })}
              help={__(
                'Where the slides link to. A path like /rates/#cds is relative to this site. Leave blank for no link.',
                'mbc-rate-management',
              )}
            />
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
              attributes={{ products, note, selectedItems, linkUrl, sortOrder }}
            />
          </Disabled>
        </div>
      </>
    );
  },
});
