import { __ } from '@wordpress/i18n';
import { useSelect } from '@wordpress/data';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import {
  Disabled,
  PanelBody,
  SelectControl,
  TextControl,
} from '@wordpress/components';
import { store as coreStore } from '@wordpress/core-data';
import { registerBlockType } from '@wordpress/blocks';
import ServerSideRender from '@wordpress/server-side-render';
import metadata from './block.json';

const { name } = metadata;

import { SORT_OPTIONS } from '../shared/sort-options';

import './style.scss';

registerBlockType(name, {
  ...metadata,
  edit: function Edit({ attributes, setAttributes }) {
    const {
      productType,
      tableLayout,
      titleColumnLabel,
      cardHeadingLevel,
      sortOrder,
    } = attributes;
    const blockProps = useBlockProps();

    // Get all product types (taxonomy terms)
    const productTypes = useSelect(
      (select) =>
        select(coreStore).getEntityRecords('taxonomy', 'product-type', {
          per_page: -1,
          _fields: 'id,name',
        }),
      [],
    );

    const productTypeOptions = [
      { label: __('Select a product type...', 'mbc-rate-management'), value: '' },
      ...(productTypes || []).map((type) => ({
        label: type.name,
        value: type.id.toString(),
      })),
    ];

    return (
      <>
        <InspectorControls>
          <PanelBody title={__('Product Table Settings', 'mbc-rate-management')}>
            <SelectControl
              __nextHasNoMarginBottom
              __next40pxDefaultSize
              label={__('Product Type', 'mbc-rate-management')}
              value={productType || ''}
              options={productTypeOptions}
              onChange={(value) => setAttributes({ productType: value })}
            />
            <TextControl
              __nextHasNoMarginBottom
              __next40pxDefaultSize
              label={__('Title Column Label', 'mbc-rate-management')}
              value={titleColumnLabel || ''}
              onChange={(value) => setAttributes({ titleColumnLabel: value })}
              help={__(
                "Leave blank to use the product type's heading.",
                'mbc-rate-management',
              )}
            />
            <SelectControl
              __nextHasNoMarginBottom
              __next40pxDefaultSize
              label={__('Table Layout', 'mbc-rate-management')}
              value={tableLayout}
              options={[
                {
                  label: __('Standard (shaded header)', 'mbc-rate-management'),
                  value: '1',
                },
                {
                  label: __('Minimal (linked names)', 'mbc-rate-management'),
                  value: '2',
                },
              ]}
              onChange={(value) => setAttributes({ tableLayout: value })}
            />
            <SelectControl
              __nextHasNoMarginBottom
              __next40pxDefaultSize
              label={__('Sort Products By', 'mbc-rate-management')}
              value={sortOrder || 'title-number'}
              options={SORT_OPTIONS}
              onChange={(value) => setAttributes({ sortOrder: value })}
            />
            <SelectControl
              __nextHasNoMarginBottom
              __next40pxDefaultSize
              label={__('Card Heading Level', 'mbc-rate-management')}
              value={String(cardHeadingLevel || 3)}
              options={[2, 3, 4, 5, 6].map((level) => ({
                label: `H${level}`,
                value: String(level),
              }))}
              onChange={(value) =>
                setAttributes({ cardHeadingLevel: parseInt(value, 10) })
              }
              help={__(
                'Heading level for product names on phone cards. Use one level below the heading above this block.',
                'mbc-rate-management',
              )}
            />
          </PanelBody>
        </InspectorControls>
        <div {...blockProps}>
          <Disabled>
            <ServerSideRender
              block={name}
              attributes={{
                productType,
                tableLayout,
                titleColumnLabel,
                cardHeadingLevel,
                sortOrder,
              }}
            />
          </Disabled>
        </div>
      </>
    );
  },
});
