import {
	Button,
	DropdownMenu,
	MenuGroup,
	MenuItem,
} from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { speak } from '@wordpress/a11y';
import { __ } from '@wordpress/i18n';

/**
 * The copy event works on sites without HTTPS, and keeps the block markers that
 * the clipboard API removes from HTML.
 *
 * @param {string} text Plain text.
 * @param {string} html The same thing as HTML, if it has formatting.
 * @return {boolean} Whether the browser allowed it.
 */
function copyWithEvent( text, html ) {
	const onCopy = ( event ) => {
		event.preventDefault();
		event.clipboardData.setData( 'text/plain', text );
		if ( html ) {
			event.clipboardData.setData( 'text/html', html );
		}
	};
	// Some browsers only copy when something is selected.
	const field = document.createElement( 'textarea' );
	field.value = text;
	field.style.cssText = 'position:fixed;opacity:0';
	const focused = field.ownerDocument.activeElement;
	document.body.append( field );
	field.select();
	document.addEventListener( 'copy', onCopy );
	const copied = document.execCommand( 'copy' );
	document.removeEventListener( 'copy', onCopy );
	field.remove();
	focused?.focus();
	return copied;
}

/**
 * Copies text, with formatting for apps that accept it.
 *
 * @param {string} text Plain text.
 * @param {string} html The same thing as HTML, if it has formatting.
 */
export async function copy( text, html ) {
	if ( copyWithEvent( text, html ) ) {
		return;
	}
	const items = {
		'text/plain': new Blob( [ text ], { type: 'text/plain' } ),
	};
	if ( html ) {
		items[ 'text/html' ] = new Blob( [ html ], { type: 'text/html' } );
	}
	await window.navigator.clipboard.write( [
		new window.ClipboardItem( items ),
	] );
}

/** Copies, then says so for a moment. */
function useCopy() {
	const [ status, setStatus ] = useState( '' );
	const timer = useRef();
	useEffect( () => () => clearTimeout( timer.current ), [] );
	const run = async ( text, html ) => {
		let message = __( 'Copied!', 'podgagement' );
		try {
			await copy( text, html );
		} catch {
			message = __( 'Couldn’t copy', 'podgagement' );
		}
		speak( message );
		setStatus( message );
		clearTimeout( timer.current );
		timer.current = setTimeout( () => setStatus( '' ), 2000 );
	};
	return [ status, run ];
}

export function CopyButton( { text, html, children, ...props } ) {
	const [ status, run ] = useCopy();
	return (
		<Button
			variant="secondary"
			size="compact"
			{ ...props }
			onClick={ () => run( text, html ) }
		>
			{ status || children }
		</Button>
	);
}

const ways = [
	[
		{
			format: 'block',
			label: __( 'Quote block', 'podgagement' ),
			info: __( 'Paste into the block editor', 'podgagement' ),
		},
		{
			format: 'shortcode',
			label: __( 'Shortcode', 'podgagement' ),
			info: __(
				'For the classic editor and page builders',
				'podgagement'
			),
		},
		{
			format: 'embed',
			label: __( 'Embed code', 'podgagement' ),
			info: __( 'Podgagement’s widget for this review', 'podgagement' ),
		},
	],
	[
		{ format: 'line', label: __( 'One line of text', 'podgagement' ) },
		{ format: 'text', label: __( 'Plain text', 'podgagement' ) },
		{ format: 'markdown', label: __( 'Markdown', 'podgagement' ) },
		{ format: 'html', label: __( 'HTML code', 'podgagement' ) },
		{ format: 'url', label: __( 'Link to the review', 'podgagement' ) },
	],
];

/**
 * A Copy button for the usual case, and a menu for the rest.
 *
 * @param {Object} props
 * @param {Object} props.review From the plugin's REST routes.
 */
export function CopyReview( { review } ) {
	const [ status, run ] = useCopy();
	const { formats } = review;
	return (
		<div className="podgagement-copy">
			<CopyButton
				variant="primary"
				text={ formats.text }
				html={ formats.block }
			>
				{ __( 'Copy review', 'podgagement' ) }
			</CopyButton>
			<DropdownMenu
				icon={ null }
				text={ status || __( 'Copy as…', 'podgagement' ) }
				label={ __( 'More ways to copy this review', 'podgagement' ) }
				toggleProps={ {
					variant: 'secondary',
					size: 'compact',
					showTooltip: false,
				} }
			>
				{ ( { onClose } ) =>
					ways.map( ( group, index ) => (
						<MenuGroup key={ index }>
							{ group
								.filter( ( { format } ) => formats[ format ] )
								.map( ( { format, label, info } ) => (
									<MenuItem
										key={ format }
										info={ info }
										onClick={ () => {
											run( formats[ format ] );
											onClose();
										} }
									>
										{ label }
									</MenuItem>
								) ) }
						</MenuGroup>
					) )
				}
			</DropdownMenu>
		</div>
	);
}
