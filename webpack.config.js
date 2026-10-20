/**
 * Extends the @wordpress/scripts config: the blocks are still found through
 * their block.json files, and the admin screen apps are added as entries.
 */
const path = require('path');
const defaultConfig = require('@wordpress/scripts/config/webpack.config');

const blockEntries = defaultConfig.entry;

module.exports = {
  ...defaultConfig,
  entry: () => ({
    ...(typeof blockEntries === 'function' ? blockEntries() : blockEntries),
    'admin/rates': path.resolve(__dirname, 'src/admin/rates/index.js'),
    'admin/product-edit': path.resolve(
      __dirname,
      'src/admin/product-edit/index.js',
    ),
    'admin/type-columns': path.resolve(
      __dirname,
      'src/admin/type-columns/index.js',
    ),
  }),
};
