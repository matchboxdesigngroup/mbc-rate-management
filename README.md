# MBC Product Table

A WordPress plugin that provides custom blocks for displaying product tables and rate sliders with customizable attributes.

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

## How It Works

### Post Types and Taxonomies

The plugin creates two custom post types with ACF (Advanced Custom Fields):

1. **Product**
   - Has a custom taxonomy called "Product Types"
   - Each product type has specific product attributes assigned to it
   - Products can be assigned to one product type

2. **Product Attributes**
   - Represents columns in the product tables
   - Each attribute has settings for:
     - Footnote markers
     - Display type (text or link)
	 - Is it a managed rate?
   - Attributes can be reordered via drag and drop

### Creating Products

1. Create a new product and assign it a product type
2. Save as draft or publish
3. Refresh the page to load the attribute fields
4. Fill in the attribute values
5. Publish the product

### Available Blocks

The plugin provides two blocks:

1. **Product Tables Block**
   - Choose a Product Type
   - Select from two layouts:
     - Standard table layout
     - Alternative layout

2. **Rates Slider Block**
   - Displays selected CD rates in a slider format
   - Automatically updates with current rates
   - Includes footnote markers and APY information

### Rates Management

The plugin includes a dedicated rates management system with email notifications:

#### User Roles

- A custom "Rates Editor" role is created
- Rates Editors can only access the Rates page in the editor
- Administrators also have access to the Rates page

#### Email Notifications

- When rates are updated, email notifications are sent automatically
- Email settings can be configured under Products > Settings:
  - "To:" address should be set to no-reply@[domain]
  - "From:" address(es) can be multiple, comma-separated email addresses
- All rate updates trigger notifications to the configured recipients

## Release flow

This plugin is shared by more than one site. Each site pulls it in as a git submodule at `wp-content/plugins/mbc-product-table`. Keep that folder name: changing it changes the plugin basename and deactivates the plugin.

1. Make changes here, by pull request against `main`.
2. After merging, tag the release `vX.Y.Z` (semver) and push the tag.
3. In each site's repo, bump the submodule pointer to the new tag and open a PR there:

   ```bash
   cd wp-content/plugins/mbc-product-table
   git fetch --tags
   git checkout vX.Y.Z
   cd -
   git add wp-content/plugins/mbc-product-table
   git commit -m "Bump rate management plugin to vX.Y.Z"
   ```

To get the plugin when working on a site, clone with `git clone --recurse-submodules <site repo>`, or run `git submodule update --init` in an existing checkout (and again after pulling a submodule bump).

`build/` is committed, so run `npm run build` and commit the output with your change. Deploys copy the files as they are and need no Node.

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

## TODO

- The basic checking account cards need to be added to this plugin.
- The ACF field groups and post types and taxonomies are not saved in the plugin. It is expected they exist on the site. We should move them to the plugin.

## Support

For support or questions, please contact the development team.
