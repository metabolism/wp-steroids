# Instructions pour les agents — WP Steroids

## Rôle du plugin

WP Steroids est un plugin WordPress partagé par plusieurs sites. Il charge une configuration YAML, définit les constantes requises, puis active un ensemble de services cœur et d’adaptateurs isolés pour des extensions tierces.

## Architecture actuelle

- `wp-steroids.php` est le point d’entrée minimaliste : il vérifie `WPS_YAML_FILE`, définit `WPS_YAML_TRANSLATION_FILES`, `WPS_PATH`, `WPS_PLUGIN_URL`, `WPS_VERSION`, charge l’autoloader Composer (`includes/vendor/autoload.php`), puis démarre `WPS\Kernel`.
- `includes/class/Kernel.php` (`WPS\Kernel`) importe la configuration YAML via `WPS\Support\Yaml`, l’enregistre dans `WPS\Support\Config`, définit les constantes déclarées sous `define`, `WP_HEADLESS` et `WP_URL_MAPPING`, instancie les services cœur dans leur ordre historique (`Kernel::CORE_SERVICES`), puis auto-découvre les intégrations tierces présentes dans `includes/plugins/`.
- `WPS\Support\Config` est le registre de configuration (`Dflydev\DotAccessData\Data`), sans variable globale PHP. Les thèmes et templates peuvent interroger la configuration via le helper global `wps_config(?string $key = null, $default = null)`.
- `includes/functions.php` regroupe toutes les fonctions globales exposées aux thèmes : `wps_config()`, `wp_stream()`, `get_taxonomy_archive_link()`, `get_taxonomy_templates()`, `wp_maintenance_mode()`, `get_page_by_state()` et `__t()`.
- `includes/class/` (namespace PSR-4 `WPS\`) contient exclusivement le cœur de WP Steroids :
  - `WPS\Kernel`
  - `WPS\Admin\` : `AssetsAndLayout`, `ClassicEditor`, `Dashboard`, `LinkQuery`, `Maintenance`, `Navigation`, `Notice`, `StickyPosts`, `Toolbar`, `TransientCleaner`, `Users`.
  - `WPS\Backup\` : `Manager`.
  - `WPS\Config\` : `Configuration`, `PostTypes`, `Taxonomies`, `RewriteRules`, `RewriteCleanup`, `QueryFilters`, `TaxonomyChecklist`, `Permalink\Links`, `Permalink\Settings`, `Permalink\Structure`, et `Feature\CoreFeatures`, `Feature\PostTypeSupport`, `Feature\Sidebars`, `Feature\ThemeSupport`.
  - `WPS\Content\` : `Guid`, `PostStates`, `SearchTitle`.
  - `WPS\Editor\` : `Blocks`.
  - `WPS\Mail\` : `Sender`.
  - `WPS\Media\` : `AttachmentActions`, `LibraryAdmin`, `NetworkAttachments`, `Svg`, `UploadOperations`.
  - `WPS\Navigation\` : `Menus`.
  - `WPS\Performance\` : `QueryDebug`.
  - `WPS\Query\` : `Filters`.
  - `WPS\Routing\` : `Routes`, `UrlMapping`.
  - `WPS\Security\` : `Hardening` (orchestrant `RestApiPolicy`, `UpdatesDisabler`, `FrontendCleanup`, `UploadPermissions`).
  - `WPS\Sitemap\` : `ProviderFilter`.
  - `WPS\Support\` : `Config`, `Names`, `Stream`, `Yaml`.
  - `WPS\Template\` : `Templates`.
  - `WPS\Translation\` : `Translator`.
- `includes/plugins/` (namespace PSR-4 `WPS\Plugins\`) regroupe tous les supports de plugins tiers de manière autonome :
  - Dossiers multi-classes (`includes/plugins/{Plugin}/{Plugin}.php`) : `AdvancedCustomFields/`, `CarbonFields/`, `MultisiteLanguageSwitcher/`, `Timber/`, `WordpressSeo/`.
  - Fichiers unitaires (`includes/plugins/{Plugin}.php`) : `CacheControl`, `Cf7Antispam`, `ContactForm7`, `Redirection`, `Relevanssi`, `SimplyStatic`, `SmartCrop`.

## Autoloader Composer

`includes/composer.json` utilise uniquement PSR-4 (`WPS\Plugins\` et `WPS\`) et `autoload.files` (`functions.php`) avec `"classmap-authoritative": true`. Toute création, suppression ou renommage de classe dans `includes/` impose d’exécuter `composer dump-autoload -d includes -o`.

## Tests

La suite PHPUnit se trouve dans `tests/Integration/` et utilise `WP_UnitTestCase` (WordPress 7.1.5) sur une base de données dédiée configurée via `bin/install-wp-tests.sh` :

- `composer test` : mode simple site.
- `composer test:multisite` : mode multisite.

## Avant toute modification

1. Identifier les versions de PHP/WordPress supportées et les contrats publics concernés; ne pas les déduire uniquement des versions locales.
2. Pour une fonctionnalité existante, relever hooks (nom, priorité, arguments), constantes, fonctions/classes globales, clés YAML, options et ordre d’initialisation avant de toucher au code.

## Règles de changement

- Préserver le comportement par défaut des installations existantes. Une réécriture doit se faire par étapes petites et réversibles; conserver des façades de compatibilité lorsque des symboles globaux historiques sont remplacés.
- Ne pas effectuer de renommage massif de classes/fichiers, de hooks, de fonctions ou de clés de configuration dans un refactor interne.
- Ne pas changer le format ou les règles de cache YAML, les constantes, les valeurs par défaut, les conditions d’activation ou l’ordre de chargement sans tests de caractérisation.
- Garder les intégrations de plugins tiers isolées et conditionnelles selon le comportement actuel.
- `WPS::loadAll()` instancie les extensions historiques et les adaptateurs; Composer autoload charge les définitions via PSR-4 ou la classmap de `includes/composer.json`. Garder les nouvelles classes internes dans `includes/class/`. Ajouter les nouveaux points d’entrée au tableau `$additionalClasses` de `WPS::loadAll()` seulement s’ils doivent être instanciés à une position précise dans l’ordre des extensions. Les fichiers chargés via `autoload.files` doivent être réservés aux fonctions globales qui ne peuvent pas être autoloadées.
- Les responsabilités média se trouvent sous `WPS\Media` dans `includes/class/Media/`; chaque classe média installe les hooks qui relèvent de sa responsabilité dans son constructeur.
- Préférer des dépendances explicites et des classes à responsabilité claire pour le nouveau code. Éviter d’ajouter de nouvelles variables globales ou des effets de bord au chargement d’un fichier.
- Pour les nouvelles classes internes, utiliser un namespace `WPS\...` et un nom de classe court et spécifique au namespace. Conserver les fonctions globales existantes tant qu’elles servent de contrat aux thèmes ou aux extensions du site; ne pas maintenir de façade de classe historique sans usage démontré.
- Le code doit rester compatible avec la version PHP réellement supportée par le plugin et par les sites consommateurs; vérifier cette contrainte avant d’utiliser une fonctionnalité récente du langage.
- Ajouter ou mettre à jour des tests pour chaque comportement modifié. Les tests doivent couvrir les contrats, pas seulement la syntaxe ou l’existence de fichiers.
- Mettre à jour `CONTEXT.md` quand l’architecture, le bootstrap ou les contrats documentés évoluent.

## Vérification

- Exécuter `php -l` sur chaque fichier PHP modifié.
- Ajouter les tests d’intégration PHPUnit par comportement dans `tests/Integration/`, en les faisant hériter de `WP_UnitTestCase` lorsque le cœur WordPress ou la base sont concernés. Éviter un fichier par classe de production.
- Exécuter `composer test` depuis le répertoire du plugin. La suite doit utiliser sa base de test dédiée, jamais la base du site.
- Pour les contrats dépendant du multisite, exécuter aussi `composer test:multisite` sur cette même base dédiée.
- Installer une fois la suite avec `composer test-install -- <nom_base_test_dediee> <utilisateur_mysql> <mot_de_passe_mysql> <hote_mysql> 7.1.5`. L’installateur cible WordPress 7.1.5 par défaut et protège le fichier de configuration généré.
- Utiliser les factories WordPress pour les contenus nécessaires; le framework nettoie les données entre les tests. Restaurer les globals et filtres modifiés manuellement.
- Exécuter la suite de tests documentée dans `CONTEXT.md`.
- Pour les changements de bootstrap, config ou hooks, vérifier le comportement avec WordPress et les dépendances concernées; signaler clairement les environnements qui n’ont pas pu être reproduits.
- Ne pas lancer de formatage ou de réécriture sur `includes/vendor/`.
