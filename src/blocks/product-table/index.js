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

import './style.scss';

registerBlockType(name, {
  ...metadata,
  edit: function Edit({ attributes, setAttributes }) {
    const { productType, tableLayout, titleColumnLabel } = attributes;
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
              __nextHasNoMarginBottom
              __next40pxDefaultSize
              label={__('Product Type', 'mbc-product-table')}
              value={productType || ''}
              options={productTypeOptions}
              onChange={(value) => setAttributes({ productType: value })}
            />
            <TextControl
              __nextHasNoMarginBottom
              __next40pxDefaultSize
              label={__('Title Column Label', 'mbc-product-table')}
              value={titleColumnLabel || ''}
              onChange={(value) => setAttributes({ titleColumnLabel: value })}
              help={__(
                "Leave blank to use the product type's heading.",
                'mbc-product-table',
              )}
            />
            <SelectControl
              __nextHasNoMarginBottom
              __next40pxDefaultSize
              label={__('Table Layout', 'mbc-product-table')}
              value={tableLayout}
              options={[
                {
                  label: __('Standard (navy header)', 'mbc-product-table'),
                  value: '1',
                },
                {
                  label: __('Minimal (linked names)', 'mbc-product-table'),
                  value: '2',
                },
              ]}
              onChange={(value) => setAttributes({ tableLayout: value })}
            />
          </PanelBody>
        </InspectorControls>
        <div {...blockProps}>
          <Disabled>
            <ServerSideRender
              block={name}
              attributes={{ productType, tableLayout, titleColumnLabel }}
            />
          </Disabled>
        </div>
      </>
    );
  },
});
