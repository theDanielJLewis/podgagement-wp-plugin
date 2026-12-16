import apiFetch from '@wordpress/api-fetch';
import { useEffect, useRef, useState } from '@wordpress/element';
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
 * Loads something and reloads it when the path or query changes. Only the
 * newest request counts, and only for what's being asked for now.
 *
 * @param {string|null} path  Route, or null to load nothing.
 * @param {Object}      query Query values.
 * @return {Array} { loading, data, error }, and a function that asks Podgagement
 *                 again instead of using the saved copy.
 */
export function useApi( path, query = {} ) {
	const key = path && addQueryArgs( path, query );
	const [ answer, setAnswer ] = useState( {} );
	const newest = useRef( 0 );

	const load = ( extra ) => {
		const id = ++newest.current;
		const finish = ( result ) =>
			id === newest.current && setAnswer( { key, ...result } );
		setAnswer( {} );
		api( key, extra ).then(
			( data ) => finish( { data } ),
			( error ) => finish( { error } )
		);
	};
	useEffect( () => {
		if ( key ) {
			load();
		}
		// Whatever is still on its way is for something else now.
		return () => {
			newest.current++; // eslint-disable-line react-hooks/exhaustive-deps
		};
	}, [ key ] ); // eslint-disable-line react-hooks/exhaustive-deps

	const current = !! key && answer.key === key;
	return [
		{
			loading: !! key && ! current,
			data: current ? answer.data : undefined,
			error: current ? answer.error : undefined,
		},
		() => load( { fresh: true } ),
	];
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
