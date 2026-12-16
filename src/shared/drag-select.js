import { useEffect, useRef, useState } from '@wordpress/element';

/** How close to the window's edge a drag scrolls the page, in pixels. */
const EDGE = 56;

/** The selection after turning a run of items on or off. */
function withRange( selected, range, on ) {
	return on
		? [
				...selected,
				...range.filter( ( id ) => ! selected.includes( id ) ),
			]
		: selected.filter( ( id ) => ! range.includes( id ) );
}

/**
 * Lets someone drag across a list of checkboxes to change several at once.
 * Every row the drag covers gets what the first row would get from a click;
 * dragging back leaves rows as they were. Escape cancels. Touch still scrolls.
 *
 * @param {Object}   options
 * @param {string[]} options.ids      The rows' IDs, in order.
 * @param {string[]} options.selected Selected IDs.
 * @param {boolean}  options.disabled Whether dragging is off.
 * @param {Function} options.onChange Gets the new selection once, on release.
 * @return {Object} `selected` to show, and `listProps` for the rows' parent.
 */
export function useDragSelect( { ids, selected, disabled, onChange } ) {
	const [ preview, setPreview ] = useState( null );
	const change = useRef( onChange );
	const stop = useRef();
	const justDragged = useRef( false );

	useEffect( () => {
		change.current = onChange;
	} );
	useEffect( () => () => stop.current?.(), [] );

	const onPointerDown = ( event ) => {
		justDragged.current = false;
		if ( disabled || event.pointerType === 'touch' || event.button !== 0 ) {
			return;
		}
		const rows = [ ...event.currentTarget.children ];
		const from = rows.findIndex( ( row ) => row.contains( event.target ) );
		if ( from < 0 ) {
			return;
		}
		const on = ! selected.includes( ids[ from ] );
		let y = event.clientY;
		let to = from;
		let next = null;
		let frame;

		const update = () => {
			// Only height matters, so the pointer may drift to the side.
			const below = rows.findIndex(
				( row ) => row.getBoundingClientRect().bottom >= y
			);
			const row = below < 0 ? rows.length - 1 : below;
			if ( row === to ) {
				return;
			}
			to = row;
			next = withRange(
				selected,
				ids.slice( Math.min( from, to ), Math.max( from, to ) + 1 ),
				on
			);
			setPreview( next );
		};
		const scroll = () => {
			if ( y < EDGE ) {
				window.scrollBy( 0, ( y - EDGE ) / 4 );
			} else if ( y > window.innerHeight - EDGE ) {
				window.scrollBy( 0, ( y - window.innerHeight + EDGE ) / 4 );
			}
			update();
			frame = window.requestAnimationFrame( scroll );
		};
		const move = ( { clientY } ) => {
			y = clientY;
			update();
			if ( next && ! frame ) {
				frame = window.requestAnimationFrame( scroll );
			}
		};
		const finish = () => {
			stop.current();
			if ( next ) {
				justDragged.current = true;
				change.current( next );
			}
		};
		const cancel = () => {
			stop.current();
			justDragged.current = !! next;
		};
		const key = ( { key: name } ) => name === 'Escape' && cancel();

		stop.current?.();
		stop.current = () => {
			window.cancelAnimationFrame( frame );
			window.removeEventListener( 'pointermove', move );
			window.removeEventListener( 'pointerup', finish );
			window.removeEventListener( 'pointercancel', cancel );
			window.removeEventListener( 'keydown', key );
			setPreview( null );
		};
		window.addEventListener( 'pointermove', move );
		window.addEventListener( 'pointerup', finish );
		window.addEventListener( 'pointercancel', cancel );
		window.addEventListener( 'keydown', key );
	};

	return {
		selected: preview || selected,
		listProps: {
			onPointerDown,
			// A drag that ends where it began also clicks that checkbox, which
			// would undo it. Keyboard "clicks" have no pointer, so let them by.
			onClickCapture: ( event ) => {
				if ( justDragged.current && event.detail > 0 ) {
					event.preventDefault();
					event.stopPropagation();
				}
				justDragged.current = false;
			},
		},
	};
}
