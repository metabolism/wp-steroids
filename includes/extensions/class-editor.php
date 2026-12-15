<?php

/**
 * Class
 */
class WPS_Editor {

    private $config;


    /**
     * Add custom mce css
     * @param $mce_css
     * @return string
     */
    public function tinyMceCss( $mce_css )
    {
        if( !$custom_mce_css = $this->config->get('mce.css', false) )
            $custom_mce_css = $this->config->get('mce_css', false);

        if( $custom_mce_css ){

            if ( ! empty( $mce_css ) )
                $mce_css .= ',';

            $mce_css .= $custom_mce_css;

        }

        return $mce_css;
    }


    /**
     * Allow non-breakable space
     * @param $init
     * @return array
     */
    public function tinyMceInit( $init )
    {
        $init['entities'] = '160,nbsp,38,amp,60,lt,62,gt';
        $init['entity_encoding'] = 'named';

        return $init;
    }

    /**
     * Configure Tiny MCE first line buttons
     * @param $mce_buttons
     * @return array
     */
    public function tinyMceButtons( $mce_buttons )
    {
        if( !$custom_mce_buttons = $this->config->get('mce.buttons', false) )
            $custom_mce_buttons = $this->config->get('mce_buttons', false);

        return $custom_mce_buttons ?: ['formatselect','bold','italic','underline','sup','strikethrough','bullist','numlist','blockquote','hr','alignleft',
            'aligncenter','alignright','alignjustify','link','unlink','wp_more','spellchecker','wp_adv','dfw'];
    }

    /**
     * @return void
     */
    public function cptAtAGlance() {

        // Custom post types counts
        $post_types = get_post_types(['_builtin' => false, 'public'=> true], 'objects' );

        foreach ( $post_types as $post_type ) {
            $num_posts = wp_count_posts( $post_type->name );
            $num = number_format_i18n( $num_posts->publish );
            $text = _n( $post_type->labels->singular_name, $post_type->labels->name, $num_posts->publish );
            if ( current_user_can( 'edit_posts' ) ) {
                $num = '<li class="post-count dashicons-before '.$post_type->menu_icon.'"><a href="edit.php?post_type=' . $post_type->name . '">' . $num . ' ' . $text . '</a></li>';
            }
            echo $num;
        }
    }


    /**
     * Add quick link top bar archive button
     * @param $wp_admin_bar
     */
    public function editBarMenu($wp_admin_bar)
    {
        $object = get_queried_object();

        if( is_post_type_archive() && $object && !is_admin() && current_user_can( $object->cap->edit_posts??'edit_posts' ) )
        {
            $args = [
                'id'    => 'edit',
                'title' => __t($object->labels->edit_items??'Edit items'),
                'href'  => get_admin_url( null, '/edit.php?post_type='.$object->name ),
                'meta'   => ['class' => 'ab-item']
            ];

            $wp_admin_bar->add_node( $args );
        }

        if( !is_admin() && $taxonomy = get_query_var('taxonomy_listing') )
        {
            $object = get_taxonomy($taxonomy);

            if( $object && current_user_can( $object->cap->edit_terms??'edit_terms' ) ){

                $args = [
                    'id'    => 'edit',
                    'title' => __t($object->labels->edit_items??'Edit items'),
                    'href'  => get_admin_url( null, '/edit-tags.php?taxonomy='.$object->name ),
                    'meta'   => ['class' => 'ab-item']
                ];

                $wp_admin_bar->add_node( $args );
            }
        }

        global $pagenow;

        if( is_admin() && 'edit.php' === $pagenow && isset($_GET['post_type'], $_GET['page']) && $_GET['page'] == "options_".$_GET['post_type'] ){

            $post_type = $_GET['post_type'];
            $object = get_post_type_object($post_type);

            if( $object->has_archive??false ){

                $args = [
                    'id'    => 'archive',
                    'title' => __t($object->labels->view_items??'View items'),
                    'href'  => get_post_type_archive_link($post_type),
                    'meta'   => ['class' => 'ab-item']
                ];

                $wp_admin_bar->add_node( $args );
            }
        }

        if( is_admin() && in_array($pagenow, ['edit-tags.php', 'term.php'], true) ){

            $taxonomy = get_current_screen()->taxonomy;
            $object = get_taxonomy($taxonomy);

            if( !$this->canViewTaxonomy($object) ){
                $wp_admin_bar->remove_node('view');
            }
            elseif( 'edit-tags.php' === $pagenow && !empty($object->has_archive) ){

                $wp_admin_bar->add_node([
                    'id'    => 'archive',
                    'title' => __t($object->labels->view_items??'View items'),
                    'href'  => get_taxonomy_archive_link($taxonomy),
                    'meta'  => ['class' => 'ab-item']
                ]);
            }
        }

        $wp_admin_bar->remove_node('themes');
        $wp_admin_bar->remove_node('updates');
        $wp_admin_bar->remove_node('wp-logo');

        if( in_array('edit-comments.php', (array)$this->config->get('remove_menu_page', [])) )
            $wp_admin_bar->remove_node('comments');
    }

    /**
     * Filter admin menu entries
     */
    public function adminMenu()
    {
        foreach ( (array)$this->config->get('remove_menu_page', []) as $menu )
        {
            remove_menu_page($menu);
        }

        foreach ( (array)$this->config->get('remove_submenu_page', []) as $menu=>$submenu )
        {
            if( is_array($submenu) )
                remove_submenu_page(key($submenu), reset($submenu));
            else
                remove_submenu_page($menu, $submenu);
        }

        if( !current_user_can('administrator') )
            remove_submenu_page('themes.php', 'themes.php');

        if( WP_HEADLESS && !WP_URL_MAPPING ){

            remove_submenu_page('options-general.php', 'options-reading.php');
            remove_submenu_page('options-general.php', 'options-permalink.php');
        }

        global $submenu;

        if ( isset( $submenu[ 'themes.php' ] ) )
        {
            foreach ( $submenu[ 'themes.php' ] as $index => $menu_item )
            {
                if ( in_array( 'customize', $menu_item ) )
                    unset( $submenu[ 'themes.php' ][ $index ] );
            }

            if( empty($submenu[ 'themes.php' ]) )
                remove_menu_page('themes.php');
        }
    }


    /**
     * Disable widgets
     */
    function disableDashboardWidgets()
    {
        if( !current_user_can('administrator') )
            remove_meta_box('dashboard_site_health', 'dashboard', 'normal');

        remove_meta_box( 'dashboard_incoming_links', 'dashboard', 'normal' );   // Incoming Links
        remove_meta_box( 'dashboard_plugins', 'dashboard', 'normal' );          // Plugins
        remove_meta_box( 'dashboard_quick_press', 'dashboard', 'side' );        // Quick Press
        remove_meta_box( 'dashboard_primary', 'dashboard', 'side' );            // WordPress blog
        remove_meta_box( 'dashboard_secondary', 'dashboard', 'side' );          // Other WordPress News
        remove_action( 'welcome_panel', 'wp_welcome_panel' );                // Remove WordPress Welcome Panel
    }


    /**
     * add Custom css
     */
    function customAdminStyle()
    {
        wp_enqueue_style('wps-admin', WPS_PLUGIN_URL.'public/css/admin.css', [], WPS_VERSION);
        wp_enqueue_style('wps-admin-bar', WPS_PLUGIN_URL.'public/css/admin_bar.css', [], WPS_VERSION);
    }

    /**
     * add Custom js
     */
    function customAdminScripts()
    {
        wp_enqueue_script('wps-admin', WPS_PLUGIN_URL.'public/js/admin.js', ['jquery', 'jquery-ui-resizable'], WPS_VERSION, true);

        $object = [
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'enable_translation' => false
        ];

        if( !is_main_site() or (defined('WP_TRANSLATE_MAIN_SITE') && WP_TRANSLATE_MAIN_SITE) ){

            if( defined('WP_GOOGLE_TRANSLATE_KEY') && WP_GOOGLE_TRANSLATE_KEY )
                $object['enable_translation'] = "google";
            elseif( defined('WP_DEEPL_KEY') && WP_DEEPL_KEY )
                $object['enable_translation'] = "deepl";
        }

        wp_localize_script( 'wps-admin', 'wps', $object );
    }


    /**
     * add Custom css
     */
    function addCustomLoginHeader()
    {
        echo '<link rel="stylesheet" href="'.WPS_PLUGIN_URL.'public/css/login.css"/>';
    }


    /**
     * Bootstraps the Customize experience on the server-side.
     * see : https://developer.wordpress.org/reference/classes/wp_customize_manager/
     */
    function customizeRegister($wp_customize)
    {
        foreach ($this->config->get('wp_customize.remove_section',[]) as $section_name ){

            $wp_customize->remove_section($section_name);
        }

        foreach ($this->config->get('wp_customize.add_section',[]) as $section_name=>$args ){

            $wp_customize->add_section($section_name, $args);
        }

        foreach ($this->config->get('wp_customize.add_setting',[]) as $setting_name=>$args ){

            $wp_customize->add_setting($setting_name, $args);
        }

        foreach ($this->config->get('wp_customize.add_control',[]) as $id=>$args ){

            $wp_customize->add_control( new WP_Customize_Color_Control( $wp_customize, $id, $args ) );
        }
    }

    /**
     * Update editor role
     */
    public function adminInit()
    {
        $role_object = get_role( 'editor' );

        if( !$role_object->has_cap('edit_theme_options') )
            $role_object->add_cap( 'edit_theme_options' );

    }

    /**
     * @param $actions
     * @param $post
     * @return mixed
     */
    public function rowActions($actions, $post ) {

        $post_type_object = get_post_type_object(get_post_type($post));

        if (!$post_type_object->query_var && !$post_type_object->_builtin)
            unset($actions['view']);

        return $actions;
    }

    private function canViewTaxonomy($taxonomy): bool
    {
        $post_types = $taxonomy->object_type ?? [];
        $current = get_current_screen()->post_type ?? $_POST['post_type'] ?? null;

        // A shared taxonomy can have a different archive for each post type.
        if( in_array($current, $post_types, true) )
            $post_types = [$current];

        foreach( $post_types as $post_type ){
            // WordPress serves the posts index even when has_archive is false.
            if( 'post' === $post_type || !empty(get_post_type_object($post_type)->has_archive) )
                return true;
        }

        return false;
    }

    public function termRowActions($actions, $term)
    {
        if( isset($actions['view']) && !$this->canViewTaxonomy(get_taxonomy($term->taxonomy)) )
            unset($actions['view']);

        return $actions;
    }

    /**
     * @param $results
     * @param $query
     * @return mixed
     */
    function linkQueryTermLinking($results, $query ) {

        foreach ($results as &$entry) {

            if( $parent = get_post_parent($entry['ID']) )
                $entry['title'] = '<b>'.$parent->post_title.'</b> — '.$entry['title'];
        }

        if( !($query['s']??false) ){

            if( !($query['offset']??0) ){

                $post_types = get_post_types( array( 'has_archive' => true ), 'objects' );

                foreach ($post_types as $post_type=>$args){

                    $pt_obj = get_post_type_object($post_type);

                    array_unshift($results, [
                        'ID' => $post_type,
                        'title' => trim(esc_html(strip_tags($pt_obj->labels->name))),
                        'permalink' => get_post_type_archive_link($post_type),
                        'info' => __('Post archive')
                    ]);
                }

                $taxonomies = get_taxonomies( array( 'has_archive' => true ), 'objects' );

                foreach ($taxonomies as $taxonomy=>$args){

                    $pt_obj = get_taxonomy($taxonomy);

                    array_unshift($results, [
                        'ID' => $taxonomy,
                        'title' => trim(esc_html(strip_tags($pt_obj->labels->name))),
                        'permalink' => get_taxonomy_archive_link($taxonomy),
                        'info' => __('Term archive')
                    ]);
                }
            }

            return $results;
        }

        $taxonomies = get_taxonomies(['publicly_queryable' => true]);

        $terms = get_terms( $taxonomies, [
            'name__like' => $query['s'],
            'number'     => 20,
            'hide_empty' => true,
        ]);

        $charset = get_bloginfo('charset');

        //* Terms
        if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
            foreach ($terms as $term) {
                $results[] = [
                    'ID' => 'term-' . $term->term_id,
                    'title' => html_entity_decode($term->name, ENT_QUOTES, $charset),
                    'permalink' => get_term_link($term->term_id, $term->taxonomy),
                    'info' => get_taxonomy($term->taxonomy)->labels->singular_name,
                ];
            }
        }

        $match = '/' . remove_accents( $query['s'] ) . '/i';

        foreach( $query['post_type'] as $post_type ) {

            $pt_obj = get_post_type_object($post_type);

            if ($pt_obj->has_archive !== false) {

                if (preg_match($match, remove_accents($pt_obj->labels->name)) > 0) {
                    $results[] = [
                        'ID' => $post_type,
                        'title' => trim(esc_html(strip_tags($pt_obj->labels->name))),
                        'permalink' => get_post_type_archive_link($post_type),
                        'info' => __('Post archive')
                    ];
                }
            }
        }

        return $results;
    }

    /**
     * @param $mimes
     * @return mixed
     */
    public function uploadMimes($mimes )
    {
        $mimes['json'] = 'text/plain';

        return $mimes;
    }

    /**
     * @param $classes
     * @return mixed
     */
    public function addBodyClass($classes)
    {
        $data = get_userdata( get_current_user_id() );

        $caps = [];

        foreach($data->allcaps as $cap=>$value)
            $caps[] = $value ? $cap : 'no-'.$cap;

        $roles = $this->config->get('role', []);

        foreach ($data->roles as $role){

            if( $capabilities = $roles[$role]['capabilities']??false ){

                foreach ($capabilities as $cap=>$value)
                    $caps[] = $value ? $cap : 'no-'.$cap;
            }
        }

        $caps = array_unique($caps);

        global $post;
        $current_screen = get_current_screen();

        if($current_screen->base === 'post' && $post){

            $classes .= ' single-'.$post->post_type;
            $classes .= ' post-status-' . $post->post_status;

            if ( $template_slug = get_page_template_slug( $post->ID ) ) {

                $classes .= " {$post->post_type}-template";
                $template_parts = explode( '/', $template_slug );

                foreach ( $template_parts as $part )
                    $classes .= " {$post->post_type}-template-" . sanitize_html_class( str_replace( array( '.', '/' ), '-', basename( $part, '.php' ) ) );

                $classes .= " {$post->post_type}-template-" . sanitize_html_class( str_replace( '.', '-', $template_slug ) );
            }
        }

        return implode(' ', $caps).$classes.(WP_HEADLESS?' headless':'').(WP_URL_MAPPING?' url-mapping':'');
    }

    /**
     * @return void
     */
    public function add_meta_boxes($post_type)
    {
        $current_screen = get_current_screen();

        if( current_user_can( 'edit_others_posts' ) && post_type_supports( $post_type, 'sticky' ) && $current_screen->is_block_editor() ){

            add_meta_box('wps_settings', __('Settings'), function($post) {

                $sticky_checkbox_checked = is_sticky( $post->post_id ) ? 'checked="checked"' : '';
                echo '<div id="sticky-span" style="margin-left:0"><input id="sticky" name="sticky" type="checkbox" value="sticky" ' . $sticky_checkbox_checked . ' /> <label for="sticky" class="selectit">' . __( 'Make this post sticky' ) . '</label><br /></div>';

            } , null, 'side', 'high');
        }
    }

    /**
     * @return void
     */
    public function post_submitbox_misc_actions($post)
    {
        $current_screen = get_current_screen();

        if( current_user_can( 'edit_others_posts' ) && post_type_supports( $post->post_type, 'sticky' ) && !$current_screen->is_block_editor() ){

            $sticky_checkbox_checked = is_sticky( $post->post_id ) ? 'checked="checked"' : '';
            echo '<div class="misc-pub-section misc-pub-section-sticky"><input id="sticky" name="sticky" type="checkbox" value="sticky" ' . $sticky_checkbox_checked . ' /> <label for="sticky" class="selectit">' . __( 'Make this post sticky' ) . '</label><br /></div>';
        }
    }

    /**
     * @param $term_links
     * @param $taxonomy
     * @param $terms
     * @return void
     */
    public function filterTaxonomyLinks($term_links, $taxonomy, $terms)
    {
        $term_links_count = count($term_links);

        if( $term_links_count > 2 ){

            $term_list = strip_tags(implode(', ', $term_links));

            $term_links = array_slice($term_links, -2);
            $term_links[] = '<span class="taxonomy-more" title="'.esc_attr($term_list).'">'.__('and').' '.($term_links_count-2).' '.__('more').'…</span>';
        }
        
        return $term_links;
    }

    /**
     * Editor constructor.
     */
    public function __construct()
    {
        global $_config;

        $this->config = $_config;

        add_action( 'wp_before_admin_bar_render', function() {
            global $wp_admin_bar;
            $wp_admin_bar->remove_menu('customize');
        } );

        if( is_admin() )
        {
            add_filter( 'post_column_taxonomy_links', [$this, 'filterTaxonomyLinks'], 10, 3);
            add_filter( 'upload_mimes', [$this, 'uploadMimes']);
            add_filter( 'wp_link_query', [$this, 'linkQueryTermLinking'], 99, 2);
            add_filter( 'mce_buttons', [$this, 'tinyMceButtons']);
            add_filter( 'post_row_actions', [$this, 'rowActions'], 10, 2);
            add_filter( 'page_row_actions', [$this, 'rowActions'], 10, 2);
            add_filter( 'tag_row_actions', [$this, 'termRowActions'], 10, 2);
            add_filter( 'admin_body_class', [$this, 'addBodyClass']);
            add_filter( 'tiny_mce_before_init', [$this,'tinyMceInit']);
            add_filter( 'mce_css', [$this,'tinyMceCss']);

            add_filter( 'mce_external_plugins', function ( $plugins ) {
                $plugins['table'] = WPS_PLUGIN_URL.'public/js/tinymce/table.plugin.min.js';
                $plugins['small'] = WPS_PLUGIN_URL.'public/js/tinymce/small.plugin.min.js';
                return $plugins;
            });

            add_action( 'add_meta_boxes', [$this, 'add_meta_boxes'] );
            add_action( 'post_submitbox_misc_actions', [$this, 'post_submitbox_misc_actions'] );
            add_action( 'admin_menu', [$this, 'adminMenu'], 99);
            add_action( 'wp_dashboard_setup', [$this, 'disableDashboardWidgets']);
            add_action( 'admin_enqueue_scripts', [$this, 'customAdminStyle'], 99);
            add_action( 'admin_print_footer_scripts', [$this, 'customAdminScripts']);
            add_action( 'admin_init', [$this, 'adminInit'] );
            add_action( 'dashboard_glance_items', [$this, 'cptAtAGlance'] );
        }
        else{

            add_action('init', function (){

                if( is_admin_bar_showing() )
                    wp_enqueue_style('wps-admin-bar', WPS_PLUGIN_URL.'public/css/admin_bar.css', [], WPS_VERSION);

            }, 99);
        }

        add_action( 'password_protected_login_head', [$this, 'addCustomLoginHeader']);
        add_action( 'login_head', [$this, 'addCustomLoginHeader']);
        add_action( 'customize_register', [$this, 'customizeRegister'], 15);
        add_action( 'admin_bar_menu', [$this, 'editBarMenu'], 81);
    }
}
