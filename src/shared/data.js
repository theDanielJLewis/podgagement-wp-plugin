import apiFetch from '@wordpress/api-fetch';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { addQueryArgs } from '@wordpress/url';

/** What PHP printed for this page; see Blocks::script_data(). */
export const site = window.podgagement || { podcasts: [] };

export function api( path, query, options = {} ) {
	return apiFetch( {
		path: addQueryArgs( `/podgagement/v1${ path }`, query ),
		...options,
	} );
}

/**
 * Loads something and reloads it when the path or query changes.
 *
 * @param {string|null} path  Route, or null to load nothing.
 * @param {Object}      query Query values.
 */
export function useApi( path, query = {} ) {
	const [ state, setState ] = useState( { loading: !! path } );
	const key = path && addQueryArgs( path, query );
	useEffect( () => {
		if ( ! key ) {
			setState( { loading: false } );
			return;
		}
		let current = true;
		setState( { loading: true } );
		api( key ).then(
			( data ) => current && setState( { loading: false, data } ),
			( error ) => current && setState( { loading: false, error } )
		);
		return () => {
			current = false;
		};
	}, [ key ] );
	return [ state, setState ];
}

export const errorText = ( error ) =>
	error?.message || __( 'Something went wrong. Try again.', 'podgagement' );

export const podcastTitle = ( id ) =>
	site.podcasts.find(
		( podcast ) => podcast.id === ( id || site.defaultPodcast )
	)?.title || '';

/** Names for each widget type. */
export const widgetTypes = {
	reviews: __( 'Reviews', 'podgagement' ),
	socialProof: __( 'Social proof', 'podgagement' ),
	rankings: __( 'Rankings', 'podgagement' ),
	love: __( 'Rate and review', 'podgagement' ),
	feedback: __( 'Feedback', 'podgagement' ),
};

/** How a form widget appears. */
export const widgetModes = {
	inline: __( 'In the page', 'podgagement' ),
	floating: __( 'Floating button', 'podgagement' ),
	button: __( 'Button', 'podgagement' ),
	link: __( 'Link', 'podgagement' ),
};

export const widgetKind = ( widget ) =>
	[ widgetTypes[ widget.type ], widgetModes[ widget.mode ] ]
		.filter( Boolean )
		.join( ' · ' );

export const widgetName = ( widget ) =>
	widget.title || widgetTypes[ widget.type ];

/** Podgagement's own pages for making and changing widgets. */
export const widgetEditorUrl = ( podcast, id ) =>
	addQueryArgs(
		`${ site.appUrl }/podcasts/${
			podcast || site.defaultPodcast
		}/widgets/edit`,
		id ? { id } : {}
	);
