# MBC Product Table

A WordPress plugin that provides a custom block for displaying product tables with customizable attributes.

## Requirements

- WordPress 5.8 or higher
- Node.js 16.x or higher
- npm 7.x or higher

## Installation

1. Clone or download this plugin into your WordPress plugins directory (`wp-content/plugins/`)
2. Navigate to the plugin directory in your terminal:
   ```bash
   cd wp-content/plugins/mbc-product-table
   ```
3. Install dependencies:
   ```bash
   npm install
   ```
4. Build the plugin:
   ```bash
   npm run build
   ```
5. Activate the plugin through the WordPress admin interface

## Development

### Available Scripts

- `npm run build` - Builds the plugin for production
- `npm run start` - Starts the development server with hot reloading
- `npm run packages-update` - Updates WordPress packages to their latest versions

### Development Workflow

1. Start the development server:
   ```bash
   npm run start
   ```
2. Make your changes to the source files in the `src` directory
3. The development server will automatically rebuild when files change
4. When ready for production, run `npm run build`

## Plugin Structure

- `src/` - Source files for the plugin
- `build/` - Compiled files (generated after build)
- `includes/` - PHP files for plugin functionality
- `mbc-product-table.php` - Main plugin file

## Support

For support or questions, please contact the development team.