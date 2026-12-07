<?php
/**
 * WP-CLI commands for the rebuild.
 *
 * Kept compatible with PHP 7.4: the WP Engine SSH Gateway can run an older
 * PHP than the website does.
 *
 * @package Velocity_Kadence
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tools for the Velocity rebuild.
 */
class Velocity_CLI {

	/**
	 * Front-end post types from the old Kadence and Beaver Builder builds.
	 * Every post of these types is removed.
	 *
	 * @var string[]
	 */
	const POST_TYPES_TO_REMOVE = array(
		'kadence_element',
		'kadence_header',
		'kadence_navigation',
		'kadence_query',
		'kadence_query_card',
		'kadence_conversions',
		'wp_block',
		'wp_navigation',
		'wp_global_styles',
		'custom_css',
		'fl-builder-template',
		'fl-theme-layout',
		'fl-builder-history',
	);

	/**
	 * Synced patterns that code depends on. Never removed.
	 * "Insights CTA" is read by the velocity-insights plugin.
	 *
	 * @var string[]
	 */
	const PROTECTED_BLOCK_TITLES = array( 'Insights CTA' );

	/**
	 * Kadence posts of the careers listing and job pages, moved to the new
	 * theme and kept. Post type => titles.
	 *
	 * @var array
	 */
	const PROTECTED_POSTS = array(
		'kadence_element'    => array( 'Careers Single', 'Career Breadcrumb row' ),
		'kadence_query'      => array( 'Careers' ),
		'kadence_query_card' => array( 'Career' ),
	);

	/**
	 * Published pages that are removed instead of emptied.
	 *
	 * @var string[]
	 */
	const PAGE_SLUGS_TO_REMOVE = array( 'example-content' );

	/**
	 * Pages whose content is left untouched. Legal text, and the careers
	 * listing, which was moved to the new theme as it was.
	 *
	 * @var string[]
	 */
	const PAGE_SLUGS_TO_KEEP = array( 'privacy', 'terms-of-use', 'careers' );

	/**
	 * Pages whose address changes with the new site. Old slug => new slug.
	 * From the client's URL list. See rename_pages().
	 *
	 * @var array
	 */
	const PAGE_SLUG_CHANGES = array(
		'contact-us'        => 'contact',
		'mortgage-programs' => 'loan-programs',
		'broker-toolkit'    => 'broker-tools',
		'featured-investment-property-loans' => 'featured-deals',
		// A page under another one: the whole path, old and new. Only its last
		// part changes.
		'loan-programs/flex-i-o' => 'loan-programs/flex-io',
	);

	/**
	 * A page by its slug in the new site, or by the slug it had before
	 * `wp velocity rename-pages` ran.
	 *
	 * @param string $slug New slug.
	 * @return WP_Post|null
	 */
	private function page( $slug ) {
		$page = get_page_by_path( $slug );
		$old  = array_search( $slug, self::PAGE_SLUG_CHANGES, true );

		if ( ! $page && $old ) {
			$page = get_page_by_path( $old );
		}

		return $page ? $page : null;
	}

	/**
	 * Options that hold the old design. Backed up to a file, then deleted.
	 *
	 * Kadence Blocks rebuilds its two options from the active palette on the
	 * next page load, so they show up again on a later dry run. That is expected.
	 *
	 * @var string[]
	 */
	const OPTIONS_TO_REMOVE = array(
		'kadence_global_palette',
		'kadence_blocks_colors',
		'kadence_blocks_design_tokens_palette_sync',
		'theme_mods_kadence-child',
		'theme_mods_velocity-bb-child',
		'theme_mods_twentyseventeen',
	);

	/**
	 * Whether changes are applied. False means dry run.
	 *
	 * @var bool
	 */
	private $execute = false;

	/**
	 * Whether posts are deleted permanently instead of trashed.
	 *
	 * @var bool
	 */
	private $force = false;

	/**
	 * Removes the old front end and keeps all the content.
	 *
	 * Without --execute it only reports what it would do.
	 *
	 * What it removes:
	 * - Kadence Elements, header, navigations, queries, query cards and popups.
	 * - Synced patterns, old global styles and Additional CSS.
	 * - Beaver Builder layouts, templates and their post meta.
	 * - Draft pages and the pages listed as obsolete.
	 * - Classic nav menus.
	 * - The saved palette and the old themes' Customizer settings.
	 *
	 * What it empties: every other published page keeps its ID, URL and SEO
	 * data, and loses its content and its per-page Kadence settings.
	 *
	 * What it never touches: posts, custom post types, taxonomies, media,
	 * forms, form entries, users, plugin settings, the Privacy and Terms pages.
	 *
	 * ## OPTIONS
	 *
	 * [--execute]
	 * : Apply the changes. Requires the velocity-kadence theme to be active.
	 *
	 * [--force]
	 * : Delete posts permanently instead of moving them to the trash.
	 *
	 * ## EXAMPLES
	 *
	 *     wp velocity cleanup
	 *     wp velocity cleanup --execute
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 */
	public function cleanup( $args, $assoc_args ) {
		$this->execute = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'execute', false );
		$this->force   = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'force', false );

		if ( $this->execute && 'velocity-kadence' !== get_stylesheet() ) {
			WP_CLI::error( 'Activate the velocity-kadence theme first. Running this with the old theme active would wipe its live settings.' );
		}

		WP_CLI::log( $this->execute ? 'EXECUTING. Changes are being applied.' : 'DRY RUN. Nothing is changed. Add --execute to apply.' );
		WP_CLI::log( 'Site: ' . home_url() . ' | Active theme: ' . get_stylesheet() );

		if ( $this->execute ) {
			$this->backup_options();
		}

		$totals = array(
			'Old front-end posts removed' => $this->remove_front_end_posts(),
			'Pages removed'               => $this->remove_pages(),
			'Pages emptied'               => $this->empty_pages(),
			'Beaver Builder meta rows'    => $this->remove_beaver_meta(),
			'Nav menus removed'           => $this->remove_nav_menus(),
			'Options removed'             => $this->remove_options(),
		);

		WP_CLI::log( '' );
		WP_CLI::log( '== Summary ==' );
		foreach ( $totals as $label => $count ) {
			WP_CLI::log( sprintf( '%-30s %d', $label, $count ) );
		}

		if ( $this->execute ) {
			wp_cache_flush();
			WP_CLI::success( 'Cleanup applied.' );
		} else {
			WP_CLI::success( 'Dry run finished. Nothing was changed.' );
		}
	}

	/**
	 * Creates the header, the menus and the footer as Kadence block content.
	 *
	 * This builds the first version of each, so every environment starts from
	 * the same point. After that they are edited in the block editor:
	 * - Header: Kadence, Header, "Global Header".
	 * - Menus: Kadence, Navigation.
	 * - Footer: Kadence, Elements, "Global Footer".
	 *
	 * Without --execute it only reports what it would do. Anything that
	 * already exists is left alone, so editor changes are never overwritten.
	 *
	 * ## OPTIONS
	 *
	 * [--execute]
	 * : Create what is missing.
	 *
	 * [--force]
	 * : Also rebuild what already exists. This DISCARDS changes made in the
	 * editor to the header, the menus and the footer.
	 *
	 * [--menus]
	 * : Only the menus. The header and the footer are left as they are. With
	 * --force, this is how a link changed in Velocity_Seed::menu() reaches
	 * the menus: they are rebuilt, and changes made to them in the editor
	 * are lost.
	 *
	 * ## EXAMPLES
	 *
	 *     wp velocity seed-chrome
	 *     wp velocity seed-chrome --execute
	 *     wp velocity seed-chrome --menus --force --execute
	 *
	 * @subcommand seed-chrome
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 */
	public function seed_chrome( $args, $assoc_args ) {
		$this->execute = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'execute', false );
		$this->force   = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'force', false );
		$menus_only    = ! empty( $assoc_args['menus'] );

		foreach ( array( 'kadence_header', 'kadence_navigation', 'kadence_element' ) as $type ) {
			if ( ! post_type_exists( $type ) ) {
				WP_CLI::error( 'Post type ' . $type . ' is not registered. Kadence Blocks and Kadence Pro must be active.' );
			}
		}

		WP_CLI::log( $this->execute ? 'EXECUTING.' : 'DRY RUN. Nothing is changed. Add --execute to apply.' );
		if ( $this->force ) {
			WP_CLI::warning( $menus_only ? '--force: existing menus are rebuilt. Editor changes to them are lost.' : '--force: existing header, menus and footer are rebuilt. Editor changes to them are lost.' );
		}

		$ids = array();

		WP_CLI::log( '' );
		WP_CLI::log( '== Menus ==' );
		foreach ( Velocity_Seed::navigations() as $key => $nav ) {
			$meta = array();
			foreach ( $nav['meta'] as $name => $value ) {
				$meta[ '_kad_navigation_' . $name ] = $value;
			}

			$items       = $nav['items'];
			$ids[ $key ] = $this->seed_post(
				$key,
				'kadence_navigation',
				$nav['title'],
				static function ( $post_id ) use ( $items ) {
					return Velocity_Seed::navigation_content( $post_id, $items );
				},
				$meta
			);
		}

		if ( $menus_only ) {
			if ( $this->execute ) {
				wp_cache_flush();
				WP_CLI::success( 'Menus are in place. The header and the footer were not touched.' );
			} else {
				WP_CLI::success( 'Dry run finished. Nothing was changed.' );
			}
			return;
		}

		WP_CLI::log( '' );
		WP_CLI::log( '== Header ==' );
		$header_id = $this->seed_post(
			'header',
			'kadence_header',
			'Global Header',
			static function ( $post_id ) use ( $ids ) {
				return Velocity_Seed::header_content( $post_id, $ids['nav-header'] );
			},
			array(
				'_kad_header_background'             => array(
					'type'  => 'normal',
					'color' => 'palette3',
				),
				// Sticky on every size; the main row shrinks from 103 (72 on
				// tablet and mobile) as the page scrolls. See docs/components.md.
				'_kad_header_isSticky'               => '1',
				'_kad_header_shrinkMain'             => true,
				'_kad_header_shrinkMainHeight'       => '72',
				'_kad_header_shrinkMainHeightTablet' => '56',
				'_kad_header_shrinkMainHeightMobile' => '56',
				'_kad_header_backgroundSticky'       => array(
					'type'  => 'normal',
					'color' => 'palette3',
				),
			)
		);

		WP_CLI::log( '' );
		WP_CLI::log( '== Footer ==' );
		$this->seed_post(
			'footer',
			'kadence_element',
			'Global Footer',
			static function ( $post_id ) use ( $ids ) {
				return Velocity_Seed::footer_content( $post_id, $ids );
			},
			array(
				'_kad_element_type'              => 'default',
				'_kad_element_hook'              => 'replace_footer',
				'_kad_element_hook_priority'     => 10,
				'_kad_element_show_conditionals' => '[{"rule":"general|site","select":"all","ids":[],"subRule":"","subSelection":[],"mustMatch":false}]',
			)
		);

		if ( $this->execute ) {
			// Tell the Kadence theme to render the block header instead of its own.
			set_theme_mod( 'blocks_header', true );
			set_theme_mod( 'blocks_header_id', $header_id );
			wp_cache_flush();
			WP_CLI::success( 'Header, menus and footer are in place. Edit them in the block editor from now on.' );
		} else {
			WP_CLI::success( 'Dry run finished. Nothing was changed.' );
		}
	}

	/**
	 * Fills the home page with its sections as block content.
	 *
	 * It writes to the page set as the front page in Settings, Reading.
	 * Without --execute it only reports what it would do. A home page that
	 * already has content is left alone, so editor work is never overwritten.
	 *
	 * ## OPTIONS
	 *
	 * [--execute]
	 * : Write the content if the page is empty.
	 *
	 * [--force]
	 * : Replace the content even if the page has some. This DISCARDS what is
	 * there. WordPress keeps the old version as a revision.
	 *
	 * ## EXAMPLES
	 *
	 *     wp velocity seed-home
	 *     wp velocity seed-home --execute
	 *
	 * @subcommand seed-home
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 */
	public function seed_home( $args, $assoc_args ) {
		$this->execute = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'execute', false );
		$this->force   = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'force', false );

		$page_id = (int) get_option( 'page_on_front' );
		$page    = $page_id ? get_post( $page_id ) : null;

		if ( ! $page || 'page' !== $page->post_type ) {
			WP_CLI::error( 'No front page is set in Settings, Reading.' );
		}

		WP_CLI::log( $this->execute ? 'EXECUTING.' : 'DRY RUN. Nothing is changed. Add --execute to apply.' );
		WP_CLI::log( sprintf( 'Front page: #%d "%s", %d bytes of content.', $page_id, $page->post_title, strlen( $page->post_content ) ) );

		if ( '' !== trim( $page->post_content ) && ! $this->force ) {
			WP_CLI::success( 'The page already has content. Left as it is.' );
			return;
		}

		if ( ! $this->execute ) {
			WP_CLI::success( 'Dry run finished. The page would be filled.' );
			return;
		}

		wp_update_post(
			array(
				'ID'           => $page_id,
				'post_content' => wp_slash( Velocity_Home::content( $page_id, $this->seed_queries( 'home', Velocity_Home::queries() ) ) ),
			)
		);

		WP_CLI::success( 'Home page content written. Edit it in the block editor from now on.' );
	}

	/**
	 * Fills the Contact page with its sections as block content.
	 *
	 * It writes to the page with the slug "contact": the heading, the ways
	 * to reach Velocity, the contact form and the offices map. Each office's
	 * address is looked up in the US Census Bureau geocoder to place its pin.
	 *
	 * Without --execute it only reports what it would do. A page that already
	 * has content is left alone, so editor work is never overwritten.
	 *
	 * ## OPTIONS
	 *
	 * [--execute]
	 * : Write the content if the page is empty.
	 *
	 * [--force]
	 * : Replace the content even if the page has some. This DISCARDS what is
	 * there. WordPress keeps the old version as a revision.
	 *
	 * ## EXAMPLES
	 *
	 *     wp velocity seed-contact
	 *     wp velocity seed-contact --execute
	 *
	 * @subcommand seed-contact
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 */
	public function seed_contact( $args, $assoc_args ) {
		$this->execute = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'execute', false );
		$this->force   = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'force', false );

		$page = $this->page( 'contact' );

		if ( ! $page ) {
			WP_CLI::error( 'There is no page with the slug "contact".' );
		}

		WP_CLI::log( $this->execute ? 'EXECUTING.' : 'DRY RUN. Nothing is changed. Add --execute to apply.' );
		WP_CLI::log( sprintf( 'Contact page: #%d "%s", %d bytes of content.', $page->ID, $page->post_title, strlen( $page->post_content ) ) );

		if ( '' !== trim( $page->post_content ) && ! $this->force ) {
			WP_CLI::success( 'The page already has content. Left as it is.' );
			return;
		}

		if ( ! $this->execute ) {
			WP_CLI::success( 'Dry run finished. The page would be filled.' );
			return;
		}

		list( $offices, $missing ) = Velocity_Contact::offices();

		foreach ( $offices as $office ) {
			if ( '' !== $office['lat'] ) {
				WP_CLI::log( sprintf( '  office   %s: %s, %s%s', $office['city'], $office['lat'], $office['lng'], 'city' === $office['precision'] ? ' (street not found, placed on the city)' : '' ) );
			}
		}

		foreach ( $missing as $city ) {
			WP_CLI::warning( sprintf( 'Address not found for %s. It has no pin: look it up again in the block settings.', $city ) );
		}

		// How each address was found is only for this report.
		foreach ( $offices as $i => $office ) {
			unset( $offices[ $i ]['precision'] );
		}

		wp_update_post(
			array(
				'ID'           => $page->ID,
				'post_content' => wp_slash( Velocity_Contact::content( $page->ID, $offices ) ),
			)
		);

		WP_CLI::success( 'Contact page content written. Edit it in the block editor from now on.' );
	}

	/**
	 * Builds Become a Partner: the page, its thank-you page and its form.
	 *
	 * It creates the page with the slug "become-a-partner" and, under it, the
	 * page "thank-you", which search engines are asked not to list. It also
	 * creates the Gravity Form "Become a Partner", which sends the broker to
	 * the thank-you page after registering and an email to the site's admin
	 * address.
	 *
	 * The form sends nothing to Velocity's API: its webhook is added in Forms, in
	 * the form's settings, once Velocity gives its address and fields.
	 *
	 * Without --execute it only reports what it would do. A page that already
	 * has content and a form that already exists are left alone, so editor
	 * work is never overwritten.
	 *
	 * ## OPTIONS
	 *
	 * [--execute]
	 * : Create what is missing and write the content of the empty pages.
	 *
	 * [--force]
	 * : Replace the content of the two pages even if they have some. This
	 * DISCARDS what is there. WordPress keeps the old version as a revision.
	 * The form is never replaced.
	 *
	 * ## EXAMPLES
	 *
	 *     wp velocity seed-partner
	 *     wp velocity seed-partner --execute
	 *
	 * @subcommand seed-partner
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 */
	public function seed_partner( $args, $assoc_args ) {
		$this->execute = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'execute', false );
		$this->force   = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'force', false );

		if ( ! class_exists( 'GFAPI' ) ) {
			WP_CLI::error( 'Gravity Forms must be active.' );
		}

		WP_CLI::log( $this->execute ? 'EXECUTING.' : 'DRY RUN. Nothing is changed. Add --execute to apply.' );

		$page_id   = $this->seed_partner_page( Velocity_Partner::SLUG, 'Become a Partner', 0 );
		$thanks_id = $this->seed_partner_page( Velocity_Partner::THANKS_SLUG, 'Thanks for Registering', $page_id );

		if ( $thanks_id && $this->execute ) {
			// Yoast SEO: ask search engines not to list the thank-you page.
			update_post_meta( $thanks_id, '_yoast_wpseo_meta-robots-noindex', '1' );
		}

		$form_id = (int) GFFormsModel::get_form_id( VM_PARTNER_FORM_TITLE );

		if ( $form_id ) {
			WP_CLI::log( sprintf( '  keep     form  "%s" (#%d)', VM_PARTNER_FORM_TITLE, $form_id ) );
		} else {
			WP_CLI::log( sprintf( '  create   form  "%s": seven fields (the email is asked twice, the name of the AE is optional) and the consent checkbox, an email to the admin address, no webhook', VM_PARTNER_FORM_TITLE ) );

			if ( $this->execute ) {
				$form_id = GFAPI::add_form( Velocity_Partner::form( $thanks_id ) );

				if ( is_wp_error( $form_id ) ) {
					WP_CLI::error( $form_id->get_error_message() );
				}
			}
		}

		if ( ! get_option( 'rg_gforms_captcha_public_key' ) ) {
			WP_CLI::warning( 'The site has no reCAPTCHA keys (Forms > Settings > reCAPTCHA), so the form has no reCAPTCHA field. Add the field in the form once the keys are in place.' );
		}

		WP_CLI::success( $this->execute ? 'Become a Partner is in place. Edit the pages in the block editor and the form in Forms from now on.' : 'Dry run finished.' );
	}

	/**
	 * Create one of the two Become a Partner pages if it is missing, and fill
	 * it if it is empty.
	 *
	 * @param string $slug   Page slug.
	 * @param string $title  Page title.
	 * @param int    $parent ID of the page it sits under, or 0.
	 * @return int Page ID, or 0 on a dry run for a page that does not exist.
	 */
	private function seed_partner_page( $slug, $title, $parent ) {
		$thanks = Velocity_Partner::THANKS_SLUG === $slug;
		$page   = get_page_by_path( $thanks ? Velocity_Partner::SLUG . '/' . $slug : $slug );

		if ( $page && '' !== trim( $page->post_content ) && ! $this->force ) {
			WP_CLI::log( sprintf( '  keep     page  %s (#%d): it already has content', $title, $page->ID ) );
			return (int) $page->ID;
		}

		WP_CLI::log( sprintf( '  %s   page  %s', $page ? 'fill  ' : 'create', $title ) );

		if ( ! $this->execute ) {
			return $page ? (int) $page->ID : 0;
		}

		if ( $page ) {
			$page_id = (int) $page->ID;
		} else {
			$page_id = wp_insert_post(
				array(
					'post_type'   => 'page',
					'post_title'  => $title,
					'post_name'   => $slug,
					'post_parent' => (int) $parent,
					'post_status' => 'publish',
				),
				true
			);

			if ( is_wp_error( $page_id ) ) {
				WP_CLI::error( $page_id->get_error_message() );
			}
		}

		wp_update_post(
			array(
				'ID'           => $page_id,
				'post_content' => wp_slash( $thanks ? Velocity_Partner::thanks( $page_id ) : Velocity_Partner::content( $page_id ) ),
			)
		);

		return (int) $page_id;
	}

	/**
	 * Fills the About Us page with its sections as block content.
	 *
	 * It writes to the page with the slug "about", and creates that page
	 * if it does not exist. The people section lists the staff of the type
	 * "Sales Directors", and the careers section the published careers: both
	 * read what is in the admin, so they stay up to date on their own. Each is
	 * a Kadence query with its card, created here too (Kadence, Queries).
	 *
	 * Without --execute it only reports what it would do. A page that already
	 * has content is left alone, so editor work is never overwritten.
	 *
	 * ## OPTIONS
	 *
	 * [--execute]
	 * : Create the page if it is missing and write the content if it is empty.
	 *
	 * [--force]
	 * : Replace the content even if the page has some. This DISCARDS what is
	 * there. WordPress keeps the old version as a revision.
	 *
	 * ## EXAMPLES
	 *
	 *     wp velocity seed-company
	 *     wp velocity seed-company --execute
	 *
	 * @subcommand seed-company
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 */
	public function seed_company( $args, $assoc_args ) {
		$this->execute = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'execute', false );
		$this->force   = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'force', false );

		WP_CLI::log( $this->execute ? 'EXECUTING.' : 'DRY RUN. Nothing is changed. Add --execute to apply.' );

		$page = $this->page( Velocity_Company::SLUG );

		if ( $page ) {
			WP_CLI::log( sprintf( 'About Us page: #%d "%s", %d bytes of content.', $page->ID, $page->post_title, strlen( $page->post_content ) ) );
		} else {
			WP_CLI::log( sprintf( 'There is no page with the slug "%s". It would be created.', Velocity_Company::SLUG ) );
		}

		$term = get_term_by( 'name', Velocity_Company::STAFF_TYPE, 'velocity-staff-type' );

		if ( $term ) {
			WP_CLI::log( sprintf( 'People section: staff of the type "%s", %d people.', $term->name, $term->count ) );
		} else {
			WP_CLI::warning( sprintf( 'There is no staff type named "%s". The people section would list all staff.', Velocity_Company::STAFF_TYPE ) );
		}

		if ( $page && '' !== trim( $page->post_content ) && ! $this->force ) {
			WP_CLI::success( 'The page already has content. Left as it is.' );
			return;
		}

		if ( ! $this->execute ) {
			WP_CLI::success( 'Dry run finished. The page would be filled.' );
			return;
		}

		if ( $page ) {
			$page_id = (int) $page->ID;
		} else {
			$page_id = wp_insert_post(
				array(
					'post_type'   => 'page',
					'post_title'  => 'About Us',
					'post_name'   => Velocity_Company::SLUG,
					'post_status' => 'publish',
				),
				true
			);

			if ( is_wp_error( $page_id ) ) {
				WP_CLI::error( $page_id->get_error_message() );
			}

			WP_CLI::log( sprintf( '  create   page  About Us (#%d)', $page_id ) );
		}

		$queries = $this->seed_queries( 'about', Velocity_Company::queries(), $term ? (int) $term->term_id : 0 );

		wp_update_post(
			array(
				'ID'           => $page_id,
				'post_content' => wp_slash( Velocity_Company::content( $page_id, $queries ) ),
			)
		);

		WP_CLI::success( 'About Us page content written. Edit it in the block editor from now on.' );
		WP_CLI::log( 'To point the menus at it: wp velocity seed-chrome --menus --force --execute' );
	}

	/**
	 * Fills the Programs Overview page with its sections as block content.
	 *
	 * It writes to the page with the slug "loan-programs": hero, trust strip,
	 * the five uses, the four programs, the comparison table, the client
	 * profiles, the call to action and the frequently asked questions.
	 *
	 * Not to be confused with `seed-programs`, which fills in the details of
	 * each loan program in Properties, Programs.
	 *
	 * Without --execute it only reports what it would do. A page that already
	 * has content is left alone, so editor work is never overwritten.
	 *
	 * ## OPTIONS
	 *
	 * [--execute]
	 * : Write the content if the page is empty.
	 *
	 * [--force]
	 * : Replace the content even if the page has some. This DISCARDS what is
	 * there. WordPress keeps the old version as a revision.
	 *
	 * ## EXAMPLES
	 *
	 *     wp velocity seed-programs-page
	 *     wp velocity seed-programs-page --execute
	 *
	 * @subcommand seed-programs-page
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 */
	public function seed_programs_page( $args, $assoc_args ) {
		$this->execute = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'execute', false );
		$this->force   = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'force', false );

		$page = $this->page( Velocity_Programs::SLUG );

		if ( ! $page ) {
			WP_CLI::error( sprintf( 'There is no page with the slug "%s".', Velocity_Programs::SLUG ) );
		}

		WP_CLI::log( $this->execute ? 'EXECUTING.' : 'DRY RUN. Nothing is changed. Add --execute to apply.' );
		WP_CLI::log( sprintf( 'Programs Overview page: #%d "%s", %d bytes of content.', $page->ID, $page->post_title, strlen( $page->post_content ) ) );

		if ( '' !== trim( $page->post_content ) && ! $this->force ) {
			WP_CLI::success( 'The page already has content. Left as it is.' );
			return;
		}

		if ( ! $this->execute ) {
			WP_CLI::success( 'Dry run finished. The page would be filled.' );
			return;
		}

		wp_update_post(
			array(
				'ID'           => $page->ID,
				'post_content' => wp_slash( Velocity_Programs::content( $page->ID ) ),
			)
		);

		WP_CLI::success( 'Programs Overview page content written. Edit it in the block editor from now on.' );
	}

	/**
	 * Fills the Process page with its sections as block content.
	 *
	 * It writes to the page with the slug "process", and creates that page if
	 * it does not exist: hero, the people, the five steps to become a
	 * partner, the approval package, the steps of a first deal, the borrower
	 * documents, the call to action and the frequently asked questions.
	 *
	 * Without --execute it only reports what it would do. A page that already
	 * has content is left alone, so editor work is never overwritten.
	 *
	 * ## OPTIONS
	 *
	 * [--execute]
	 * : Create the page if it is missing and write the content if it is empty.
	 *
	 * [--force]
	 * : Replace the content even if the page has some. This DISCARDS what is
	 * there. WordPress keeps the old version as a revision.
	 *
	 * ## EXAMPLES
	 *
	 *     wp velocity seed-process
	 *     wp velocity seed-process --execute
	 *
	 * @subcommand seed-process
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 */
	public function seed_process( $args, $assoc_args ) {
		$this->execute = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'execute', false );
		$this->force   = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'force', false );

		WP_CLI::log( $this->execute ? 'EXECUTING.' : 'DRY RUN. Nothing is changed. Add --execute to apply.' );

		$page = get_page_by_path( Velocity_Process::SLUG );

		if ( $page ) {
			WP_CLI::log( sprintf( 'Process page: #%d "%s", %d bytes of content.', $page->ID, $page->post_title, strlen( $page->post_content ) ) );
		} else {
			WP_CLI::log( sprintf( 'There is no page with the slug "%s". It would be created.', Velocity_Process::SLUG ) );
		}

		if ( $page && '' !== trim( $page->post_content ) && ! $this->force ) {
			WP_CLI::success( 'The page already has content. Left as it is.' );
			return;
		}

		if ( ! $this->execute ) {
			WP_CLI::success( 'Dry run finished. The page would be filled.' );
			return;
		}

		if ( $page ) {
			$page_id = (int) $page->ID;
		} else {
			$page_id = wp_insert_post(
				array(
					'post_type'   => 'page',
					'post_title'  => 'Process',
					'post_name'   => Velocity_Process::SLUG,
					'post_status' => 'publish',
				),
				true
			);

			if ( is_wp_error( $page_id ) ) {
				WP_CLI::error( $page_id->get_error_message() );
			}

			WP_CLI::log( sprintf( '  create   page  Process (#%d)', $page_id ) );
		}

		wp_update_post(
			array(
				'ID'           => $page_id,
				'post_content' => wp_slash( Velocity_Process::content( $page_id ) ),
			)
		);

		WP_CLI::success( 'Process page content written. Edit it in the block editor from now on.' );
		WP_CLI::log( 'To point the menus at it: wp velocity seed-chrome --menus --force --execute' );
	}

	/**
	 * Creates the four program pages: 30-Year Fixed, Fast50, Flex I/O and
	 * Super Jumbo.
	 *
	 * Each is a page under Programs Overview (/loan-programs/), built by
	 * the same builder: hero, the program's figures, why brokers bring their
	 * deals, the terms, the clients who fit, the program's case study, the
	 * other programs, the call to action and the frequently asked questions.
	 *
	 * The case study is a Kadence query per program, with one card for the
	 * four. It lists the latest case study filed under the program in
	 * Properties, Programs, and shows nothing while there is none. So the
	 * four programs must exist there first: `wp velocity seed-programs`.
	 *
	 * Without --execute it only reports what it would do. A page that already
	 * has content is left alone, so editor work is never overwritten.
	 *
	 * ## OPTIONS
	 *
	 * [--execute]
	 * : Create the pages that are missing and write the content of the empty ones.
	 *
	 * [--force]
	 * : Replace the content even if a page has some, and rebuild the queries
	 * and their card. This DISCARDS what is there. WordPress keeps the old
	 * version of a page as a revision.
	 *
	 * [--page=<key>]
	 * : Only this program: 30-year-fixed, fast50, flex-io or super-jumbo.
	 * The other three pages and their queries are not created nor touched.
	 *
	 * ## EXAMPLES
	 *
	 *     wp velocity seed-program-pages
	 *     wp velocity seed-program-pages --execute
	 *     wp velocity seed-program-pages --page=30-year-fixed --execute
	 *
	 * @subcommand seed-program-pages
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 */
	public function seed_program_pages( $args, $assoc_args ) {
		$this->execute = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'execute', false );
		$this->force   = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'force', false );

		$parent = $this->page( Velocity_Program::PARENT_SLUG );

		if ( ! $parent ) {
			WP_CLI::error( sprintf( 'There is no page with the slug "%s" to hang the program pages from.', Velocity_Program::PARENT_SLUG ) );
		}

		$programs = Velocity_Program::programs();
		$queries  = Velocity_Program::queries();
		$only     = (string) WP_CLI\Utils\get_flag_value( $assoc_args, 'page', '' );

		if ( '' !== $only ) {
			if ( ! isset( $programs[ $only ] ) ) {
				WP_CLI::error( sprintf( 'There is no program "%s". Use one of: %s.', $only, implode( ', ', array_keys( $programs ) ) ) );
			}

			$programs = array( $only => $programs[ $only ] );
			$queries  = array( $only => $queries[ $only ] );
		}

		// Without its term a query would list the case studies of every program.
		foreach ( $programs as $program ) {
			if ( ! get_term_by( 'slug', $program['term'], Velocity_Program::TAXONOMY ) ) {
				WP_CLI::error( sprintf( 'The program "%s" is missing in Properties, Programs. Run: wp velocity seed-programs --execute', $program['name'] ) );
			}
		}

		WP_CLI::log( $this->execute ? 'EXECUTING.' : 'DRY RUN. Nothing is changed. Add --execute to apply.' );

		$queries = $this->seed_queries( 'program', $queries );
		$written = 0;

		foreach ( $programs as $key => $program ) {
			$path = $parent->post_name . '/' . $program['slug'];
			$page = get_page_by_path( $path );

			if ( $page && '' !== trim( $page->post_content ) && ! $this->force ) {
				WP_CLI::log( sprintf( '  exists   #%d  /%s/ (left as it is)', $page->ID, $path ) );
				continue;
			}

			WP_CLI::log( sprintf( '  %s  page  /%s/', $page ? 'fill   ' : 'create ', $path ) );

			if ( ! $this->execute ) {
				continue;
			}

			if ( $page ) {
				$page_id = (int) $page->ID;
			} else {
				$page_id = wp_insert_post(
					array(
						'post_type'   => 'page',
						'post_title'  => $program['name'],
						'post_name'   => $program['slug'],
						'post_parent' => $parent->ID,
						'post_status' => 'publish',
					),
					true
				);

				if ( is_wp_error( $page_id ) ) {
					WP_CLI::error( $page_id->get_error_message() );
				}
			}

			wp_update_post(
				array(
					'ID'           => $page_id,
					'post_content' => wp_slash( Velocity_Program::content( $page_id, $key, $queries[ $key ] ) ),
				)
			);

			++$written;
		}

		if ( ! $this->execute ) {
			WP_CLI::success( 'Dry run finished. Nothing was changed.' );
			return;
		}

		WP_CLI::success( sprintf( '%d program page(s) written. Edit them in the block editor from now on.', $written ) );
		WP_CLI::log( 'To point the menus at them: wp velocity seed-chrome --menus --force --execute' );
	}

	/**
	 * Fills the Broker Tools page with its sections as block content.
	 *
	 * It writes to the page with the slug "broker-tools": hero, the two
	 * forms libraries, the unlock form, the matrices, the flyers, the
	 * important links and the call to action. Each list of files is a
	 * Kadence query that reads one section of Broker Toolkit, and the
	 * command creates the seven of them with the two cards they share.
	 *
	 * Not to be confused with `seed-toolkit`, which creates the documents.
	 *
	 * Without --execute it only reports what it would do. A page that already
	 * has content is left alone, so editor work is never overwritten.
	 *
	 * ## OPTIONS
	 *
	 * [--execute]
	 * : Write the content if the page is empty.
	 *
	 * [--force]
	 * : Replace the content even if the page has some, and rebuild the
	 * queries and their cards. This DISCARDS what is there. WordPress keeps
	 * the old version of the page as a revision.
	 *
	 * ## EXAMPLES
	 *
	 *     wp velocity seed-toolkit-page
	 *     wp velocity seed-toolkit-page --execute
	 *
	 * @subcommand seed-toolkit-page
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 */
	public function seed_toolkit_page( $args, $assoc_args ) {
		$this->execute = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'execute', false );
		$this->force   = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'force', false );

		$page = $this->page( Velocity_Toolkit_Page::SLUG );

		if ( ! $page ) {
			WP_CLI::error( sprintf( 'There is no page with the slug "%s".', Velocity_Toolkit_Page::SLUG ) );
		}

		$queries = Velocity_Toolkit_Page::queries();

		// Without its section a query would list every document.
		foreach ( $queries as $query ) {
			if ( ! get_term_by( 'name', $query['term_name'][1], $query['term_name'][0] ) ) {
				WP_CLI::error( sprintf( 'The section "%s" is missing in Broker Toolkit, Sections.', $query['term_name'][1] ) );
			}
		}

		WP_CLI::log( $this->execute ? 'EXECUTING.' : 'DRY RUN. Nothing is changed. Add --execute to apply.' );
		WP_CLI::log( sprintf( 'Broker Tools page: #%d "%s", %d bytes of content.', $page->ID, $page->post_title, strlen( $page->post_content ) ) );

		if ( '' !== trim( $page->post_content ) && ! $this->force ) {
			WP_CLI::success( 'The page already has content. Left as it is.' );
			return;
		}

		$ids = $this->seed_queries( 'toolkit', $queries );

		if ( ! $this->execute ) {
			WP_CLI::success( 'Dry run finished. The page would be filled.' );
			return;
		}

		wp_update_post(
			array(
				'ID'           => $page->ID,
				'post_content' => wp_slash( Velocity_Toolkit_Page::content( $page->ID, $ids ) ),
			)
		);

		WP_CLI::success( 'Broker Tools page content written. Edit it in the block editor from now on.' );
	}

	/**
	 * Fills the Featured Deals page with its sections as block content.
	 *
	 * It writes to the page with the slug "featured-deals",
	 * and creates that page if it does not exist: hero, the figures, the
	 * gallery of deals with its filters, sort and pages, the three latest
	 * case studies, and the call to action. The gallery and the case studies
	 * are Kadence queries, which it creates with their cards.
	 *
	 * The address used to be the automatic list of deals. The must-use plugin
	 * no longer makes that list, so the page can take the address.
	 *
	 * Without --execute it only reports what it would do. A page that already
	 * has content is left alone, so editor work is never overwritten.
	 *
	 * ## OPTIONS
	 *
	 * [--execute]
	 * : Create the page if it is missing and write the content if it is empty.
	 *
	 * [--force]
	 * : Replace the content even if the page has some, and rebuild the
	 * queries and their cards. This DISCARDS what is there. WordPress keeps
	 * the old version of the page as a revision.
	 *
	 * ## EXAMPLES
	 *
	 *     wp velocity seed-deals-page
	 *     wp velocity seed-deals-page --execute
	 *
	 * @subcommand seed-deals-page
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 */
	public function seed_deals_page( $args, $assoc_args ) {
		$this->execute = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'execute', false );
		$this->force   = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'force', false );

		WP_CLI::log( $this->execute ? 'EXECUTING.' : 'DRY RUN. Nothing is changed. Add --execute to apply.' );

		$page = get_page_by_path( Velocity_Deals_Page::SLUG );

		if ( $page ) {
			WP_CLI::log( sprintf( 'Featured Deals page: #%d "%s", %d bytes of content.', $page->ID, $page->post_title, strlen( $page->post_content ) ) );
		} else {
			WP_CLI::log( sprintf( 'There is no page with the slug "%s". It would be created.', Velocity_Deals_Page::SLUG ) );
		}

		if ( $page && '' !== trim( $page->post_content ) && ! $this->force ) {
			WP_CLI::success( 'The page already has content. Left as it is.' );
			return;
		}

		$queries = $this->seed_queries( 'deals', Velocity_Deals_Page::queries() );

		if ( ! $this->execute ) {
			WP_CLI::success( 'Dry run finished. The page would be filled.' );
			return;
		}

		if ( $page ) {
			$page_id = (int) $page->ID;
		} else {
			$page_id = wp_insert_post(
				array(
					'post_type'   => 'page',
					'post_title'  => 'Featured Deals',
					'post_name'   => Velocity_Deals_Page::SLUG,
					'post_status' => 'publish',
				),
				true
			);

			if ( is_wp_error( $page_id ) ) {
				WP_CLI::error( $page_id->get_error_message() );
			}

			WP_CLI::log( sprintf( '  create   page  Featured Deals (#%d)', $page_id ) );
		}

		wp_update_post(
			array(
				'ID'           => $page_id,
				'post_content' => wp_slash( Velocity_Deals_Page::content( $page_id, $queries ) ),
			)
		);

		// The address stops being a list WordPress makes and becomes a page.
		flush_rewrite_rules();

		$indexed = $this->index_for_filters( 'velocity-property' );

		if ( null !== $indexed ) {
			WP_CLI::log( sprintf( '  index    %d deals, for the filters of the gallery', $indexed ) );
		}

		WP_CLI::success( 'Featured Deals page content written. Edit it in the block editor from now on.' );
	}

	/**
	 * Tells Kadence about every post of a type, so the filters of a query
	 * that was just built list their choices at once.
	 *
	 * Kadence keeps an index of the posts for its filters. It adds a post
	 * when the post is saved, and builds the index of a new filter only
	 * once a visitor uses one. Until then a filter that is new to the site
	 * has nothing to choose and prints its label alone.
	 *
	 * @param string $post_type Post type.
	 * @return int|null How many posts were indexed. Null without Kadence's index.
	 */
	private function index_for_filters( $post_type ) {
		if ( ! class_exists( 'Kadence_Blocks_Pro_Query_Indexer' ) || ! class_exists( 'Kadence_Blocks_Pro_Query_Indexer_Process' ) ) {
			return null;
		}

		$indexer = new Kadence_Blocks_Pro_Query_Indexer( new Kadence_Blocks_Pro_Query_Indexer_Process() );
		$ids     = get_posts(
			array(
				'post_type'   => $post_type,
				'post_status' => 'publish',
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);

		foreach ( $ids as $id ) {
			$indexer->index_single_object( $id, 'post' );
		}

		return count( $ids );
	}

	/**
	 * Files each deal under the state of its location, for the State filter
	 * of Featured Deals.
	 *
	 * A deal saved in the editor is filed by itself, from its Location. This
	 * command is for the deals that were there before. A deal whose location
	 * has no state that can be read is listed and left as it is: correct its
	 * Location in the editor, or tick its state in the "States" box.
	 *
	 * The filter joins the page once a deal is filed under a state: run
	 * "wp velocity seed-deals-page --force --execute" after this command, or
	 * add a Filter block for State to the query in the editor.
	 *
	 * ## OPTIONS
	 *
	 * [--execute]
	 * : Apply the changes.
	 *
	 * ## EXAMPLES
	 *
	 *     wp velocity seed-deal-states
	 *     wp velocity seed-deal-states --execute
	 *
	 * @subcommand seed-deal-states
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 */
	public function seed_deal_states( $args, $assoc_args ) {
		$this->execute = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'execute', false );

		WP_CLI::log( $this->execute ? 'EXECUTING.' : 'DRY RUN. Nothing is changed. Add --execute to apply.' );

		if ( ! class_exists( 'Velocity_Properties' ) || ! method_exists( 'Velocity_Properties', 'state_from_location' ) ) {
			WP_CLI::error( 'The Velocity must-use plugin on this site does not file deals under states yet. Deploy it first.' );
		}

		$deals = get_posts(
			array(
				'post_type'   => 'velocity-property',
				'post_status' => 'any',
				'numberposts' => -1,
				'orderby'     => 'ID',
				'order'       => 'ASC',
			)
		);

		$filed  = 0;
		$kept   = 0;
		$unread = 0;

		foreach ( $deals as $deal ) {
			$location = (string) get_post_meta( $deal->ID, 'velocity_property_location', true );
			$state    = Velocity_Properties::state_from_location( $location );
			$current  = wp_get_object_terms( $deal->ID, Velocity_Properties::STATE_TAXONOMY, array( 'fields' => 'names' ) );
			$current  = is_wp_error( $current ) ? array() : $current;

			if ( '' === $state ) {
				++$unread;
				WP_CLI::warning( sprintf( '#%d "%s": no state can be read in its location, "%s". Left as it is%s.', $deal->ID, $deal->post_title, $location, $current ? ', under ' . implode( ', ', $current ) : '' ) );
				continue;
			}

			if ( array( $state ) === $current ) {
				++$kept;
				continue;
			}

			++$filed;
			WP_CLI::log( sprintf( '  file     #%d "%s" under %s', $deal->ID, $location, $state ) );

			if ( $this->execute ) {
				Velocity_Properties::set_state( $deal->ID, $state );
			}
		}

		WP_CLI::success(
			sprintf(
				'%d deals: %d %s, %d already filed, %d with no state in the location.',
				count( $deals ),
				$filed,
				$this->execute ? 'filed' : 'would be filed',
				$kept,
				$unread
			)
		);
	}

	/**
	 * Fills the legal pages: Terms of Use and Privacy (the Privacy Notice for
	 * California Residents).
	 *
	 * Each page gets the layout of the design: the list of sections on the
	 * left, which stays in view, and the text on the right. The text comes
	 * from the files in inc/seed/data, taken from the design.
	 *
	 * A page that is missing is created. A page that already has content is
	 * left alone unless --force is given: Terms of Use exists, with the text
	 * of the old site, so it needs --force to get the new one.
	 *
	 * ## OPTIONS
	 *
	 * [--page=<key>]
	 * : Only this page: terms or privacy. All of them when left out.
	 *
	 * [--execute]
	 * : Apply the changes.
	 *
	 * [--force]
	 * : Replace the content of a page that already has some.
	 *
	 * ## EXAMPLES
	 *
	 *     wp velocity seed-legal-pages
	 *     wp velocity seed-legal-pages --page=terms --force --execute
	 *
	 * @subcommand seed-legal-pages
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 */
	public function seed_legal_pages( $args, $assoc_args ) {
		$this->execute = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'execute', false );
		$this->force   = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'force', false );
		$only          = (string) WP_CLI\Utils\get_flag_value( $assoc_args, 'page', '' );
		$pages         = Velocity_Legal::pages();

		if ( '' !== $only && ! isset( $pages[ $only ] ) ) {
			WP_CLI::error( sprintf( 'Unknown page "%s". Use one of: %s.', $only, implode( ', ', array_keys( $pages ) ) ) );
		}

		WP_CLI::log( $this->execute ? 'EXECUTING.' : 'DRY RUN. Nothing is changed. Add --execute to apply.' );

		foreach ( $pages as $key => $legal ) {
			if ( '' !== $only && $key !== $only ) {
				continue;
			}

			$data = Velocity_Legal::data( $legal['data'] );
			$page = get_page_by_path( $legal['slug'] );

			if ( ! $data ) {
				WP_CLI::warning( sprintf( '%s: the file inc/seed/data/%s is missing or is not valid. Skipped.', $legal['title'], $legal['data'] ) );
				continue;
			}

			if ( $page && '' !== trim( $page->post_content ) && ! $this->force ) {
				WP_CLI::log( sprintf( '  keep     page  %s (#%d): it already has content. Use --force to replace it.', $legal['title'], $page->ID ) );
				continue;
			}

			if ( ! $this->execute ) {
				WP_CLI::log( sprintf( '  %s  page  %s, %d sections', $page ? 'fill    ' : 'create  ', $legal['title'], count( $data['sections'] ) ) );
				continue;
			}

			if ( $page ) {
				$page_id = (int) $page->ID;
			} else {
				$page_id = wp_insert_post(
					array(
						'post_type'   => 'page',
						'post_title'  => $legal['title'],
						'post_name'   => $legal['slug'],
						'post_status' => 'publish',
					),
					true
				);

				if ( is_wp_error( $page_id ) ) {
					WP_CLI::error( $page_id->get_error_message() );
				}
			}

			wp_update_post(
				array(
					'ID'           => $page_id,
					'post_title'   => $legal['title'],
					'post_content' => wp_slash( Velocity_Legal::content( $page_id, $data ) ),
				)
			);

			WP_CLI::log( sprintf( '  %s  page  %s (#%d), %d sections', $page ? 'fill    ' : 'create  ', $legal['title'], $page_id, count( $data['sections'] ) ) );
		}

		WP_CLI::success( $this->execute ? 'Legal pages written. Edit them in the block editor from now on.' : 'Dry run finished.' );
	}

	/**
	 * Creates the "page not found" screen: a Kadence Element that takes the
	 * place of the theme's own 404 content (Kadence > Elements, "404 page").
	 *
	 * An element that already exists is left alone unless --force is given.
	 *
	 * ## OPTIONS
	 *
	 * [--execute]
	 * : Apply the changes.
	 *
	 * [--force]
	 * : Rebuild the element. This DISCARDS what was changed in the editor.
	 *
	 * ## EXAMPLES
	 *
	 *     wp velocity seed-404
	 *     wp velocity seed-404 --execute
	 *
	 * @subcommand seed-404
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 */
	public function seed_404( $args, $assoc_args ) {
		$this->execute = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'execute', false );
		$this->force   = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'force', false );

		WP_CLI::log( $this->execute ? 'EXECUTING.' : 'DRY RUN. Nothing is changed. Add --execute to apply.' );

		$this->seed_post(
			'not-found',
			'kadence_element',
			'404 page',
			static function ( $post_id ) {
				return Velocity_Legal::not_found( $post_id );
			},
			array(
				'_kad_element_type'              => 'default',
				'_kad_element_hook'              => 'replace_404',
				'_kad_element_hook_priority'     => 10,
				'_kad_element_show_conditionals' => '[{"rule":"general|site","select":"all","ids":[],"subRule":"","subSelection":[],"mustMatch":false}]',
			)
		);

		WP_CLI::success( $this->execute ? 'The 404 element is in place. Edit it in the block editor from now on.' : 'Dry run finished.' );
	}

	/**
	 * Builds News and Insights: the list of articles at /news-insights/.
	 *
	 * That address is the list of a post type, not a page, so its content is
	 * a Kadence Element, "News and Insights" (Kadence > Elements), that takes
	 * the place of the theme's own list, there and on the address of each
	 * topic. The page of an article is a second element, "News and Insights:
	 * article". The command creates the two elements, their three Kadence
	 * queries (the featured article, the list, and "You may also like") and
	 * the two cards.
	 *
	 * Needs the plugin Velocity Insights. An element, a query or a card that
	 * already exists is left alone unless --force is given.
	 *
	 * ## OPTIONS
	 *
	 * [--execute]
	 * : Apply the changes.
	 *
	 * [--force]
	 * : Rebuild the element, the queries and the cards. This DISCARDS what
	 * was changed in the editor.
	 *
	 * ## EXAMPLES
	 *
	 *     wp velocity seed-insights
	 *     wp velocity seed-insights --execute
	 *
	 * @subcommand seed-insights
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 */
	public function seed_insights( $args, $assoc_args ) {
		$this->execute = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'execute', false );
		$this->force   = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'force', false );

		if ( ! post_type_exists( Velocity_Insights::POST_TYPE ) ) {
			WP_CLI::error( 'The post type "insight" does not exist. Activate the plugin Velocity Insights.' );
		}

		WP_CLI::log( $this->execute ? 'EXECUTING.' : 'DRY RUN. Nothing is changed. Add --execute to apply.' );

		$queries = $this->seed_queries( 'insights', Velocity_Insights::queries() );

		$this->seed_post(
			'insights-archive',
			'kadence_element',
			'News and Insights',
			static function ( $post_id ) use ( $queries ) {
				return Velocity_Insights::archive( $post_id, $queries );
			},
			array(
				'_kad_element_type'              => 'template',
				'_kad_element_hook'              => 'replace_archive_content',
				'_kad_element_hook_priority'     => 10,
				// The list of articles, and the address of each topic.
				'_kad_element_show_conditionals' => '[{"rule":"post_type_archive|insight","select":"all","ids":[],"subRule":"","subSelection":[],"mustMatch":false},{"rule":"tax_archive|insight_topic","select":"all","ids":[],"subRule":"","subSelection":[],"mustMatch":false}]',
			)
		);

		$this->seed_post(
			'insights-single',
			'kadence_element',
			'News and Insights: article',
			static function ( $post_id ) use ( $queries ) {
				return Velocity_Insights::single( $post_id, $queries );
			},
			array(
				'_kad_element_type'              => 'template',
				'_kad_element_hook'              => 'replace_single_content',
				'_kad_element_hook_priority'     => 10,
				'_kad_element_show_conditionals' => '[{"rule":"singular|insight","select":"all","ids":[],"subRule":"","subSelection":[],"mustMatch":false}]',
			)
		);

		WP_CLI::success( $this->execute ? 'News and Insights is in place. Edit it in the block editor from now on.' : 'Dry run finished.' );
	}

	/**
	 * Builds Case Studies: the list at /case-studies/ and the page of a
	 * case study.
	 *
	 * Both are Kadence Elements (Kadence > Elements): "Case Studies" takes
	 * the place of the theme's own list, and "Case Studies: case study" of
	 * the theme's page for one. The command creates the two elements, their
	 * three Kadence queries (the featured case study, the list, and "You
	 * may also like") and the two cards.
	 *
	 * It also adds the program "Multifamily & Commercial" to Properties,
	 * Programs, if it is missing: the case studies of those deals are filed
	 * under it.
	 *
	 * An element, a query or a card that already exists is left alone unless
	 * --force is given.
	 *
	 * ## OPTIONS
	 *
	 * [--execute]
	 * : Apply the changes.
	 *
	 * [--force]
	 * : Rebuild the elements, the queries and the cards. This DISCARDS what
	 * was changed in the editor.
	 *
	 * ## EXAMPLES
	 *
	 *     wp velocity seed-cases
	 *     wp velocity seed-cases --execute
	 *
	 * @subcommand seed-cases
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 */
	public function seed_cases( $args, $assoc_args ) {
		$this->execute = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'execute', false );
		$this->force   = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'force', false );

		if ( ! post_type_exists( Velocity_Cases::POST_TYPE ) ) {
			WP_CLI::error( 'The post type "velocity-case-study" does not exist.' );
		}

		WP_CLI::log( $this->execute ? 'EXECUTING.' : 'DRY RUN. Nothing is changed. Add --execute to apply.' );

		if ( ! get_term_by( 'name', Velocity_Cases::EXTRA_PROGRAM, 'velocity-property-program' ) ) {
			WP_CLI::log( sprintf( '  create   program  %s', Velocity_Cases::EXTRA_PROGRAM ) );

			if ( $this->execute ) {
				$made = wp_insert_term( Velocity_Cases::EXTRA_PROGRAM, 'velocity-property-program', array( 'slug' => 'multifamily-commercial' ) );

				if ( is_wp_error( $made ) ) {
					WP_CLI::warning( $made->get_error_message() );
				}
			}
		}

		$queries = $this->seed_queries( 'cases', Velocity_Cases::queries() );

		$this->seed_post(
			'cases-archive',
			'kadence_element',
			'Case Studies',
			static function ( $post_id ) use ( $queries ) {
				return Velocity_Cases::archive( $post_id, $queries );
			},
			array(
				'_kad_element_type'              => 'template',
				'_kad_element_hook'              => 'replace_archive_content',
				'_kad_element_hook_priority'     => 10,
				'_kad_element_show_conditionals' => '[{"rule":"post_type_archive|velocity-case-study","select":"all","ids":[],"subRule":"","subSelection":[],"mustMatch":false}]',
			)
		);

		$this->seed_post(
			'cases-single',
			'kadence_element',
			'Case Studies: case study',
			static function ( $post_id ) use ( $queries ) {
				return Velocity_Cases::single( $post_id, $queries );
			},
			array(
				'_kad_element_type'              => 'template',
				'_kad_element_hook'              => 'replace_single_content',
				'_kad_element_hook_priority'     => 10,
				'_kad_element_show_conditionals' => '[{"rule":"singular|velocity-case-study","select":"all","ids":[],"subRule":"","subSelection":[],"mustMatch":false}]',
			)
		);

		WP_CLI::success( $this->execute ? 'Case Studies is in place. Edit it in the block editor from now on.' : 'Dry run finished.' );
	}

	/**
	 * Copies the press releases into News and Insights.
	 *
	 * Each press release (Press) gets a twin under Insights with the same
	 * title, address ending, text, summary, date, status and featured image,
	 * filed under the topic "Press Release". The quote a press release kept
	 * in its "Quote" box is added at the end of the text, as the pattern
	 * "Article: Press Quote". Its SEO settings (Yoast) are copied too.
	 *
	 * The press releases themselves are NOT touched: they stay under Press
	 * and at their /press/ addresses. Once the two are meant to be one,
	 * Press is removed and its addresses redirected to their twins.
	 *
	 * Safe to run again: a press release that already has its twin is left
	 * alone, and so is one whose title an article already has.
	 *
	 * ## OPTIONS
	 *
	 * [--execute]
	 * : Apply the changes.
	 *
	 * [--force]
	 * : Write the twins again from their press releases. This DISCARDS what
	 * was changed in a twin's text, summary and topic since it was copied.
	 *
	 * ## EXAMPLES
	 *
	 *     wp velocity copy-press
	 *     wp velocity copy-press --execute
	 *
	 * @subcommand copy-press
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 */
	public function copy_press( $args, $assoc_args ) {
		$this->execute = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'execute', false );
		$this->force   = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'force', false );

		if ( ! post_type_exists( Velocity_Insights::POST_TYPE ) || ! post_type_exists( 'velocity-press' ) ) {
			WP_CLI::error( 'Both post types are needed: "insight" (plugin Velocity Insights) and "velocity-press".' );
		}

		WP_CLI::log( $this->execute ? 'EXECUTING.' : 'DRY RUN. Nothing is changed. Add --execute to apply.' );

		$topic = get_term_by( 'slug', 'press-release', Velocity_Insights::TAXONOMY );

		if ( ! $topic ) {
			WP_CLI::log( '  create   topic  Press Release' );

			if ( $this->execute ) {
				$made = wp_insert_term( 'Press Release', Velocity_Insights::TAXONOMY, array( 'slug' => 'press-release' ) );

				if ( is_wp_error( $made ) ) {
					WP_CLI::error( $made->get_error_message() );
				}

				$topic = get_term( $made['term_id'], Velocity_Insights::TAXONOMY );
			}
		}

		$press = get_posts(
			array(
				'post_type'   => 'velocity-press',
				'post_status' => array( 'publish', 'draft', 'private', 'pending', 'future' ),
				'numberposts' => -1,
				'orderby'     => 'date',
				'order'       => 'ASC',
			)
		);

		$counts = array(
			'copied'  => 0,
			'updated' => 0,
			'kept'    => 0,
			'skipped' => 0,
		);

		foreach ( $press as $release ) {
			$twin = get_posts(
				array(
					'post_type'   => Velocity_Insights::POST_TYPE,
					'post_status' => 'any',
					'meta_key'    => '_vm_press_source', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_value'  => $release->ID, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
					'numberposts' => 1,
					'fields'      => 'ids',
				)
			);
			$twin = $twin ? (int) $twin[0] : 0;

			if ( $twin && ! $this->force ) {
				++$counts['kept'];
				continue;
			}

			// An article written for Insights with the same title: not ours to replace.
			if ( ! $twin ) {
				$same = get_posts(
					array(
						'post_type'   => Velocity_Insights::POST_TYPE,
						'post_status' => 'any',
						'title'       => $release->post_title,
						'numberposts' => 1,
						'fields'      => 'ids',
					)
				);

				if ( $same ) {
					WP_CLI::warning( sprintf( 'Skipped press #%d "%s": the article #%d (%s) already has that title. Publish that one, or delete it and run this again.', $release->ID, $release->post_title, $same[0], get_post_status( $same[0] ) ) );
					++$counts['skipped'];
					continue;
				}
			}

			$quote = Velocity_Insights::press_quote(
				get_post_meta( $release->ID, 'velocity_quote_quote', true ),
				get_post_meta( $release->ID, 'velocity_quote_name', true ),
				(int) get_post_meta( $release->ID, 'velocity_quote_headshot_id', true )
			);

			WP_CLI::log( sprintf( '  %s  #%d  %s  [%s]%s', $twin ? 'update' : 'copy  ', $release->ID, $release->post_title, $release->post_status, $quote ? '  + quote' : '' ) );

			if ( ! $this->execute ) {
				++$counts[ $twin ? 'updated' : 'copied' ];
				continue;
			}

			$data = array(
				'post_type'     => Velocity_Insights::POST_TYPE,
				'post_title'    => $release->post_title,
				'post_name'     => $release->post_name,
				'post_content'  => $release->post_content . ( $quote ? "\n\n" . $quote : '' ),
				'post_excerpt'  => $release->post_excerpt,
				'post_status'   => $release->post_status,
				'post_date'     => $release->post_date,
				'post_date_gmt' => $release->post_date_gmt,
			);

			if ( $twin ) {
				$data['ID'] = $twin;
				$twin_id    = wp_update_post( wp_slash( $data ), true );
			} else {
				$twin_id = wp_insert_post( wp_slash( $data ), true );
			}

			if ( is_wp_error( $twin_id ) ) {
				WP_CLI::warning( sprintf( 'Press #%d: %s', $release->ID, $twin_id->get_error_message() ) );
				++$counts['skipped'];
				continue;
			}

			update_post_meta( $twin_id, '_vm_press_source', $release->ID );

			$image = (int) get_post_thumbnail_id( $release->ID );
			if ( $image ) {
				set_post_thumbnail( $twin_id, $image );
			}

			if ( $topic ) {
				wp_set_object_terms( $twin_id, (int) $topic->term_id, Velocity_Insights::TAXONOMY );
			}

			// Its SEO settings, and a link to another site in place of the article.
			foreach ( get_post_meta( $release->ID ) as $key => $values ) {
				if ( 0 === strpos( $key, '_yoast_wpseo_' ) || 0 === strpos( $key, '_links_to' ) ) {
					update_post_meta( $twin_id, $key, maybe_unserialize( $values[0] ) );
				}
			}

			++$counts[ $twin ? 'updated' : 'copied' ];
		}

		WP_CLI::success(
			sprintf(
				'%1$s%2$d copied, %3$d written again, %4$d already had a twin, %5$d skipped. Press itself was not changed.',
				$this->execute ? '' : 'Dry run. Would be: ',
				$counts['copied'],
				$counts['updated'],
				$counts['kept'],
				$counts['skipped']
			)
		);
	}

	/**
	 * Moves pages to their addresses in the new site's URL list.
	 *
	 * For each page in PAGE_SLUG_CHANGES that still has its old slug, it
	 * changes the slug and then updates the links to the old address inside
	 * pages, the header, the menus, the footer and synced patterns.
	 *
	 * WordPress does not redirect a page's old address by itself, so it also
	 * adds a 301 redirect from each old address to the new one in Yoast SEO
	 * Premium (SEO, Redirects), and repoints existing redirects that led to
	 * an old address.
	 *
	 * Without --execute it only reports what it would do. A page that already
	 * has its new slug is left alone, so it is safe to run again.
	 *
	 * ## OPTIONS
	 *
	 * [--execute]
	 * : Apply the changes.
	 *
	 * ## EXAMPLES
	 *
	 *     wp velocity rename-pages
	 *     wp velocity rename-pages --execute
	 *
	 * @subcommand rename-pages
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 */
	public function rename_pages( $args, $assoc_args ) {
		$this->execute = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'execute', false );

		WP_CLI::log( $this->execute ? 'EXECUTING.' : 'DRY RUN. Nothing is changed. Add --execute to apply.' );

		$moved    = array();
		$inactive = ! $this->redirects( true );

		foreach ( self::PAGE_SLUG_CHANGES as $old => $new ) {
			$page = get_page_by_path( $old );

			if ( ! $page ) {
				WP_CLI::log( sprintf( '  %s  /%s/ %s', get_page_by_path( $new ) ? 'done    ' : 'missing ', $new, get_page_by_path( $new ) ? '' : '(no page at /' . $old . '/ either)' ) );
				continue;
			}

			if ( get_page_by_path( $new ) ) {
				WP_CLI::warning( sprintf( 'Both /%1$s/ and /%2$s/ exist. Left as they are: remove or merge one of them by hand.', $old, $new ) );
				continue;
			}

			WP_CLI::log( sprintf( '  rename    #%d "%s": /%s/ to /%s/', $page->ID, $page->post_title, $old, $new ) );

			// Addresses are compared before and after, so child pages are covered too.
			$before = get_permalink( $page );

			if ( $this->execute ) {
				wp_update_post(
					array(
						'ID'        => $page->ID,
						'post_name' => basename( $new ),
					)
				);
				$moved[ $before ] = get_permalink( $page->ID );
			} else {
				$moved[ $before ] = home_url( '/' . $new . '/' );
			}
		}

		if ( ! $moved && $inactive ) {
			WP_CLI::success( 'Every page is at its address, with its redirect. Nothing to do.' );
			return;
		}

		if ( ! $moved ) {
			$this->redirects();
			if ( $this->execute ) {
				WP_CLI::success( 'Redirects are in place.' );
			} else {
				WP_CLI::success( 'Dry run finished. Nothing was changed.' );
			}
			return;
		}

		WP_CLI::log( '' );
		WP_CLI::log( '== Links to the old addresses ==' );

		$posts = get_posts(
			array(
				'post_type'   => array( 'page', 'kadence_header', 'kadence_navigation', 'kadence_element', 'wp_block' ),
				'post_status' => array( 'publish', 'draft', 'private' ),
				'numberposts' => -1,
			)
		);

		$total = 0;
		foreach ( $posts as $post ) {
			$content = $post->post_content;
			$count   = 0;

			foreach ( $moved as $before => $after ) {
				$content = str_replace( $before, $after, $content, $found );
				$count  += $found;
			}

			if ( ! $count ) {
				continue;
			}

			$total += $count;
			WP_CLI::log( sprintf( '  %s  %d in %s #%d "%s"', $this->execute ? 'updated ' : 'would update', $count, $post->post_type, $post->ID, $post->post_title ) );

			if ( $this->execute ) {
				wp_update_post(
					array(
						'ID'           => $post->ID,
						'post_content' => wp_slash( $content ),
					)
				);
			}
		}

		if ( ! $total ) {
			WP_CLI::log( '  none' );
		}

		// A program keeps the address of its page (Properties, Programs), and
		// each case study a copy of it. The calculator and the cards link there.
		global $wpdb;

		foreach ( $moved as $before => $after ) {
			foreach ( array( array( $wpdb->termmeta, 'velocity_program_page' ), array( $wpdb->postmeta, 'velocity_case_study_program_url' ) ) as $place ) {
				$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE meta_key = %s AND meta_value = %s', $place[0], $place[1], $before ) );

				if ( ! $count ) {
					continue;
				}

				WP_CLI::log( sprintf( '  %s  %d in the field %s', $this->execute ? 'updated ' : 'would update', $count, $place[1] ) );

				if ( $this->execute ) {
					$wpdb->update( $place[0], array( 'meta_value' => $after ), array( 'meta_key' => $place[1], 'meta_value' => $before ) );
				}
			}
		}

		$this->redirects();

		if ( $this->execute ) {
			flush_rewrite_rules();
			wp_cache_flush();
			WP_CLI::success( 'Pages are at their new addresses.' );
		} else {
			WP_CLI::success( 'Dry run finished. Nothing was changed.' );
		}
	}

	/**
	 * Adds the redirects from the old page addresses to the new ones, in
	 * Yoast SEO Premium, and repoints redirects that led to an old address.
	 *
	 * @param bool $check_only Only tell whether there is anything to do.
	 * @return bool Whether there is, or was, anything to do.
	 */
	private function redirects( $check_only = false ) {
		if ( ! class_exists( 'WPSEO_Redirect_Manager' ) || ! class_exists( 'WPSEO_Redirect' ) ) {
			if ( ! $check_only ) {
				WP_CLI::log( '' );
				WP_CLI::warning( 'Yoast SEO Premium is not active, so no redirects were added. The old addresses will not be found.' );
			}
			return false;
		}

		$manager = new WPSEO_Redirect_Manager();
		$todo    = array();

		foreach ( self::PAGE_SLUG_CHANGES as $old => $new ) {
			if ( ! $manager->get_redirect( $old ) ) {
				$todo[] = array( 'add', $old, $new, null );
			}
		}

		foreach ( $manager->get_all_redirects() as $redirect ) {
			$target = trim( $redirect->get_target(), '/' );

			if ( isset( self::PAGE_SLUG_CHANGES[ $target ] ) ) {
				$todo[] = array( 'repoint', $redirect->get_origin(), self::PAGE_SLUG_CHANGES[ $target ], $redirect );
			}
		}

		if ( $check_only ) {
			return (bool) $todo;
		}

		WP_CLI::log( '' );
		WP_CLI::log( '== Redirects ==' );

		if ( ! $todo ) {
			WP_CLI::log( '  none to add' );
		}

		foreach ( $todo as $item ) {
			WP_CLI::log( sprintf( '  %s  /%s/ to /%s/', 'add' === $item[0] ? 'redirect' : 'repoint ', $item[1], $item[2] ) );

			if ( ! $this->execute ) {
				continue;
			}

			$redirect = new WPSEO_Redirect( $item[1], $item[2], 301 );

			if ( 'add' === $item[0] ) {
				$manager->create_redirect( $redirect );
			} else {
				$manager->update_redirect( $item[3], $redirect );
			}
		}

		return (bool) $todo;
	}

	/**
	 * Creates the Kadence queries of a page, each with its card. An existing
	 * one is left as it is unless --force is given.
	 *
	 * Queries that name the same card_key share one card, titled card_title.
	 * A query may bring its own content, a callable given the IDs of the query
	 * and of the card that returns what goes inside the query block, and
	 * facets, a callable given the ID of the query that returns what Kadence
	 * keeps about its filters.
	 *
	 * @param string  $prefix  Prefix of their seed keys, one per page.
	 * @param array[] $queries Queries by key, as Velocity_Seed::query_meta() takes them.
	 * @param int     $term_id For staff: ID of the staff type to list.
	 * @return int[] Query post IDs by key.
	 */
	private function seed_queries( $prefix, $queries, $term_id = 0 ) {
		$ids = array();

		foreach ( $queries as $key => $query ) {
			$card_id = $this->seed_post(
				$prefix . '-card-' . ( isset( $query['card_key'] ) ? $query['card_key'] : $key ),
				'kadence_query_card',
				isset( $query['card_title'] ) ? $query['card_title'] : $query['title'] . ' card',
				static function ( $post_id ) use ( $query ) {
					return Velocity_Seed::card_content( $post_id, $query['card'] );
				},
				Velocity_Seed::card_meta( $query )
			);

			$ids[ $key ] = $this->seed_post(
				$prefix . '-query-' . $key,
				'kadence_query',
				$query['title'],
				static function ( $post_id ) use ( $card_id, $query ) {
					if ( isset( $query['content'] ) ) {
						return Velocity_Seed::block(
							'kadence/query',
							array( 'uniqueID' => Velocity_Seed::uid( $post_id, 'query' ) ),
							call_user_func( $query['content'], $post_id, $card_id )
						);
					}

					return Velocity_Seed::query_content( $post_id, $card_id );
				},
				Velocity_Seed::query_meta( $query, $term_id )
			);

			if ( isset( $query['meta'] ) && $ids[ $key ] && $this->execute ) {
				foreach ( $query['meta'] as $name => $value ) {
					update_post_meta( $ids[ $key ], $name, $value );
				}
			}

			if ( isset( $query['facets'] ) && $ids[ $key ] && $this->execute ) {
				update_post_meta( $ids[ $key ], '_kad_query_facets', call_user_func( $query['facets'], $ids[ $key ] ) );
			}
		}

		return $ids;
	}

	/**
	 * Fills in the details of each loan program, in Properties, Programs.
	 *
	 * Creates the programs the new site needs and does not have yet, and fills
	 * the empty fields of every program it has data for. A field that already
	 * has a value is never changed, so edits made in the admin are kept.
	 *
	 * Sources:
	 * - 30-Year Fixed, Fast50, Super Jumbo, Flex I/O: Figma, notes of the
	 *   homepage calculator.
	 * - Foreign Investor, ARV Pro: the old Loan Programs page. Those details
	 *   may be out of date.
	 * - FlexTerm, FlexPerm: no source. Left empty.
	 *
	 * ## OPTIONS
	 *
	 * [--execute]
	 * : Apply the changes.
	 *
	 * ## EXAMPLES
	 *
	 *     wp velocity seed-programs
	 *     wp velocity seed-programs --execute
	 *
	 * @subcommand seed-programs
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 */
	public function seed_programs( $args, $assoc_args ) {
		$this->execute = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'execute', false );
		$taxonomy      = 'velocity-property-program';

		if ( ! taxonomy_exists( $taxonomy ) ) {
			WP_CLI::error( 'The program taxonomy is not registered. The Velocity must-use plugin must be active.' );
		}

		WP_CLI::log( $this->execute ? 'EXECUTING.' : 'DRY RUN. Nothing is changed. Add --execute to apply.' );

		// Slug => name and fields. Field keys are stored as velocity_program_{key}.
		$programs = array(
			'30-year-fixed'    => array(
				'name'   => '30-Year Fixed',
				'fields' => array(
					'description'   => 'Long-term financing for investors who plan to hold.',
					'loan_amounts'  => '$75K – $2MM',
					'max_ltv'       => '75%',
					'term'          => 'Fixed for 30 years',
					'time_to_close' => '2 weeks to 45 days',
					'page'          => Velocity_Program::url( '30-year-fixed' ),
				),
			),
			'fast50'           => array(
				'name'   => 'Fast50',
				'fields' => array(
					'description'   => 'Fixed for 30 years, for investors with plenty of equity, even with recent credit events.',
					'loan_amounts'  => 'Up to $2MM',
					'max_ltv'       => '50%',
					'term'          => 'Fixed for 30 years',
					'time_to_close' => '2 weeks to 45 days',
					'page'          => Velocity_Program::url( 'fast50' ),
				),
			),
			'super-jumbo'      => array(
				'name'   => 'Super Jumbo',
				'fields' => array(
					'description'   => 'The 30-Year Fixed at a larger size, for seasoned investors in major metro areas.',
					'loan_amounts'  => '$2MM – $10MM',
					'max_ltv'       => '65%',
					'term'          => 'Fixed for 30 years',
					'time_to_close' => '2 to 4 weeks',
					'page'          => Velocity_Program::url( 'super-jumbo' ),
				),
			),
			'flex-io'          => array(
				'name'   => 'Flex I/O',
				'fields' => array(
					'description'   => 'A 24-month, interest-only bridge until your investor sells or refinances.',
					'loan_amounts'  => '$75K – $2MM',
					'max_ltv'       => '75%',
					'term'          => '24 months, interest only',
					'time_to_close' => '2 to 4 weeks',
					'page'          => Velocity_Program::url( 'flex-io' ),
				),
			),
			'foreign-investor' => array(
				'name'   => 'Foreign Investor',
				'fields' => array(
					'description' => 'For foreign investors seeking investment properties in the U.S. No U.S. credit required.',
					'max_ltv'     => '65%',
					'term'        => 'Fixed for 30 years',
				),
			),
			'arv-pro'          => array(
				'name'   => 'ARV Pro',
				'fields' => array(
					'description' => 'A short-term loan that finances improvements based on the property’s as-repaired value.',
					'term'        => '1 year, interest only',
				),
			),
		);

		foreach ( $programs as $slug => $program ) {
			$term = get_term_by( 'slug', $slug, $taxonomy );

			if ( ! $term ) {
				WP_CLI::log( sprintf( '  create   %s', $program['name'] ) );

				if ( ! $this->execute ) {
					foreach ( $program['fields'] as $key => $value ) {
						WP_CLI::log( sprintf( '    fill   %-14s %s', $key, $value ) );
					}
					continue;
				}

				$created = wp_insert_term( $program['name'], $taxonomy, array( 'slug' => $slug ) );

				if ( is_wp_error( $created ) ) {
					WP_CLI::error( $created->get_error_message() );
				}

				$term_id = (int) $created['term_id'];
			} else {
				WP_CLI::log( sprintf( '  exists   %s (#%d, %d deals)', $term->name, $term->term_id, $term->count ) );
				$term_id = (int) $term->term_id;
			}

			foreach ( $program['fields'] as $key => $value ) {
				$meta_key = 'velocity_program_' . $key;
				$current  = $term ? (string) get_term_meta( $term_id, $meta_key, true ) : '';

				if ( '' !== trim( $current ) ) {
					WP_CLI::log( sprintf( '    keep   %-14s %s', $key, $current ) );
					continue;
				}

				WP_CLI::log( sprintf( '    fill   %-14s %s', $key, $value ) );

				if ( $this->execute ) {
					update_term_meta( $term_id, $meta_key, $value );
				}
			}
		}

		if ( $this->execute ) {
			WP_CLI::success( 'Programs are filled in. Edit them in Properties, Programs.' );
		} else {
			WP_CLI::success( 'Dry run finished. Nothing was changed.' );
		}
	}

	/**
	 * Creates the Broker Toolkit documents from the old toolkit.
	 *
	 * Each PDF comes from the toolkit form's conditional confirmations, and
	 * each image and description from the old Broker Toolkit page, or from its
	 * last revision with toolkit buttons. Documents whose request ID already
	 * exists are left alone, so it is safe to run again.
	 *
	 * Without --execute it only reports what it would do.
	 *
	 * ## OPTIONS
	 *
	 * [--execute]
	 * : Apply the changes.
	 *
	 * ## EXAMPLES
	 *
	 *     wp velocity seed-toolkit
	 *     wp velocity seed-toolkit --execute
	 *
	 * @subcommand seed-toolkit
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 */
	public function seed_toolkit( $args, $assoc_args ) {
		$this->execute = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'execute', false );

		if ( ! class_exists( 'Velocity_Toolkit' ) || ! class_exists( 'GFAPI' ) ) {
			WP_CLI::error( 'The Velocity must-use plugin and Gravity Forms must be active.' );
		}

		WP_CLI::log( $this->execute ? 'EXECUTING.' : 'DRY RUN. Nothing is changed. Add --execute to apply.' );

		// Design order. Section => list of title, request ID, White Label request ID, New tag, status.
		// A form of the forms libraries has a sixth value, the name of its file in
		// the media library: its file is not in the toolkit form, and anyone can
		// download it.
		$plan = array(
			'Matrices'                  => array(
				array( 'Commercial Matrix', 'matricesrs', '', false, 'publish' ),
				array( '1-4 Matrix', 'matrices1to4', '', false, 'publish' ),
				array( 'Commercial White Label Matrix', 'matricesrswl', '', false, 'publish' ),
				array( '1-4 White Label Matrix', 'matrices1to4wl', '', false, 'publish' ),
			),
			'Program Flyers'            => array(
				array( '30-Year Fixed Flyer', 'mpfftf', '', false, 'publish' ),
				array( 'Short Term Bridge Loan Flyer', 'mpfstb', 'mpfstbwl', false, 'publish' ),
				array( 'Fast 50 Flyer', 'mpff50', 'mpff50wl', false, 'publish' ),
				array( 'Blanket Loans Flyer', 'mpfblf', '', false, 'publish' ),
				array( 'Commercial Loan Flyer', 'clf', 'clfwl', true, 'publish' ),
				array( 'Mixed-Use Program Flyer', 'mup', 'mupwl', true, 'publish' ),
				array( '90% CLTV Non Owner Properties Flyer', 'cltv', '', true, 'publish' ),
				array( 'Assisted Living Homes Flyer', 'assisted', 'assistedwl', true, 'publish' ),
				// In the form but not on the page: kept as drafts.
				array( 'ARV Pro Flyer', 'mpfarvpro', '', false, 'draft' ),
				array( 'Fix and Flip Loans Flyer', 'fixflip', '', false, 'draft' ),
				array( 'Fast 50 Enhanced Flyer', 'mpff50eb', 'mpff50ewl', false, 'draft' ),
			),
			'Foreign Investor Flyers'   => array(
				array( 'Foreign Investor Flyer (English)', 'mpffi', 'mpffiwl', false, 'publish' ),
				array( 'Foreign Investor Flyer in Spanish', 'mpffispan', '', false, 'publish' ),
				array( 'Foreign Investor Flyer in Chinese', 'mpffichi', '', false, 'publish' ),
				array( 'Foreign Investor Flyer in Vietnamese', 'mpffivie', '', false, 'publish' ),
				array( 'Foreign Investor Flyer in Farsi', 'mpffifar', '', false, 'publish' ),
				array( 'Foreign Investor Flyer in Portuguese', 'mpffipor', '', false, 'publish' ),
			),
			'About Velocity'            => array(
				array( 'White Label Brochure', 'mpfwlb', '', false, 'publish' ),
				array( "Let's Talk Loans Flyer", 'mpfltlwl', '', false, 'publish' ),
				array( 'Why Choose Velocity Flyer', 'whychoose', '', true, 'publish' ),
			),
			'How to Customize a Flyer'  => array(
				array( 'General Instructions', 'mpfgi', '', false, 'publish' ),
			),
			'Residential Forms Library' => array(
				array( 'Loan Submission Form', 'form-res-loan-submission', '', false, 'publish', 'Velocity-Application_2024.pdf' ),
				array( 'SOI Sheet', 'form-res-soi-sheet', '', false, 'publish', 'Rehab-Budget-SOI.xlsx' ),
				array( 'Title Commitment Request Form', 'form-res-title-commitment', '', false, 'publish', 'Velocity-Title-Commitment-Request-Form_2024.pdf' ),
				array( 'Insurance Checklist', 'form-res-insurance', '', false, 'publish', 'Velocity-Insurance-Request-Form_Residential.pdf' ),
				array( 'Entity Checklist', 'form-res-entity', '', false, 'publish', 'Entity-Checklist.pdf' ),
			),
			'Commercial Forms Library'  => array(
				array( 'Loan Submission Form', 'form-com-loan-submission', '', false, 'publish', 'Velocity-Application_2024.pdf' ),
				array( 'Title Commitment Request Form', 'form-com-title-commitment', '', false, 'publish', 'Velocity-Title-Commitment-Request-Form_2024.pdf' ),
				array( 'Insurance Checklist', 'form-com-insurance', '', false, 'publish', 'Velocity-Insurance-Request-Form_Commercial.pdf' ),
				array( 'Entity Checklist', 'form-com-entity', '', false, 'publish', 'Entity-Checklist.pdf' ),
			),
		);

		// Descriptions from the page's copy document (V1), by request ID. Used for
		// a document with no description, and in place of the two old ones below.
		$copy = array(
			'mpfftf'    => 'Single-page flyer for the 30-Year Fixed, our long-term program for investors looking for predictable payments that take the loan down to zero.',
			'clf'       => 'Single-page flyer describing commercial loans for properties such as retail, office, warehouse, self storage, and automotive.',
			'mup'       => 'Single-page flyer describing how our Mixed-Use program is made for investors with both commercial and residential needs.',
			'cltv'      => 'The details of our 90% combined loan-to-value option for owners who don’t live on the property.',
			'assisted'  => 'Single-page flyer explaining our financing for assisted living homes in 1-4 unit residential property.',
			'mpffi'     => 'Attract interest from investors residing outside the U.S. looking for financing for their U.S. asset with this single-page flyer. It provides the details across our loan programs.',
			'whychoose' => 'A single-page describing how Velocity will help your client grow—use it to start your conversation with them.',
		);

		// Old descriptions the copy document replaces: how each one starts.
		$outdated = array(
			'mpfftf' => 'Single-page flyer that provides details of our FlexTerm',
			'mpffi'  => 'Attract interest from investors residing outside the U.S. looking for financing for their U.S. asset with this single-page flyer. It provides highlights',
		);

		// Request ID => PDF.
		$files = array();
		$form  = GFAPI::get_form( Velocity_Toolkit::FORM_ID );
		foreach ( (array) rgar( $form, 'confirmations' ) as $confirmation ) {
			$request_id = isset( $confirmation['conditionalLogic']['rules'][0]['value'] ) ? $confirmation['conditionalLogic']['rules'][0]['value'] : '';
			$urls       = wp_extract_urls( (string) rgar( $confirmation, 'message' ) );
			if ( $request_id && $urls ) {
				$files[ $request_id ] = $this->media_id( $urls[0] );
			}
		}

		// Request ID => image and description.
		$extras = $this->toolkit_page_extras();

		$order = 0;
		foreach ( $plan as $section => $docs ) {
			$term = term_exists( $section, Velocity_Toolkit::TAXONOMY );
			WP_CLI::log( sprintf( '%s %s', $term ? 'section  ' : 'add section', $section ) );
			if ( ! $term && $this->execute ) {
				$term = wp_insert_term( $section, Velocity_Toolkit::TAXONOMY );
			}
			$term_id = is_array( $term ) ? (int) $term['term_id'] : 0;

			foreach ( $docs as $doc ) {
				list( $title, $request_id, $wl_request_id, $is_new, $status ) = $doc;
				$file_name = isset( $doc[5] ) ? $doc[5] : '';
				$order    += 10;

				$exists = get_posts(
					array(
						'post_type'      => Velocity_Toolkit::POST_TYPE,
						'post_status'    => 'any',
						'posts_per_page' => 1,
						'fields'         => 'ids',
						'meta_key'       => 'velocity_toolkit_request_id',
						'meta_value'     => $request_id,
					)
				);
				if ( $exists ) {
					$excerpt  = trim( (string) get_post_field( 'post_excerpt', $exists[0] ) );
					$is_old   = isset( $outdated[ $request_id ] ) && 0 === strpos( $excerpt, $outdated[ $request_id ] );
					$describe = isset( $copy[ $request_id ] ) && ( '' === $excerpt || $is_old );

					WP_CLI::log( sprintf( '  keep     %s%s', $title, $describe ? ( $is_old ? ', new description' : ', add description' ) : '' ) );

					if ( $describe && $this->execute ) {
						wp_update_post(
							array(
								'ID'           => $exists[0],
								'post_excerpt' => wp_slash( $copy[ $request_id ] ),
							)
						);
					}
					continue;
				}

				// A form: its file is looked up by name in the media library.
				if ( $file_name ) {
					global $wpdb;
					$files[ $request_id ] = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
						$wpdb->prepare(
							"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value LIKE %s ORDER BY post_id DESC LIMIT 1",
							'%/' . $wpdb->esc_like( $file_name )
						)
					);
				}

				$file    = isset( $files[ $request_id ] ) ? $files[ $request_id ] : 0;
				$file_wl = ( $wl_request_id && isset( $files[ $wl_request_id ] ) ) ? $files[ $wl_request_id ] : 0;
				$extra   = isset( $extras[ $request_id ] ) ? $extras[ $request_id ] : array(
					'image' => 0,
					'text'  => '',
				);

				if ( isset( $copy[ $request_id ] ) && ( '' === trim( $extra['text'] ) || ( isset( $outdated[ $request_id ] ) && 0 === strpos( trim( $extra['text'] ), $outdated[ $request_id ] ) ) ) ) {
					$extra['text'] = $copy[ $request_id ];
				}

				if ( ! $file ) {
					WP_CLI::warning( sprintf( '%s (%s): %s, skipped.', $title, $request_id, $file_name ? 'the file ' . $file_name . ' is not in the media library' : 'no PDF found in the form' ) );
					continue;
				}

				WP_CLI::log(
					sprintf(
						'  add      %s (%s, %s)%s%s',
						$title,
						$request_id,
						$status,
						$file_wl ? ', with White Label' : '',
						$extra['image'] ? '' : ', no image'
					)
				);

				if ( ! $this->execute ) {
					continue;
				}

				$post_id = wp_insert_post(
					array(
						'post_type'    => Velocity_Toolkit::POST_TYPE,
						'post_status'  => $status,
						'post_title'   => $title,
						'post_excerpt' => $extra['text'],
						'menu_order'   => $order,
					)
				);

				update_post_meta( $post_id, 'velocity_toolkit_request_id', $request_id );
				update_post_meta( $post_id, 'velocity_toolkit_file', wp_get_attachment_url( $file ) );
				update_post_meta( $post_id, 'velocity_toolkit_file_id', $file );
				if ( $file_wl ) {
					update_post_meta( $post_id, 'velocity_toolkit_file_wl', wp_get_attachment_url( $file_wl ) );
					update_post_meta( $post_id, 'velocity_toolkit_file_wl_id', $file_wl );
				}
				// The forms libraries are open to anyone. Everything else asks for the form once.
				if ( ! $file_name ) {
					update_post_meta( $post_id, 'velocity_toolkit_locked', 'on' );
				}
				if ( $is_new ) {
					update_post_meta( $post_id, 'velocity_toolkit_new', 'on' );
				}
				if ( $extra['image'] ) {
					set_post_thumbnail( $post_id, $extra['image'] );
				}
				if ( $term_id ) {
					wp_set_object_terms( $post_id, array( $term_id ), Velocity_Toolkit::TAXONOMY );
				}
				Velocity_Toolkit::fill_links( $post_id );
			}
		}

		if ( $this->execute ) {
			WP_CLI::success( 'Toolkit documents created. Edit them in Broker Toolkit.' );
		} else {
			WP_CLI::success( 'Dry run finished. Nothing was changed.' );
		}
	}

	/**
	 * Image and description of each document on the old Broker Toolkit page,
	 * by request ID. Reads the page, or its last revision with toolkit
	 * buttons when the page was already emptied.
	 *
	 * @return array Request ID => array( image, text ).
	 */
	private function toolkit_page_extras() {
		$page = $this->page( 'broker-tools' );
		if ( ! $page ) {
			return array();
		}

		$source = false !== strpos( $page->post_content, 'pdfrequest' ) ? $page->post_content : '';
		if ( ! $source ) {
			foreach ( wp_get_post_revisions( $page->ID ) as $revision ) {
				if ( false !== strpos( $revision->post_content, 'pdfrequest' ) ) {
					$source = $revision->post_content;
					break;
				}
			}
		}

		$extras   = array();
		$last_img = 0;
		$last_p   = '';
		$walk     = function ( $blocks ) use ( &$walk, &$extras, &$last_img, &$last_p ) {
			foreach ( $blocks as $block ) {
				if ( empty( $block['blockName'] ) ) {
					continue;
				}
				if ( false !== strpos( $block['blockName'], 'image' ) ) {
					if ( ! empty( $block['attrs']['id'] ) ) {
						$last_img = (int) $block['attrs']['id'];
					} elseif ( preg_match( '/src="([^"]+)"/', $block['innerHTML'], $match ) ) {
						$last_img = $this->media_id( $match[1] );
					}
					$last_p = '';
				} elseif ( preg_match( '/paragraph|text/', $block['blockName'] ) ) {
					$text = trim( html_entity_decode( wp_strip_all_tags( $block['innerHTML'] ) ) );
					if ( $text ) {
						$last_p = preg_replace( '/\s+/u', ' ', str_replace( "\xc2\xa0", ' ', $text ) );
					}
				} elseif ( 'kadence/singlebtn' === $block['blockName'] && ! empty( $block['attrs']['link'] ) ) {
					if ( preg_match( '/resource_id=([a-z0-9_-]+)/i', $block['attrs']['link'], $match ) && ! isset( $extras[ $match[1] ] ) ) {
						$extras[ $match[1] ] = array(
							'image' => $last_img,
							'text'  => $last_p,
						);
					}
				}
				if ( ! empty( $block['innerBlocks'] ) ) {
					$walk( $block['innerBlocks'] );
				}
			}
		};
		$walk( parse_blocks( $source ) );

		return $extras;
	}

	/**
	 * Media ID of a file URL. Falls back to the path under uploads, for URLs
	 * that still carry another environment's domain.
	 *
	 * @param string $url File URL.
	 * @return int Media ID, or 0.
	 */
	private function media_id( $url ) {
		$id = attachment_url_to_postid( $url );
		if ( $id ) {
			return $id;
		}

		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$at   = strpos( $path, '/uploads/' );
		if ( false === $at ) {
			return 0;
		}

		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value = %s LIMIT 1",
				substr( $path, $at + 9 )
			)
		);
	}

	/**
	 * Prepares the shared forms.
	 *
	 * Contact (Gravity Form 12, "Contact Us Page"): labels, placeholders and
	 * button from the design, email and phone side by side, and a required
	 * consent checkbox. Its entries, notifications and confirmation are kept.
	 * Once the consent field exists, the form is left alone.
	 *
	 * Newsletter: creates the form "Newsletter Signup" if it does not exist.
	 * It stores each sign-up as an entry and sends no email. The connection to
	 * the newsletter service is added to this form later.
	 *
	 * Without --execute it only reports what it would do.
	 *
	 * ## OPTIONS
	 *
	 * [--execute]
	 * : Apply the changes.
	 *
	 * ## EXAMPLES
	 *
	 *     wp velocity seed-forms
	 *     wp velocity seed-forms --execute
	 *
	 * @subcommand seed-forms
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 */
	public function seed_forms( $args, $assoc_args ) {
		$this->execute = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'execute', false );

		if ( ! class_exists( 'GFAPI' ) ) {
			WP_CLI::error( 'Gravity Forms must be active.' );
		}

		WP_CLI::log( $this->execute ? 'EXECUTING.' : 'DRY RUN. Nothing is changed. Add --execute to apply.' );

		$this->seed_contact_form();
		$this->seed_newsletter_form();

		if ( $this->execute ) {
			WP_CLI::success( 'Forms are ready.' );
		} else {
			WP_CLI::success( 'Dry run finished. Nothing was changed.' );
		}
	}

	/**
	 * Brings the contact form in line with the design.
	 */
	private function seed_contact_form() {
		$form = GFAPI::get_form( VM_CONTACT_FORM_ID );

		if ( ! $form ) {
			WP_CLI::warning( sprintf( 'Form %d, the contact form, does not exist. Skipped.', VM_CONTACT_FORM_ID ) );
			return;
		}

		foreach ( $form['fields'] as $field ) {
			if ( 'consent' === $field->type ) {
				WP_CLI::log( sprintf( '  keep     Contact form (#%d): it already has the consent field.', $form['id'] ) );
				return;
			}
		}

		// Field ID => label, placeholder, columns out of 12.
		$design = array(
			1 => array( 'First name', 'First name', 6 ),
			7 => array( 'Last name', 'Last name', 6 ),
			3 => array( 'Work email', 'you@brokerage.com', 6 ),
			4 => array( 'Phone', '(000) 000-0000', 6 ),
			2 => array( 'Company', 'Company name', 12 ),
			8 => array( 'Inquiry Type', 'Select a topic', 12 ),
			9 => array( 'Message', 'How can we help?', 12 ),
		);

		$max_id      = 0;
		$email_group = '';
		foreach ( $form['fields'] as $field ) {
			$max_id = max( $max_id, (int) $field->id );
			if ( 3 === (int) $field->id ) {
				$email_group = $field->layoutGroupId;
			}
		}

		foreach ( $form['fields'] as $field ) {
			$id = (int) $field->id;
			if ( ! isset( $design[ $id ] ) ) {
				continue;
			}
			WP_CLI::log( sprintf( '  update   Contact field %d: "%s", placeholder "%s"', $id, $design[ $id ][0], $design[ $id ][1] ) );
			$field->label                = $design[ $id ][0];
			$field->placeholder          = $design[ $id ][1];
			$field->layoutGridColumnSpan = $design[ $id ][2];
			// Email and phone share a row.
			if ( 4 === $id && $email_group ) {
				$field->layoutGroupId = $email_group;
			}
		}

		$consent_id = $max_id + 1;
		WP_CLI::log( sprintf( '  add      Contact field %d: consent checkbox, required', $consent_id ) );
		WP_CLI::log( '  update   Contact button: "Send Message"' );

		$form['fields'][] = GF_Fields::create(
			array(
				'type'                 => 'consent',
				'id'                   => $consent_id,
				'formId'               => $form['id'],
				'label'                => 'Consent',
				'labelPlacement'       => 'hidden_label',
				'isRequired'           => true,
				'checkboxLabel'        => 'I agree that Velocity may contact me about my inquiry. I have read the <a href="/privacy/">Privacy Policy</a>.',
				'description'          => '',
				'layoutGridColumnSpan' => 12,
				'inputs'               => array(
					array(
						'id'    => $consent_id . '.1',
						'label' => 'Consent',
						'name'  => '',
					),
					array(
						'id'       => $consent_id . '.2',
						'label'    => 'Text',
						'name'     => '',
						'isHidden' => true,
					),
					array(
						'id'       => $consent_id . '.3',
						'label'    => 'Description',
						'name'     => '',
						'isHidden' => true,
					),
				),
				'choices'              => array(
					array(
						'text'       => 'Checked',
						'value'      => '1',
						'isSelected' => false,
					),
				),
			)
		);

		$form['button']['text'] = 'Send Message';

		if ( $this->execute ) {
			$result = GFAPI::update_form( $form );
			if ( is_wp_error( $result ) ) {
				WP_CLI::error( $result->get_error_message() );
			}
		}
	}

	/**
	 * Creates the newsletter form.
	 */
	private function seed_newsletter_form() {
		$existing = (int) GFFormsModel::get_form_id( VM_NEWSLETTER_FORM_TITLE );

		if ( $existing ) {
			WP_CLI::log( sprintf( '  keep     Newsletter form (#%d)', $existing ) );
			return;
		}

		WP_CLI::log( sprintf( '  add      Newsletter form "%s": one email field, no notification', VM_NEWSLETTER_FORM_TITLE ) );

		if ( ! $this->execute ) {
			return;
		}

		$result = GFAPI::add_form(
			array(
				'title'                => VM_NEWSLETTER_FORM_TITLE,
				'description'          => '',
				'labelPlacement'       => 'top_label',
				'descriptionPlacement' => 'below',
				'cssClass'             => 'vm-form-inline',
				'enableHoneypot'       => true,
				'button'               => array(
					'type'     => 'text',
					'text'     => 'Sign Me Up',
					'imageUrl' => '',
				),
				'fields'               => array(
					array(
						'type'           => 'email',
						'id'             => 1,
						'label'          => 'Work email',
						'labelPlacement' => 'hidden_label',
						'placeholder'    => 'Your work email',
						'isRequired'     => true,
						'size'           => 'large',
					),
				),
				'notifications'        => array(),
				'confirmations'        => array(
					'vmnewsletter1' => array(
						'id'        => 'vmnewsletter1',
						'name'      => 'Default Confirmation',
						'isDefault' => true,
						'type'      => 'message',
						'message'   => 'Thanks for subscribing. Look for the next issue in your inbox.',
					),
				),
			)
		);

		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}
	}

	/**
	 * Create one seeded post, or leave it alone if it exists.
	 *
	 * @param string   $key     Seed key, stored in post meta to find it later.
	 * @param string   $type    Post type.
	 * @param string   $title   Post title.
	 * @param callable $content Builds the content from the post ID.
	 * @param array    $meta    Post meta to set.
	 * @return int Post ID, or 0 on a dry run for a post that does not exist.
	 */
	private function seed_post( $key, $type, $title, $content, $meta ) {
		$found = get_posts(
			array(
				'post_type'   => $type,
				'post_status' => array( 'publish', 'draft', 'private' ),
				'meta_key'    => Velocity_Seed::MARKER, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'  => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'numberposts' => 1,
				'fields'      => 'ids',
			)
		);

		$post_id = $found ? (int) $found[0] : 0;

		if ( $post_id && ! $this->force ) {
			WP_CLI::log( sprintf( '  exists   #%d  %s (left as it is)', $post_id, $title ) );
			return $post_id;
		}

		WP_CLI::log( sprintf( '  %s  %s  %s', $post_id ? 'rebuild' : 'create ', $type, $title ) );

		if ( ! $this->execute ) {
			return $post_id;
		}

		if ( ! $post_id ) {
			$post_id = wp_insert_post(
				array(
					'post_type'   => $type,
					'post_title'  => $title,
					'post_status' => 'publish',
				),
				true
			);

			if ( is_wp_error( $post_id ) ) {
				WP_CLI::error( $post_id->get_error_message() );
			}

			update_post_meta( $post_id, Velocity_Seed::MARKER, $key );
		}

		// Block unique IDs include the post ID, so content is built after insert.
		wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => wp_slash( call_user_func( $content, $post_id ) ),
			)
		);

		foreach ( $meta as $name => $value ) {
			update_post_meta( $post_id, $name, $value );
		}

		return (int) $post_id;
	}

	/**
	 * Save the options that are about to be deleted to a JSON file in uploads.
	 */
	private function backup_options() {
		$data = array();

		foreach ( self::OPTIONS_TO_REMOVE as $name ) {
			$value = get_option( $name, null );
			if ( null !== $value ) {
				$data[ $name ] = $value;
			}
		}

		$uploads = wp_upload_dir();
		$file    = trailingslashit( $uploads['basedir'] ) . 'velocity-cleanup-options-' . gmdate( 'Ymd-His' ) . '.json';

		if ( false === file_put_contents( $file, wp_json_encode( $data, JSON_PRETTY_PRINT ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			WP_CLI::error( 'Could not write the options backup to ' . $file . '. Nothing was changed.' );
		}

		WP_CLI::log( 'Options backup written to ' . $file );
	}

	/**
	 * Remove one post, or report it on a dry run.
	 *
	 * @param object $post Row with ID, post_type, post_status and post_title.
	 * @param string $verb What is being done, for the log.
	 */
	private function remove_post( $post, $verb = 'remove' ) {
		WP_CLI::log( sprintf( '  %s  #%d  %-20s %-8s %s', $verb, $post->ID, $post->post_type, $post->post_status, $post->post_title ) );

		if ( ! $this->execute ) {
			return;
		}

		if ( $this->force ) {
			wp_delete_post( $post->ID, true );
		} else {
			wp_trash_post( $post->ID );
		}
	}

	/**
	 * Remove every post of the old front-end post types.
	 *
	 * Queries the table directly because some of these post types are not
	 * registered any more (Beaver Builder is not active).
	 *
	 * @return int Number of posts.
	 */
	private function remove_front_end_posts() {
		global $wpdb;

		WP_CLI::log( '' );
		WP_CLI::log( '== Old front-end posts ==' );

		$placeholders = implode( ',', array_fill( 0, count( self::POST_TYPES_TO_REMOVE ), '%s' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$posts = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_type, post_status, post_title, post_name FROM {$wpdb->posts} WHERE post_type IN ($placeholders) AND post_status NOT IN ('trash','auto-draft','inherit') ORDER BY post_type, ID", self::POST_TYPES_TO_REMOVE ) );

		$count = 0;
		foreach ( $posts as $post ) {
			if ( 'wp_block' === $post->post_type && in_array( $post->post_title, self::PROTECTED_BLOCK_TITLES, true ) ) {
				WP_CLI::log( sprintf( '  keep    #%d  wp_block  %s (used by code)', $post->ID, $post->post_title ) );
				continue;
			}

			if ( isset( self::PROTECTED_POSTS[ $post->post_type ] ) && in_array( $post->post_title, self::PROTECTED_POSTS[ $post->post_type ], true ) ) {
				WP_CLI::log( sprintf( '  keep    #%d  %-20s %s (careers)', $post->ID, $post->post_type, $post->post_title ) );
				continue;
			}

			// Global styles that belong to the active theme.
			if ( 'wp_global_styles' === $post->post_type && 'wp-global-styles-' . get_stylesheet() === $post->post_name ) {
				WP_CLI::log( sprintf( '  keep    #%d  wp_global_styles  (active theme)', $post->ID ) );
				continue;
			}

			// The new header, menus and footer made by `wp velocity seed-chrome`.
			if ( get_post_meta( $post->ID, Velocity_Seed::MARKER, true ) ) {
				WP_CLI::log( sprintf( '  keep    #%d  %-20s %s (new build)', $post->ID, $post->post_type, $post->post_title ) );
				continue;
			}

			$this->remove_post( $post );
			++$count;
		}

		return $count;
	}

	/**
	 * All pages that are not trashed.
	 *
	 * @return object[]
	 */
	private function get_pages() {
		global $wpdb;

		return $wpdb->get_results( "SELECT ID, post_type, post_status, post_title, post_name, LENGTH(post_content) AS content_length FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status NOT IN ('trash','auto-draft','inherit') ORDER BY ID" );
	}

	/**
	 * Whether a page is removed rather than emptied.
	 *
	 * @param object $page Page row.
	 * @return bool
	 */
	private function is_page_removed( $page ) {
		return 'publish' !== $page->post_status || in_array( $page->post_name, self::PAGE_SLUGS_TO_REMOVE, true );
	}

	/**
	 * Remove draft pages and the pages listed as obsolete.
	 *
	 * @return int Number of pages.
	 */
	private function remove_pages() {
		WP_CLI::log( '' );
		WP_CLI::log( '== Pages removed (drafts and obsolete) ==' );

		$count = 0;
		foreach ( $this->get_pages() as $page ) {
			if ( ! $this->is_page_removed( $page ) ) {
				continue;
			}

			$this->remove_post( $page );
			++$count;
		}

		return $count;
	}

	/**
	 * Empty the content of the published pages that stay.
	 *
	 * The page keeps its ID, slug, parent and SEO meta. WordPress stores the
	 * old content as a revision.
	 *
	 * @return int Number of pages.
	 */
	private function empty_pages() {
		global $wpdb;

		WP_CLI::log( '' );
		WP_CLI::log( '== Pages emptied (ID, URL and SEO data stay) ==' );

		$count = 0;
		foreach ( $this->get_pages() as $page ) {
			if ( $this->is_page_removed( $page ) ) {
				continue;
			}

			if ( in_array( $page->post_name, self::PAGE_SLUGS_TO_KEEP, true ) ) {
				WP_CLI::log( sprintf( '  keep    #%d  /%s/  %s (content untouched)', $page->ID, $page->post_name, $page->post_title ) );
				continue;
			}

			// Already empty: nothing to do. Keeps the command safe to run twice.
			if ( 0 === (int) $page->content_length ) {
				continue;
			}

			WP_CLI::log( sprintf( '  empty   #%d  /%s/  %s (%d bytes)', $page->ID, $page->post_name, $page->post_title, $page->content_length ) );
			++$count;

			if ( ! $this->execute ) {
				continue;
			}

			wp_update_post(
				array(
					'ID'           => $page->ID,
					'post_content' => '',
				)
			);

			// Per-page Kadence settings: title, layout, transparent header.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key LIKE %s", $page->ID, $wpdb->esc_like( '_kad_' ) . '%' ) );
			clean_post_cache( $page->ID );
		}

		return $count;
	}

	/**
	 * Remove Beaver Builder layout data left on posts.
	 *
	 * @return int Number of meta rows.
	 */
	private function remove_beaver_meta() {
		global $wpdb;

		WP_CLI::log( '' );
		WP_CLI::log( '== Beaver Builder post meta ==' );

		$like  = $wpdb->esc_like( '_fl_builder' ) . '%';
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $like ) );

		WP_CLI::log( sprintf( '  remove  %d rows with a meta key starting with _fl_builder', $count ) );

		if ( $this->execute && $count ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $like ) );
		}

		return $count;
	}

	/**
	 * Remove classic nav menus. The new header uses Kadence navigation blocks.
	 *
	 * @return int Number of menus.
	 */
	private function remove_nav_menus() {
		WP_CLI::log( '' );
		WP_CLI::log( '== Classic nav menus ==' );

		$menus = wp_get_nav_menus();

		foreach ( $menus as $menu ) {
			WP_CLI::log( sprintf( '  remove  %s (%d items)', $menu->name, $menu->count ) );

			if ( $this->execute ) {
				wp_delete_nav_menu( $menu->term_id );
			}
		}

		return count( $menus );
	}

	/**
	 * Remove the options that hold the old design.
	 *
	 * @return int Number of options that existed.
	 */
	private function remove_options() {
		WP_CLI::log( '' );
		WP_CLI::log( '== Options ==' );

		$count = 0;
		foreach ( self::OPTIONS_TO_REMOVE as $name ) {
			if ( null === get_option( $name, null ) ) {
				WP_CLI::log( '  absent  ' . $name );
				continue;
			}

			WP_CLI::log( '  remove  ' . $name );
			++$count;

			if ( $this->execute ) {
				delete_option( $name );
			}
		}

		return $count;
	}
}

WP_CLI::add_command( 'velocity', 'Velocity_CLI' );
