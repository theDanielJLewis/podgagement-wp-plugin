<?php
/**
 * Documentation for the shortcodes, shown in Podgagement → Shortcodes.
 *
 * @package Podgagement
 */

namespace Podgagement;

defined( 'ABSPATH' ) || exit;

/**
 * Describes every shortcode in Shortcodes. A test checks that the options and
 * defaults here match the ones the shortcodes accept.
 */
class Shortcode_Docs {

	/**
	 * Every shortcode. Each option has its real "default", a "fallback" that says
	 * what an empty default means, and any fixed "values".
	 *
	 * @return array[]
	 */
	public static function all() {
		$podcast = self::option( 'podcast', '', __( 'Which podcast to use, by its ID.', 'podgagement' ), array(), __( 'Your default podcast', 'podgagement' ) );
		$words   = self::option( 'max_words', 0, __( 'Shortens longer reviews to this many words and adds a “Read more” link. Use 0 to always show the whole review.', 'podgagement' ) );
		$show    = self::option( 'show', implode( ',', Reviews::PARTS ), __( 'Which details to show with the review, separated by commas. The review itself always shows.', 'podgagement' ), Reviews::PARTS );
		$yes_no  = array( 'yes', 'no' );

		return array(
			array(
				'tag'         => 'podgagement_reviews',
				'title'       => __( 'List of reviews', 'podgagement' ),
				'description' => __( 'Shows your podcast’s written reviews. New ones appear on their own, about once an hour.', 'podgagement' ),
				'options'     => array(
					self::option( 'podcast', '', __( 'Which podcast to use, by its ID. Use “all” to combine every podcast on this site; each review then names its podcast.', 'podgagement' ), array(), __( 'Your default podcast', 'podgagement' ) ),
					self::option( 'count', 6, __( 'How many reviews to show, from 1 to 50.', 'podgagement' ) ),
					self::option( 'min_rating', 4, __( 'The fewest stars a review can have, up to 5. Use 0 to show every review, including ones without stars.', 'podgagement' ) ),
					self::option( 'sort', 'newest', __( 'Which reviews come first.', 'podgagement' ), array( 'newest', 'highest' ) ),
					self::option( 'layout', 'list', __( 'How to arrange the reviews.', 'podgagement' ), array( 'list', 'grid' ) ),
					self::option( 'columns', 3, __( 'How many columns a grid has, from 1 to 6. Only for layout="grid".', 'podgagement' ) ),
					self::option( 'country', '', __( 'Only show reviews from these countries. Use two-letter codes, separated by commas, such as “us,ca”.', 'podgagement' ), array(), __( 'Every country', 'podgagement' ) ),
					self::option( 'platform', '', __( 'Only show reviews from one platform.', 'podgagement' ), array( 'applepodcasts', 'lovethepodcast', 'goodpods', 'podchaser', 'podpage', 'stitcher' ), __( 'Every platform', 'podgagement' ) ),
					self::option( 'tag', '', __( 'Only show reviews you gave this tag in Podgagement.', 'podgagement' ), array( 'star', 'check', 'like', 'dislike', 'save', 'social', 'embed', 'sponsor' ), __( 'Any review', 'podgagement' ) ),
					$show,
					$words,
				),
				'examples'    => array(
					self::example( '[podgagement_reviews]', __( 'Newest', 'podgagement' ), 'reviews-list' ),
					self::example( '[podgagement_reviews layout="grid" columns="2" count="4" max_words="40"]', __( 'In columns', 'podgagement' ), 'reviews-grid' ),
					self::example( '[podgagement_reviews tag="star" min_rating="0" count="10"]', __( 'Tagged with a star', 'podgagement' ), 'reviews-tagged' ),
					self::example( '[podgagement_reviews podcast="all" show="rating,author"]', __( 'From all podcasts', 'podgagement' ), 'reviews-podcasts' ),
				),
			),
			array(
				'tag'         => 'podgagement_review',
				'title'       => __( 'One review', 'podgagement' ),
				'description' => __( 'Shows one review you choose.', 'podgagement' ),
				'finder'      => array(
					'page' => 'podgagement',
					'text' => __( 'These use your newest review with four or five stars. To use a different one, find it in Reviews and choose Copy as… → Shortcode.', 'podgagement' ),
					'link' => __( 'Go to Reviews', 'podgagement' ),
					'none' => __( 'This podcast has no written reviews with four or five stars yet.', 'podgagement' ),
				),
				'options'     => array(
					self::option( 'id', '', __( 'The review’s ID.', 'podgagement' ), array(), __( 'Required', 'podgagement' ) ),
					self::option( 'podcast', '', __( 'The ID of the podcast the review is for. Needed when that isn’t your default podcast.', 'podgagement' ), array(), __( 'Your default podcast', 'podgagement' ) ),
					$show,
					$words,
				),
				'examples'    => array(
					self::example( '[podgagement_review id="REVIEW_ID"]', __( 'Whole review', 'podgagement' ), 'review' ),
					self::example( '[podgagement_review id="REVIEW_ID" show="rating,author" max_words="30"]', __( 'Short quote', 'podgagement' ), 'review-quote' ),
				),
			),
			array(
				'tag'         => 'podgagement_rating',
				'title'       => __( 'Average rating', 'podgagement' ),
				'description' => __( 'Shows your podcast’s average rating out of 5 stars, and how many ratings it has.', 'podgagement' ),
				'options'     => array(
					$podcast,
					self::option( 'stars', 'yes', __( 'Whether to show the stars before the number.', 'podgagement' ), $yes_no ),
					self::option( 'count', 'yes', __( 'Whether to show how many ratings there are.', 'podgagement' ), $yes_no ),
					self::option( 'countries', 'no', __( 'Whether to show how many countries the ratings are from.', 'podgagement' ), $yes_no ),
				),
				'examples'    => array(
					self::example( '[podgagement_rating]', __( 'Stars and ratings', 'podgagement' ), 'rating' ),
					self::example( '[podgagement_rating countries="yes"]', __( 'With countries', 'podgagement' ), 'rating-countries' ),
				),
			),
			array(
				'tag'         => 'podgagement_stat',
				'title'       => __( 'One number', 'podgagement' ),
				'description' => __( 'Shows only a number, so you can use it inside a sentence. It stays up to date.', 'podgagement' ),
				'options'     => array(
					self::option( 'stat', 'average', __( 'Which number to show: your average rating, or how many ratings, reviews, countries, or platforms you have.', 'podgagement' ), array( 'average', 'ratings', 'reviews', 'countries', 'platforms' ) ),
					$podcast,
				),
				'examples'    => array(
					self::example( __( 'Rated [podgagement_stat] out of 5 stars', 'podgagement' ), __( 'Average', 'podgagement' ), 'stat' ),
					self::example( __( '[podgagement_stat stat="ratings"] ratings in [podgagement_stat stat="countries"] countries', 'podgagement' ), __( 'Ratings and countries', 'podgagement' ), 'stat-two' ),
				),
			),
			array(
				'tag'         => 'podgagement_button',
				'title'       => __( 'Button or link', 'podgagement' ),
				'description' => __( 'Links to one of your podcast’s Podgagement pages. The page has to be available for that podcast.', 'podgagement' ),
				'options'     => array(
					self::option( 'page', 'love', __( 'Where it goes: your page for ratings and reviews (love), following, feedback, or sponsors.', 'podgagement' ), array( 'love', 'follow', 'feedback', 'sponsor' ) ),
					self::option( 'label', '', __( 'The words on the button.', 'podgagement' ), array(), __( 'Depends on the page, such as “Rate and review”', 'podgagement' ) ),
					self::option( 'popup', 'yes', __( 'Whether to open the form in a popup instead of leaving your site. Only for the love and feedback pages.', 'podgagement' ), $yes_no ),
					self::option( 'style', 'button', __( 'Whether to show a button in your theme’s style or a plain link.', 'podgagement' ), array( 'button', 'link' ) ),
					$podcast,
				),
				'examples'    => array(
					self::example( '[podgagement_button]', __( 'Rate and review', 'podgagement' ), 'love-button' ),
					self::example( '[podgagement_button page="follow" label="Follow the show"]', __( 'Follow', 'podgagement' ), 'follow-button' ),
					self::example( '[podgagement_button page="feedback" style="link" label="Send us a message"]', __( 'Feedback link', 'podgagement' ), 'feedback-link' ),
				),
			),
			array(
				'tag'         => 'podgagement_widget',
				'title'       => __( 'Podgagement widget', 'podgagement' ),
				'description' => __( 'Shows a widget you made in Podgagement. Changes you make there appear here right away.', 'podgagement' ),
				'finder'      => array(
					'page' => 'podgagement-widgets',
					'text' => __( 'To use a different widget, find it in Widgets and press Copy shortcode.', 'podgagement' ),
					'link' => __( 'Go to Widgets', 'podgagement' ),
					'none' => __( 'This podcast has no widget like this yet. Make one in Podgagement, then copy its shortcode from Widgets.', 'podgagement' ),
				),
				'options'     => array(
					self::option( 'id', '', __( 'The widget’s ID.', 'podgagement' ), array(), __( 'Required', 'podgagement' ) ),
					self::option( 'label', '', __( 'The words in the link. Only for rating and feedback widgets that are text links.', 'podgagement' ), array(), __( 'The words you chose in Podgagement', 'podgagement' ) ),
				),
				'examples'    => array(
					self::example( '[podgagement_widget id="WIDGET_ID"]', __( 'Saved widget', 'podgagement' ), 'widget' ),
					self::example( '[podgagement_widget id="WIDGET_ID" label="Review the show"]', __( 'Text link', 'podgagement' ), 'love-link' ),
				),
			),
		);
	}

	/**
	 * Describe an option.
	 *
	 * @param string     $name        Attribute name.
	 * @param string|int $value       The default.
	 * @param string     $description What it does.
	 * @param string[]   $values      Accepted values, when there's a fixed list.
	 * @param string     $fallback    What happens without it, when the default is empty.
	 */
	private static function option( $name, $value, $description, array $values = array(), $fallback = '' ) {
		return array(
			'name'        => $name,
			'default'     => (string) $value,
			'description' => $description,
			'values'      => $values,
			'fallback'    => $fallback,
		);
	}

	/**
	 * Describe an example.
	 *
	 * @param string $code    What to paste. REVIEW_ID and WIDGET_ID are filled in when they can be.
	 * @param string $title   A short name for it.
	 * @param string $picture The name of a picture of what it makes.
	 */
	private static function example( $code, $title, $picture ) {
		return array(
			'code'    => $code,
			'title'   => $title,
			'picture' => $picture,
		);
	}
}
