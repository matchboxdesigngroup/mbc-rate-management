import { __ } from '@wordpress/i18n';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import { registerBlockType } from '@wordpress/blocks';
import { PanelBody, CheckboxControl } from '@wordpress/components';
import metadata from './block.json';
import Swiper from 'swiper/bundle';
import 'swiper/css/bundle';

// Import block styles
import './style.scss';

const { name } = metadata;

const CD_TERMS = [
  '3-Month CD',
  '6-Month CD',
  '12-Month CD',
  '13-Month CD',
  '15-Month CD',
  '18-Month CD',
  '24-Month CD',
  '36-Month CD',
  '48-Month CD',
  '60-Month CD',
];

registerBlockType(name, {
  ...metadata,
  edit: function Edit({ attributes, setAttributes }) {
    const { selectedItems } = attributes;
    const blockProps = useBlockProps();

    // Initialize Swiper in the editor
    if (typeof window !== 'undefined') {
      setTimeout(() => {
        const swiper = new Swiper('.rates-slider', {
          autoplay: true,
          effect: 'fade',
          fadeEffect: {
            crossFade: true,
          },
          loop: true,
          slidesPerView: 1,
          spaceBetween: 0,
          pagination: {
            el: '.swiper-pagination',
            clickable: true,
          },
        });
      }, 0);
    }

    const toggleTerm = (term) => {
      const newSelectedItems = selectedItems.includes(term)
        ? selectedItems.filter((t) => t !== term)
        : [...selectedItems, term];
      setAttributes({ selectedItems: newSelectedItems });
    };

    return (
      <>
        <InspectorControls>
          <PanelBody title={__('CD Terms', 'mbc-product-table')}>
            {CD_TERMS.map((term) => (
              <CheckboxControl
                key={term}
                label={term}
                checked={selectedItems.includes(term)}
                onChange={() => toggleTerm(term)}
              />
            ))}
          </PanelBody>
        </InspectorControls>
        <div {...blockProps}>
          <div className="rates-slider-placeholder">
            <p>{__('Rates Slider Block', 'mbc-product-table')}</p>
            <p>
              {__(
                'Select CD terms in the block settings.',
                'mbc-product-table',
              )}
            </p>
            {selectedItems.length > 0 && (
              <p>
                {__('Selected terms:', 'mbc-product-table')}{' '}
                {selectedItems.join(', ')}
              </p>
            )}
          </div>
        </div>
      </>
    );
  },
});
