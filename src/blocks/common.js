import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import {
	Button,
	Disabled,
	PanelBody,
	Placeholder,
	Spinner,
	ToggleControl,
} from '@wordpress/components';
import ServerSideRender from '@wordpress/server-side-render';
import { __ } from '@wordpress/i18n';
import { PodcastControl } from '../shared/controls';
import { site } from '../shared/data';
import { icon } from '../shared/icon';
import { Picture } from '../shared/pictures';

/**
 * Shown until the site is connected and has a podcast turned on.
 *
 * @param {Object} props
 * @param {string} props.title The block's name.
 */
function SetUp( { title } ) {
	const instructions = site.settingsUrl
		? __(
				'Connect this site to Podgagement and choose your podcasts to use this block.',
				'podgagement'
			)
		: __(
				'Ask an administrator to connect this site to Podgagement.',
				'podgagement'
			);
	return (
		<Placeholder
			icon={ icon }
			label={ title }
			instructions={ instructions }
		>
			{ site.settingsUrl && (
				<Button
					__next40pxDefaultSize
					variant="primary"
					href={ site.settingsUrl }
					target="_blank"
				>
					{ __( 'Open settings', 'podgagement' ) }
				</Button>
			) }
		</Placeholder>
	);
}

/**
 * Wraps a block's edit component with what they all need.
 *
 * @param {string}   title   The block's name.
 * @param {Function} Edit    Edit component.
 * @param {string}   picture What the block looks like, for the list of blocks.
 */
export function withConnection( title, Edit, picture ) {
	return function ConnectedEdit( props ) {
		const blockProps = useBlockProps();
		if ( props.attributes.isExample ) {
			return (
				<div { ...blockProps }>
					<Picture name={ picture } />
				</div>
			);
		}
		if ( ! site.connected || ! site.podcasts.length ) {
			return (
				<div { ...blockProps }>
					<SetUp title={ title } />
				</div>
			);
		}
		return <Edit { ...props } />;
	};
}

/** The block as the server renders it, with clicks going to the block. */
export function ServerBlock( { name, attributes } ) {
	return (
		<Disabled>
			<ServerSideRender
				block={ name }
				attributes={ attributes }
				// The editor already puts colors and spacing on the block.
				skipBlockSupportAttributes
				LoadingResponsePlaceholder={ ( { children } ) =>
					children || <Spinner />
				}
			/>
		</Disabled>
	);
}

/** Turns parts of a displayed review on and off. */
export function ReviewParts( { attributes, setAttributes } ) {
	const parts = {
		showRating: __( 'Stars', 'podgagement' ),
		showTitle: __( 'Title', 'podgagement' ),
		showAuthor: __( 'Author', 'podgagement' ),
		showCountry: __( 'Country', 'podgagement' ),
		showPlatform: __( 'Platform', 'podgagement' ),
		showDate: __( 'Date', 'podgagement' ),
	};
	return (
		<PanelBody title={ __( 'Show', 'podgagement' ) }>
			{ Object.entries( parts ).map( ( [ key, label ] ) => (
				<ToggleControl
					__nextHasNoMarginBottom
					key={ key }
					label={ label }
					checked={ attributes[ key ] }
					onChange={ ( value ) =>
						setAttributes( { [ key ]: value } )
					}
				/>
			) ) }
		</PanelBody>
	);
}

/** The podcast choice in the block's settings, when there's a choice. */
export function PodcastPanel( { attributes, setAttributes, allowAll } ) {
	if ( site.podcasts.length < 2 ) {
		return null;
	}
	return (
		<InspectorControls>
			<PanelBody>
				<PodcastControl
					value={ attributes.podcastId }
					allowAll={ allowAll }
					onChange={ ( podcastId ) => setAttributes( { podcastId } ) }
				/>
			</PanelBody>
		</InspectorControls>
	);
}
