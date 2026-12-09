<?php
/**
 * Nezer Motors — inc/seo.php
 *
 * One place for search and social metadata:
 *   • per-page <title>
 *   • meta description
 *   • canonical URL
 *   • Open Graph + Twitter Card tags (title, description, 1200×630 image)
 *   • noindex for the coming-soon page
 *
 * @package nezer-motors
 */

defined( 'ABSPATH' ) || exit;

// Core would print a second canonical tag; this file prints its own.
remove_action( 'wp_head', 'rel_canonical' );

/* ============================================================
   DATA
============================================================ */

/**
 * Default description used when a page has no better one.
 *
 * @return string
 */
function nm_seo_default_description() : string {
	return __( "Nezer Motors is Nyeri's trusted automotive group. AutoCare Express at Kingongo does mechanical repairs, engine overhaul, suspension and shocks. QwikFix at Shell Kingongo does tyres, wheel alignment, batteries and oil changes. Open Mon-Sat, 8AM-5PM.", 'nezer-motors' );
}

/**
 * Share image URL. Uses the post thumbnail when there is one.
 *
 * @return string
 */
function nm_seo_image() : string {
	if ( is_singular() && has_post_thumbnail() ) {
		$src = wp_get_attachment_image_src( get_post_thumbnail_id(), 'nm-hero' );
		if ( $src && ! empty( $src[0] ) ) {
			return $src[0];
		}
	}

	return get_template_directory_uri() . '/assets/img/og-default.jpg';
}

/**
 * Page titles for the pages this theme ships.
 *
 * @return string Empty string when the page has no override.
 */
function nm_seo_title() : string {
	if ( is_front_page() ) {
		return __( 'Nezer Motors — Car Servicing, Tyres & Auto Repair in Nyeri, Kenya', 'nezer-motors' );
	}
	if ( is_page( 'about' ) ) {
		return __( "About Nezer Motors — Nyeri's Automotive Service Group", 'nezer-motors' );
	}
	if ( is_page( 'contact' ) ) {
		return __( 'Contact Nezer Motors — Nyeri | AutoCare Express & QwikFix', 'nezer-motors' );
	}
	if ( is_page( 'qwikfix' ) ) {
		return __( 'QwikFix Nyeri — Tyres, Wheel Alignment & Batteries at Shell Kingongo', 'nezer-motors' );
	}
	if ( is_page( array( 'autocare-express', 'autocare' ) ) ) {
		return __( 'AutoCare Express Nyeri — Mechanical Repairs, Engine Overhaul & Suspension', 'nezer-motors' );
	}

	return '';
}

/**
 * Page descriptions for the pages this theme ships.
 *
 * @return string Empty string when the page has no override.
 */
function nm_seo_description() : string {
	if ( is_front_page() ) {
		return nm_seo_default_description();
	}
	if ( is_page( 'contact' ) ) {
		return __( 'Contact Nezer Motors in Nyeri. Call AutoCare Express on 0733 204 672 or QwikFix on 0701 104 644, or send us a message from the website. Open Monday to Saturday, 8AM-5PM.', 'nezer-motors' );
	}
	if ( is_page( 'about' ) ) {
		return __( "Nezer Motors is Nyeri's trusted automotive group. Two branches, expert technicians, genuine parts and honest service at AutoCare Express and QwikFix.", 'nezer-motors' );
	}
	if ( is_page( 'qwikfix' ) ) {
		return __( 'QwikFix at Shell Kingongo, Nyeri-Nyahururu Road: wheel balancing and alignment, tyres, batteries, oil change and car accessories. Call 0701 104 644.', 'nezer-motors' );
	}
	if ( is_page( array( 'autocare-express', 'autocare' ) ) ) {
		return __( 'AutoCare Express at Kingongo, Nyeri: mechanical repairs, engine overhaul, suspension and shocks by expert technicians. Call 0733 204 672.', 'nezer-motors' );
	}
	if ( is_singular() ) {
		$excerpt = get_the_excerpt();
		if ( $excerpt ) {
			return wp_strip_all_tags( $excerpt );
		}
	}
	if ( is_home() && get_bloginfo( 'description' ) ) {
		return get_bloginfo( 'description' );
	}

	return nm_seo_default_description();
}

/**
 * Canonical URL for the current view.
 *
 * @return string Empty string when there should be no canonical tag.
 */
function nm_seo_canonical() : string {
	if ( is_front_page() ) {
		return home_url( '/' );
	}
	if ( is_singular() ) {
		return get_permalink() ?: '';
	}
	if ( is_home() ) {
		$page = (int) get_query_var( 'paged' );
		return $page > 1 ? get_pagenum_link( $page ) : home_url( '/' );
	}
	if ( is_category() || is_tag() || is_tax() || is_post_type_archive() ) {
		$link = get_pagenum_link( max( 1, (int) get_query_var( 'paged' ) ) );
		return $link ? $link : '';
	}

	return '';
}

/* ============================================================
   OUTPUT
============================================================ */

/**
 * Prints description, canonical, Open Graph and Twitter Card tags.
 */
function nm_seo_head() : void {
	$description = nm_seo_description();
	$canonical   = nm_seo_canonical();
	$image       = nm_seo_image();
	$title       = wp_get_document_title();

	if ( $description ) {
		printf( '<meta name="description" content="%s">' . "\n", esc_attr( $description ) );
	}

	if ( $canonical ) {
		printf( '<link rel="canonical" href="%s">' . "\n", esc_url( $canonical ) );
	}

	printf( '<meta property="og:site_name" content="%s">' . "\n", esc_attr( get_bloginfo( 'name' ) ) );
	printf( '<meta property="og:locale" content="%s">' . "\n", esc_attr( get_locale() ) );
	printf( '<meta property="og:type" content="%s">' . "\n", is_single() ? 'article' : 'website' );
	printf( '<meta property="og:title" content="%s">' . "\n", esc_attr( $title ) );
	printf( '<meta property="og:description" content="%s">' . "\n", esc_attr( $description ) );
	if ( $canonical ) {
		printf( '<meta property="og:url" content="%s">' . "\n", esc_url( $canonical ) );
	}
	printf( '<meta property="og:image" content="%s">' . "\n", esc_url( $image ) );
	printf( '<meta property="og:image:width" content="1200">' . "\n" );
	printf( '<meta property="og:image:height" content="630">' . "\n" );
	printf( '<meta property="og:image:alt" content="%s">' . "\n", esc_attr( $title ) );

	printf( '<meta name="twitter:card" content="summary_large_image">' . "\n" );
	printf( '<meta name="twitter:title" content="%s">' . "\n", esc_attr( $title ) );
	printf( '<meta name="twitter:description" content="%s">' . "\n", esc_attr( $description ) );
	printf( '<meta name="twitter:image" content="%s">' . "\n", esc_url( $image ) );
}
add_action( 'wp_head', 'nm_seo_head', 4 );

/**
 * Use the custom page titles, and keep " | Nezer Motors" off them.
 *
 * @param string $title Title from WordPress.
 * @return string
 */
function nm_seo_document_title( $title ) {
	$custom = nm_seo_title();
	return $custom ? $custom : $title;
}
add_filter( 'pre_get_document_title', 'nm_seo_document_title' );

/**
 * LocalBusiness schema for the two branch pages.
 */
function nm_seo_schema() : void {
	if ( is_page( 'qwikfix' ) ) {
		nm_local_business_schema( 'qwikfix' );
	} elseif ( is_page( array( 'autocare-express', 'autocare' ) ) ) {
		nm_local_business_schema( 'autocare' );
	}
}
add_action( 'wp_head', 'nm_seo_schema', 6 );

/**
 * Do not let search engines index the placeholder page.
 *
 * @param array $robots Robots directives.
 * @return array
 */
function nm_seo_robots( $robots ) {
	if ( is_page( 'coming-soon' ) ) {
		$robots['noindex']  = true;
		$robots['nofollow'] = true;
	}
	return $robots;
}
add_filter( 'wp_robots', 'nm_seo_robots' );
