# MBC Rate Management

A WordPress plugin for managing bank products and their rates, with blocks to display them: Product Table and Rates Slider.

The plugin folder and slug are `mbc-rate-management` (main file `mbc-rate-management.php`). It was called `mbc-product-table` before 1.1.0; see [Upgrading from mbc-product-table](#upgrading-from-mbc-product-table).

## Requirements

- WordPress 5.8 or higher
- Node.js 16.x or higher
- npm 7.x or higher

## Installation

1. Clone or download this plugin into your WordPress plugins directory (`wp-content/plugins/`)
2. Navigate to the plugin directory in your terminal:

   ```bash
   cd wp-content/plugins/mbc-rate-management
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

This plugin is shared by more than one site. Each site pulls it in as a git submodule at `wp-content/plugins/mbc-rate-management`. Keep that folder name: changing it changes the plugin basename and deactivates the plugin (see [Upgrading from mbc-product-table](#upgrading-from-mbc-product-table) for the one-time rename).

1. Make changes here, by pull request against `main`.
2. After merging, tag the release `vX.Y.Z` (semver) and push the tag.
3. In each site's repo, bump the submodule pointer to the new tag and open a PR there:

   ```bash
   cd wp-content/plugins/mbc-rate-management
   git fetch --tags
   git checkout vX.Y.Z
   cd -
   git add wp-content/plugins/mbc-rate-management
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
- `mbc-rate-management.php` - Main plugin file

## TODO

- The basic checking account cards need to be added to this plugin.
- The ACF field groups and post types and taxonomies are not saved in the plugin. It is expected they exist on the site. We should move them to the plugin.

## Upgrading from mbc-product-table

WordPress tracks active plugins by `folder/main-file.php`. Renaming the folder from `mbc-product-table` to `mbc-rate-management` (and the main file to match) means WordPress no longer finds the active plugin on the next request and **deactivates it**. Until it is reactivated, the Product Table and Rates Slider blocks don't render, the Products menu and Rates page disappear and rate emails stop. Products, attributes, product types, term meta and settings are stored in the database under unchanged names, so nothing is lost and reactivating brings everything back as it was.

Do this on each environment in the same deploy:

1. In the site repo, move the submodule: `git mv wp-content/plugins/mbc-product-table wp-content/plugins/mbc-rate-management`, then commit (`.gitmodules` is updated by `git mv`).
2. Deploy.
3. Straight after the deploy, reactivate:

   ```bash
   wp plugin activate mbc-rate-management
   wp plugin list --name=mbc-rate-management --field=status   # should print "active"
   ```

   Without WP-CLI: Plugins → activate **MBC - Rate Management**.
4. If the old folder is still on the server (deploys that don't delete removed files), delete `wp-content/plugins/mbc-product-table` so it can't be activated by mistake alongside the new one. Both copies define the same functions, so activating both causes a fatal error.
5. Check the Rates page, a page with a Product Table and the home page Rates Slider.

Nothing else changes: block names (`matchbox/product-table`, `matchbox/rates-slider`), post types, taxonomy, meta keys, options, the Rates Editor role and the settings page URL are the same. Only the text domain changes, to `mbc-rate-management`.

## Support

For support or questions, please contact the development team.
