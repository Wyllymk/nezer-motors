<?php
/**
 * One-click theme updates from GitHub releases.
 *
 * The distributable nezer-motors.zip is published as an asset on
 * each GitHub release (built by `npm run bundle`). This file makes that
 * release appear under Dashboard → Updates so the theme can be updated with
 * one click — no plugins, no FTP.
 *
 * The design rule here is that a failure must never masquerade as success.
 * A theme update check is one HTTP request to GitHub, and it can fail for
 * reasons the site owner cannot see: the repository is private and the API
 * answers 404 for anonymous requests, a token expired, or the rate limit was
 * hit. If those were treated as "no update", the theme would simply never
 * update again and nothing would say so. So:
 *
 *   - the last release that was read *successfully* is persisted separately
 *     and is never overwritten by a failure, so a blip cannot hide a pending
 *     update;
 *   - failures are recorded, backed off for 15 minutes lest we hammer GitHub,
 *     surfaced as an admin notice and explained under Tools → Site Health.
 *
 * @package nezer-motors
 */

defined( 'ABSPATH' ) || exit;

/*
 * Option: the last release read successfully, with the time it was read.
 * Written only on success. Never cleared by a failure.
 */
const NM_UPDATER_RELEASE_OPTION = 'nm_updater_release';

/*
 * Option: details of the most recent failed check.
 */
const NM_UPDATER_FAILURE_OPTION = 'nm_updater_failure';

/*
 * Option: timestamp before which no new check will be attempted.
 */
const NM_UPDATER_BACKOFF_OPTION = 'nm_updater_backoff';

/*
 * Transient: the current lookup result, success or failure sentinel.
 */
const NM_UPDATER_TRANSIENT = 'nm_github_release';

/*
 * How long a successful lookup is reused.
 */
const NM_UPDATER_CACHE_TTL = 6 * HOUR_IN_SECONDS;

/*
 * How long a failed lookup is reused, and how long to wait before retrying.
 */
const NM_UPDATER_BACKOFF_TTL = 15 * MINUTE_IN_SECONDS;

/**
 * GitHub repository that publishes the theme releases.
 *
 * The repository is private, so an anonymous request answers 404 — see
 * nm_updater_token() below. Override the default with
 * `define( 'NM_GITHUB_REPO', 'owner/repo' )` in wp-config.php if the theme
 * is ever forked elsewhere.
 *
 * @return string "owner/repo".
 */
function nm_updater_repo(): string {
	if ( defined( 'NM_GITHUB_REPO' ) && is_string( NM_GITHUB_REPO ) && '' !== NM_GITHUB_REPO ) {
		return trim( NM_GITHUB_REPO, '/' );
	}

	return 'wyllymk/nezer-motors';
}

/**
 * The theme slug this updater manages.
 *
 * This is the directory name the release zip unpacks to (`npm run zip` writes
 * nezer-motors.zip from the theme folder) and the name the update
 * transient uses for this theme. It is deliberately NOT compared against the
 * stylesheet string: a git checkout can legitimately be installed as
 * `themes/nezer-motors/theme/` (the repo root holds the theme in a
 * nested `theme/` folder), in which case WordPress reports the stylesheet as
 * `nezer-motors/theme`. Slugs inside the update transient must stay
 * whatever WordPress reports, so identity is decided by directory instead —
 * see nm_updater_is_this_theme().
 *
 * @return string
 */
function nm_updater_slug(): string {
	return 'nezer-motors';
}

/**
 * Whether the given theme is the one this updater ships inside.
 *
 * The updater file itself is the strongest identity available: the theme's
 * resolved template directory must be the directory this file lives in. That
 * holds for both `themes/nezer-motors/` (a release-zip install) and
 * `themes/nezer-motors/theme/` (a git checkout), and it keeps the
 * updater from offering changes to a different theme on the same site.
 *
 * @param WP_Theme|null $theme Theme to test.
 * @return bool
 */
function nm_updater_is_this_theme( $theme ): bool {
	if ( ! $theme instanceof WP_Theme ) {
		return false;
	}

	$self = wp_normalize_path( dirname( __DIR__ ) );
	if ( wp_normalize_path( (string) $theme->get_template_directory() ) === $self ) {
		return true;
	}

	// Directory comparison can be defeated by symlinked theme roots; the
	// TextDomain travels with the code and survives that.
	return nm_updater_slug() === $theme->get( 'TextDomain' );
}

/**
 * Resolve the optional GitHub token.
 *
 * A private repository answers 404 to anonymous requests, so a read-only
 * token is required for the updater to see any release at all. The canonical
 * constant is `NM_GITHUB_TOKEN`; `NM_THEME_GITHUB_TOKEN` is honoured as a
 * fallback. Either may also be provided as an environment variable.
 *
 * @return string Token, or an empty string when none is configured.
 */
function nm_updater_token(): string {
	foreach ( array( 'NM_GITHUB_TOKEN', 'NM_THEME_GITHUB_TOKEN' ) as $constant ) {
		if ( defined( $constant ) && is_string( constant( $constant ) ) ) {
			$value = trim( (string) constant( $constant ) );
			if ( '' !== $value ) {
				return $value;
			}
		}
	}

	foreach ( array( 'NM_GITHUB_TOKEN', 'NM_THEME_GITHUB_TOKEN' ) as $env_name ) {
		$env = getenv( $env_name );
		if ( is_string( $env ) && '' !== trim( $env ) ) {
			return trim( $env );
		}
	}

	return '';
}

/**
 * Record a failed check and start the backoff window.
 *
 * @param string $message Human-readable reason.
 * @param int    $status  HTTP status, or 0 when the request never completed.
 * @return void
 */
function nm_updater_record_failure( string $message, int $status = 0 ): void {
	update_option(
		NM_UPDATER_FAILURE_OPTION,
		array(
			'message' => $message,
			'status'  => $status,
			'time'    => time(),
			'token'   => '' !== nm_updater_token(),
		),
		false
	);

	update_option( NM_UPDATER_BACKOFF_OPTION, time() + NM_UPDATER_BACKOFF_TTL, false );

	// Sentinel: the cached value is present but there is no release in it.
	set_transient( NM_UPDATER_TRANSIENT, array(), NM_UPDATER_BACKOFF_TTL );
}

/**
 * Record a successful check, clearing the failure state.
 *
 * @param array<string,mixed> $release Release details.
 * @return void
 */
function nm_updater_record_success( array $release ): void {
	$release['checked'] = time();

	update_option( NM_UPDATER_RELEASE_OPTION, $release, false );
	delete_option( NM_UPDATER_FAILURE_OPTION );
	delete_option( NM_UPDATER_BACKOFF_OPTION );

	set_transient( NM_UPDATER_TRANSIENT, $release, NM_UPDATER_CACHE_TTL );
}

/**
 * Details of the last failed check, if the newest check failed.
 *
 * A failure that predates a later success is not reported: it has been
 * resolved and showing it would be misleading.
 *
 * @return array{message:string,status:int,time:int,token:bool}|null
 */
function nm_updater_last_failure(): ?array {
	$failure = get_option( NM_UPDATER_FAILURE_OPTION );
	if ( ! is_array( $failure ) || empty( $failure['message'] ) ) {
		return null;
	}

	$release = get_option( NM_UPDATER_RELEASE_OPTION );
	if ( is_array( $release ) && ! empty( $release['checked'] ) && $release['checked'] > $failure['time'] ) {
		return null;
	}

	return $failure;
}

/**
 * Whether the backoff window is currently open.
 *
 * @return bool
 */
function nm_updater_is_backed_off(): bool {
	return time() < (int) get_option( NM_UPDATER_BACKOFF_OPTION, 0 );
}

/**
 * Ask GitHub for the newest release.
 *
 * Updates the persisted state (success or failure) as a side effect, and
 * caches the outcome so repeat calls in the update cycle are cheap.
 *
 * @return array{name:string,zip:string,url:string}|null Release, or null.
 */
function nm_updater_fetch_release(): ?array {
	if ( nm_updater_is_backed_off() ) {
		return null;
	}

	$repo = nm_updater_repo();
	$url  = 'https://api.github.com/repos/' . $repo . '/releases/latest';

	$response = wp_remote_get(
		$url,
		array(
			'timeout' => 10,
			'headers' => array(
				'Accept'     => 'application/vnd.github+json',
				// Anonymous requests are rate-limited to 60/hour and answer 404
				// for a private repository, so identify ourselves either way.
				'User-Agent' => 'WordPress/' . get_bloginfo( 'version' ) . '; ' . home_url( '/' ),
			),
		)
	);

	if ( is_wp_error( $response ) ) {
		nm_updater_record_failure( $response->get_error_message(), 0 );
		return null;
	}

	$status = (int) wp_remote_retrieve_response_code( $response );

	if ( 200 !== $status ) {
		$message = sprintf( 'GitHub answered HTTP %d for %s.', $status, $repo );
		if ( 404 === $status ) {
			$message .= '' === nm_updater_token()
				? ' A 404 usually means the repository is private (or has no published release yet). Define NM_GITHUB_TOKEN in wp-config.php with a read-only token so the theme can read its own releases.'
				: ' The repository, the token, or a published release is missing — check the token\'s access to this repository.';
		} elseif ( 403 === $status ) {
			$message .= ' This is usually the API rate limit; a token raises it from 60 to 5000 requests per hour.';
		}

		nm_updater_record_failure( $message, $status );
		return null;
	}

	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( ! is_array( $data ) || empty( $data['tag_name'] ) ) {
		nm_updater_record_failure( 'GitHub returned a release without a tag name.', $status );
		return null;
	}

	$release = array(
		// "v1.2.3" -> "1.2.3" so it compares against the style.css version.
		'name' => ltrim( (string) $data['tag_name'], 'v' ),
		'zip'  => '',
		'url'  => (string) ( $data['html_url'] ?? '' ),
	);

	$asset_name = nm_updater_slug() . '.zip';

	foreach ( (array) ( $data['assets'] ?? array() ) as $asset ) {
		if ( ( $asset['name'] ?? '' ) === $asset_name && ! empty( $asset['url'] ) ) {
			// Download through the API so private repositories can use the same
			// optional token as the release metadata request.
			$release['zip'] = (string) $asset['url'];
			break;
		}
	}

	if ( '' === $release['zip'] ) {
		nm_updater_record_failure(
			sprintf( 'Release %s has no %s asset attached, so it cannot be installed.', $release['name'], $asset_name ),
			$status
		);
		return null;
	}

	nm_updater_record_success( $release );

	return $release;
}

/**
 * Best-known release details.
 *
 * A fresh cached result wins. When the cache is cold the updater must ask
 * GitHub again — falling straight back to the stored release would serve
 * whatever the *first* lookup ever saw, forever, so a release published
 * later simply never appeared as an update. Only when GitHub cannot be read
 * does the last release that was read successfully win, so a failed check
 * never hides a pending update.
 *
 * @return array{name:string,zip:string,url:string}|null
 */
function nm_updater_latest_release(): ?array {
	$cached = get_transient( NM_UPDATER_TRANSIENT );

	if ( is_array( $cached ) && ! empty( $cached['name'] ) ) {
		return $cached;
	}

	// Cache is cold: the six-hour window expired, or a screen (Check Again,
	// Themes, after an upgrade) deliberately cleared it. `fetch_release()`
	// honours the 15-minute backoff, persists the outcome, and returns null
	// when GitHub could not be read, so a burst of page loads costs at most
	// one request per backoff window and one per cache window.
	$fresh = nm_updater_fetch_release();
	if ( is_array( $fresh ) && ! empty( $fresh['name'] ) ) {
		return $fresh;
	}

	// The lookup failed, or is inside the backoff window. Fall back to the
	// last good read so a blip cannot hide a pending update.
	$known = get_option( NM_UPDATER_RELEASE_OPTION );
	if ( is_array( $known ) && ! empty( $known['name'] ) && ! empty( $known['zip'] ) ) {
		return $known;
	}

	return null;
}

/**
 * Offer the latest GitHub release as a theme update when it is newer.
 *
 * Only offered while this theme is the active theme, which keeps the check
 * harmless if the theme is installed on a site running something else.
 *
 * @param object $transient Update transient.
 * @return object
 */
function nm_updater_maybe_update( $transient ) {
	if ( empty( $transient->checked ) ) {
		return $transient;
	}

	$theme = wp_get_theme();
	if ( ! nm_updater_is_this_theme( $theme ) ) {
		return $transient;
	}

	$release = nm_updater_latest_release();
	if ( ! $release || empty( $release['zip'] ) ) {
		return $transient;
	}

	$current_version = $theme->get( 'Version' );
	if ( ! $current_version || version_compare( $release['name'], $current_version, '<=' ) ) {
		return $transient;
	}

	$transient->response[ $theme->get_stylesheet() ] = array(
		'theme'        => $theme->get_stylesheet(),
		'new_version'  => $release['name'],
		'url'          => $release['url'],
		'package'      => $release['zip'],
		'requires'     => $theme->get( 'RequiresWP' ),
		'requires_php' => $theme->get( 'RequiresPHP' ),
	);

	return $transient;
}
add_filter( 'pre_set_site_transient_update_themes', 'nm_updater_maybe_update' );
// Replace stale package URLs already stored by WordPress, including metadata
// created before this updater started using the authenticated asset API URL.
add_filter( 'site_transient_update_themes', 'nm_updater_maybe_update' );

/**
 * Install the release into the directory the running theme lives in.
 *
 * WordPress derives the install directory from the release zip's top-level
 * folder (`nezer-motors`), which is correct for a site that
 * installed the theme from that zip — but wrong for the documented git
 * install, where the repo root sits at `themes/nezer-motors/` and
 * the stylesheet is the nested `themes/nezer-motors/theme/`. Left
 * alone, `clear_destination` would delete the whole checkout (`.git`,
 * sources, everything) and the active stylesheet would then be missing, so
 * the site falls back to a default theme.
 *
 * Pointing `destination` at the installed theme directory replaces exactly
 * the files WordPress is running, in both layouts — the release zip carries
 * the same file set as the nested theme folder either way. Core already
 * backs that folder up under `upgrade-temp-backup/` before touching it, so a
 * failed install is still rolled back.
 *
 * @param array<string,mixed> $options Options passed to the upgrader.
 * @return array<string,mixed>
 */
function nm_updater_package_options( array $options ): array {
	$hook = isset( $options['hook_extra'] ) && is_array( $options['hook_extra'] )
		? $options['hook_extra']
		: array();

	if (
		( $hook['type'] ?? '' ) !== 'theme'
		|| ( $hook['action'] ?? '' ) !== 'update'
		|| empty( $hook['theme'] )
	) {
		return $options;
	}

	$theme = wp_get_theme( $hook['theme'] );
	if ( ! nm_updater_is_this_theme( $theme ) ) {
		return $options;
	}

	$options['destination'] = $theme->get_stylesheet_directory();

	return $options;
}
add_filter( 'upgrader_package_options', 'nm_updater_package_options' );

/**
 * Show the release notes link on the Themes screen.
 *
 * Registered on the generic `theme_action_links` filter rather than the
 * per-stylesheet variant, because the stylesheet string is not fixed (see
 * nm_updater_is_this_theme()). The identity guard keeps it on this theme's
 * row only, and using one filter avoids adding the link twice.
 *
 * @param array         $links Action links for the theme.
 * @param WP_Theme|null $theme Theme the row belongs to.
 * @return array
 */
function nm_updater_theme_links( $links, $theme = null ) {
	if ( null !== $theme && ! nm_updater_is_this_theme( $theme ) ) {
		return $links;
	}

	$release = nm_updater_latest_release();
	if ( $release && ! empty( $release['url'] ) ) {
		$links[] = sprintf(
			'<a href="%s" target="_blank" rel="noopener">Release notes</a>',
			esc_url( $release['url'] )
		);
	}

	// Core hides its own "Enable auto-updates" link until the theme shows up
	// in the update transient, which only happens after this updater has
	// talked to GitHub. This switch is always present, so the setting stays
	// reachable from the first install onwards.
	$links[] = nm_updater_auto_update_link( $theme );

	return $links;
}
add_filter( 'theme_action_links', 'nm_updater_theme_links', 10, 2 );

/**
 * Auto-update switch for this theme.
 *
 * WordPress stores per-theme auto-update state in the `auto_update_themes`
 * site option — an array of stylesheet slugs — and layers the
 * `auto_update_theme` filter on top of it. Keeping a second, theme-owned
 * switch beside that would create two sources of truth: the core "Enable
 * auto-updates" link would flip one setting while the theme read the other.
 * So the core option *is* the setting; this theme only adds a link that flips
 * it, and the `auto_update_theme` filter makes the answer authoritative for
 * this stylesheet even when the rest of the option list disagrees.
 *
 * @param WP_Theme|null $theme Theme to read.
 * @return bool True when auto-updates are switched on for the theme.
 */
function nm_auto_updates_enabled( $theme ): bool {
	if ( ! $theme instanceof WP_Theme ) {
		return false;
	}

	return in_array(
		(string) $theme->get_stylesheet(),
		array_map( 'strval', (array) get_site_option( 'auto_update_themes', array() ) ),
		true
	);
}

/**
 * Turn the auto-update switch on or off for one theme.
 *
 * @param WP_Theme $theme    Theme to change.
 * @param bool     $enabled  Whether auto-updates should run.
 * @return void
 */
function nm_set_auto_updates( $theme, bool $enabled ): void {
	if ( ! $theme instanceof WP_Theme ) {
		return;
	}

	$stylesheet = (string) $theme->get_stylesheet();
	$auto       = array_values(
		array_filter( array_map( 'strval', (array) get_site_option( 'auto_update_themes', array() ) ) )
	);

	if ( $enabled ) {
		if ( ! in_array( $stylesheet, $auto, true ) ) {
			$auto[] = $stylesheet;
		}
	} else {
		$auto = array_values( array_diff( $auto, array( $stylesheet ) ) );
	}

	update_site_option( 'auto_update_themes', $auto );
}

/**
 * The "Auto-updates" action link shown on the Themes screen.
 *
 * @param WP_Theme|null $theme Theme the row belongs to.
 * @return string Link markup, empty when there is nothing to toggle.
 */
function nm_updater_auto_update_link( $theme ): string {
	if ( ! $theme instanceof WP_Theme || ! nm_updater_is_this_theme( $theme ) ) {
		return '';
	}

	$enabled = nm_auto_updates_enabled( $theme );
	$url     = wp_nonce_url(
		admin_url(
			'admin-post.php?action=nm_toggle_auto_update&theme=' . rawurlencode( $theme->get_stylesheet() )
		),
		'nm_auto_update'
	);

	return sprintf(
		'<a href="%s">%s</a>',
		esc_url( $url ),
		$enabled
			? esc_html__( 'Auto-updates: On — turn off', 'nezer-motors' )
			: esc_html__( 'Auto-updates: Off — turn on', 'nezer-motors' )
	);
}

/**
 * Handle the auto-update switch.
 *
 * @return void
 */
function nm_updater_toggle_auto_update() {
	if ( ! current_user_can( 'switch_themes' ) && ! current_user_can( 'manage_options' ) ) {
		wp_die(
			esc_html__( 'You do not have permission to change theme updates.', 'nezer-motors' ),
			'',
			array( 'response' => 403 )
		);
	}

	check_admin_referer( 'nm_auto_update' );

	// A stylesheet is a relative path (`nezer-motors/theme`), so
	// `sanitize_key` would eat the slash; `validate_file()` is what blocks
	// traversal.
	$stylesheet = isset( $_GET['theme'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['theme'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified by check_admin_referer() above.
	$theme      = ( '' !== $stylesheet && false === validate_file( $stylesheet ) )
		? wp_get_theme( $stylesheet )
		: wp_get_theme();

	if ( ! nm_updater_is_this_theme( $theme ) ) {
		wp_die(
			esc_html__( 'Unknown theme.', 'nezer-motors' ),
			'',
			array( 'response' => 400 )
		);
	}

	nm_set_auto_updates( $theme, ! nm_auto_updates_enabled( $theme ) );

	wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'themes.php' ) );
	exit;
}
add_action( 'admin_post_nm_toggle_auto_update', 'nm_updater_toggle_auto_update' );

/**
 * Apply the switch.
 *
 * Without this the option would only ever be half of the story: sites that
 * enable theme auto-updates globally (or a future core default) would still
 * leave this theme out unless its slug happened to be in the list.
 *
 * @param bool  $update Whether WordPress decided to update.
 * @param mixed $item   Theme object from the automatic updater.
 * @return bool Filtered decision.
 */
function nm_updater_filter_auto_update( $update, $item = null ) {
	$stylesheet = is_object( $item ) && isset( $item->theme ) ? (string) $item->theme : '';

	if ( '' === $stylesheet ) {
		return $update;
	}

	$theme = wp_get_theme( $stylesheet );

	if ( ! nm_updater_is_this_theme( $theme ) ) {
		return $update;
	}

	return nm_auto_updates_enabled( $theme );
}
add_filter( 'auto_update_theme', 'nm_updater_filter_auto_update', 20, 2 );

/**
 * Forget the cached lookup so the next check queries GitHub again.
 *
 * @param bool $reset_backoff Whether to also close the backoff window. True
 *                            for an explicit request (the Check Again button
 *                            or a finished upgrade), false when we are simply
 *                            refreshing a screen.
 * @return void
 */
function nm_updater_clear_cache( bool $reset_backoff = false ): void {
	delete_transient( NM_UPDATER_TRANSIENT );

	if ( $reset_backoff ) {
		delete_option( NM_UPDATER_BACKOFF_OPTION );
	}
}

/**
 * A manual check (Dashboard → Updates → Check Again) always queries GitHub.
 *
 * @return void
 */
function nm_updater_manual_check(): void {
	nm_updater_clear_cache( true );
}
add_action( 'load-update-core.php', 'nm_updater_manual_check' );

/**
 * Opening the Themes screen refreshes the comparison without closing the
 * backoff window, so browsing wp-admin cannot hammer a failing GitHub.
 *
 * @return void
 */
function nm_updater_refresh_on_themes_screen(): void {
	nm_updater_clear_cache( false );
}
add_action( 'load-themes.php', 'nm_updater_refresh_on_themes_screen' );

/**
 * After an upgrade, forget everything so the next check is authoritative.
 *
 * @param WP_Upgrader $upgrader Upgrader instance.
 * @return void
 */
function nm_updater_after_upgrade( $upgrader ): void {
	unset( $upgrader );
	nm_updater_clear_cache( true );
	delete_option( NM_UPDATER_FAILURE_OPTION );
}
add_action( 'upgrader_process_complete', 'nm_updater_after_upgrade' );

/**
 * Explain a failed update check on the screen where it matters.
 *
 * Without this, a private repository with no token looks identical to "the
 * theme is up to date" — the site would silently stop receiving updates.
 *
 * @return void
 */
function nm_updater_admin_notice(): void {
	$screen = get_current_screen();
	if ( ! $screen || ! in_array( $screen->id, array( 'themes', 'update-core' ), true ) ) {
		return;
	}

	if ( ! current_user_can( 'install_themes' ) ) {
		return;
	}

	$failure = nm_updater_last_failure();
	if ( ! $failure ) {
		return;
	}

	printf(
		'<div class="notice notice-warning"><p><strong>%s</strong> %s</p><p>%s</p></div>',
		esc_html__( 'Nezer Motors theme update check failed.', 'nezer-motors' ),
		esc_html( $failure['message'] ),
		wp_kses(
			sprintf(
				/* translators: 1: time ago, 2: Site Health screen URL */
				__( 'Last checked %1$s. Full detail is under <a href="%2$s">Tools → Site Health</a>.', 'nezer-motors' ),
				esc_html( human_time_diff( (int) $failure['time'], time() ) . ' ' . __( 'ago', 'nezer-motors' ) ),
				esc_url( admin_url( 'site-health.php' ) )
			),
			array( 'a' => array( 'href' => array() ) )
		)
	);
}
add_action( 'admin_notices', 'nm_updater_admin_notice' );

/**
 * Surface the updater's state under Tools → Site Health.
 *
 * @param array<string,array<string,mixed>> $tests Registered tests.
 * @return array<string,array<string,mixed>>
 */
function nm_updater_site_health( $tests ) {
	$tests['direct']['nm_updater'] = array(
		'label' => __( 'Nezer Motors theme update channel', 'nezer-motors' ),
		'test'  => 'nm_updater_site_health_test',
	);

	return $tests;
}
add_filter( 'site_status_tests', 'nm_updater_site_health' );

/**
 * Build the Site Health test result.
 *
 * @return array<string,mixed>
 */
function nm_updater_site_health_test(): array {
	$repo      = nm_updater_repo();
	$installed = wp_get_theme()->get( 'Version' );
	$failure   = nm_updater_last_failure();
	$known     = get_option( NM_UPDATER_RELEASE_OPTION );
	$has_token = '' !== nm_updater_token();

	if ( $failure ) {
		return array(
			'label'       => __( 'The theme cannot check for updates', 'nezer-motors' ),
			'status'      => 'recommended',
			'badge'       => array(
				'label' => __( 'Security', 'nezer-motors' ),
				'color' => 'orange',
			),
			'description' => sprintf(
				'<p>%s</p><p>%s</p>',
				esc_html( $failure['message'] ),
				sprintf(
					$has_token
						/* translators: 1: installed version, 2: GitHub repository. */
						? esc_html__( 'Installed version: %1$s. Repository: %2$s.', 'nezer-motors' )
						/* translators: 1: installed version, 2: GitHub repository. */
						: esc_html__( 'Installed version: %1$s. Repository: %2$s. No NM_GITHUB_TOKEN is defined, so a private repository cannot be read.', 'nezer-motors' ),
					esc_html( (string) $installed ),
					esc_html( $repo )
				)
			),
			'test'        => 'nm_updater',
		);
	}

	$description = is_array( $known ) && ! empty( $known['name'] ) && ! empty( $known['checked'] )
		? sprintf(
			/* translators: 1: release version, 2: time ago, 3: installed version */
			__( 'The newest release found is %1$s (read %2$s ago). Installed version: %3$s.', 'nezer-motors' ),
			$known['name'],
			human_time_diff( (int) $known['checked'], time() ),
			$installed
		)
		: __( 'No successful lookup has been recorded yet.', 'nezer-motors' );

	return array(
		'label'       => __( 'The theme can check for updates', 'nezer-motors' ),
		'status'      => 'good',
		'badge'       => array(
			'label' => __( 'Security', 'nezer-motors' ),
			'color' => 'blue',
		),
		'description' => sprintf( '<p>%s</p>', esc_html( $description ) ),
		'test'        => 'nm_updater',
	);
}

/**
 * Suppress WordPress's false update error when another request finished first.
 *
 * The AJAX updater reports `up_to_date` when the update transient no longer
 * contains this theme. If another request has just installed the release, the
 * server's `oldVersion` is already the release version and the response can
 * safely be presented as a success.
 *
 * @param string $hook_suffix Current admin page.
 * @return void
 */
function nm_updater_admin_script( string $hook_suffix ): void {
	if ( ! in_array( $hook_suffix, array( 'themes.php', 'customize.php' ), true ) ) {
		return;
	}

	$release = nm_updater_latest_release();
	if ( ! $release || empty( $release['name'] ) ) {
		return;
	}

	wp_enqueue_script( 'updates' );

	$config = wp_json_encode(
		array(
			'slug'          => nm_updater_slug(),
			'version'       => $release['name'],
			'latestMessage' => __( 'The theme is at the latest version.', 'nezer-motors' ),
		)
	);

	wp_add_inline_script( 'updates', 'window.nmThemeUpdate = ' . $config . ';', 'before' );

	wp_add_inline_script(
		'updates',
		"(function (updates) {
			if (!updates || !updates.updateThemeError || !updates.updateThemeSuccess || !window.nmThemeUpdate) {
				return;
			}
			function normalizeResponse(response) {
				if (response && typeof response.responseText === 'string') {
					try {
						response = JSON.parse(response.responseText);
					} catch (error) {
						return response;
					}
				} else if (typeof response === 'string') {
					try {
						response = JSON.parse(response);
					} catch (error) {
						return response;
					}
				}
				if (response && response.data && response.success === false) {
					return response.data;
				}
				return response;
			}
			var originalError = updates.updateThemeError;
			updates.updateThemeError = function (response) {
				response = normalizeResponse(response);
				if (
					response &&
					response.slug === window.nmThemeUpdate.slug &&
					(response.errorCode === 'up_to_date' || response.errorMessage === window.nmThemeUpdate.latestMessage) &&
					response.oldVersion === window.nmThemeUpdate.version
				) {
					response.newVersion = response.oldVersion;
					updates.updateThemeSuccess(response);
					return;
				}
				originalError(response);
			};
		})(window.wp && wp.updates);",
		'after'
	);
}
add_action( 'admin_enqueue_scripts', 'nm_updater_admin_script' );

/**
 * Extra HTTP header for the GitHub download so private repos work too.
 *
 * @param array<string,mixed> $args HTTP request arguments.
 * @param string              $url  Request URL.
 * @return array<string,mixed>
 */
function nm_updater_http_args( $args, $url ) {
	$repo_api_url = 'https://api.github.com/repos/' . nm_updater_repo();
	if ( 0 === strpos( $url, $repo_api_url ) ) {
		if ( false !== strpos( $url, '/releases/assets/' ) ) {
			$args['headers']['Accept'] = 'application/octet-stream';
		}

		$token = nm_updater_token();
		if ( '' !== $token ) {
			$args['headers']['Authorization'] = 'Bearer ' . $token;
		}
	}
	return $args;
}
add_filter( 'http_request_args', 'nm_updater_http_args', 10, 2 );
