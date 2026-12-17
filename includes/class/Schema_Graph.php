<?php

class WPS_Schema_Graph
{
    protected function getConfig()
    {
        global $_config;

        if ( ! $_config || ! is_singular() ) {
            return null;
        }

        $schema = $_config->get( 'post_type.' . get_post_type() . '.schema', false );

        if ( is_string( $schema ) ) {
            return [ 'entity' => $schema ];
        }

        return is_array( $schema ) ? $schema : null;
    }

    public function filterWebPage( $data )
    {
        $cfg = $this->getConfig();

        if ( ! empty( $cfg['page_type'] ) ) {
            $data['@type'] = $cfg['page_type'];
        }

        return $data;
    }

    public function filterGraph( $graph, $context )
    {
        $cfg = $this->getConfig();
        if ( empty( $cfg['entity'] ) ) {
            return $graph;
        }

        $page_id  = $this->findIdByType( $graph, [ 'WebPage', 'ItemPage', 'CollectionPage', 'AboutPage', 'ContactPage', 'FAQPage', 'ProfilePage' ] ) ?: $context->canonical;
        $entities = ( is_string( $cfg['entity'] ) || isset( $cfg['entity']['type'] ) ) ? [ $cfg['entity'] ] : (array) $cfg['entity'];

        foreach ( $entities as $entity_cfg ) {
            $node = $this->buildEntity( $entity_cfg, $graph, $context, $page_id );
            if ( $node && ! $this->findIdByType( $graph, $node['@type'] ) ) {
                $graph[] = $node;
                $this->setMainEntity( $graph, $page_id, $node['@id'] );
            }
        }

        return $graph;
    }

    protected function buildEntity( $cfg, array $graph, $context, $page_id )
    {
        $cfg  = is_string( $cfg ) ? [ 'type' => $cfg ] : $cfg;
        $type = $cfg['type'] ?? null;
        if ( ! $type ) {
            return null;
        }

        $post_id = get_the_ID();
        $primary = is_array( $type ) ? reset( $type ) : $type;
        $org_id  = $this->findIdByType( $graph, 'Organization' );
        $org_ref = $org_id ? [ '@id' => $org_id ] : [ '@type' => 'Organization', 'name' => get_bloginfo( 'name' ), 'url' => home_url( '/' ) ];

        $node = [
            '@type'            => $type,
            '@id'              => $context->canonical . '#' . ( $cfg['id_fragment'] ?? strtolower( $primary ) ),
            'url'              => $context->canonical,
            'inLanguage'       => get_bloginfo( 'language' ),
            'isPartOf'         => [ '@id' => $page_id ],
            'mainEntityOfPage' => [ '@id' => $page_id ],
        ];

        if ( $post_id && in_array( $primary, [ 'Article', 'NewsArticle', 'BlogPosting', 'TechArticle', 'Report' ], true ) ) {
            $node['headline']      = wp_strip_all_tags( get_the_title( $post_id ) );
            $node['datePublished'] = get_the_date( DATE_W3C, $post_id );
            $node['dateModified']  = get_the_modified_date( DATE_W3C, $post_id );
            $node['publisher']     = $org_ref;
            $node['author']        = $this->resolveAuthor( $cfg, $graph, $post_id, $org_ref );
        } else {
            if ( $post_id ) {
                $node['name'] = wp_strip_all_tags( get_the_title( $post_id ) );
            }
            if ( $primary === 'Service' && $org_id ) {
                $node['provider'] = [ '@id' => $org_id ];
            }
        }

        $img_id = $context->canonical . '#primaryimage';
        if ( in_array( $img_id, array_column( $graph, '@id' ), true ) ) {
            $node['image'] = [ '@id' => $img_id ];
        }

        foreach ( (array) ( $cfg['properties'] ?? [] ) as $k => $v ) {
            $val = $this->resolveValue( $v, $post_id, $context );
            if ( $val !== '' && $val !== null ) {
                $node[ $k ] = $val;
            }
        }

        return apply_filters( 'wps_schema_entity_node', $node, $cfg, $post_id, $context );
    }

    protected function resolveAuthor( array $cfg, array $graph, $post_id, $org_ref )
    {
        global $_config;

        $mode      = $cfg['author'] ?? null;
        $author_id = (int) get_post_field( 'post_author', $post_id );
        $use_user  = $mode === 'person' || ( $mode !== 'organization' && post_type_supports( get_post_type( $post_id ), 'author' ) );

        if ( ! $use_user || $author_id <= 0 || ! ( $user = get_userdata( $author_id ) ) ) {
            return $org_ref;
        }

        if ( $person_id = $this->findIdByType( $graph, 'Person' ) ) {
            return [ '@id' => $person_id ];
        }

        $removed_rewrites  = (array) ( $_config ? $_config->get( 'rewrite_rules.remove', [] ) : [] );
        $archives_disabled = in_array( 'author', $removed_rewrites, true )
            || ( class_exists( 'WPSEO_Options' ) && \WPSEO_Options::get( 'disable-author', false ) );

        $author = [ '@type' => 'Person', 'name' => $user->display_name ];
        if ( ! $archives_disabled ) {
            $author['url'] = get_author_posts_url( $author_id );
        }

        return $author;
    }

    protected function resolveValue( $val, $post_id, $context )
    {
        if ( is_array( $val ) ) {
            return array_map( fn( $v ) => $this->resolveValue( $v, $post_id, $context ), $val );
        }
        if ( ! is_string( $val ) ) {
            return $val;
        }
        if ( $post_id && preg_match( '/^\{meta:([\w-]+)\}$/', $val, $m ) ) {
            return get_post_meta( $post_id, $m[1], true );
        }

        return strtr( $val, [
            '{title}'        => $post_id ? wp_strip_all_tags( get_the_title( $post_id ) ) : '',
            '{excerpt}'      => $post_id ? wp_strip_all_tags( get_the_excerpt( $post_id ) ) : '',
            '{canonical}'    => $context->canonical,
            '{site_url}'     => $context->site_url,
            '{organization}' => trailingslashit( home_url() ) . '#organization',
        ] );
    }

    protected function findIdByType( array $graph, $types )
    {
        $targets = (array) $types;
        foreach ( $graph as $piece ) {
            if ( array_intersect( $targets, (array) ( $piece['@type'] ?? [] ) ) ) {
                return $piece['@id'] ?? true;
            }
        }
        return null;
    }

    protected function setMainEntity( array &$graph, $page_id, $entity_id )
    {
        foreach ( $graph as &$piece ) {
            if ( ( $piece['@id'] ?? '' ) === $page_id && empty( $piece['mainEntity'] ) ) {
                $piece['mainEntity'] = [ '@id' => $entity_id ];
                return;
            }
        }
    }
}