<?php
/**
 * Loan scenario calculator: every option, program, result and message.
 *
 * This file is the single place to change how the calculator behaves.
 * render.php prints it, view.js applies it. Nothing else holds a rule.
 *
 * Source: Velocity's sheet "Velocity Loan Scenario Calculator Logic"
 * (December 10, 2026). Options, results and messages are written as there.
 * The broker answers four questions and gets the program that fits best.
 * No rates or pricing are shown.
 *
 * How a result is chosen: "results" below is read from top to bottom, and
 * the first row whose conditions all match is the answer. So the order
 * matters: the narrow cases come before the wide ones. The last row of each
 * loan type has no condition other than the loan type, so every combination
 * of answers gets a result.
 *
 * DRAFTS, pending confirmation from Velocity. When a bridge request ends in
 * Fast50, the sheet says the message also tells why Fast50 ("below 650, or
 * credit events") but does not give the words. Those endings are ours and
 * are marked "Draft" below. Every result and every other message is Velocity's.
 *
 * Kept compatible with PHP 7.4.
 *
 * @package Velocity_Kadence
 */

defined( 'ABSPATH' ) || exit;

$vm_confirm_sj   = 'Note: your account executive will confirm Super Jumbo eligibility for this borrower.';
$vm_confirm_flex = 'Note: your account executive will confirm Flex I/O eligibility for this borrower.';
$vm_bridge_units = 'Bridge loans are for 1–4 units only.';
$vm_bridge_fico  = 'Your borrower’s mid FICO is below 675, the bridge minimum.';
$vm_bridge_jumbo = 'Bridge loans go up to $2MM. For a 1–4 unit loan of $2MM–$10MM, Super Jumbo is the fit.';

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
				'1-4'        => '1–4 units (SFR, condo, 2–4 units)',
				'multi'      => 'Multifamily or mixed-use (5+ units)',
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
	),

	// The checkbox under the credit score. Its field is "events": "yes" when ticked, "no" when not.
	'events_label'    => 'Borrower has a bankruptcy, NOD or mortgage lates',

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
	 *  - "message": shown on the card, above the description. Optional.
	 */
	'results'         => array(

		// 1–4 units, $2MM–$10MM: Super Jumbo, whatever the loan type.
		array(
			'when'    => array( 'plan' => array( 'long' ), 'property' => array( '1-4' ), 'amount' => array( '2mm-10mm' ), 'credit' => array( 'below-600' ) ),
			'program' => 'none',
			'message' => 'Super Jumbo needs a 600+ mid FICO. Fast50 goes up to $2MM on 1–4 units.',
		),
		array(
			'when'    => array( 'plan' => array( 'bridge' ), 'property' => array( '1-4' ), 'amount' => array( '2mm-10mm' ), 'credit' => array( 'below-600' ) ),
			'program' => 'none',
			'message' => 'Bridge loans go up to $2MM. Super Jumbo needs a 600+ mid FICO.',
		),
		array(
			'when'    => array( 'plan' => array( 'long' ), 'property' => array( '1-4' ), 'amount' => array( '2mm-10mm' ), 'events' => array( 'yes' ) ),
			'program' => 'super-jumbo',
			'message' => $vm_confirm_sj,
		),
		array(
			'when'    => array( 'plan' => array( 'long' ), 'property' => array( '1-4' ), 'amount' => array( '2mm-10mm' ) ),
			'program' => 'super-jumbo',
		),
		array(
			'when'    => array( 'plan' => array( 'bridge' ), 'property' => array( '1-4' ), 'amount' => array( '2mm-10mm' ), 'events' => array( 'yes' ) ),
			'program' => 'super-jumbo',
			'message' => $vm_bridge_jumbo . ' ' . $vm_confirm_sj,
		),
		array(
			'when'    => array( 'plan' => array( 'bridge' ), 'property' => array( '1-4' ), 'amount' => array( '2mm-10mm' ) ),
			'program' => 'super-jumbo',
			'message' => $vm_bridge_jumbo,
		),

		// Long-term, everything else.
		array(
			'when'    => array( 'plan' => array( 'long' ), 'events' => array( 'yes' ) ),
			'program' => 'fast50',
		),
		array(
			'when'    => array( 'plan' => array( 'long' ), 'credit' => array( '600', 'below-600' ) ),
			'program' => 'fast50',
		),
		array(
			'when'    => array( 'plan' => array( 'long' ) ),
			'program' => '30yf',
		),

		// Bridge on a property that is not 1–4 units: the closest program, with the reason.
		array(
			'when'    => array( 'plan' => array( 'bridge' ), 'property' => array( 'commercial' ), 'credit' => array( '675', '650' ), 'events' => array( 'no' ) ),
			'program' => '30yf',
			'message' => $vm_bridge_units . ' For a commercial property, the 30-Year Fixed is the fit.',
		),
		array(
			'when'    => array( 'plan' => array( 'bridge' ), 'property' => array( 'multi' ), 'credit' => array( '675', '650' ), 'events' => array( 'no' ) ),
			'program' => '30yf',
			'message' => $vm_bridge_units . ' For a multifamily property, the 30-Year Fixed is the fit.',
		),
		array(
			'when'    => array( 'plan' => array( 'bridge' ), 'property' => array( 'commercial' ), 'credit' => array( '600', 'below-600' ) ),
			'program' => 'fast50',
			// Draft: "with a mid FICO below 650".
			'message' => $vm_bridge_units . ' For a commercial property with a mid FICO below 650, Fast50 is the fit.',
		),
		array(
			'when'    => array( 'plan' => array( 'bridge' ), 'property' => array( 'commercial' ) ),
			'program' => 'fast50',
			// Draft: "with credit events".
			'message' => $vm_bridge_units . ' For a commercial property with credit events, Fast50 is the fit.',
		),
		array(
			'when'    => array( 'plan' => array( 'bridge' ), 'property' => array( 'multi' ), 'credit' => array( '600', 'below-600' ) ),
			'program' => 'fast50',
			// Draft: "with a mid FICO below 650".
			'message' => $vm_bridge_units . ' For a multifamily property with a mid FICO below 650, Fast50 is the fit.',
		),
		array(
			'when'    => array( 'plan' => array( 'bridge' ), 'property' => array( 'multi' ) ),
			'program' => 'fast50',
			// Draft: "with credit events".
			'message' => $vm_bridge_units . ' For a multifamily property with credit events, Fast50 is the fit.',
		),

		// Bridge, 1–4 units, up to $2MM.
		array(
			'when'    => array( 'plan' => array( 'bridge' ), 'credit' => array( '675' ), 'events' => array( 'yes' ) ),
			'program' => 'flex-io',
			'message' => $vm_confirm_flex,
		),
		array(
			'when'    => array( 'plan' => array( 'bridge' ), 'credit' => array( '675' ) ),
			'program' => 'flex-io',
		),
		array(
			'when'    => array( 'plan' => array( 'bridge' ), 'credit' => array( '650' ), 'events' => array( 'no' ) ),
			'program' => '30yf',
			'message' => $vm_bridge_fico . ' Their 650+ score fits the 30-Year Fixed.',
		),
		array(
			'when'    => array( 'plan' => array( 'bridge' ), 'credit' => array( '650' ) ),
			'program' => 'fast50',
			// Draft: the second sentence.
			'message' => $vm_bridge_fico . ' With credit events, Fast50 is the fit.',
		),
		array(
			'when'    => array( 'plan' => array( 'bridge' ) ),
			'program' => 'fast50',
			// Draft: the second sentence.
			'message' => $vm_bridge_fico . ' With a mid FICO below 650, Fast50 is the fit.',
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
