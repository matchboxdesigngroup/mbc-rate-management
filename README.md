# MBC Rate Management

A WordPress plugin for managing bank products and their rates, with blocks to display them: Product Table, Product Card and Rates Slider.

The plugin folder and slug are `mbc-rate-management` (main file `mbc-rate-management.php`). It was called `mbc-product-table` before 1.1.0; see [Upgrading from mbc-product-table](#upgrading-from-mbc-product-table).

## Requirements

- WordPress 6.4 or higher
- Advanced Custom Fields Pro 6.2 or higher (the plugin shows an admin notice and registers nothing without it)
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

The plugin registers two custom post types, the Product Types taxonomy and their fields with ACF local JSON (see [ACF definitions](#acf-definitions)):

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

The plugin provides three blocks:

1. **Product Tables Block**
   - Choose a Product Type
   - Select from two layouts:
     - Standard table layout
     - Alternative layout
   - Sort products by the number in their title (3 Month, 6 Month, ...) or by menu order (the **Order** box on the product screen)

2. **Product Card Block**
   - Choose one product (search by name)
   - Shows the visible columns of the product's type, in the type's order, as a label/value list, then the type's buttons and the column footnotes
   - Values that are the same in every balance tier show once; the rest are listed per tier
   - Styles: Standard (bordered card, filled button) or Minimal (rules and a text link)
   - Optional product name heading (turn it off inside an accordion that already names the product) with a choice of level
   - Hidden on the site when the product is unpublished or missing a value in its first row, the same rule as the table; the editor preview shows it dimmed with the reason

3. **Rates Slider Block**
   - Displays selected CD rates in a slider format
   - Automatically updates with current rates
   - Includes footnote markers and APY information
   - Same sort options as the table
   - "Link to all CD rates": where the slides link. A path starting with `/` is relative to the site; blank means no link

Product names may contain `<br>` to control where they wrap. Other HTML in a name is shown as text.

### Theme colours

The blocks use neutral colours unless the theme sets its own in `theme.json` under `settings.custom.rateManagement`. WordPress prints each key as a `--wp--custom--rate-management--*` variable, which the blocks read (and the admin previews too).

| Key | Used for | Default |
| --- | --- | --- |
| `primary` | Standard table header, borders, focus outlines, slider rate | `#1E1E1E` |
| `onPrimary` | Text on `primary` | `#FFFFFF` |
| `heading` | Card titles and headings | `#1E1E1E` |
| `accent` | Buttons and linked names | `#1E1E1E` |
| `accentDark` | Hover for `accent`, editor notes | `#000000` |
| `onAccent` | Button text | `#FFFFFF` |
| `text` | Body text | `#404040` |
| `muted` | Secondary text | `#6D6D6D` |
| `line` | Row lines | `#E4E3E3` |
| `rule` | Dividers | `#D9D9D9` |
| `stripe` | Striped rows | `#F8F8F8` |
| `highlight` | Footnote you jumped to | `#F0F0F0` |

For example, MBC's theme:

```json
"settings": {
  "custom": {
    "rateManagement": {
      "primary": "var(--wp--preset--color--med-blue)",
      "heading": "var(--wp--preset--color--dark-blue)",
      "accent": "var(--wp--preset--color--mbc-red)",
      "accentDark": "var(--wp--preset--color--burgundy)"
    }
  }
}
```

### Row classes

To style some products differently, a theme adds classes to a product's Product Table row (`<tr>`) and phone card (`<li class="mbc-pt__card">`) with the `mbc_product_table_row_class` filter. It gets the class list, the product (`id`, `title`, `rows`, `missing`) and the product type term ID. The plugin adds no classes of its own here, so a site that doesn't use the filter is unchanged.

```php
add_filter(
	'mbc_product_table_row_class',
	function ( $classes, $item, $product_type_id ) {
		$colour = get_post_meta( $item['id'], 'my_row_colour', true );
		if ( $colour ) {
			$classes[] = 'is-row-' . $colour;
		}
		return $classes;
	},
	10,
	3
);
```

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
  - "Time Zone" sets the time shown in emails and on the Rates page (default America/Chicago)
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

## Site rollouts

- Rising Bank: [docs/rising-bank-release.md](docs/rising-bank-release.md) covers the move from the theme's `accounts` post type and rate blocks to this plugin (local, staging, production, rollback). Its WP-CLI commands live in `includes/cli/`: `wp rb-rates migrate-accounts` copies the accounts into products, `wp rb-rates swap-blocks` replaces the theme's rate blocks, and `wp rb-rates snapshot` prints the rates pages as text so they can be compared before and after.

## ACF definitions

The post types (`product`, `product-attribute`), the `product-type` taxonomy and the field groups ship in `acf-json/`:

| File | Defines |
| --- | --- |
| `post_type_67e1a9d5d8e24.json` | Products (`product`) |
| `post_type_67e1ac348ba73.json` | Product Attributes (`product-attribute`) |
| `taxonomy_681a74b6f2d5a.json` | Product Types (`product-type`) |
| `group_67e1ad6b7d417.json` | Product Attribute Settings: `data_type`, `footnote_markers`, `managed_rate` |
| `group_682503275b12b.json` | Product Options: `choose_attributes` (on product types) |
| `group_683f576ebd61d.json` | Product Type: `choose_product_type` (product edit sidebar) |

The folder is added to ACF's load paths, next to the theme's own folder. When you edit one of these in **ACF → Field Groups / Post Types / Taxonomies** on a local site, ACF saves it back to `acf-json/` in the plugin (not the theme), so commit it here. New definitions you create still go to the theme.

Keys match the copies MBC had in its database, so the JSON takes over from them without duplicates.

### Checking and removing database copies

On a site that had these defined in the database, compare first:

```bash
wp eval-file wp-content/plugins/mbc-rate-management/bin/acf-json-check.php
```

Each key prints `same`, `differs` (with the settings that differ) or `no copy`. When everything is `same`, the database copies are redundant: ACF uses the JSON. They can be trashed from the ACF screens (the list shows them with a sync status) once the site has been checked. Do this per environment, and only with the go-ahead for that environment. Leaving them does no harm; the JSON still wins.

A definition changed in JSON after its database copy was made (for example `page-attributes`, added to Products so menu order can be set) shows as `differs`; the JSON version is the one in use.

If a theme also ships a copy of one of these files (MBC's `feat/accounts-portal-next` theme did), remove it from the theme so the plugin is the one source.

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
