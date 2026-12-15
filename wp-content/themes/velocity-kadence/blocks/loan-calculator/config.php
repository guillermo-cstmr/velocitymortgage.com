<?php
/**
 * Loan scenario calculator: every option, program, result and message.
 *
 * This file is the single place to change how the calculator behaves.
 * render.php prints it, view.js applies it. Nothing else holds a rule.
 *
 * Source: the sheet "Velocity Loan Scenario Calculator Matrix", approved by
 * Velocity (December 15, 2026). Options, results and messages are written as
 * there. The broker answers five questions and gets the program that fits
 * best. No rates or pricing are shown.
 *
 * How a result is chosen, in two steps:
 *
 * 1. "results" is read from top to bottom, and the first row whose
 *    conditions all match gives the program and the start of the message.
 *    So the order matters: the narrow cases come before the wide ones. The
 *    last row of each loan type has no condition other than the loan type,
 *    so every combination of answers gets a result.
 *
 * 2. "notes" is read in full: every note whose conditions match is added
 *    after the message, in the order of the list. A note can also depend on
 *    the program chosen in step 1.
 *
 * LEFT OUT, pending the words from Velocity: when a request ends in Fast50,
 * the sheet says the message also tells "why Fast50" but gives no text for
 * it. The calculator shows only the sentences the sheet does give.
 *
 * Kept compatible with PHP 7.4.
 *
 * @package Velocity_Kadence
 */

defined( 'ABSPATH' ) || exit;

$vm_fast50       = 'Fast50 puts the weight on property equity rather than credit score.';
$vm_bridge_units = 'Bridge loans are for 1–4 units only.';
$vm_bridge_fico  = 'Your borrower’s mid FICO is below 675, the bridge minimum.';

return array(

	// The form, in order. The first key of each list is not special: "default" is.
	'fields'          => array(
		'plan'     => array(
			'label'   => 'Loan type',
			'default' => 'long',
			'options' => array(
				'long'   => 'Long-term (Fixed for 30 years)',
				'bridge' => 'Bridge (Up to 24 months)',
			),
		),
		'property' => array(
			'label'   => 'Property type',
			'default' => '1-4',
			'options' => array(
				'1-4'        => '1–4 units',
				'multi'      => 'Multifamily (5+ units) or mixed-use',
				'commercial' => 'Commercial (Office, retail, warehouse, more)',
			),
		),
		'amount'   => array(
			'label'   => 'Loan amount',
			'default' => 'up-2mm',
			'options' => array(
				'up-2mm'   => 'Up to $2MM',
				'2mm-10mm' => '$2MM – $10MM',
			),
		),
		'credit'   => array(
			'label'   => 'Investor’s credit score',
			'default' => '675',
			'options' => array(
				'675'       => '675+',
				'650'       => '650 – 674',
				'600'       => '600 – 649',
				'below-600' => 'Below 600',
			),
		),
		// "Credit events" in the sheet means the answer "yes" here.
		'events'   => array(
			'label'   => 'Does your borrower have a bankruptcy, NOD or mortgage lates?',
			'default' => 'no',
			'options' => array(
				'no'   => 'No',
				'yes'  => 'Yes (Discharged bankruptcy or NOD, or mortgage lates)',
				'open' => 'Yes, not yet discharged (Open bankruptcy or NOD)',
			),
		),
	),

	// The card shown before anyone changes an answer. Must match the defaults above.
	'default_program' => '30yf',

	/*
	 * Programs. "term" is the program in Properties, Programs: its name,
	 * description, terms and page link come from there, so they are edited
	 * in one place. Run `wp velocity seed-programs` to fill them the first time.
	 */
	'programs'        => array(
		'30yf'        => array( 'term' => '30-year-fixed' ),
		'fast50'      => array( 'term' => 'fast50' ),
		'super-jumbo' => array( 'term' => 'super-jumbo' ),
		'flex-io'     => array( 'term' => 'flex-io' ),
	),

	/*
	 * Results. Each row is:
	 *  - "when": field => the answers that match. A field left out matches any answer.
	 *  - "program": a key of "programs" above, or "none" for the account executive card.
	 *  - "message": the sentences shown on the card, above the description. Optional.
	 */
	'results'         => array(

		// A bankruptcy or NOD that is still open: no program, whatever the rest.
		array(
			'when'    => array( 'events' => array( 'open' ) ),
			'program' => 'none',
			'message' => array( 'Fast50 accepts a bankruptcy or NOD once it’s discharged.' ),
		),

		// 1–4 units, $2MM–$10MM: Super Jumbo, whatever the loan type.
		array(
			'when'    => array( 'plan' => array( 'long' ), 'property' => array( '1-4' ), 'amount' => array( '2mm-10mm' ), 'credit' => array( 'below-600' ) ),
			'program' => 'none',
			'message' => array( 'Super Jumbo needs a 600+ mid FICO.', 'Fast50 goes up to $2MM on 1–4 units.' ),
		),
		array(
			'when'    => array( 'plan' => array( 'bridge' ), 'property' => array( '1-4' ), 'amount' => array( '2mm-10mm' ), 'credit' => array( 'below-600' ) ),
			'program' => 'none',
			'message' => array( 'Bridge loans go up to $2MM.', 'Super Jumbo needs a 600+ mid FICO.' ),
		),
		array(
			'when'    => array( 'plan' => array( 'long' ), 'property' => array( '1-4' ), 'amount' => array( '2mm-10mm' ) ),
			'program' => 'super-jumbo',
		),
		array(
			'when'    => array( 'plan' => array( 'bridge' ), 'property' => array( '1-4' ), 'amount' => array( '2mm-10mm' ) ),
			'program' => 'super-jumbo',
			'message' => array( 'Bridge loans go up to $2MM. For a 1–4 unit loan of $2MM–$10MM, Super Jumbo is the fit.' ),
		),

		// Long-term, everything else.
		array(
			'when'    => array( 'plan' => array( 'long' ), 'events' => array( 'yes' ) ),
			'program' => 'fast50',
			'message' => array( $vm_fast50 ),
		),
		array(
			'when'    => array( 'plan' => array( 'long' ), 'credit' => array( 'below-600' ) ),
			'program' => 'fast50',
			'message' => array( $vm_fast50 ),
		),
		array(
			'when'    => array( 'plan' => array( 'long' ) ),
			'program' => '30yf',
		),

		// Bridge on a property that is not 1–4 units: the closest program, with the reason.
		array(
			'when'    => array( 'plan' => array( 'bridge' ), 'property' => array( 'multi', 'commercial' ), 'events' => array( 'yes' ) ),
			'program' => 'fast50',
			'message' => array( $vm_fast50, $vm_bridge_units ),
		),
		array(
			'when'    => array( 'plan' => array( 'bridge' ), 'property' => array( 'multi', 'commercial' ), 'credit' => array( 'below-600' ) ),
			'program' => 'fast50',
			'message' => array( $vm_fast50, $vm_bridge_units ),
		),
		array(
			'when'    => array( 'plan' => array( 'bridge' ), 'property' => array( 'commercial' ) ),
			'program' => '30yf',
			'message' => array( $vm_bridge_units . ' For a commercial property, the 30-Year Fixed is the fit.' ),
		),
		array(
			'when'    => array( 'plan' => array( 'bridge' ), 'property' => array( 'multi' ) ),
			'program' => '30yf',
			'message' => array( $vm_bridge_units . ' For a multifamily or mixed-use property, the 30-Year Fixed is the fit.' ),
		),

		// Bridge, 1–4 units, up to $2MM.
		array(
			'when'    => array( 'plan' => array( 'bridge' ), 'credit' => array( '675' ) ),
			'program' => 'flex-io',
		),
		array(
			'when'    => array( 'plan' => array( 'bridge' ), 'events' => array( 'yes' ) ),
			'program' => 'fast50',
			'message' => array( $vm_fast50, $vm_bridge_fico ),
		),
		array(
			'when'    => array( 'plan' => array( 'bridge' ), 'credit' => array( 'below-600' ) ),
			'program' => 'fast50',
			'message' => array( $vm_fast50, $vm_bridge_fico ),
		),
		array(
			'when'    => array( 'plan' => array( 'bridge' ) ),
			'program' => '30yf',
			'message' => array( $vm_bridge_fico ),
		),
	),

	/*
	 * Notes, added after the message of the result. Each one is:
	 *  - "when": as above, and it can also name "program", the result just chosen.
	 *  - "text": the sentence.
	 */
	'notes'           => array(
		array(
			'when' => array( 'program' => array( '30yf' ), 'credit' => array( '600' ) ),
			'text' => 'Note: Mid FICO 600–649: your account executive will confirm.',
		),
		array(
			'when' => array( 'program' => array( '30yf', 'fast50' ), 'property' => array( 'multi', 'commercial' ), 'amount' => array( '2mm-10mm' ) ),
			'text' => 'Note: Up to $5MM on these property types. Your account executive will confirm.',
		),
		array(
			'when' => array( 'program' => array( 'super-jumbo' ) ),
			'text' => 'Note: Super Jumbo: major metro areas, experienced investors. Your account executive will confirm.',
		),
		array(
			'when' => array( 'program' => array( 'super-jumbo' ), 'events' => array( 'yes' ) ),
			'text' => 'Your account executive will confirm Super Jumbo eligibility for this borrower.',
		),
		array(
			'when' => array( 'program' => array( 'flex-io' ), 'events' => array( 'yes' ) ),
			'text' => 'Note: your account executive will confirm Flex I/O eligibility for this borrower.',
		),
	),

	// The card shown when no program fits.
	'no_fit'          => array(
		'title'   => 'Talk to an account executive',
		'default' => 'This scenario needs a closer look.',
		'url'     => home_url( '/contact/' ),
		'link'    => 'Talk to an account executive',
	),
);
