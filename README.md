# WordPress on Steroids

Configure WordPress declaratively using a YAML file and unlock a curated set of admin, security, media, routing, and third-party plugin enhancements.

[![Latest Stable Version](http://poser.pugx.org/metabolism/wp-steroids/v)](https://packagist.org/packages/metabolism/wp-steroids)
[![Latest Unstable Version](http://poser.pugx.org/metabolism/wp-steroids/v/unstable)](https://packagist.org/packages/metabolism/wp-steroids)
[![License](http://poser.pugx.org/metabolism/wp-steroids/license)](https://packagist.org/packages/metabolism/wp-steroids)
[![Doc - Gitbook](https://img.shields.io/badge/Doc-Gitbook-346ddb?logo=gitbook&logoColor=fff)](https://metabolism.gitbook.io/symfony-wordpress-bundle/guides/wp-steroids-plugin)

## Supercharge WordPress with:

### Declarative YAML Configuration
* **Single YAML source of truth** (`wordpress.yaml`) parsed and cached automatically via WordPress options.
* **Environment-aware constants**: define PHP constants directly from YAML under `define:` with `env('VAR_NAME')` interpolation.
* **Zero-global config access**: read any nested setting via `wps_config('key.path', $default)` or `WPS\Support\Config::get()`.

### Content Types, Taxonomies & Permalinks
* **Custom Post Types & Taxonomies** declared in YAML, including **radio-button taxonomy checklists** (`radio: true`) in the admin.
* **Built-in type control**: disable unused core types (`post`, `page`, `category`, `tag`) and comments cleanly.
* **Theme & Post Type Supports**: configure `theme_support` (with convenient aliases like `thumbnail` → `post-thumbnails`), automatically strip unused Gutenberg default styles/patterns, and add `post_type_support` (including **sticky posts on Custom Post Types** in both Gutenberg and Classic Editor).
* **Custom Permalinks & Rewrite Rules**: custom permalink settings, taxonomy archive URLs (`get_taxonomy_archive_link()`), search/page permalink structures, custom rewrite rules, and rewrite cleanup.
* **Custom Page States**: define custom page roles in Settings > Reading (`page_states`) and retrieve them with `get_page_by_state()`.
* **Custom & Taxonomy Templates**: register and resolve custom templates, including taxonomy-specific templates (`get_taxonomy_templates()`).
* **Sidebars**: declare widget areas directly from YAML.

### Admin & Editor Experience
* **Admin Menu & Bar Cleanup**: remove unwanted menus/submenus (`remove_menu_page`, `remove_submenu_page`), hide Customizer/WP logo/updates clutter, and add direct archive edit/view links in the admin bar.
* **Dashboard Cleanup**: remove default dashboard widgets and display published **Custom Post Type counts** in "At a Glance".
* **Enhanced Link Picker**: enriches the WordPress link modal with parent page hierarchy, post type & taxonomy archives, and term search.
* **Classic Editor (TinyMCE)**: custom editor CSS, custom toolbar buttons, named HTML entities, and bundled `table` and `small` plugins.
* **Gutenberg Blocks**: declarative block configuration and restrictions.
* **Admin Body Classes**: automatically adds user/role capabilities, post type, post status, template slugs, `headless`, and `url-mapping` classes.
* **Maintenance Mode**: built-in toggle in Settings > General with a visual admin bar indicator and `wp_maintenance_mode()` helper.
* **Admin Utilities**: custom admin notices, toolbar customization, one-click transient cleaner, user profile tweaks (e.g. keyboard shortcuts), and Customizer section/setting/color-control management.

### Media & SVG
* **Safe SVG Uploads**: allows SVG uploads with automatic sanitization via `enshrined/svg-sanitize`.
* **Image & Upload Controls**: configurable JPEG compression quality (`image.compression`), JSON MIME upload support, attachment actions, upload operations, and media library admin enhancements.
* **Multisite Network Attachments**: share and manage media attachments across a WordPress multisite network.

### Security & Hardening
* **Update & Notice Disabler**: disable automatic update checks and admin update nags (`security.disable_update`).
* **REST API Policy & Frontend Cleanup**: restrict REST API exposure, clean up unnecessary `<head>` tags and body classes, remove `X-Redirect-By` headers, and enforce HTTPS origins.
* **Login & Permissions**: obfuscate login errors when `WP_DEBUG` is off, sanitize uploaded filenames, manage upload permissions, toggle `unfiltered_html`, and allow editors to manage privacy options.

### Routing, Headless, Performance & Utilities
* **Headless Mode & URL Mapping**: built-in `WP_HEADLESS` and `WP_URL_MAPPING` support for decoupled frontends.
* **Custom Routes & Query Filters**: declare custom routes, filter main queries, customize navigation menus, filter XML sitemap providers, and debug database queries.
* **Database & Uploads Backups**: one-click SQL (`mysqldump-php`) and file backups streamed securely in chunks via `wp_stream()`.
* **Mail Sender**: configurable SMTP / mail sender settings.
* **Translations**: YAML-based translation catalogs (`__t()`) plus integrated **DeepL** and **Google Translate** support in the admin.

### Third-Party Plugin Integrations
Auto-discovered when the corresponding plugin is active:
* **Advanced Custom Fields (ACF)** — YAML-driven block registration, options pages, field factory, and field enhancements.
* **Carbon Fields** — YAML field and container registration.
* **Contact Form 7 & CF7 Antispam** — Form cleanup and antispam helpers.
* **Multisite Language Switcher (MSLS)** — Admin bar language switcher, blog synchronization, content cloning, and reference resolution.
* **Timber** — Extensible `WPS\Plugins\Timber\Post` and `WPS\Plugins\Timber\MenuItem` models.
* **Yoast SEO** — Schema graph customization and presenter overrides.
* **Cache Control**, **Redirection**, **Relevanssi**, **Simply Static**, **Smart Crop** — Targeted compatibility and configuration hooks.


## Documentation

Documentation is available on [Gitbook](https://metabolism.gitbook.io/symfony-wordpress-bundle/guides/wp-steroids-plugin)

---

## Requirements

* **PHP** 8.2+ (with `ext-zip`)
* **WordPress** 6.x (single-site or multisite)
* **Composer**

## Installation & Bootstrap

1. Place the plugin in your WordPress plugins directory (or require it via Composer).
2. Define the path to your YAML configuration file in `wp-config.php` (or your Bedrock/Symfony configuration):

```php
define('WPS_YAML_FILE', '/path/to/wordpress.yaml');

// Optional: directory containing YAML translation catalogs (defaults to WP_LANG_DIR)
define('WPS_YAML_TRANSLATION_FILES', '/path/to/translations');
```

3. Activate the plugin.

## YAML Configuration Reference

Your `wordpress.yaml` file can either place keys at the root or nest them under a top-level `wordpress:` key.

```yaml
wordpress:
  # Define PHP constants (supports env() lookup)
  define:
    WP_DEEPL_KEY: env('DEEPL_KEY')
    WP_GOOGLE_TRANSLATE_KEY: env('GOOGLE_TRANSLATE_KEY')

  # Headless mode & optional URL mapping
  headless: false
  # headless:
  #   mapping: 'https://frontend.example.com'

  # Enable built-in WordPress types (omitted ones are made non-public)
  support:
    - post
    - page
    - category
    - tag

  # Theme supports (aliases like `thumbnail` map to `post-thumbnails`)
  theme_support:
    - title-tag
    - post-thumbnails
    - html5:
        - search-form
        - gallery
        - caption

  # Extra post type supports (including `sticky` for custom post types)
  post_type_support:
    page:
      - excerpt
    project:
      - sticky

  # Custom Post Types
  post_type:
    project:
      labels:
        name: Projects
        singular_name: Project
      public: true
      has_archive: true
      menu_icon: dashicons-portfolio
      supports: [title, editor, thumbnail]

  # Custom Taxonomies
  taxonomy:
    project_category:
      object_type: [project]
      labels:
        name: Categories
        singular_name: Category
      hierarchical: true
      has_archive: true
      radio: true # Replaces checkboxes with radio buttons in admin

  # Sidebars
  sidebar:
    primary:
      name: Primary Sidebar

  # Image JPEG compression quality
  image:
    compression: 85

  # Admin menu & submenu cleanup
  remove_menu_page:
    - edit-comments.php
  remove_submenu_page:
    themes.php: customize.php

  # Classic Editor (TinyMCE)
  mce:
    css: /assets/css/editor.css
    buttons: [formatselect, bold, italic, link, unlink, bullist, numlist]

  # Customizer sections, settings & color controls
  wp_customize:
    remove_section:
      - custom_css

  # Custom page states (selectable in Settings > Reading)
  page_states:
    archive_projects: Projects Archive

  # Maintenance mode toggle in Settings > General
  maintenance: true

  # Security & hardening
  security:
    disable_update: true
    unfiltered_html: false

  # User profile & role capabilities
  user_profile:
    keyboard_shortcuts: false
```

## Global Helper Functions

Exposed in `includes/functions.php` for use in themes and templates:

| Function | Description |
| ----- | ----- |
| `wps_config(?string $key = null, $default = null)` | Reads a dot-notation key from the YAML config (or returns the `Dflydev\DotAccessData\Data` instance when called with no arguments). |
| `wp_stream(string $file): bool` | Streams a local file to the browser in 1 MB chunks with safe download headers. |
| `get_taxonomy_archive_link($taxonomy)` | Returns the archive URL for a taxonomy configured with `has_archive: true`. |
| `get_taxonomy_templates($taxonomy): array` | Returns available custom templates for a given taxonomy. |
| `wp_maintenance_mode($strict = false)` | Checks whether maintenance mode is active (pass `true` to ignore editor/admin bypass). |
| `get_page_by_state($state, string $output = OBJECT)` | Retrieves the page assigned to a custom `page_states` key. |
| `__t($key)` | Translates a key using the YAML translation catalog loaded for the current locale. |

## Testing

The repository includes a PHPUnit integration test suite built on `WP_UnitTestCase`:

```bash
# Single-site test suite
composer test

# Multisite test suite
composer test:multisite
```

In tests, you can temporarily override the YAML configuration without leaking state across test cases using `WPS\Support\Config::with()`:

```php
use WPS\Support\Config;

Config::with(['maintenance' => true], function (): void {
    // Assertions run with the temporary configuration
});
```

## License

See the [LICENSE](LICENSE) file for details.
