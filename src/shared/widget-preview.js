import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { site } from './data';

/**
 * Reports the preview's height, so the frame can fit it. Runs inside the frame.
 */
const reportHeight = `
	new ResizeObserver( function () {
		parent.postMessage( { podgagementHeight: document.documentElement.offsetHeight }, '*' );
	} ).observe( document.documentElement );
`;

/**
 * Runs Podgagement's script on a saved widget, so the preview is what visitors
 * get. The frame is sandboxed without same-origin access: whatever the script or
 * a review contains, it can't reach the WordPress login of the person editing.
 *
 * @param {Object} props
 * @param {Object} props.widget type, mode, and embed (its placement HTML).
 */
export function WidgetPreview( { widget } ) {
	const frame = useRef();
	const [ height, setHeight ] = useState( 0 );
	const [ slow, setSlow ] = useState( false );

	useEffect( () => {
		// In the block editor the frame sits inside the canvas's own window.
		const view = frame.current?.ownerDocument.defaultView;
		if ( ! view ) {
			return;
		}
		const onMessage = ( event ) => {
			if (
				event.source === frame.current?.contentWindow &&
				event.data?.podgagementHeight >= 0
			) {
				setHeight( Math.min( event.data.podgagementHeight, 4000 ) );
			}
		};
		view.addEventListener( 'message', onMessage );
		const timer = setTimeout( () => setSlow( true ), 6000 );
		return () => {
			view.removeEventListener( 'message', onMessage );
			clearTimeout( timer );
		};
	}, [ widget.embed ] );

	if ( widget.mode === 'floating' ) {
		return (
			<p className="podgagement-preview-note">
				{ sprintf(
					/* translators: %s: the button's text. */
					__(
						'“%s” shows as a floating button in the corner of the page.',
						'podgagement'
					),
					widget.label
				) }
			</p>
		);
	}

	const html = `<!doctype html><html><head><meta charset="utf-8"><style>html{height:auto}body{margin:0;padding:12px;font-family:system-ui,sans-serif;line-height:1.5;color:#1e1e1e;background:#fff}</style></head><body>${ widget.embed }<script>${ reportHeight }</script><script async src="${ site.scriptUrl }"></script></body></html>`;
	return (
		<div className="podgagement-preview">
			<iframe
				ref={ frame }
				title={ __( 'Widget preview', 'podgagement' ) }
				sandbox="allow-scripts"
				srcDoc={ html }
				style={ { height: Math.max( height, 24 ) } }
				tabIndex="-1"
			/>
			{ height <= 25 && (
				<p className="podgagement-preview-note">
					{ slow
						? __(
								'Nothing to show for this widget yet. Check it in Podgagement.',
								'podgagement'
							)
						: __( 'Loading preview…', 'podgagement' ) }
				</p>
			) }
		</div>
	);
}
