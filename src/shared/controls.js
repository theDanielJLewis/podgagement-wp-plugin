import { SelectControl } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { podcastTitle, site } from './data';

/**
 * Chooses one of the site's podcasts. Hidden when there's only one.
 *
 * @param {Object}   props
 * @param {string}   props.value        Podcast ID; empty for the default.
 * @param {Function} props.onChange     Called with the new ID.
 * @param {boolean}  props.allowAll     Offer every podcast at once.
 * @param {boolean}  props.allowDefault Offer "whatever the default is".
 * @param {string}   props.help         Help text.
 */
export function PodcastControl( {
	value,
	onChange,
	allowAll = false,
	allowDefault = true,
	help,
} ) {
	if ( site.podcasts.length < 2 ) {
		return null;
	}
	return (
		<SelectControl
			__next40pxDefaultSize
			__nextHasNoMarginBottom
			label={ __( 'Podcast', 'podgagement' ) }
			help={ help }
			value={ value }
			onChange={ onChange }
			options={ [
				...( allowDefault
					? [
							{
								value: '',
								label: sprintf(
									/* translators: %s: podcast title. */
									__( 'Default (%s)', 'podgagement' ),
									podcastTitle()
								),
							},
						]
					: [] ),
				...( allowAll
					? [
							{
								value: 'all',
								label: __(
									'All podcasts on this site',
									'podgagement'
								),
							},
						]
					: [] ),
				...site.podcasts.map( ( { id, title } ) => ( {
					value: id,
					label: title,
				} ) ),
			] }
		/>
	);
}

export const platformOptions = [
	{ value: '', label: __( 'Any platform', 'podgagement' ) },
	{ value: 'applepodcasts', label: 'Apple Podcasts' },
	{ value: 'lovethepodcast', label: 'LovethePodcast.com' },
	{ value: 'goodpods', label: 'Goodpods' },
	{ value: 'podchaser', label: 'Podchaser' },
	{ value: 'podpage', label: 'Podpage' },
	{ value: 'stitcher', label: 'Stitcher' },
];

export const tagOptions = [
	{ value: '', label: __( 'Any tag', 'podgagement' ) },
	{ value: 'star', label: __( 'Star', 'podgagement' ) },
	{ value: 'check', label: __( 'Check', 'podgagement' ) },
	{ value: 'like', label: __( 'Like', 'podgagement' ) },
	{ value: 'dislike', label: __( 'Dislike', 'podgagement' ) },
	{ value: 'save', label: __( 'Save for later', 'podgagement' ) },
	{ value: 'social', label: __( 'Social', 'podgagement' ) },
	{ value: 'embed', label: __( 'Embed', 'podgagement' ) },
	{ value: 'sponsor', label: __( 'Sponsor kit', 'podgagement' ) },
];

export function Stars( { rating } ) {
	if ( ! rating ) {
		return null;
	}
	return (
		<span
			className="podgagement-admin-stars"
			role="img"
			aria-label={ sprintf(
				/* translators: %d: number of stars, 1 to 5. */
				__( '%d out of 5 stars', 'podgagement' ),
				rating
			) }
		>
			{ '★'.repeat( rating ) + '☆'.repeat( 5 - rating ) }
		</span>
	);
}

export const reviewCredit = ( review ) =>
	[ review.author, review.platform, review.country, review.date ]
		.filter( Boolean )
		.join( ' · ' );
