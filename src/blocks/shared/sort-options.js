import { __ } from '@wordpress/i18n';

/**
 * Sort orders, matching mbc_product_table_sort_orders() in render.php.
 */
export const SORT_OPTIONS = [
  {
    label: __('Number in title (3 Month, 6 Month…)', 'mbc-rate-management'),
    value: 'title-number',
  },
  {
    label: __('Menu order', 'mbc-rate-management'),
    value: 'menu-order',
  },
];
