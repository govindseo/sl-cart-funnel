<?php
/**
 * Ready-made funnel templates.
 *
 * Each template is described once as a list of sections. It is then built either as
 * native WordPress blocks (fully editable in the block editor) or as native Elementor
 * sections and widgets (fully editable in Elementor). Images are added to the media
 * library so they can be swapped with one click.
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Templates.
 */
class SLCF_Templates {

	/**
	 * Primary colour used while building (per template).
	 *
	 * @var string
	 */
	private static $color = '#2563eb';

	/* =============================================================
	 * Library
	 * ============================================================= */

	/**
	 * Shared FAQ answers.
	 *
	 * @return array
	 */
	private static function faq_general() {
		return array(
			array( __( 'How do I get access?', 'sl-cart-funnel' ), __( 'Right after payment you get an email with your access link. It is also shown on the thank you page.', 'sl-cart-funnel' ) ),
			array( __( 'Is payment secure?', 'sl-cart-funnel' ), __( 'Yes. Payments go through a trusted payment gateway. We never see or store your card details.', 'sl-cart-funnel' ) ),
			array( __( 'Can I get a refund?', 'sl-cart-funnel' ), __( 'Yes. If it is not right for you, email us within 7 days for a full refund.', 'sl-cart-funnel' ) ),
		);
	}

	/**
	 * All designed templates.
	 *
	 * Step: array( type, title, sections, settings ). Section: array( kind, data ).
	 *
	 * @return array
	 */
	public static function library() {
		$lead        = function ( $extra, $button, $phone_required = 1 ) {
			return array(
				'optin_fields'   => array( 'name', 'phone' ),
				'phone_required' => $phone_required,
				'optin_extra'    => $extra,
				'optin_button'   => $button,
				'optin_success'  => 'next',
			);
		};
		$checkout    = function ( $title, $sub ) {
			return array(
				array( 'header', array( 'title' => $title, 'sub' => $sub ) ),
				array( 'shortcode', array( 'code' => '[slcf_checkout]' ) ),
				array( 'shortcode', array( 'code' => '[slcf_trust_badges]' ) ),
			);
		};
		$offer       = function ( $title, $sub ) {
			return array(
				array( 'bar', array( 'text' => __( 'Your order is placed. One more thing before you go…', 'sl-cart-funnel' ) ) ),
				array( 'header', array( 'title' => $title, 'sub' => $sub, 'code' => '[slcf_countdown minutes="10" text="' . esc_attr__( 'This price is reserved for', 'sl-cart-funnel' ) . '"]' ) ),
				array( 'shortcode', array( 'code' => '[slcf_offer_layout]' ) ),
			);
		};
		$thanks      = function ( $title, $sub, $extra = '' ) {
			return array(
				array( 'header', array( 'title' => $title, 'sub' => $sub, 'icon' => 'check' ) ),
				array( 'shortcode', array( 'code' => $extra . '[slcf_survey][slcf_order_details]' ) ),
			);
		};
		$lead_thanks = function ( $title, $sub ) {
			return array(
				array( 'header', array( 'title' => $title, 'sub' => $sub, 'icon' => 'check' ) ),
				array( 'shortcode', array( 'code' => '[slcf_whatsapp_share text="' . esc_attr__( 'Share with a friend on WhatsApp', 'sl-cart-funnel' ) . '"]' ) ),
			);
		};

		return array(
			/* ---------------------------------------------------- Lead generation */
			'realestate' => array(
				'name'  => __( 'Real estate project enquiry', 'sl-cart-funnel' ),
				'desc'  => __( 'Project page with an enquiry form (BHK, budget, site visit), highlights, amenities, location and FAQ.', 'sl-cart-funnel' ),
				'cat'   => 'lead',
				'color' => '#0f766e',
				'steps' => array(
					array(
						'optin',
						__( 'Project page', 'sl-cart-funnel' ),
						array(
							array(
								'lead_hero',
								array(
									'eyebrow' => __( 'New launch · RERA registered', 'sl-cart-funnel' ),
									'title'   => __( '2, 3 & 4 BHK homes close to everything that matters', 'sl-cart-funnel' ),
									'sub'     => __( 'Ready to move in 2027. Five minutes from the metro, schools and hospitals. Book a free site visit with pick-up and drop.', 'sl-cart-funnel' ),
									'bullets' => array( __( 'Launch price from ₹65 lakh', 'sl-cart-funnel' ), __( 'Home loans from leading banks', 'sl-cart-funnel' ), __( 'Free pick-up for site visits', 'sl-cart-funnel' ) ),
									'form'    => __( 'Get the price list and floor plans', 'sl-cart-funnel' ),
									'note'    => __( 'Our team calls you within 30 minutes. We never share your number.', 'sl-cart-funnel' ),
									'proof'   => __( '★★★★★ 4.7 on Google · 4,000+ families moved in', 'sl-cart-funnel' ),
								),
							),
							array( 'stats', array( 'items' => array( array( '25 yrs', __( 'Building homes', 'sl-cart-funnel' ) ), array( '4,000+', __( 'Families moved in', 'sl-cart-funnel' ) ), array( '70%', __( 'Open green space', 'sl-cart-funnel' ) ), array( '2027', __( 'Possession', 'sl-cart-funnel' ) ) ) ) ),
							array(
								'image_text',
								array(
									'image'   => 'property',
									'eyebrow' => __( 'The project', 'sl-cart-funnel' ),
									'title'   => __( 'Homes designed for light, air and quiet', 'sl-cart-funnel' ),
									'text'    => __( 'Every home is corner-facing with cross ventilation and large balconies. Towers are spaced apart so you get privacy and natural light all day.', 'sl-cart-funnel' ),
									'bullets' => array( __( 'Vastu-compliant layouts', 'sl-cart-funnel' ), __( 'Earthquake-resistant structure', 'sl-cart-funnel' ), __( 'Covered parking for every home', 'sl-cart-funnel' ) ),
								),
							),
							array(
								'features',
								array(
									'alt'   => true,
									'title' => __( 'Amenities', 'sl-cart-funnel' ),
									'sub'   => __( 'Everything your family needs, inside the gate.', 'sl-cart-funnel' ),
									'items' => array( array( 'waves', __( 'Clubhouse & pool', 'sl-cart-funnel' ), __( 'Gym, swimming pool, indoor games and a party hall.', 'sl-cart-funnel' ) ), array( 'shield', __( 'Gated security', 'sl-cart-funnel' ), __( '24x7 guards, CCTV and video door phones.', 'sl-cart-funnel' ) ), array( 'smile', __( 'Kids zone', 'sl-cart-funnel' ), __( 'Safe play areas, a day care and a skating rink.', 'sl-cart-funnel' ) ), array( 'leaf', __( 'Green spaces', 'sl-cart-funnel' ), __( 'Landscaped gardens, a jogging track and a yoga deck.', 'sl-cart-funnel' ) ) ),
								),
							),
							array(
								'features',
								array(
									'title' => __( 'Location advantage', 'sl-cart-funnel' ),
									'items' => array( array( 'pin', __( '5 min to the metro', 'sl-cart-funnel' ), __( 'Quick access to the city centre.', 'sl-cart-funnel' ) ), array( 'cap', __( 'Top schools nearby', 'sl-cart-funnel' ), __( 'Three reputed schools within 2 km.', 'sl-cart-funnel' ) ), array( 'car', __( 'Highway access', 'sl-cart-funnel' ), __( 'Direct link to the airport road.', 'sl-cart-funnel' ) ) ),
								),
							),
							array( 'faq', array( 'items' => array( array( __( 'Is the project RERA approved?', 'sl-cart-funnel' ), __( 'Yes. Add your RERA number here so buyers can verify it.', 'sl-cart-funnel' ) ), array( __( 'Can I get a home loan?', 'sl-cart-funnel' ), __( 'Yes. The project is approved by leading banks and our team helps with the paperwork.', 'sl-cart-funnel' ) ), array( __( 'How do I book a site visit?', 'sl-cart-funnel' ), __( 'Fill in the form at the top. We call you to fix a time and can arrange free pick-up.', 'sl-cart-funnel' ) ) ) ) ),
						),
						$lead( "Looking for* | 2 BHK, 3 BHK, 4 BHK, Villa / Plot\nBudget | Under ₹50 lakh, ₹50 lakh - ₹1 crore, ₹1 - 2 crore, Above ₹2 crore\nSite visit | This week, Next week, Just exploring", __( 'Get price list', 'sl-cart-funnel' ) ),
					),
					array( 'thankyou', __( 'Thank you', 'sl-cart-funnel' ), $lead_thanks( __( 'Thank you. We will call you shortly.', 'sl-cart-funnel' ), __( 'Our property advisor will call you within 30 minutes with the price list, floor plans and a site visit time.', 'sl-cart-funnel' ) ) ),
				),
			),
			'b2b'        => array(
				'name'  => __( 'B2B demo / consultation', 'sl-cart-funnel' ),
				'desc'  => __( 'For agencies, SaaS and B2B services: book-a-demo page with company, team size and requirement questions.', 'sl-cart-funnel' ),
				'cat'   => 'lead',
				'color' => '#4338ca',
				'steps' => array(
					array(
						'optin',
						__( 'Book a demo', 'sl-cart-funnel' ),
						array(
							array(
								'lead_hero',
								array(
									'eyebrow' => __( 'For sales and marketing teams', 'sl-cart-funnel' ),
									'title'   => __( 'Get a free demo and turn more traffic into qualified pipeline', 'sl-cart-funnel' ),
									'sub'     => __( 'See how teams like yours get more booked calls without adding headcount. A 30-minute walkthrough, tailored to your business.', 'sl-cart-funnel' ),
									'bullets' => array( __( 'A walkthrough for your exact use case', 'sl-cart-funnel' ), __( 'Clear pricing and an ROI estimate', 'sl-cart-funnel' ), __( 'No commitment, no credit card', 'sl-cart-funnel' ) ),
									'form'    => __( 'Get your free demo', 'sl-cart-funnel' ),
									'note'    => __( 'We reply within one business day.', 'sl-cart-funnel' ),
									'proof'   => __( '★★★★★ 4.8/5 on G2 · Trusted by 500+ companies', 'sl-cart-funnel' ),
								),
							),
							array( 'stats', array( 'items' => array( array( '500+', __( 'Companies', 'sl-cart-funnel' ) ), array( '3.2x', __( 'Average lead growth', 'sl-cart-funnel' ) ), array( '98%', __( 'Renewal rate', 'sl-cart-funnel' ) ), array( '< 24h', __( 'Support response', 'sl-cart-funnel' ) ) ) ) ),
							array(
								'image_text',
								array(
									'image'   => 'dashboard',
									'eyebrow' => __( 'Why teams switch', 'sl-cart-funnel' ),
									'title'   => __( 'One place to see what is working', 'sl-cart-funnel' ),
									'text'    => __( 'Stop stitching spreadsheets together. Get one clear view of leads, pipeline and revenue, updated in real time.', 'sl-cart-funnel' ),
									'bullets' => array( __( 'Live dashboards for every team', 'sl-cart-funnel' ), __( 'Connects to the tools you already use', 'sl-cart-funnel' ), __( 'Set up in days, not months', 'sl-cart-funnel' ) ),
								),
							),
							array( 'steps', array( 'alt' => true, 'title' => __( 'How it works', 'sl-cart-funnel' ), 'items' => array( array( __( 'Book a call', 'sl-cart-funnel' ), __( 'Tell us about your goals and current setup.', 'sl-cart-funnel' ) ), array( __( 'Get a plan', 'sl-cart-funnel' ), __( 'We show you exactly how it works for your team.', 'sl-cart-funnel' ) ), array( __( 'Go live', 'sl-cart-funnel' ), __( 'Our team helps you launch in days.', 'sl-cart-funnel' ) ) ) ) ),
							array( 'testimonials', array( 'items' => array( array( __( 'Our cost per lead dropped by half in two months, and the reporting finally makes sense to our board.', 'sl-cart-funnel' ), 'Vikram Rao', __( 'Head of Sales', 'sl-cart-funnel' ) ), array( __( 'Setup took a week. The team answered every question the same day.', 'sl-cart-funnel' ), 'Neha Kapoor', __( 'Founder', 'sl-cart-funnel' ) ), array( __( 'The first partner that reports numbers we can actually check.', 'sl-cart-funnel' ), 'Arjun Mehta', __( 'Marketing Manager', 'sl-cart-funnel' ) ) ) ) ),
							array( 'faq', array( 'items' => array( array( __( 'How long is the demo?', 'sl-cart-funnel' ), __( 'About 30 minutes, including time for your questions.', 'sl-cart-funnel' ) ), array( __( 'Do you work with small teams?', 'sl-cart-funnel' ), __( 'Yes. Plans start at a single seat.', 'sl-cart-funnel' ) ), array( __( 'Is my data safe?', 'sl-cart-funnel' ), __( 'Yes. Your details are never shared or sold.', 'sl-cart-funnel' ) ) ) ) ),
						),
						$lead( "Company name*\nTeam size | 1-10, 11-50, 51-200, 200+\nWhat do you need help with? | textarea", __( 'Book my demo', 'sl-cart-funnel' ), 0 ),
					),
					array( 'thankyou', __( 'Demo booked', 'sl-cart-funnel' ), $lead_thanks( __( 'Thanks. Your demo request is in.', 'sl-cart-funnel' ), __( 'Check your inbox. We will send a calendar link so you can pick a time that suits you.', 'sl-cart-funnel' ) ) ),
				),
			),
			'local'      => array(
				'name'  => __( 'Local service quote', 'sl-cart-funnel' ),
				'desc'  => __( 'For clinics, salons, repairs, cleaning, interiors and other local businesses: quote or appointment form with service, area and time.', 'sl-cart-funnel' ),
				'cat'   => 'lead',
				'color' => '#c2410c',
				'steps' => array(
					array(
						'optin',
						__( 'Free quote', 'sl-cart-funnel' ),
						array(
							array(
								'lead_hero',
								array(
									'eyebrow' => __( 'Rated 4.9 on Google', 'sl-cart-funnel' ),
									'title'   => __( 'Same-day service by verified local experts', 'sl-cart-funnel' ),
									'sub'     => __( 'Fixed prices before we start, trained professionals and a 30-day service warranty. Get a free quote in two minutes.', 'sl-cart-funnel' ),
									'bullets' => array( __( 'Same-day visits available', 'sl-cart-funnel' ), __( 'Upfront pricing, no surprises', 'sl-cart-funnel' ), __( '30-day warranty on every job', 'sl-cart-funnel' ) ),
									'form'    => __( 'Get a free quote', 'sl-cart-funnel' ),
									'note'    => __( 'We call back within 15 minutes during working hours.', 'sl-cart-funnel' ),
									'proof'   => __( '★★★★★ 4.9 from 2,000+ Google reviews', 'sl-cart-funnel' ),
								),
							),
							array( 'stats', array( 'items' => array( array( '4.9/5', __( 'Google rating', 'sl-cart-funnel' ) ), array( '10,000+', __( 'Jobs completed', 'sl-cart-funnel' ) ), array( '60 min', __( 'Average arrival', 'sl-cart-funnel' ) ), array( '30 days', __( 'Warranty', 'sl-cart-funnel' ) ) ) ) ),
							array( 'features', array( 'title' => __( 'What we do', 'sl-cart-funnel' ), 'items' => array( array( 'tool', __( 'Repairs', 'sl-cart-funnel' ), __( 'Quick, tidy fixes by trained technicians.', 'sl-cart-funnel' ) ), array( 'home', __( 'Installation', 'sl-cart-funnel' ), __( 'Safe, neat installs with a clean-up after.', 'sl-cart-funnel' ) ), array( 'calendar', __( 'Annual maintenance', 'sl-cart-funnel' ), __( 'Yearly plans with priority visits.', 'sl-cart-funnel' ) ) ) ) ),
							array(
								'image_text',
								array(
									'alt'     => true,
									'reverse' => true,
									'image'   => 'service',
									'eyebrow' => __( 'Why customers choose us', 'sl-cart-funnel' ),
									'title'   => __( 'Background-checked professionals you can trust at home', 'sl-cart-funnel' ),
									'text'    => __( 'Every technician is trained, verified and insured. You get the name and photo of your expert before they arrive.', 'sl-cart-funnel' ),
									'bullets' => array( __( 'Verified and insured staff', 'sl-cart-funnel' ), __( 'Genuine spare parts with bills', 'sl-cart-funnel' ), __( 'Pay after the job is done', 'sl-cart-funnel' ) ),
								),
							),
							array( 'testimonials', array( 'items' => array( array( __( 'Arrived on time and fixed it in half an hour. Clear price, no upselling.', 'sl-cart-funnel' ), 'Sunita Joshi', 'Pune' ), array( __( 'Polite team and they cleaned up after. Booking again for the AC service.', 'sl-cart-funnel' ), 'Imran Khan', 'Delhi' ), array( __( 'Booked in the morning, done by lunch.', 'sl-cart-funnel' ), 'Kavya Reddy', 'Bengaluru' ) ) ) ),
						),
						$lead( "Service needed* | Repair, Installation, Maintenance, Other\nYour area / pincode*\nPreferred time | Today, Tomorrow, This week", __( 'Get my free quote', 'sl-cart-funnel' ) ),
					),
					array( 'thankyou', __( 'Thank you', 'sl-cart-funnel' ), $lead_thanks( __( 'Thank you. Your request is booked.', 'sl-cart-funnel' ), __( 'We will call you shortly to confirm the price and a time that suits you.', 'sl-cart-funnel' ) ) ),
				),
			),
			'consult'    => array(
				'name'  => __( 'Free consultation (coach / consultant)', 'sl-cart-funnel' ),
				'desc'  => __( 'For coaches, consultants, CAs, lawyers and doctors: a free strategy-call application with qualifying questions.', 'sl-cart-funnel' ),
				'cat'   => 'lead',
				'color' => '#7c3aed',
				'steps' => array(
					array(
						'optin',
						__( 'Book a free call', 'sl-cart-funnel' ),
						array(
							array(
								'lead_hero',
								array(
									'eyebrow' => __( 'Free 20-minute strategy call', 'sl-cart-funnel' ),
									'title'   => __( 'Get a clear, practical plan for your next step', 'sl-cart-funnel' ),
									'sub'     => __( 'Talk one-to-one about your situation and leave with advice you can act on the same day.', 'sl-cart-funnel' ),
									'bullets' => array( __( 'One-to-one and confidential', 'sl-cart-funnel' ), __( 'Practical advice, not a sales pitch', 'sl-cart-funnel' ), __( 'Limited slots each week', 'sl-cart-funnel' ) ),
									'form'    => __( 'Apply for a free call', 'sl-cart-funnel' ),
									'note'    => __( 'We confirm your slot by phone or WhatsApp.', 'sl-cart-funnel' ),
									'proof'   => __( '★★★★★ Rated 4.9 by 800+ clients', 'sl-cart-funnel' ),
								),
							),
							array(
								'image_text',
								array(
									'image'   => 'person',
									'eyebrow' => __( 'About me', 'sl-cart-funnel' ),
									'title'   => __( 'Hi, I am Your Name', 'sl-cart-funnel' ),
									'text'    => __( 'Write two or three lines about your experience, the results you get for clients and who you help best. Keep it personal and specific.', 'sl-cart-funnel' ),
									'bullets' => array( __( '12 years of experience', 'sl-cart-funnel' ), __( '800+ clients helped', 'sl-cart-funnel' ), __( 'Featured in leading publications', 'sl-cart-funnel' ) ),
								),
							),
							array( 'steps', array( 'alt' => true, 'title' => __( 'What happens next', 'sl-cart-funnel' ), 'items' => array( array( __( 'Apply', 'sl-cart-funnel' ), __( 'Answer three short questions.', 'sl-cart-funnel' ) ), array( __( 'Pick a time', 'sl-cart-funnel' ), __( 'We confirm a slot that suits you.', 'sl-cart-funnel' ) ), array( __( 'Get your plan', 'sl-cart-funnel' ), __( 'Leave the call knowing exactly what to do.', 'sl-cart-funnel' ) ) ) ) ),
							array( 'testimonials', array( 'items' => array( array( __( 'One call gave me more clarity than months of reading and courses.', 'sl-cart-funnel' ), 'Meera Shah', __( 'Business owner', 'sl-cart-funnel' ) ), array( __( 'Honest advice and a simple plan. I knew what to do the next morning.', 'sl-cart-funnel' ), 'Rohit Patil', __( 'Freelancer', 'sl-cart-funnel' ) ), array( __( 'Worth every minute. Booked the full programme after.', 'sl-cart-funnel' ), 'Farah Khan', __( 'Consultant', 'sl-cart-funnel' ) ) ) ) ),
						),
						$lead( "Your biggest challenge right now* | textarea\nHow soon do you want to start? | Right away, In 1-3 months, Just exploring", __( 'Apply now', 'sl-cart-funnel' ) ),
					),
					array( 'thankyou', __( 'Application received', 'sl-cart-funnel' ), $lead_thanks( __( 'Application received.', 'sl-cart-funnel' ), __( 'We will contact you within 24 hours to confirm your call time.', 'sl-cart-funnel' ) ) ),
				),
			),
			'trial'      => array(
				'name'  => __( 'Free trial sign-up (SaaS / app)', 'sl-cart-funnel' ),
				'desc'  => __( 'Free trial page with product screenshot, features and FAQ. Collects work email, company and team size.', 'sl-cart-funnel' ),
				'cat'   => 'lead',
				'color' => '#2563eb',
				'steps' => array(
					array(
						'optin',
						__( 'Start free trial', 'sl-cart-funnel' ),
						array(
							array(
								'lead_hero',
								array(
									'eyebrow' => __( '14-day free trial', 'sl-cart-funnel' ),
									'title'   => __( 'The simple way for small teams to get more done', 'sl-cart-funnel' ),
									'sub'     => __( 'Plan, track and report in one app your team will actually use. Start free. No credit card needed.', 'sl-cart-funnel' ),
									'bullets' => array( __( 'Set up in five minutes', 'sl-cart-funnel' ), __( 'Every feature included in the trial', 'sl-cart-funnel' ), __( 'Cancel anytime', 'sl-cart-funnel' ) ),
									'form'    => __( 'Create your free account', 'sl-cart-funnel' ),
									'note'    => __( 'No credit card required.', 'sl-cart-funnel' ),
								),
							),
							array( 'image_text', array( 'image' => 'dashboard', 'eyebrow' => __( 'See it in action', 'sl-cart-funnel' ), 'title' => __( 'Everything in one clear view', 'sl-cart-funnel' ), 'text' => __( 'Replace this with a real screenshot of your product and a sentence about the main result it gives.', 'sl-cart-funnel' ), 'bullets' => array( __( 'Automations for repeat work', 'sl-cart-funnel' ), __( 'Reports you can share', 'sl-cart-funnel' ), __( 'Roles and permissions', 'sl-cart-funnel' ) ) ) ),
							array( 'features', array( 'alt' => true, 'title' => __( 'Built for how small teams work', 'sl-cart-funnel' ), 'items' => array( array( 'sliders', __( 'Automation', 'sl-cart-funnel' ), __( 'Let routine tasks run on their own.', 'sl-cart-funnel' ) ), array( 'chart', __( 'Reports', 'sl-cart-funnel' ), __( 'See what is working at a glance.', 'sl-cart-funnel' ) ), array( 'users', __( 'Team access', 'sl-cart-funnel' ), __( 'Invite your team and set roles.', 'sl-cart-funnel' ) ) ) ) ),
							array( 'faq', array( 'items' => array( array( __( 'Do I need a credit card?', 'sl-cart-funnel' ), __( 'No. Start the trial with just your email.', 'sl-cart-funnel' ) ), array( __( 'What happens after 14 days?', 'sl-cart-funnel' ), __( 'Pick a plan to continue, or your account simply pauses. Nothing is charged automatically.', 'sl-cart-funnel' ) ) ) ) ),
						),
						array_merge( $lead( "Company name\nTeam size | Just me, 2-10, 11-50, 50+", __( 'Start my free trial', 'sl-cart-funnel' ), 0 ), array( 'optin_fields' => array( 'name' ) ) ),
					),
					array( 'thankyou', __( 'Welcome', 'sl-cart-funnel' ), $lead_thanks( __( 'Welcome aboard.', 'sl-cart-funnel' ), __( 'Check your inbox for your login link and a two-minute quick start guide.', 'sl-cart-funnel' ) ) ),
				),
			),
			'webinar'    => array(
				'name'  => __( 'Webinar / free guide (lead)', 'sl-cart-funnel' ),
				'desc'  => __( 'Registration page with countdown and a thank you page with next steps. Leads can go to your CRM by webhook.', 'sl-cart-funnel' ),
				'cat'   => 'lead',
				'color' => '#be123c',
				'steps' => array(
					array(
						'optin',
						__( 'Registration', 'sl-cart-funnel' ),
						array(
							array(
								'lead_hero',
								array(
									'eyebrow' => __( 'Free live training · Saturday 7 PM', 'sl-cart-funnel' ),
									'title'   => __( 'How to get your first 100 customers online', 'sl-cart-funnel' ),
									'sub'     => __( 'A 45-minute live session with a step-by-step plan and live Q&A. Seats are limited.', 'sl-cart-funnel' ),
									'bullets' => array( __( 'The three mistakes that keep most people stuck', 'sl-cart-funnel' ), __( 'A simple plan you can start this week', 'sl-cart-funnel' ), __( 'Free checklist for everyone who attends', 'sl-cart-funnel' ) ),
									'form'    => __( 'Save my free seat', 'sl-cart-funnel' ),
									'note'    => '[slcf_countdown minutes="1440" text="' . esc_attr__( 'Registration closes in', 'sl-cart-funnel' ) . '"]',
								),
							),
							array( 'image_text', array( 'image' => 'person', 'eyebrow' => __( 'Your host', 'sl-cart-funnel' ), 'title' => __( 'Hosted by Your Name', 'sl-cart-funnel' ), 'text' => __( 'Add two lines about the host: experience, results and why people should listen.', 'sl-cart-funnel' ), 'bullets' => array() ) ),
						),
						$lead( '', __( 'Save my seat', 'sl-cart-funnel' ), 0 ),
					),
					array( 'thankyou', __( 'You are registered', 'sl-cart-funnel' ), $lead_thanks( __( 'You are registered.', 'sl-cart-funnel' ), __( 'Check your email for the joining link and add the date to your calendar.', 'sl-cart-funnel' ) ) ),
				),
			),

			/* ---------------------------------------------------- Sales */
			'launch'     => array(
				'name'  => __( 'Product launch', 'sl-cart-funnel' ),
				'desc'  => __( 'Sales page with benefits, reviews and guarantee, checkout, one-click upsell, downsell and thank you page.', 'sl-cart-funnel' ),
				'cat'   => 'sales',
				'color' => '#1d4ed8',
				'steps' => array(
					array(
						'landing',
						__( 'Sales page', 'sl-cart-funnel' ),
						array(
							array( 'hero', array( 'eyebrow' => __( 'New · launch price for 7 days', 'sl-cart-funnel' ), 'title' => __( 'Say what your product does in one clear line', 'sl-cart-funnel' ), 'sub' => __( 'Explain who it is for and the result it gives them. Keep it to two short sentences.', 'sl-cart-funnel' ), 'button' => __( 'Get it now', 'sl-cart-funnel' ), 'note' => __( '★★★★★ 4.8/5 from 1,200+ customers', 'sl-cart-funnel' ), 'image' => 'product' ) ),
							array( 'features', array( 'alt' => true, 'title' => __( 'Why customers choose it', 'sl-cart-funnel' ), 'items' => array( array( 'zap', __( 'Fast results', 'sl-cart-funnel' ), __( 'See a difference in days, not months.', 'sl-cart-funnel' ) ), array( 'check', __( 'Easy to use', 'sl-cart-funnel' ), __( 'No experience needed. Simple steps.', 'sl-cart-funnel' ) ), array( 'award', __( 'Proven', 'sl-cart-funnel' ), __( 'Trusted by thousands of happy customers.', 'sl-cart-funnel' ) ) ) ) ),
							array( 'image_text', array( 'image' => 'product', 'reverse' => true, 'eyebrow' => __( 'What you get', 'sl-cart-funnel' ), 'title' => __( 'Everything in one box', 'sl-cart-funnel' ), 'text' => __( 'List what is included so buyers know exactly what they get.', 'sl-cart-funnel' ), 'bullets' => array( __( 'Main product', 'sl-cart-funnel' ), __( 'Quick start guide', 'sl-cart-funnel' ), __( 'Free bonus worth ₹999', 'sl-cart-funnel' ) ) ) ),
							array( 'testimonials', array( 'alt' => true, 'items' => array( array( __( 'Exactly what I needed. Clear, practical and worth every rupee.', 'sl-cart-funnel' ), 'Priya Sharma', __( 'Verified buyer', 'sl-cart-funnel' ) ), array( __( 'I saw results in the first week. Highly recommended.', 'sl-cart-funnel' ), 'Rahul Mehra', __( 'Verified buyer', 'sl-cart-funnel' ) ), array( __( 'Simple to follow and great support when I had a question.', 'sl-cart-funnel' ), 'Anita Kulkarni', __( 'Verified buyer', 'sl-cart-funnel' ) ) ) ) ),
							array( 'guarantee', array( 'title' => __( '7-day money-back guarantee', 'sl-cart-funnel' ), 'text' => __( 'Try it risk-free. If it is not right for you, email us within 7 days for a full refund.', 'sl-cart-funnel' ) ) ),
							array( 'faq', array( 'items' => self::faq_general() ) ),
							array( 'cta', array( 'title' => __( 'Ready to get started?', 'sl-cart-funnel' ), 'sub' => __( 'Launch price ends soon.', 'sl-cart-funnel' ), 'button' => __( 'Get it now', 'sl-cart-funnel' ), 'code' => '[slcf_countdown minutes="15" text="' . esc_attr__( 'Launch price ends in', 'sl-cart-funnel' ) . '"]' ) ),
						),
					),
					array( 'checkout', __( 'Checkout', 'sl-cart-funnel' ), $checkout( __( 'Complete your order', 'sl-cart-funnel' ), __( 'Secure checkout. Takes less than a minute.', 'sl-cart-funnel' ) ) ),
					array( 'upsell', __( 'Special offer', 'sl-cart-funnel' ), $offer( __( 'Add this to your order at a one-time price', 'sl-cart-funnel' ), __( 'Customers who bought your product also love this. One click adds it, no need to enter your details again.', 'sl-cart-funnel' ) ) ),
					array( 'downsell', __( 'Last chance offer', 'sl-cart-funnel' ), $offer( __( 'Prefer a lighter version for less?', 'sl-cart-funnel' ), __( 'Get the essentials at a lower price. Only available on this page.', 'sl-cart-funnel' ) ) ),
					array( 'thankyou', __( 'Thank you', 'sl-cart-funnel' ), $thanks( __( 'Thank you. Your order is confirmed.', 'sl-cart-funnel' ), __( 'A receipt is on its way to your email. Your order details are below.', 'sl-cart-funnel' ) ) ),
				),
			),
			'course'     => array(
				'name'  => __( 'Online course', 'sl-cart-funnel' ),
				'desc'  => __( 'Course page with curriculum, instructor and FAQ, checkout, coaching upsell and a thank you page with course access (Tutor LMS, LearnDash, Sensei).', 'sl-cart-funnel' ),
				'cat'   => 'course',
				'color' => '#4f46e5',
				'steps' => array(
					array(
						'landing',
						__( 'Course page', 'sl-cart-funnel' ),
						array(
							array( 'hero', array( 'eyebrow' => __( 'Online course · lifetime access', 'sl-cart-funnel' ), 'title' => __( 'Learn the skill step by step, in 30 days', 'sl-cart-funnel' ), 'sub' => __( 'A practical video course for beginners. Learn at your own pace on any device, with real projects and a certificate.', 'sl-cart-funnel' ), 'button' => __( 'Enroll now', 'sl-cart-funnel' ), 'note' => __( '★★★★★ 4.9/5 from 2,300+ students', 'sl-cart-funnel' ), 'image' => 'course' ) ),
							array( 'checks', array( 'alt' => true, 'title' => __( 'What you will learn', 'sl-cart-funnel' ), 'items' => array( __( 'The fundamentals, explained simply', 'sl-cart-funnel' ), __( 'Real projects you can show in your portfolio', 'sl-cart-funnel' ), __( 'Shortcuts that save months of trial and error', 'sl-cart-funnel' ), __( 'How to earn with your new skill', 'sl-cart-funnel' ) ) ) ),
							array( 'curriculum', array( 'title' => __( 'Course curriculum', 'sl-cart-funnel' ), 'items' => array( array( '01', __( 'Getting started', 'sl-cart-funnel' ), __( '6 lessons · 45 min', 'sl-cart-funnel' ) ), array( '02', __( 'Core skills', 'sl-cart-funnel' ), __( '8 lessons · 1 h 20 min', 'sl-cart-funnel' ) ), array( '03', __( 'Real projects', 'sl-cart-funnel' ), __( '5 lessons · 1 h 10 min', 'sl-cart-funnel' ) ), array( '04', __( 'Bonus: earning with it', 'sl-cart-funnel' ), __( '3 lessons · 40 min', 'sl-cart-funnel' ) ) ) ) ),
							array( 'image_text', array( 'alt' => true, 'image' => 'person', 'eyebrow' => __( 'Your instructor', 'sl-cart-funnel' ), 'title' => __( 'Learn from Your Name', 'sl-cart-funnel' ), 'text' => __( 'Two or three lines about the instructor: experience, results and why students trust them.', 'sl-cart-funnel' ), 'bullets' => array( __( '10+ years in the industry', 'sl-cart-funnel' ), __( '20,000+ students taught', 'sl-cart-funnel' ) ) ) ),
							array( 'features', array( 'title' => __( 'Included with your enrollment', 'sl-cart-funnel' ), 'items' => array( array( 'infinity', __( 'Lifetime access', 'sl-cart-funnel' ), __( 'Including every future update.', 'sl-cart-funnel' ) ), array( 'award', __( 'Certificate', 'sl-cart-funnel' ), __( 'Share it on LinkedIn when you finish.', 'sl-cart-funnel' ) ), array( 'chat', __( 'Community', 'sl-cart-funnel' ), __( 'Ask questions and get help from other students.', 'sl-cart-funnel' ) ) ) ) ),
							array( 'testimonials', array( 'alt' => true, 'items' => array( array( __( 'I finally understood the basics and built my first project in week two.', 'sl-cart-funnel' ), 'Aditya Verma', __( 'Student', 'sl-cart-funnel' ) ), array( __( 'Clear lessons and quick answers in the community.', 'sl-cart-funnel' ), 'Sneha Iyer', __( 'Student', 'sl-cart-funnel' ) ), array( __( 'Got my first paid client a month after finishing.', 'sl-cart-funnel' ), 'Karan Singh', __( 'Freelancer', 'sl-cart-funnel' ) ) ) ) ),
							array( 'faq', array( 'items' => array_merge( array( array( __( 'Do I need any experience?', 'sl-cart-funnel' ), __( 'No. The course starts from zero and builds up step by step.', 'sl-cart-funnel' ) ) ), self::faq_general() ) ) ),
							array( 'cta', array( 'title' => __( 'Start learning today', 'sl-cart-funnel' ), 'sub' => __( '7-day money-back guarantee.', 'sl-cart-funnel' ), 'button' => __( 'Enroll now', 'sl-cart-funnel' ) ) ),
						),
					),
					array( 'checkout', __( 'Enroll', 'sl-cart-funnel' ), $checkout( __( 'Enroll in the course', 'sl-cart-funnel' ), __( 'Instant access after payment.', 'sl-cart-funnel' ) ) ),
					array( 'upsell', __( 'Coaching offer', 'sl-cart-funnel' ), $offer( __( 'Add a 1-on-1 coaching call?', 'sl-cart-funnel' ), __( 'A private call with the instructor to review your work and plan your next steps. Only for new students.', 'sl-cart-funnel' ) ) ),
					array( 'thankyou', __( 'Welcome to the course', 'sl-cart-funnel' ), $thanks( __( 'You are enrolled.', 'sl-cart-funnel' ), __( 'Start your first lesson below. Your login details are also in your email.', 'sl-cart-funnel' ), '[slcf_course_access]' ) ),
				),
			),
			'digital'    => array(
				'name'  => __( 'Digital product / eBook', 'sl-cart-funnel' ),
				'desc'  => __( 'Short sales page for an eBook, template pack or software, checkout with order bump and a download thank you page.', 'sl-cart-funnel' ),
				'cat'   => 'digital',
				'color' => '#0f766e',
				'steps' => array(
					array(
						'landing',
						__( 'Product page', 'sl-cart-funnel' ),
						array(
							array( 'hero', array( 'eyebrow' => __( 'Instant download · PDF', 'sl-cart-funnel' ), 'title' => __( 'The practical guide to your topic', 'sl-cart-funnel' ), 'sub' => __( 'Everything you need in one easy guide, with templates and checklists. Download and start today.', 'sl-cart-funnel' ), 'button' => __( 'Download now', 'sl-cart-funnel' ), 'note' => __( '★★★★★ Rated 4.8 by 900+ readers', 'sl-cart-funnel' ), 'image' => 'ebook' ) ),
							array( 'checks', array( 'alt' => true, 'title' => __( 'Inside the guide', 'sl-cart-funnel' ), 'items' => array( __( 'Chapter 1: The basics, without jargon', 'sl-cart-funnel' ), __( 'Chapter 2: A step-by-step method', 'sl-cart-funnel' ), __( 'Chapter 3: Ready-to-use templates', 'sl-cart-funnel' ), __( 'Bonus: checklist and cheat sheet', 'sl-cart-funnel' ) ) ) ),
							array( 'testimonials', array( 'items' => array( array( __( 'Short, clear and immediately useful.', 'sl-cart-funnel' ), 'Pooja Nair', __( 'Reader', 'sl-cart-funnel' ) ), array( __( 'The templates alone saved me hours.', 'sl-cart-funnel' ), 'Vivek Jain', __( 'Reader', 'sl-cart-funnel' ) ), array( __( 'Best money I have spent this year.', 'sl-cart-funnel' ), 'Ritu Das', __( 'Reader', 'sl-cart-funnel' ) ) ) ) ),
							array( 'guarantee', array( 'title' => __( '7-day money-back guarantee', 'sl-cart-funnel' ), 'text' => __( 'If the guide does not help, email us and we will refund you.', 'sl-cart-funnel' ) ) ),
							array( 'cta', array( 'title' => __( 'Get your copy now', 'sl-cart-funnel' ), 'sub' => __( 'Instant download after payment.', 'sl-cart-funnel' ), 'button' => __( 'Download now', 'sl-cart-funnel' ) ) ),
						),
					),
					array( 'checkout', __( 'Checkout', 'sl-cart-funnel' ), $checkout( __( 'Get instant access', 'sl-cart-funnel' ), __( 'Your download link appears right after payment.', 'sl-cart-funnel' ) ) ),
					array( 'thankyou', __( 'Download', 'sl-cart-funnel' ), $thanks( __( 'Thank you. Your download is ready.', 'sl-cart-funnel' ), __( 'Use the download link below. We have also emailed it to you.', 'sl-cart-funnel' ) ) ),
				),
			),
			'tripwire'   => array(
				'name'  => __( 'Low-price offer (tripwire)', 'sl-cart-funnel' ),
				'desc'  => __( 'A small first purchase at a special price, followed by your main product as an upsell. Built for ads.', 'sl-cart-funnel' ),
				'cat'   => 'sales',
				'color' => '#b91c1c',
				'steps' => array(
					array(
						'landing',
						__( 'Offer page', 'sl-cart-funnel' ),
						array(
							array( 'hero', array( 'eyebrow' => __( 'Today only', 'sl-cart-funnel' ), 'title' => __( 'Try our best-seller for just ₹99', 'sl-cart-funnel' ), 'sub' => __( 'A small price to see why thousands of customers keep coming back. Limited stock at this price.', 'sl-cart-funnel' ), 'button' => __( 'Claim my offer', 'sl-cart-funnel' ), 'note' => '[slcf_countdown minutes="15" text="' . esc_attr__( 'Offer ends in', 'sl-cart-funnel' ) . '"]', 'image' => 'product' ) ),
							array( 'features', array( 'alt' => true, 'items' => array( array( 'truck', __( 'Fast delivery', 'sl-cart-funnel' ), __( 'Ships within 24 hours.', 'sl-cart-funnel' ) ), array( 'refresh', __( 'Easy returns', 'sl-cart-funnel' ), __( '7-day no-questions returns.', 'sl-cart-funnel' ) ), array( 'lock', __( 'Secure payment', 'sl-cart-funnel' ), __( 'UPI, cards and wallets.', 'sl-cart-funnel' ) ) ) ) ),
						),
					),
					array( 'checkout', __( 'Checkout', 'sl-cart-funnel' ), $checkout( __( 'Claim your offer', 'sl-cart-funnel' ), __( 'Special price applied.', 'sl-cart-funnel' ) ) ),
					array( 'upsell', __( 'Upgrade', 'sl-cart-funnel' ), $offer( __( 'Upgrade to the complete pack', 'sl-cart-funnel' ), __( 'Get the full set at a price only new customers see.', 'sl-cart-funnel' ) ) ),
					array( 'thankyou', __( 'Thank you', 'sl-cart-funnel' ), $thanks( __( 'Thank you. Your order is confirmed.', 'sl-cart-funnel' ), __( 'Your order details are below.', 'sl-cart-funnel' ) ) ),
				),
			),
			'store'      => array(
				'name'  => __( 'Modern store checkout', 'sl-cart-funnel' ),
				'desc'  => __( 'Replace the normal WooCommerce checkout for the whole store with a clean, fast checkout and thank you page.', 'sl-cart-funnel' ),
				'cat'   => 'store',
				'color' => '#111827',
				'steps' => array(
					array( 'checkout', __( 'Checkout', 'sl-cart-funnel' ), array( array( 'shortcode', array( 'code' => '[slcf_checkout]' ) ), array( 'shortcode', array( 'code' => '[slcf_trust_badges]' ) ) ), array( 'layout' => 'modern' ) ),
					array( 'thankyou', __( 'Thank you', 'sl-cart-funnel' ), $thanks( __( 'Thank you. Your order is confirmed.', 'sl-cart-funnel' ), __( 'A receipt is on its way to your email.', 'sl-cart-funnel' ) ) ),
				),
			),
		);
	}

	/* =============================================================
	 * Images
	 * ============================================================= */

	/**
	 * Template image as a media library attachment (added once, then reused).
	 *
	 * @param string $key Image key.
	 * @return array [id, url]
	 */
	public static function image( $key ) {
		$key  = sanitize_key( $key );
		$map  = get_option( 'slcf_template_images', array() );
		$map  = is_array( $map ) ? $map : array();
		if ( empty( $map['_v'] ) || (int) $map['_v'] < 2 ) {
			// v2 images have no "replace" caption. New funnels get the new files; old funnels keep theirs.
			$map = array( '_v' => 2 );
		}
		$file = SLCF_DIR . 'assets/img/templates/' . $key . '.jpg';
		if ( ! empty( $map[ $key ] ) && wp_get_attachment_url( $map[ $key ] ) ) {
			return array( (int) $map[ $key ], wp_get_attachment_url( $map[ $key ] ) );
		}
		if ( ! file_exists( $file ) ) {
			return array( 0, '' );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$tmp = wp_tempnam( $key . '.jpg' );
		copy( $file, $tmp );
		$id = media_handle_sideload( array( 'name' => 'slf-template-' . $key . '.jpg', 'tmp_name' => $tmp ), 0, __( 'Funnel template image (replace with your own)', 'sl-cart-funnel' ) );
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			return array( 0, SLCF_URL . 'assets/img/templates/' . $key . '.jpg' );
		}
		$map[ $key ] = $id;
		update_option( 'slcf_template_images', $map, false );
		return array( (int) $id, wp_get_attachment_url( $id ) );
	}

	/* =============================================================
	 * Block editor builder
	 * ============================================================= */

	/**
	 * Block comment wrapper.
	 *
	 * @param string $name  Block name.
	 * @param array  $attrs Attributes.
	 * @param string $html  Inner HTML.
	 * @return string
	 */
	private static function b( $name, $attrs, $html ) {
		$a = $attrs ? ' ' . wp_json_encode( $attrs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) : '';
		return '<!-- wp:' . $name . $a . ' -->' . "\n" . $html . "\n" . '<!-- /wp:' . $name . ' -->' . "\n";
	}

	/**
	 * Group.
	 *
	 * @param string $class Class.
	 * @param string $inner Inner.
	 * @param string $tag   Tag.
	 * @return string
	 */
	private static function group( $class, $inner, $tag = 'div', $full = false ) {
		$attrs = array();
		if ( 'div' !== $tag ) {
			$attrs['tagName'] = $tag;
		}
		if ( $full ) {
			$attrs['align'] = 'full';
		}
		$attrs['className'] = $class;
		return self::b( 'group', $attrs, '<' . $tag . ' class="wp-block-group' . ( $full ? ' alignfull' : '' ) . ' ' . esc_attr( $class ) . '">' . $inner . '</' . $tag . '>' );
	}

	/**
	 * Heading.
	 *
	 * @param string $text  Text.
	 * @param int    $level Level.
	 * @param string $class Class.
	 * @return string
	 */
	private static function h( $text, $level = 2, $class = '' ) {
		$attrs = array();
		if ( 2 !== $level ) {
			$attrs['level'] = $level;
		}
		if ( $class ) {
			$attrs['className'] = $class;
		}
		return self::b( 'heading', $attrs, '<h' . $level . ' class="wp-block-heading' . ( $class ? ' ' . esc_attr( $class ) : '' ) . '">' . wp_kses_post( $text ) . '</h' . $level . '>' );
	}

	/**
	 * Paragraph.
	 *
	 * @param string $text  Text.
	 * @param string $class Class.
	 * @return string
	 */
	private static function p( $text, $class = '' ) {
		return self::b( 'paragraph', $class ? array( 'className' => $class ) : array(), '<p' . ( $class ? ' class="' . esc_attr( $class ) . '"' : '' ) . '>' . wp_kses_post( $text ) . '</p>' );
	}

	/**
	 * Button (goes to the next step).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function button( $text ) {
		$btn = self::b( 'button', array(), '<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="?slcf_next=1">' . esc_html( $text ) . '</a></div>' );
		return self::b( 'buttons', array( 'className' => 'slfx-buttons' ), '<div class="wp-block-buttons slfx-buttons">' . $btn . '</div>' );
	}

	/**
	 * Shortcode.
	 *
	 * @param string $code Code.
	 * @return string
	 */
	private static function sc( $code ) {
		return self::b( 'shortcode', array(), $code );
	}

	/**
	 * Image.
	 *
	 * @param string $key   Image key.
	 * @param string $class Class.
	 * @return string
	 */
	private static function img( $key, $class = 'slfx-media' ) {
		list( $id, $url ) = self::image( $key );
		if ( ! $url ) {
			return '';
		}
		$attrs = array();
		if ( $id ) {
			$attrs['id'] = $id;
		}
		$attrs['sizeSlug']        = 'full';
		$attrs['linkDestination'] = 'none';
		$attrs['className']       = $class;
		return self::b( 'image', $attrs, '<figure class="wp-block-image size-full ' . esc_attr( $class ) . '"><img src="' . esc_url( $url ) . '" alt=""' . ( $id ? ' class="wp-image-' . $id . '"' : '' ) . '/></figure>' );
	}

	/**
	 * List.
	 *
	 * @param array  $items Items.
	 * @param string $class Class.
	 * @return string
	 */
	private static function ul( $items, $class = 'slfx-checks' ) {
		$li = '';
		foreach ( $items as $i ) {
			$li .= self::b( 'list-item', array(), '<li>' . wp_kses_post( $i ) . '</li>' );
		}
		return self::b( 'list', array( 'className' => $class ), '<ul class="wp-block-list ' . esc_attr( $class ) . '">' . $li . '</ul>' );
	}

	/**
	 * Columns.
	 *
	 * @param array  $cols  Column inner HTML (or array( html, class )).
	 * @param string $class Class.
	 * @return string
	 */
	private static function cols( $cols, $class = '' ) {
		$out = '';
		foreach ( $cols as $c ) {
			list( $html, $cc ) = is_array( $c ) ? $c : array( $c, '' );
			$out              .= self::b( 'column', $cc ? array( 'className' => $cc ) : array(), '<div class="wp-block-column' . ( $cc ? ' ' . esc_attr( $cc ) : '' ) . '">' . $html . '</div>' );
		}
		return self::b( 'columns', $class ? array( 'className' => $class ) : array(), '<div class="wp-block-columns' . ( $class ? ' ' . esc_attr( $class ) : '' ) . '">' . $out . '</div>' );
	}

	/**
	 * Section wrapper.
	 *
	 * @param array  $d     Data.
	 * @param string $kind  Kind.
	 * @param string $inner Inner.
	 * @return string
	 */
	private static function section( $d, $kind, $inner ) {
		$class = 'slfx-section slfx-' . $kind . ( ! empty( $d['alt'] ) ? ' slfx-alt' : '' );
		return self::group( $class, self::group( 'slfx-inner', $inner ), 'section', true );
	}

	/**
	 * Section heading.
	 *
	 * @param array $d Data.
	 * @return string
	 */
	private static function title( $d ) {
		$out = '';
		if ( ! empty( $d['title'] ) ) {
			$out .= self::h( $d['title'], 2, 'slfx-title' );
		}
		if ( ! empty( $d['sub'] ) ) {
			$out .= self::p( $d['sub'], 'slfx-sub' );
		}
		return $out;
	}

	/**
	 * Note: plain text or a shortcode.
	 *
	 * @param string $note Note.
	 * @return string
	 */
	private static function note( $note ) {
		if ( '' === (string) $note ) {
			return '';
		}
		return false !== strpos( $note, '[' ) ? self::sc( $note ) : self::p( $note, 'slfx-note' );
	}

	/**
	 * Render one section as blocks.
	 *
	 * @param string $kind Kind.
	 * @param array  $d    Data.
	 * @return string
	 */
	private static function block_section( $kind, $d ) {
		switch ( $kind ) {
			case 'hero':
				$copy = self::p( $d['eyebrow'], 'slfx-eyebrow' ) . self::h( $d['title'], 1, 'slfx-h1' ) . self::p( $d['sub'], 'slfx-lead' ) . self::button( $d['button'] ) . self::note( $d['note'] );
				return self::section( $d, 'hero', self::cols( array( array( $copy, 'slfx-hero-copy' ), array( self::img( $d['image'] ), 'slfx-hero-media' ) ), 'slfx-split' ) );
			case 'lead_hero':
				$copy = self::p( $d['eyebrow'], 'slfx-eyebrow' ) . self::h( $d['title'], 1, 'slfx-h1' ) . self::p( $d['sub'], 'slfx-lead' ) . self::ul( $d['bullets'] ) . ( ! empty( $d['proof'] ) ? self::p( $d['proof'], 'slfx-proof' ) : '' );
				$form = self::h( $d['form'], 3, 'slfx-form-title' ) . self::sc( '[slcf_optin]' ) . self::note( $d['note'] );
				return self::section( $d, 'hero slfx-leadhero', self::cols( array( array( $copy, 'slfx-hero-copy' ), array( $form, 'slfx-formcard' ) ), 'slfx-split' ) );
			case 'stats':
				$cols = array();
				foreach ( $d['items'] as $s ) {
					$cols[] = array( self::p( $s[0], 'slfx-stat-num' ) . self::p( $s[1], 'slfx-stat-label' ), 'slfx-stat' );
				}
				return self::section( $d, 'stats', self::cols( $cols, 'slfx-stats-row' ) );
			case 'features':
				$cols = array();
				foreach ( $d['items'] as $f ) {
					$cols[] = array( self::p( '', 'slfx-icon slfx-ic-' . $f[0] ) . self::h( $f[1], 3 ) . self::p( $f[2] ), 'slfx-card' );
				}
				return self::section( $d, 'features', self::title( $d ) . self::cols( $cols, 'slfx-grid' ) );
			case 'image_text':
				$copy = ( ! empty( $d['eyebrow'] ) ? self::p( $d['eyebrow'], 'slfx-eyebrow' ) : '' ) . self::h( $d['title'], 2, 'slfx-title-left' ) . self::p( $d['text'], 'slfx-text' ) . ( ! empty( $d['bullets'] ) ? self::ul( $d['bullets'] ) : '' );
				$cols = array( array( self::img( $d['image'] ), 'slfx-media-col' ), array( $copy, 'slfx-copy-col' ) );
				if ( ! empty( $d['reverse'] ) ) {
					$cols = array_reverse( $cols );
				}
				return self::section( $d, 'imagetext', self::cols( $cols, 'slfx-split' ) );
			case 'checks':
				return self::section( $d, 'checklist', self::title( $d ) . self::ul( $d['items'], 'slfx-checks slfx-checks-lg' ) );
			case 'curriculum':
				$rows = '';
				foreach ( $d['items'] as $m ) {
					$rows .= self::group( 'slfx-module', self::p( $m[0], 'slfx-module-num' ) . self::h( $m[1], 3 ) . self::p( $m[2], 'slfx-module-meta' ) );
				}
				return self::section( $d, 'curriculum', self::title( $d ) . self::group( 'slfx-modules', $rows ) );
			case 'steps':
				$cols = array();
				foreach ( $d['items'] as $i => $s ) {
					$cols[] = array( self::p( (string) ( $i + 1 ), 'slfx-step-num' ) . self::h( $s[0], 3 ) . self::p( $s[1] ), 'slfx-card' );
				}
				return self::section( $d, 'steps', self::title( $d ) . self::cols( $cols, 'slfx-grid' ) );
			case 'testimonials':
				$cols = array();
				foreach ( $d['items'] as $t ) {
					$cols[] = array( self::p( '★★★★★', 'slfx-stars' ) . self::p( $t[0], 'slfx-quote' ) . self::p( '<strong>' . esc_html( $t[1] ) . '</strong><br>' . esc_html( $t[2] ), 'slfx-person' ), 'slfx-card' );
				}
				$d['title'] = isset( $d['title'] ) ? $d['title'] : __( 'What customers say', 'sl-cart-funnel' );
				return self::section( $d, 'reviews', self::title( $d ) . self::cols( $cols, 'slfx-grid' ) );
			case 'guarantee':
				return self::section( $d, 'guarantee', self::group( 'slfx-guarantee-box', self::p( '', 'slfx-icon slfx-ic-shield' ) . self::group( 'slfx-guarantee-copy', self::h( $d['title'], 3 ) . self::p( $d['text'] ) ) ) );
			case 'faq':
				$items = '';
				foreach ( $d['items'] as $qa ) {
					$items .= self::b( 'details', array(), '<details class="wp-block-details"><summary>' . esc_html( $qa[0] ) . '</summary>' . self::p( $qa[1] ) . '</details>' );
				}
				$d['title'] = isset( $d['title'] ) ? $d['title'] : __( 'Questions and answers', 'sl-cart-funnel' );
				return self::section( $d, 'faq', self::title( $d ) . self::group( 'slfx-faq-list', $items ) );
			case 'cta':
				return self::section( $d, 'cta', self::h( $d['title'], 2, 'slfx-title' ) . ( ! empty( $d['sub'] ) ? self::p( $d['sub'], 'slfx-sub' ) : '' ) . ( ! empty( $d['code'] ) ? self::sc( $d['code'] ) : '' ) . self::button( $d['button'] ) );
			case 'header':
				$inner = ( ! empty( $d['icon'] ) ? self::p( '', 'slfx-icon slfx-icon-round slfx-ic-' . $d['icon'] ) : '' ) . self::h( $d['title'], 1, 'slfx-h1' ) . self::p( $d['sub'], 'slfx-lead' ) . ( ! empty( $d['code'] ) ? self::sc( $d['code'] ) : '' );
				return self::section( $d, 'header', $inner );
			case 'bar':
				return self::group( 'slfx-bar', self::p( $d['text'] ), 'div', true );
			case 'shortcode':
				return self::section( $d, 'body', self::sc( $d['code'] ) );
		}
		return '';
	}

	/**
	 * Step content as blocks.
	 *
	 * @param array $sections Sections.
	 * @return string
	 */
	public static function blocks( $sections ) {
		$out = '';
		foreach ( $sections as $s ) {
			$out .= self::block_section( $s[0], $s[1] );
		}
		if ( self::has_hero( $sections ) ) {
			$out .= self::sc( self::sticky_code( $sections ) );
		}
		return self::group( 'slfx', $out, 'div', true );
	}

	/* =============================================================
	 * Elementor builder
	 * ============================================================= */

	/**
	 * Random Elementor id.
	 *
	 * @return string
	 */
	private static function eid() {
		return substr( md5( uniqid( '', true ) . wp_rand() ), 0, 7 );
	}

	/**
	 * Widget.
	 *
	 * @param string $type     Widget type.
	 * @param array  $settings Settings.
	 * @return array
	 */
	private static function w( $type, $settings ) {
		return array( 'id' => self::eid(), 'elType' => 'widget', 'widgetType' => $type, 'settings' => $settings, 'elements' => array() );
	}

	/**
	 * Size value.
	 *
	 * @param float  $size Size.
	 * @param string $unit Unit.
	 * @return array
	 */
	private static function px( $size, $unit = 'px' ) {
		return array( 'unit' => $unit, 'size' => $size, 'sizes' => array() );
	}

	/**
	 * Box value.
	 *
	 * @param int $t Top.
	 * @param int $r Right.
	 * @param int $b Bottom.
	 * @param int $l Left.
	 * @return array
	 */
	private static function box( $t, $r, $b, $l ) {
		return array( 'unit' => 'px', 'top' => (string) $t, 'right' => (string) $r, 'bottom' => (string) $b, 'left' => (string) $l, 'isLinked' => false );
	}

	/**
	 * Card style for a column.
	 *
	 * @param int $pad Padding.
	 * @return array
	 */
	private static function card_style( $pad = 28 ) {
		return array(
			'background_background' => 'classic',
			'background_color'      => '#FFFFFF',
			'border_border'         => 'solid',
			'border_width'          => self::box( 1, 1, 1, 1 ),
			'border_color'          => '#E5E7EB',
			'border_radius'         => self::box( 16, 16, 16, 16 ),
			'padding'               => self::box( $pad, $pad, $pad, $pad ),
			'margin'                => self::box( 0, 10, 20, 10 ),
		);
	}

	/**
	 * Section with columns.
	 *
	 * @param array $columns Each: array( widgets, size, settings ).
	 * @param array $opts    alt, dark, bg, pad, width, valign, gap.
	 * @return array
	 */
	private static function esection( $columns, $opts = array() ) {
		$s = array(
			'layout'         => 'boxed',
			'content_width'  => self::px( isset( $opts['width'] ) ? $opts['width'] : 1140 ),
			'gap'            => isset( $opts['gap'] ) ? $opts['gap'] : 'extended',
			'padding'        => isset( $opts['pad'] ) ? $opts['pad'] : self::box( 88, 20, 88, 20 ),
			'padding_mobile' => self::box( 56, 16, 56, 16 ),
		);
		if ( ! empty( $opts['valign'] ) ) {
			$s['content_position'] = 'middle';
		}
		if ( ! empty( $opts['class'] ) ) {
			$s['css_classes'] = $opts['class'];
		}
		$bg = '';
		if ( ! empty( $opts['alt'] ) ) {
			$bg = '#F6F7F9';
		}
		if ( ! empty( $opts['dark'] ) ) {
			$bg = '#0F172A';
		}
		if ( ! empty( $opts['bg'] ) ) {
			$bg = $opts['bg'];
		}
		if ( $bg ) {
			$s['background_background'] = 'classic';
			$s['background_color']      = $bg;
		}
		$cols = array();
		foreach ( $columns as $c ) {
			$cs = array( '_column_size' => $c[1], '_inline_size' => null );
			if ( ! empty( $c[2] ) ) {
				$cs = array_merge( $cs, $c[2] );
			}
			$cols[] = array( 'id' => self::eid(), 'elType' => 'column', 'settings' => $cs, 'elements' => $c[0], 'isInner' => false );
		}
		return array( 'id' => self::eid(), 'elType' => 'section', 'settings' => $s, 'elements' => $cols, 'isInner' => false );
	}

	/**
	 * Heading widget.
	 *
	 * @param string $text  Text.
	 * @param string $tag   Tag.
	 * @param int    $size  Font size.
	 * @param string $align Align.
	 * @param string $color Colour.
	 * @param array  $extra Extra settings.
	 * @return array
	 */
	private static function eh( $text, $tag, $size, $align = 'left', $color = '#0F172A', $extra = array() ) {
		return self::w(
			'heading',
			array_merge(
				array(
					'title'                       => $text,
					'header_size'                 => $tag,
					'align'                       => $align,
					'title_color'                 => $color,
					'typography_typography'       => 'custom',
					'typography_font_size'        => self::px( $size ),
					'typography_font_size_mobile' => self::px( max( 18, (int) round( $size * 0.66 ) ) ),
					'typography_font_weight'      => $size >= 28 ? '700' : '600',
					'typography_line_height'      => self::px( $size >= 28 ? 1.15 : 1.3, 'em' ),
					'typography_letter_spacing'   => self::px( $size >= 28 ? -0.5 : 0 ),
				),
				$extra
			)
		);
	}

	/**
	 * Text widget.
	 *
	 * @param string $html  HTML.
	 * @param int    $size  Size.
	 * @param string $align Align.
	 * @param string $color Colour.
	 * @return array
	 */
	private static function et( $html, $size = 17, $align = 'left', $color = '#475569' ) {
		return self::w(
			'text-editor',
			array(
				'editor'                 => '<p>' . $html . '</p>',
				'align'                  => $align,
				'text_color'             => $color,
				'typography_typography'  => 'custom',
				'typography_font_size'   => self::px( $size ),
				'typography_line_height' => self::px( 1.6, 'em' ),
			)
		);
	}

	/**
	 * Small eyebrow text.
	 *
	 * @param string $text  Text.
	 * @param string $align Align.
	 * @return array
	 */
	private static function eeyebrow( $text, $align = 'left' ) {
		return self::w(
			'heading',
			array(
				'title'                     => $text,
				'header_size'               => 'p',
				'align'                     => $align,
				'title_color'               => self::$color,
				'typography_typography'     => 'custom',
				'typography_font_size'      => self::px( 13 ),
				'typography_font_weight'    => '700',
				'typography_text_transform' => 'uppercase',
				'typography_letter_spacing' => self::px( 1.2 ),
			)
		);
	}

	/**
	 * Button widget to the next step.
	 *
	 * @param string $text  Text.
	 * @param string $align Align.
	 * @return array
	 */
	private static function ebutton( $text, $align = 'left' ) {
		return self::w(
			'button',
			array(
				'text'                   => $text,
				'link'                   => array( 'url' => '?slcf_next=1', 'is_external' => '', 'nofollow' => '', 'custom_attributes' => '' ),
				'align'                  => $align,
				'align_mobile'           => 'justify',
				'size'                   => 'lg',
				'background_color'       => self::$color,
				'button_text_color'      => '#FFFFFF',
				'border_radius'          => self::box( 10, 10, 10, 10 ),
				'text_padding'           => self::box( 18, 34, 18, 34 ),
				'typography_typography'  => 'custom',
				'typography_font_size'   => self::px( 17 ),
				'typography_font_weight' => '600',
			)
		);
	}

	/**
	 * Shortcode widget.
	 *
	 * @param string $code Code.
	 * @return array
	 */
	private static function eshort( $code ) {
		return self::w( 'shortcode', array( 'shortcode' => $code ) );
	}

	/**
	 * Note widget.
	 *
	 * @param string $note Note.
	 * @return array
	 */
	private static function enote( $note ) {
		return false !== strpos( $note, '[' ) ? self::eshort( $note ) : self::et( $note, 14, 'left', '#64748B' );
	}

	/**
	 * Image widget.
	 *
	 * @param string $key Key.
	 * @return array
	 */
	private static function eimg( $key ) {
		list( $id, $url ) = self::image( $key );
		return self::w(
			'image',
			array(
				'image'                            => array( 'url' => $url, 'id' => $id ? $id : '', 'alt' => '', 'source' => 'library' ),
				'image_size'                       => 'full',
				'image_border_radius'              => self::box( 18, 18, 18, 18 ),
				'image_box_shadow_box_shadow_type' => 'yes',
				'image_box_shadow_box_shadow'      => array( 'horizontal' => 0, 'vertical' => 24, 'blur' => 48, 'spread' => -12, 'color' => 'rgba(15,23,42,0.22)' ),
			)
		);
	}

	/**
	 * Check list widget.
	 *
	 * @param array $items Items.
	 * @param int   $size  Font size.
	 * @return array
	 */
	private static function elist( $items, $size = 17 ) {
		$list = array();
		foreach ( $items as $i ) {
			$list[] = array( '_id' => self::eid(), 'text' => $i, 'selected_icon' => array( 'value' => 'fas fa-check-circle', 'library' => 'fa-solid' ) );
		}
		return self::w(
			'icon-list',
			array(
				'icon_list'                  => $list,
				'space_between'              => self::px( 12 ),
				'icon_color'                 => self::$color,
				'icon_size'                  => self::px( 18 ),
				'text_color'                 => '#0F172A',
				'text_indent'                => self::px( 10 ),
				'icon_typography_typography' => 'custom',
				'icon_typography_font_size'  => self::px( $size ),
			)
		);
	}

	/**
	 * Font Awesome icon for an icon key.
	 *
	 * @param string $k Key.
	 * @return array Icon value.
	 */
	private static function fa( $k ) {
		$map = array(
			'check'    => 'fas fa-check',
			'zap'      => 'fas fa-bolt',
			'shield'   => 'fas fa-shield-alt',
			'star'     => 'fas fa-star',
			'clock'    => 'far fa-clock',
			'phone'    => 'fas fa-phone',
			'home'     => 'fas fa-home',
			'pin'      => 'fas fa-map-marker-alt',
			'users'    => 'fas fa-users',
			'trend'    => 'fas fa-chart-line',
			'lock'     => 'fas fa-lock',
			'download' => 'fas fa-download',
			'book'     => 'fas fa-book-open',
			'calendar' => 'far fa-calendar-check',
			'award'    => 'fas fa-award',
			'leaf'     => 'fas fa-leaf',
			'tool'     => 'fas fa-tools',
			'chat'     => 'far fa-comments',
			'infinity' => 'fas fa-infinity',
			'cap'      => 'fas fa-graduation-cap',
			'sliders'  => 'fas fa-sliders-h',
			'chart'    => 'fas fa-chart-bar',
			'smile'    => 'far fa-smile',
			'waves'    => 'fas fa-swimmer',
			'car'      => 'fas fa-car',
			'target'   => 'fas fa-bullseye',
			'video'    => 'fas fa-video',
			'file'     => 'far fa-file-alt',
			'gift'     => 'fas fa-gift',
			'truck'    => 'fas fa-truck',
			'refresh'  => 'fas fa-undo',
		);
		$v   = isset( $map[ $k ] ) ? $map[ $k ] : 'fas fa-check';
		return array( 'value' => $v, 'library' => 0 === strpos( $v, 'far' ) ? 'fa-regular' : 'fa-solid' );
	}

	/**
	 * Section title widgets.
	 *
	 * @param array $d Data.
	 * @return array
	 */
	private static function etitle( $d ) {
		$w = array();
		if ( ! empty( $d['title'] ) ) {
			$w[] = self::eh( $d['title'], 'h2', 38, 'center', '#0F172A', array( '_margin' => self::box( 0, 0, 12, 0 ) ) );
		}
		if ( ! empty( $d['sub'] ) ) {
			$w[] = self::et( $d['sub'], 18, 'center' );
		}
		return $w;
	}

	/**
	 * Title section + a row of card columns.
	 *
	 * @param array $cards Each: widgets array.
	 * @param array $opts  Section options.
	 * @param array $head  Head widgets.
	 * @return array Sections.
	 */
	private static function ecards( $cards, $opts, $head ) {
		$out = array();
		if ( $head ) {
			$out[] = self::esection( array( array( $head, 100 ) ), array_merge( $opts, array( 'pad' => self::box( 88, 20, 8, 20 ), 'width' => 760 ) ) );
		}
		$size = (int) floor( 100 / max( 1, count( $cards ) ) );
		$cols = array();
		foreach ( $cards as $c ) {
			$cols[] = array( $c, $size, self::card_style() );
		}
		$out[] = self::esection( $cols, array_merge( $opts, array( 'pad' => self::box( $head ? 32 : 88, 20, 80, 20 ), 'gap' => 'no' ) ) );
		return $out;
	}

	/**
	 * Icon box widget.
	 *
	 * @param string $icon  Icon key.
	 * @param string $title Title.
	 * @param string $text  Text.
	 * @param string $pos   top|left.
	 * @return array
	 */
	private static function eiconbox( $icon, $title, $text, $pos = 'top' ) {
		return self::w(
			'icon-box',
			array(
				'selected_icon'                      => self::fa( $icon ),
				'view'                               => 'stacked',
				'shape'                              => 'square',
				'title_text'                         => $title,
				'description_text'                   => $text,
				'position'                           => $pos,
				'text_align'                         => 'left',
				'primary_color'                      => self::tint( self::$color ),
				'secondary_color'                    => self::$color,
				'icon_size'                          => self::px( 20 ),
				'icon_padding'                       => self::px( 14 ),
				'border_radius'                      => self::box( 12, 12, 12, 12 ),
				'icon_space'                         => self::px( 16 ),
				'title_size'                         => 'h3',
				'title_color'                        => '#0F172A',
				'title_typography_typography'        => 'custom',
				'title_typography_font_size'         => self::px( 19 ),
				'title_typography_font_weight'       => '600',
				'description_color'                  => '#475569',
				'description_typography_typography'  => 'custom',
				'description_typography_font_size'   => self::px( 16 ),
			)
		);
	}

	/**
	 * One section as Elementor sections.
	 *
	 * @param string $kind Kind.
	 * @param array  $d    Data.
	 * @return array
	 */
	private static function elementor_section( $kind, $d ) {
		$alt = array( 'alt' => ! empty( $d['alt'] ) );
		switch ( $kind ) {
			case 'hero':
				$copy = array( self::eeyebrow( $d['eyebrow'] ), self::eh( $d['title'], 'h1', 54, 'left', '#0F172A', array( '_margin' => self::box( 8, 0, 16, 0 ) ) ), self::et( $d['sub'], 19 ), self::ebutton( $d['button'] ), self::enote( $d['note'] ) );
				return array( self::esection( array( array( $copy, 50 ), array( array( self::eimg( $d['image'] ) ), 50 ) ), array( 'valign' => true, 'bg' => '#F8FAFC', 'pad' => self::box( 96, 20, 96, 20 ) ) ) );
			case 'lead_hero':
				$copy = array( self::eeyebrow( $d['eyebrow'] ), self::eh( $d['title'], 'h1', 50, 'left', '#0F172A', array( '_margin' => self::box( 8, 0, 16, 0 ) ) ), self::et( $d['sub'], 18 ), self::elist( $d['bullets'] ) );
				if ( ! empty( $d['proof'] ) ) {
					$copy[] = self::et( $d['proof'], 14, 'left', '#64748B' );
				}
				$form = array( self::eh( $d['form'], 'h3', 22, 'left', '#0F172A', array( '_margin' => self::box( 0, 0, 12, 0 ) ) ), self::eshort( '[slcf_optin]' ), self::enote( $d['note'] ) );
				$card = array_merge(
					self::card_style( 30 ),
					array(
						'border_radius'              => self::box( 18, 18, 18, 18 ),
						'margin'                     => self::box( 0, 0, 0, 0 ),
						'box_shadow_box_shadow_type' => 'yes',
						'box_shadow_box_shadow'      => array( 'horizontal' => 0, 'vertical' => 24, 'blur' => 60, 'spread' => -20, 'color' => 'rgba(15,23,42,0.25)' ),
					)
				);
				return array( self::esection( array( array( $copy, 55 ), array( $form, 45, $card ) ), array( 'valign' => true, 'bg' => '#F6F7F9' ) ) );
			case 'stats':
				$cols = array();
				foreach ( $d['items'] as $s ) {
					$cols[] = array( array( self::eh( $s[0], 'p', 36, 'center', self::$color ), self::et( $s[1], 15, 'center', '#64748B' ) ), 25 );
				}
				return array( self::esection( $cols, array( 'pad' => self::box( 48, 20, 48, 20 ) ) ) );
			case 'features':
				$cards = array();
				foreach ( $d['items'] as $f ) {
					$cards[] = array( self::eiconbox( $f[0], $f[1], $f[2] ) );
				}
				return self::ecards( $cards, $alt, self::etitle( $d ) );
			case 'image_text':
				$copy = array();
				if ( ! empty( $d['eyebrow'] ) ) {
					$copy[] = self::eeyebrow( $d['eyebrow'] );
				}
				$copy[] = self::eh( $d['title'], 'h2', 36, 'left', '#0F172A', array( '_margin' => self::box( 8, 0, 14, 0 ) ) );
				$copy[] = self::et( $d['text'], 17 );
				if ( ! empty( $d['bullets'] ) ) {
					$copy[] = self::elist( $d['bullets'] );
				}
				$cols = array( array( array( self::eimg( $d['image'] ) ), 50 ), array( $copy, 50 ) );
				if ( ! empty( $d['reverse'] ) ) {
					$cols = array_reverse( $cols );
				}
				return array( self::esection( $cols, array_merge( $alt, array( 'valign' => true ) ) ) );
			case 'checks':
				return array( self::esection( array( array( array_merge( self::etitle( $d ), array( self::elist( $d['items'], 18 ) ) ), 100 ) ), array_merge( $alt, array( 'width' => 720 ) ) ) );
			case 'curriculum':
				$rows = array();
				foreach ( $d['items'] as $m ) {
					$rows[] = self::w(
						'icon-box',
						array(
							'selected_icon'               => array( 'value' => 'far fa-play-circle', 'library' => 'fa-regular' ),
							'view'                        => 'default',
							'position'                    => 'left',
							'title_text'                  => $m[0] . ' · ' . $m[1],
							'description_text'            => $m[2],
							'primary_color'               => self::$color,
							'icon_size'                   => self::px( 26 ),
							'icon_space'                  => self::px( 16 ),
							'title_size'                  => 'h3',
							'title_color'                 => '#0F172A',
							'title_typography_typography' => 'custom',
							'title_typography_font_size'  => self::px( 18 ),
							'description_color'           => '#64748B',
							'_padding'                    => self::box( 18, 20, 18, 20 ),
							'_border_border'              => 'solid',
							'_border_width'               => self::box( 1, 1, 1, 1 ),
							'_border_color'               => '#E5E7EB',
							'_border_radius'              => self::box( 14, 14, 14, 14 ),
							'_margin'                     => self::box( 0, 0, 12, 0 ),
						)
					);
				}
				return array( self::esection( array( array( array_merge( self::etitle( $d ), $rows ), 100 ) ), array_merge( $alt, array( 'width' => 760 ) ) ) );
			case 'steps':
				$cards = array();
				foreach ( $d['items'] as $i => $s ) {
					$cards[] = array( self::eh( sprintf( '%02d', $i + 1 ), 'p', 15, 'left', self::$color, array( 'typography_font_weight' => '700', 'typography_letter_spacing' => self::px( 1 ) ) ), self::eh( $s[0], 'h3', 20, 'left' ), self::et( $s[1], 16 ) );
				}
				return self::ecards( $cards, $alt, self::etitle( $d ) );
			case 'testimonials':
				$cards = array();
				foreach ( $d['items'] as $t ) {
					$cards[] = array(
						self::et( '★★★★★', 16, 'left', '#F59E0B' ),
						self::w(
							'testimonial',
							array(
								'testimonial_image'             => array( 'url' => '', 'id' => '' ),
								'testimonial_content'           => $t[0],
								'testimonial_name'              => $t[1],
								'testimonial_job'               => $t[2],
								'testimonial_alignment'         => 'left',
								'content_content_color'         => '#0F172A',
								'content_typography_typography' => 'custom',
								'content_typography_font_size'  => self::px( 17 ),
								'name_text_color'               => '#0F172A',
								'job_text_color'                => '#64748B',
							)
						),
					);
				}
				$d['title'] = isset( $d['title'] ) ? $d['title'] : __( 'What customers say', 'sl-cart-funnel' );
				return self::ecards( $cards, $alt, self::etitle( $d ) );
			case 'guarantee':
				return array( self::esection( array( array( array( self::eiconbox( 'shield', $d['title'], $d['text'], 'left' ) ), 100, array_merge( self::card_style( 28 ), array( 'margin' => self::box( 0, 0, 0, 0 ) ) ) ) ), array( 'width' => 760, 'pad' => self::box( 24, 20, 64, 20 ) ) ) );
			case 'faq':
				$tabs = array();
				foreach ( $d['items'] as $qa ) {
					$tabs[] = array( '_id' => self::eid(), 'tab_title' => $qa[0], 'tab_content' => '<p>' . esc_html( $qa[1] ) . '</p>' );
				}
				$d['title'] = isset( $d['title'] ) ? $d['title'] : __( 'Questions and answers', 'sl-cart-funnel' );
				$toggle     = self::w(
					'toggle',
					array(
						'tabs'                         => $tabs,
						'selected_icon'                => array( 'value' => 'fas fa-plus', 'library' => 'fa-solid' ),
						'selected_active_icon'         => array( 'value' => 'fas fa-minus', 'library' => 'fa-solid' ),
						'icon_align'                   => 'right',
						'border_color'                 => '#E5E7EB',
						'title_color'                  => '#0F172A',
						'tab_active_color'             => self::$color,
						'icon_color'                   => '#94A3B8',
						'title_typography_typography'  => 'custom',
						'title_typography_font_size'   => self::px( 17 ),
						'title_typography_font_weight' => '600',
						'content_color'                => '#475569',
						'title_padding'                => self::box( 18, 4, 18, 4 ),
						'content_padding'              => self::box( 0, 4, 18, 4 ),
						'title_background'             => 'transparent',
						'space_between'                => self::px( 0 ),
					)
				);
				return array( self::esection( array( array( array_merge( self::etitle( $d ), array( $toggle ) ), 100 ) ), array_merge( $alt, array( 'width' => 780 ) ) ) );
			case 'cta':
				$w = array( self::eh( $d['title'], 'h2', 38, 'center', '#FFFFFF' ) );
				if ( ! empty( $d['sub'] ) ) {
					$w[] = self::et( $d['sub'], 18, 'center', '#CBD5E1' );
				}
				if ( ! empty( $d['code'] ) ) {
					$w[] = self::eshort( $d['code'] );
				}
				$w[] = self::ebutton( $d['button'], 'center' );
				return array( self::esection( array( array( $w, 100 ) ), array( 'dark' => true, 'width' => 760, 'class' => 'slfx-cta slfx-el-center' ) ) );
			case 'header':
				$w = array();
				if ( ! empty( $d['icon'] ) ) {
					$w[] = self::w(
						'icon',
						array(
							'selected_icon'   => self::fa( $d['icon'] ),
							'view'            => 'stacked',
							'shape'           => 'circle',
							'primary_color'   => self::tint( self::$color ),
							'secondary_color' => self::$color,
							'align'           => 'center',
							'size'            => self::px( 26 ),
						)
					);
				}
				$w[] = self::eh( $d['title'], 'h1', 40, 'center', '#0F172A', array( '_margin' => self::box( 8, 0, 10, 0 ) ) );
				$w[] = self::et( $d['sub'], 18, 'center' );
				if ( ! empty( $d['code'] ) ) {
					$w[] = self::eshort( $d['code'] );
				}
				return array( self::esection( array( array( $w, 100 ) ), array( 'width' => 760, 'pad' => self::box( 56, 20, 16, 20 ), 'class' => 'slfx-header slfx-el-center' ) ) );
			case 'bar':
				return array( self::esection( array( array( array( self::et( '<strong>' . esc_html( $d['text'] ) . '</strong>', 14, 'center', '#0F172A' ) ), 100 ) ), array( 'bg' => self::tint( self::$color ), 'pad' => self::box( 10, 20, 10, 20 ) ) ) );
			case 'shortcode':
				return array( self::esection( array( array( array( self::eshort( $d['code'] ) ), 100 ) ), array( 'pad' => self::box( 16, 20, 56, 20 ) ) ) );
		}
		return array();
	}

	/**
	 * Light tint of a colour.
	 *
	 * @param string $hex Hex.
	 * @return string
	 */
	private static function tint( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$rgb = array_map( 'hexdec', str_split( substr( str_pad( $hex, 6, '0' ), 0, 6 ), 2 ) );
		$out = '#';
		foreach ( $rgb as $c ) {
			$out .= str_pad( dechex( (int) round( $c + ( 255 - $c ) * 0.9 ) ), 2, '0', STR_PAD_LEFT );
		}
		return strtoupper( $out );
	}

	/**
	 * Step content as Elementor data.
	 *
	 * @param array $sections Sections.
	 * @return array
	 */
	public static function elementor( $sections ) {
		$out = array();
		foreach ( $sections as $s ) {
			$out = array_merge( $out, self::elementor_section( $s[0], $s[1] ) );
		}
		if ( self::has_hero( $sections ) ) {
			$out[] = self::esection( array( array( array( self::eshort( self::sticky_code( $sections ) ) ), 100 ) ), array( 'pad' => self::box( 0, 0, 0, 0 ) ) );
		}
		return $out;
	}

	/**
	 * Sticky bar shortcode for a page.
	 *
	 * @param array $sections Sections.
	 * @return string
	 */
	private static function sticky_code( $sections ) {
		$text = ! empty( $sections[0][1]['button'] ) ? $sections[0][1]['button'] : __( 'Enquire now', 'sl-cart-funnel' );
		return '[slcf_sticky_bar text="' . esc_attr( $text ) . '"]';
	}

	/**
	 * Does the page start with a hero (landing / lead page)?
	 *
	 * @param array $sections Sections.
	 * @return bool
	 */
	private static function has_hero( $sections ) {
		return ! empty( $sections[0][0] ) && in_array( $sections[0][0], array( 'hero', 'lead_hero' ), true );
	}

	/* =============================================================
	 * Apply to a step
	 * ============================================================= */

	/**
	 * Is Elementor available?
	 *
	 * @return bool
	 */
	public static function elementor_active() {
		return defined( 'ELEMENTOR_VERSION' );
	}

	/**
	 * Write a designed step's content in the chosen builder.
	 *
	 * @param int    $step_id  Step.
	 * @param array  $sections Sections.
	 * @param string $builder  blocks|elementor.
	 * @param string $color    Template colour.
	 */
	public static function apply( $step_id, $sections, $builder, $color ) {
		self::$color = $color ? $color : '#2563eb';
		if ( 'elementor' === $builder && self::elementor_active() ) {
			$data = self::elementor( $sections );
			update_post_meta( $step_id, '_elementor_edit_mode', 'builder' );
			update_post_meta( $step_id, '_elementor_template_type', 'wp-post' );
			update_post_meta( $step_id, '_elementor_version', ELEMENTOR_VERSION );
			update_post_meta( $step_id, '_elementor_data', wp_slash( wp_json_encode( $data ) ) );
			// Plain fallback text if Elementor is ever switched off.
			wp_update_post( wp_slash( array( 'ID' => $step_id, 'post_content' => self::blocks( $sections ) ) ) );
			if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
				\Elementor\Plugin::$instance->files_manager->clear_cache();
			}
			return;
		}
		wp_update_post( wp_slash( array( 'ID' => $step_id, 'post_content' => self::blocks( $sections ) ) ) );
	}
}
