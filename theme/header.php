<?php
/**
 * The header for our theme
 *
 * This is the template that displays the `head` element and everything up
 * until the `#content` element.
 *
 * @link https://developer.wordpress.org/themes/basics/template-files/#template-partials
 *
 * @package Nezer_Motors
 */
// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

$nm_assets = get_template_directory_uri() . '/assets';

?>
<!doctype html>
<html <?php language_attributes(); ?>>

<head>
    <meta charset="<?php bloginfo( 'charset' ); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="profile" href="https://gmpg.org/xfn/11">

    <link rel="icon" type="image/png" href="<?php echo esc_url( $nm_assets . '/favicon/favicon-96x96.png' ); ?>" sizes="96x96" />
    <link rel="icon" type="image/svg+xml" href="<?php echo esc_url( $nm_assets . '/favicon/favicon.svg' ); ?>" />
    <link rel="shortcut icon" href="<?php echo esc_url( $nm_assets . '/favicon/favicon.ico' ); ?>" />
    <link rel="apple-touch-icon" sizes="180x180" href="<?php echo esc_url( $nm_assets . '/favicon/apple-touch-icon.png' ); ?>" />
    <link rel="manifest" href="<?php echo esc_url( $nm_assets . '/favicon/site.webmanifest' ); ?>" />

    <meta name="theme-color" content="#ffffff" media="(prefers-color-scheme: light)" />
    <meta name="theme-color" content="#09090b" media="(prefers-color-scheme: dark)" />
    <meta name="apple-mobile-web-app-title" content="Nezer Motors" />
    <meta name="application-name" content="Nezer Motors" />
    <meta name="google-site-verification" content="F76VOUhnmwj4YFousuUAGHVrVY1qBgT46bVSL1lBlXI" />
    <?php wp_head(); ?>
</head>

<body <?php body_class(); ?>>

    <?php wp_body_open(); ?>

    <div id="page">
        <a href="#content" class="sr-only"><?php esc_html_e( 'Skip to content', 'nezer-motors' ); ?></a>

        <div id="content" class="bg-slate-50 dark:bg-dark-900 text-gray-900 dark:text-white font-body antialiased transition-colors duration-300">

            <?php get_template_part( 'template-parts/layout/header', 'content' ); ?>

            <!-- Loader Spinner HTML -->
            <div id="spinner-loader"
                class="fixed inset-0 bg-white dark:bg-gray-950 flex items-center justify-center z-[60]">
                <div class="animate-spin rounded-full h-16 w-16 border-t-4 border-gold-500"></div>
            </div>
            <noscript>
                <style>
                #spinner-loader {
                    display: none !important;
                }
                </style>
            </noscript>
