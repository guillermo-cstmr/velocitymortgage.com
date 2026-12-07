<?php
/**
 * Become a Partner: the page, its form and its thank-you page.
 *
 * Builds the first version of the two pages as Kadence blocks, with the same
 * helpers as the home page, and the Gravity Form the first one shows. They
 * are written once by "wp velocity seed-partner". After that the pages are
 * edited in the block editor and the form in Forms, like any other.
 *
 * Become a Partner, /become-a-partner/:
 * Section 1, "Partner introduction and registration": the title, the intro,
 * three benefits and a trust line on the left, the form on the right.
 * Section 2, "Frequently asked questions".
 *
 * Thank you, /become-a-partner/thank-you/: where the form sends the broker
 * after registering. Search engines are asked not to list it.
 *
 * See docs/components.md, "Become a Partner" and "Forms".
 *
 * Kept compatible with PHP 7.4, see class-velocity-cli.php.
 *
 * @package Velocity_Kadence
 */

defined( 'ABSPATH' ) || exit;

/**
 * Become a Partner seed content.
 */
class Velocity_Partner {

	/**
	 * Slug of the page.
	 */
	const SLUG = 'become-a-partner';

	/**
	 * Slug of the thank-you page, under the page.
	 */
	const THANKS_SLUG = 'thank-you';

	/**
	 * The states of the form's list, with the District of Columbia.
	 */
	const STATES = array(
		'Alabama',
		'Alaska',
		'Arizona',
		'Arkansas',
		'California',
		'Colorado',
		'Connecticut',
		'Delaware',
		'District of Columbia',
		'Florida',
		'Georgia',
		'Hawaii',
		'Idaho',
		'Illinois',
		'Indiana',
		'Iowa',
		'Kansas',
		'Kentucky',
		'Louisiana',
		'Maine',
		'Maryland',
		'Massachusetts',
		'Michigan',
		'Minnesota',
		'Mississippi',
		'Missouri',
		'Montana',
		'Nebraska',
		'Nevada',
		'New Hampshire',
		'New Jersey',
		'New Mexico',
		'New York',
		'North Carolina',
		'North Dakota',
		'Ohio',
		'Oklahoma',
		'Oregon',
		'Pennsylvania',
		'Rhode Island',
		'South Carolina',
		'South Dakota',
		'Tennessee',
		'Texas',
		'Utah',
		'Vermont',
		'Virginia',
		'Washington',
		'West Virginia',
		'Wisconsin',
		'Wyoming',
	);

	/**
	 * One benefit: a title and a line, in a light card.
	 *
	 * @param int    $post_id Page ID.
	 * @param string $key     Key for the unique IDs.
	 * @param string $title   Title.
	 * @param string $text    Text.
	 * @return string
	 */
	private static function benefit( $post_id, $key, $title, $text ) {
		return Velocity_Seed::column(
			$post_id,
			$key,
			Velocity_Home::card_title( $post_id, $key, $title, array( 'lh' => 1.1 ) ) . "\n\n" .
			Velocity_Home::body( $post_id, $key, $text ),
			array(
				'background'     => 'rgba(255,255,255,0.48)',
				'borderStyle'    => Velocity_Home::border( '#e5e5e5' ),
				'borderRadius'   => array( 8, 8, 8, 8 ),
				'padding'        => array( '24', '24', '24', '24' ),
				'mobilePadding'  => array( '20', '20', '20', '20' ),
				'rowGapVariable' => array( 'custom', '', '' ),
				'rowGap'         => array( 12, '', 8 ),
				'metadata'       => array( 'name' => $title ),
			)
		);
	}

	/**
	 * Partner introduction and registration: the pitch beside the form.
	 *
	 * @param int $post_id Page ID.
	 * @return string
	 */
	public static function intro( $post_id ) {
		$benefits = Velocity_Seed::column(
			$post_id,
			'intro-benefits',
			self::benefit( $post_id, 'intro-benefit-1', 'More Ways to Get to Yes', 'We lend our own money and judge based on property, helping more clients qualify.' ) . "\n\n" .
			self::benefit( $post_id, 'intro-benefit-2', 'Direct Access to Decision Makers', 'Getting answers the same day you ask a question lets you close deals quickly.' ) . "\n\n" .
			self::benefit( $post_id, 'intro-benefit-3', 'Loan Terms That Last 30 Years', 'Get terms private lenders rarely offer to keep client plans moving.' ),
			array(
				'rowGapVariable' => array( 'custom', '', '' ),
				'rowGap'         => array( 16, '', '' ),
				'metadata'       => array( 'name' => 'Broker benefits' ),
			)
		);

		$trust = Velocity_Seed::column(
			$post_id,
			'intro-trust',
			Velocity_Home::t(
				$post_id,
				'intro-trust-line',
				'Join 3,000+ approved broker partners already placing deals with Velocity.',
				array(
					'color'  => Velocity_Seed::color( 'palette5' ),
					'margin' => array( '0', '', '0', '' ),
				)
			),
			array(
				// The rule above the line: a top border only.
				'borderStyle' => array(
					array(
						'top'    => array( '#c3c3c3', '', 1 ),
						'right'  => array( '', '', '' ),
						'bottom' => array( '', '', '' ),
						'left'   => array( '', '', '' ),
						'unit'   => 'px',
					),
				),
				'padding'     => array( '24', '', '0', '' ),
				'metadata'    => array( 'name' => 'Trust line' ),
			)
		);

		// The title and the intro are one group, so the gap of the column is
		// the only space between the groups.
		$opening = Velocity_Seed::column(
			$post_id,
			'intro-opening',
			Velocity_Home::t(
				$post_id,
				'intro-title',
				'Become a Velocity Partner',
				array(
					'tag'    => 'h1',
					'margin' => array( '0', '', '0', '' ),
					'class'  => 'is-style-vm-reveal-lines',
				)
			) . "\n\n" .
			Velocity_Home::subtitle(
				$post_id,
				'intro',
				'We lend our own money and work exclusively with brokers, giving you more flexibility, direct access to decision-makers, and more ways to get deals done.'
			),
			array(
				'rowGapVariable' => array( 'custom', '', '' ),
				'rowGap'         => array( 24, '', 16 ),
				'metadata'       => array( 'name' => 'Opening pitch' ),
			)
		);

		$pitch = $opening . "\n\n" . $benefits . "\n\n" . $trust;

		$form = Velocity_Seed::column(
			$post_id,
			'intro-form',
			Velocity_Home::t(
				$post_id,
				'intro-form-title',
				'Start Your Partnership',
				array(
					'tag'    => 'h2',
					'size'   => array( 30, '', 24 ),
					'weight' => '600',
					'lh'     => 1.1,
					'margin' => array( '0', '', '0', '' ),
				)
			) . "\n\n<!-- wp:shortcode -->\n[vm_form name=\"partner\"]\n<!-- /wp:shortcode -->",
			array(
				'background'     => 'rgba(244,244,244,0.2)',
				'borderStyle'    => Velocity_Home::border( 'rgba(43,53,120,0.5)' ),
				'borderRadius'   => array( 13, 13, 13, 13 ),
				'padding'        => array( '32', '32', '32', '32' ),
				'mobilePadding'  => array( '24', '16', '24', '16' ),
				'rowGapVariable' => array( 'custom', '', '' ),
				'rowGap'         => array( 20, '', '' ),
				'metadata'       => array( 'name' => 'Registration form' ),
			)
		);

		return Velocity_Seed::row(
			$post_id,
			'intro',
			array(
				Velocity_Seed::column(
					$post_id,
					'intro-pitch',
					$pitch,
					array(
						'rowGapVariable' => array( 'custom', '', '' ),
						'rowGap'         => array( 32, '', 24 ),
						'metadata'       => array( 'name' => 'Broker pitch' ),
					)
				),
				Velocity_Seed::column( $post_id, 'intro-form-col', $form ),
			),
			array(
				'align'             => 'full',
				'bgColor'           => Velocity_Seed::color( 'palette7' ),
				'inheritMaxWidth'   => true,
				'padding'           => array( '88', '', '88', '' ),
				'tabletPadding'     => array( '64', '', '64', '' ),
				'mobilePadding'     => array( '40', '', '40', '' ),
				'verticalAlignment' => 'middle',
				'firstColumnWidth'  => 48,
				'secondColumnWidth' => 52,
				'columnGutter'      => 'custom',
				'customGutter'      => array( 70, 40, 32 ),
				'tabletLayout'      => 'row',
				'mobileLayout'      => 'row',
				'metadata'          => array( 'name' => 'Partner introduction and registration' ),
			)
		);
	}

	/**
	 * Frequently asked questions.
	 *
	 * @param int $post_id Page ID.
	 * @return string
	 */
	public static function faq( $post_id ) {
		return Velocity_Home::faq_section(
			$post_id,
			array(
				array(
					'Why partner with a wholesale lender like Velocity?',
					array(
						'Because we can fund the loan while you keep the client. As a wholesale lender, we work only through brokers, and because we lend our own money and keep the loans, we can offer longer 30-year terms and make same-day decisions.',
						'That’s the difference on an ordinary day. Your client stays yours, the answer on a deal comes from the people who can give it, and the loan does not change hands after closing. Fill out one form to start it. You don’t sign anything until there’s a deal.',
					),
				),
				array(
					'Where does Velocity’s money come from?',
					array(
						'Out of our own accounts. That means our money is ours alone. We’re a direct portfolio lender, so we lend only our own money and hold the loans instead of selling them. Backing us is our publicly-traded parent, Velocity Financial (NYSE: VEL).',
						'In other words, the money is there when the deal is ready to fund, and it’s still there when the market turns. A lender that borrows its money changes its rules when its lender does. A lender like us, with a public parent and our own capital, does not.',
					),
				),
				array(
					'What happens after I submit the form?',
					array(
						'You’ll get a response from our broker approval team within 24 to 48 hours, then a conversation with your account executive to hear what you do and show you where we fit your deals. Nothing gets signed at this step, and you don’t need a deal to start.',
						'The approval package comes later on, when your first deal is ready. Your account executive sends it to your broker of record for their signature. That covers your brokerage for a year. While this paperwork happens, your deal keeps on moving.',
					),
				),
				array(
					'Is there a cost to partner with Velocity?',
					array(
						'There’s no cost to register and there’s no fee to partner. Filling out the form only takes a minute, the conversation with your account executive is part of the process, and the approval package that follows your first deal is just paperwork, not a fee.',
						'What a deal costs is part of the terms your account executive sends with it. This pricing never appears on the site. That means you can bring the deal, get the terms, and decide with your client from there. Registering commits you to nothing.',
					),
				),
				array(
					'Can a loan officer register, or does it have to be the owner?',
					array(
						'Your broker of record (meaning an owner or officer, not a loan officer or processor) signs the approval package. Registering, however, is a different step that just starts the conversation with your account executive. Anyone can do that.',
						'So if a loan officer wants to act, they don’t have to wait for the owner. Just know that when your first deal is ready, the package goes to the person who can sign (an owner or officer), and it covers the whole brokerage for a year.',
					),
				),
			)
		);
	}

	/**
	 * Every section of the page, in page order.
	 *
	 * @param int $post_id Page ID.
	 * @return string
	 */
	public static function content( $post_id ) {
		return self::intro( $post_id ) . "\n\n" . self::faq( $post_id );
	}

	/**
	 * The thank-you page: a tick, the title and what happens next.
	 *
	 * @param int $post_id Page ID.
	 * @return string
	 */
	public static function thanks( $post_id ) {
		$white = Velocity_Seed::color( 'palette9' );

		$inner = array(
			// WordPress's own class for a centered image.
			Velocity_Home::image( $post_id, 'icon', 'icon-check-box.svg', 53, '', 'aligncenter', 'partner', array( 'imgMaxWidthMobile' => 44 ) ),
			Velocity_Home::t(
				$post_id,
				'title',
				'Thanks for registering!',
				array(
					'tag'    => 'h1',
					'align'  => 'center',
					'color'  => $white,
					'width'  => 813,
					'margin' => array( '14', 'auto', '24', 'auto' ),
				)
			),
			Velocity_Home::t(
				$post_id,
				'text',
				'Your information is with our team, and you’ll hear from us within 48 hours to get started. Have a deal ready? Mention it — that’s the fastest way to get approved.',
				array(
					'align'  => 'center',
					'size'   => array( 20, '', 18 ),
					'lh'     => 1.31,
					'color'  => $white,
					'width'  => 813,
					'margin' => array( '0', 'auto', '0', 'auto' ),
				)
			),
		);

		return Velocity_Home::section(
			$post_id,
			'thanks',
			implode( "\n\n", $inner ),
			'Registration confirmation',
			array(
				'bgColor'       => Velocity_Seed::color( 'palette3' ),
				'padding'       => array( '110', '', '110', '' ),
				'mobilePadding' => array( '64', '', '72', '' ),
			)
		);
	}

	/**
	 * The Gravity Form of the page, as GFAPI::add_form() takes it.
	 *
	 * Seven fields, the email asked twice, and the consent
	 * checkbox. The design has a
	 * reCAPTCHA too: it is left out until the site has its reCAPTCHA keys
	 * (Forms, Settings, reCAPTCHA), and Gravity Forms' honeypot stands in.
	 *
	 * It sends nothing to Velocity's API yet: the webhook is added in Forms, in
	 * the form's settings, once Velocity gives its address and fields.
	 *
	 * @param int $thanks_id ID of the thank-you page, where the form sends
	 *                       the broker.
	 * @return array
	 */
	public static function form( $thanks_id ) {
		$choices = array();

		foreach ( self::STATES as $state ) {
			$choices[] = array(
				'text'       => $state,
				'value'      => $state,
				'isSelected' => false,
			);
		}

		return array(
			'title'                => VM_PARTNER_FORM_TITLE,
			'description'          => '',
			'labelPlacement'       => 'top_label',
			'descriptionPlacement' => 'below',
			'subLabelPlacement'    => 'above',
			// The design marks a required field with "*".
			'requiredIndicator'    => 'asterisk',
			// The message of a field sent with a mistake shows under it.
			'validationPlacement'  => 'below',
			'enableHoneypot'       => true,
			'button'               => array(
				'type'     => 'text',
				'text'     => 'Become a Partner',
				'imageUrl' => '',
			),
			'fields'               => array(
				array(
					'type'                 => 'text',
					'id'                   => 1,
					'label'                => 'First Name',
					'placeholder'          => 'First name',
					'isRequired'           => true,
					'size'                 => 'large',
					'layoutGridColumnSpan' => 6,
					'layoutGroupId'        => 'vmname',
				),
				array(
					'type'                 => 'text',
					'id'                   => 2,
					'label'                => 'Last Name',
					'placeholder'          => 'Last name',
					'isRequired'           => true,
					'size'                 => 'large',
					'layoutGridColumnSpan' => 6,
					'layoutGroupId'        => 'vmname',
				),
				// One field with its confirmation: Gravity Forms checks that
				// the two addresses are the same. Its own label is for screen
				// readers only: each input shows its label, "Email" and
				// "Confirm Email".
				array(
					'type'                 => 'email',
					'id'                   => 3,
					'label'                => 'Email',
					'labelPlacement'       => 'hidden_label',
					'isRequired'           => true,
					'size'                 => 'large',
					'emailConfirmEnabled'  => true,
					'subLabelPlacement'    => 'above',
					'layoutGridColumnSpan' => 12,
					'inputs'               => array(
						array(
							'id'           => '3',
							'label'        => 'Enter Email',
							'customLabel'  => 'Email',
							'placeholder'  => 'you@brokerage.com',
							'autocomplete' => 'email',
						),
						array(
							'id'           => '3.2',
							'label'        => 'Confirm Email',
							'customLabel'  => 'Confirm Email',
							'placeholder'  => 'you@brokerage.com',
							'autocomplete' => 'email',
						),
					),
				),
				array(
					'type'                 => 'select',
					'id'                   => 4,
					'label'                => 'State',
					'placeholder'          => 'Your state',
					'isRequired'           => true,
					'size'                 => 'large',
					'choices'              => $choices,
					'layoutGridColumnSpan' => 12,
				),
				array(
					'type'                 => 'text',
					'id'                   => 5,
					'label'                => 'Company Name',
					'placeholder'          => 'Company Name',
					'isRequired'           => true,
					'size'                 => 'large',
					'layoutGridColumnSpan' => 6,
					'layoutGroupId'        => 'vmcompany',
				),
				array(
					'type'                 => 'phone',
					'id'                   => 6,
					'label'                => 'Phone',
					'placeholder'          => '(555) 555-5555',
					'phoneFormat'          => 'standard',
					'isRequired'           => true,
					'size'                 => 'large',
					'layoutGridColumnSpan' => 6,
					'layoutGroupId'        => 'vmcompany',
				),
				array(
					'type'                 => 'text',
					'id'                   => 7,
					'label'                => 'Your Velocity AE’s Name',
					'placeholder'          => 'AE’s Name',
					// Optional, as Velocity asked: a new broker often has no
					// account executive yet.
					'isRequired'           => false,
					'description'          => 'If you’re already working with a Velocity AE, enter their name',
					'size'                 => 'large',
					'layoutGridColumnSpan' => 12,
				),
				array(
					'type'                 => 'consent',
					'id'                   => 8,
					'label'                => 'Consent',
					'labelPlacement'       => 'hidden_label',
					'isRequired'           => true,
					// The line approved by Velocity's compliance team.
					'checkboxLabel'        => 'Subscription is intended for use by mortgage professionals only. By submitting this form you confirm you are a mortgage professional, and agree to marketing communications from Velocity Commercial Capital, LLC dba Velocity Mortgage Capital. Please review the related <a href="/terms-of-use/">terms of use</a> and <a href="/privacy/">privacy policy</a>.',
					'description'          => '',
					'layoutGridColumnSpan' => 12,
					'inputs'               => array(
						array(
							'id'    => '8.1',
							'label' => 'Consent',
							'name'  => '',
						),
						array(
							'id'       => '8.2',
							'label'    => 'Text',
							'name'     => '',
							'isHidden' => true,
						),
						array(
							'id'       => '8.3',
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
				),
			),
			'notifications'        => array(
				'vmpartneradmin' => array(
					'id'       => 'vmpartneradmin',
					'name'     => 'Admin Notification',
					'isActive' => true,
					'event'    => 'form_submission',
					'toType'   => 'email',
					'to'       => '{admin_email}',
					'subject'  => 'New partner registration from {First Name:1} {Last Name:2}',
					'message'  => '{all_fields}',
					'from'     => '{admin_email}',
					'replyTo'  => '{Email:3}',
				),
			),
			'confirmations'        => array(
				'vmpartner1' => array(
					'id'          => 'vmpartner1',
					'name'        => 'Thank-you page',
					'isDefault'   => true,
					'type'        => 'page',
					'pageId'      => (int) $thanks_id,
					'queryString' => '',
				),
			),
		);
	}
}
