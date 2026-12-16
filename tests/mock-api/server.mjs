/**
 * A stand-in for the Podgagement app, for development and tests. It answers the
 * v3 routes this plugin uses in the shapes the app's OpenAPI spec describes
 * (npm run mock-api -- --check compares them with the live spec), acts as an
 * OAuth server (docs: podgagement-app/docs/oauth.md), and serves the
 * real widget scripts.
 *
 * Keys: pgk_readonly_development, pgk_readwrite_development.
 * OAUTH=off acts like an app without OAuth. TOKEN_TTL sets how many seconds
 * access tokens last (default 3600). For testing, POST /mock/expire-tokens and
 * POST /mock/revoke-grants. Clients and grants are saved in .state.json, so
 * restarting keeps sites connected.
 */
import { createHash, randomBytes, timingSafeEqual } from 'node:crypto';
import { createServer } from 'node:http';
import { readFileSync, writeFileSync } from 'node:fs';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const PORT = Number( process.env.PORT || 4010 );
const SELF = `http://localhost:${ PORT }`;
const LIVE = 'https://app.podgagement.com';
const APP_JS = path.resolve(
	path.dirname( fileURLToPath( import.meta.url ) ),
	'../../../podgagement-app/public/js'
);

const id = ( prefix, n ) => prefix + String( n ).padStart( 24 - prefix.length, '0' );
const POD_A = id( 'a', 1 );
const POD_B = id( 'b', 1 );
const POD_C = id( 'c', 1 );

const art = ( text, color ) =>
	'data:image/svg+xml,' +
	encodeURIComponent(
		`<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 96 96"><rect width="96" height="96" fill="${ color }"/><text x="48" y="60" font-size="36" font-family="sans-serif" font-weight="700" fill="white" text-anchor="middle">${ text }</text></svg>`
	);
const podcasts = [
	{ id: POD_A, title: 'Field Notes Radio', artistName: 'Sam Rivers', status: 'active', slug: 'field-notes', accountId: id( 'd', 1 ), role: 'owner', artworkUrl: `${ SELF }/art/FN/8a5a12`, engagementStats: { globalAverageRating: 4.83, rrTotal: 1502, ratings: 1284, reviews: 218, countries: 46, platforms: 4 } },
	{ id: POD_B, title: 'Second Act & Friends', artistName: 'Sam Rivers', status: 'active', slug: 'second-act', accountId: id( 'd', 1 ), role: 'owner', artworkUrl: `${ SELF }/art/SA/1f5f4a`, engagementStats: { globalAverageRating: 4.6, rrTotal: 98, ratings: 81, reviews: 17, countries: 9, platforms: 2 } },
	{ id: POD_C, title: 'Brand New Show', status: 'active', accountId: id( 'e', 1 ), role: 'observer' },
];

const texts = [
	[ 5, 'My favorite walk of the week', 'I save every episode for my Saturday walk. The hosts ask the questions I would ask, and they leave room for the answers.\n\nStart with the one about lighthouse keepers.', 'trailmix_anna', 'applepodcasts', 'us' ],
	[ 5, 'Finally, a show that respects my time', 'Twenty-five minutes, one idea, no filler.', 'Devon Park', 'podchaser', 'ca' ],
	[ 4, 'Great, but the audio was quiet early on', 'The first few episodes were hard to hear in the car. It has been excellent since then.', 'Priya N.', 'applepodcasts', 'gb' ],
	[ 5, 'Héroes de la radio', '¡Me encanta! “Field Notes” & its team deserve every award.', 'Lucía', 'applepodcasts', 'mx' ],
	[ 2, 'Too many ads', 'Good interviews, but three ad breaks in half an hour is a lot.', 'commuter_88', 'applepodcasts', 'us' ],
	// What someone could type into the public review form.
	[ 5, '<img src=x onerror="document.title=\'HACKED\'">Nice', 'Loved it <script>document.title="HACKED"</script> [gallery] a < b & c', '<b>Mallory</b>', 'lovethepodcast', 'au' ],
	[ 5, 'Recommended by my whole office', 'We have a lunch club for this show now. Six of us started, and we are up to nineteen. Every Friday we pick one episode, argue about it for an hour, and go back to our desks late. Nobody has complained yet, including our manager, who runs the club and brings the sandwiches, and who once made us listen to the same episode twice because we had not argued about it enough the first time around.', 'R. Okafor', 'podpage', undefined ],
];
const reviewsFor = ( podcast, prefix, count ) =>
	Array.from( { length: count }, ( _, n ) => {
		const [ rating, title, content, name, platform, countryCode ] = texts[ n % texts.length ];
		const reviewId = id( prefix, n + 1 );
		return {
			id: reviewId,
			platform,
			rating,
			title,
			content,
			author: { name },
			countryCode,
			date: new Date( Date.UTC( 2026, 11, 10 ) - n * 4.3 * 864e5 ).toISOString(),
			tags: n % 3 ? [] : [ 'star' ],
			shareUrl: `${ SELF }/reviews/${ reviewId }`,
		};
	} );
const reviews = {
	[ POD_A ]: [
		...reviewsFor( POD_A, 'f1', 45 ),
		{ id: id( 'f1', 99 ), platform: 'spotify', rating: 5, date: '2026-12-11T00:00:00.000Z', tags: [], shareUrl: `${ SELF }/reviews/${ id( 'f1', 99 ) }` },
	],
	[ POD_B ]: reviewsFor( POD_B, 'f2', 4 ),
	[ POD_C ]: [],
};

const classes = { reviews: 'pg-reviews-widget', socialProof: 'pg-social-proof', rankings: 'pg-rankings', feedback: 'pg-feedback', love: 'pg-love' };
const widget = ( n, podcastId, type, title, settings ) => {
	const widgetId = id( '9', n );
	const base = type === 'love' ? `${ SELF }/love` : `${ SELF }/feedback`;
	const link = settings?.mode === 'link';
	const url = [ 'love', 'feedback' ].includes( type ) ? `${ base }/${ podcastId }?pg-${ type }-widget=${ widgetId }` : '';
	return {
		id: widgetId,
		podcastId,
		type,
		title,
		...( type === 'reviews' ? { sourceType: 'smartReviewsList', filters: { ratings: [ 5 ] }, template: 'plain' } : { [ type ]: settings } ),
		embed: {
			widgetCode: link ? `<a href="${ url }">${ settings.label }</a>` : `<div class="${ classes[ type ] }" data-widget-id="${ widgetId }"></div>`,
			scriptCode: `<script src="${ SELF }/js/widgets.js"></script>`,
			url,
		},
	};
};
const socialProof = { showRating: true, showRatingsCount: true, showCountries: true, showBranding: true, cta: 'love' };
const widgets = [
	widget( 1, POD_A, 'socialProof', 'Home page trust bar', { template: 'bar', ...socialProof } ),
	widget( 2, POD_A, 'reviews', 'Five-star reviews' ),
	widget( 3, POD_A, 'love', 'Review form', { mode: 'inline', content: 'both', label: 'Rate and review' } ),
	widget( 4, POD_A, 'feedback', 'Floating feedback', { mode: 'floating', label: 'Talk to us', position: 'right' } ),
	widget( 5, POD_A, 'love', 'Text link', { mode: 'link', content: 'buttons', label: 'Rate "Field Notes" [today]' } ),
	widget( 6, POD_B, 'socialProof', 'Second Act badge', { template: 'badge', ...socialProof } ),
];

const errors = { unauthorized: 401, not_found: 404, invalid_input: 400, forbidden: 403 };
class Failure extends Error {
	constructor( code, message ) {
		super( message );
		this.code = code;
	}
}

// OAuth. Secrets and tokens are kept as SHA-256 hashes, as the app does.
const STATE_FILE = path.join( path.dirname( fileURLToPath( import.meta.url ) ), '.state.json' );
const TOKEN_TTL = Number( process.env.TOKEN_TTL || 3600 );
const hash = ( value ) => createHash( 'sha256' ).update( String( value ) ).digest( 'hex' );
const token = ( prefix ) => prefix + randomBytes( 24 ).toString( 'base64url' );
const oauth = ( () => {
	try {
		return JSON.parse( readFileSync( STATE_FILE, 'utf8' ) );
	} catch {
		return { clients: {}, grants: {}, tokens: {} };
	}
} )();
const save = () => writeFileSync( STATE_FILE, JSON.stringify( oauth, null, '\t' ) );
const codes = new Map();
const metadata = {
	issuer: SELF,
	authorization_endpoint: `${ SELF }/oauth/authorize`,
	token_endpoint: `${ SELF }/api/oauth/token`,
	registration_endpoint: `${ SELF }/api/oauth/register`,
	revocation_endpoint: `${ SELF }/api/oauth/revoke`,
	response_types_supported: [ 'code' ],
	grant_types_supported: [ 'authorization_code', 'refresh_token' ],
	code_challenge_methods_supported: [ 'S256' ],
	token_endpoint_auth_methods_supported: [ 'client_secret_basic' ],
	scopes_supported: [ 'read' ],
	authorization_response_iss_parameter_supported: true,
};

class OAuthError extends Error {
	constructor( error, description, status = 400 ) {
		super( description );
		this.error = error;
		this.status = status;
	}
}

function validRedirect( value ) {
	try {
		const url = new URL( value );
		const local = /^(localhost|127\.0\.0\.1)$|\.(local|test)$/.test( url.hostname );
		return ( url.protocol === 'https:' || ( url.protocol === 'http:' && local ) ) && url.pathname.endsWith( '/wp-admin/admin.php' ) && ! url.username && ! url.hash && ! /[\s\\]/.test( value ) && value.length <= 2000;
	} catch {
		return false;
	}
}

/** The client named by HTTP Basic authentication. */
function client( request ) {
	const [ scheme, encoded ] = ( request.headers.authorization || '' ).split( ' ' );
	if ( scheme !== 'Basic' || ! encoded ) {
		throw new OAuthError( 'invalid_client', 'Client authentication is required.', 401 );
	}
	const [ clientId, secret = '' ] = Buffer.from( encoded, 'base64' ).toString().split( ':' ).map( decodeURIComponent );
	const found = oauth.clients[ clientId ];
	if ( ! found || ! timingSafeEqual( Buffer.from( found.secretHash ), Buffer.from( hash( secret ) ) ) ) {
		throw new OAuthError( 'invalid_client', 'Unknown client or wrong secret.', 401 );
	}
	return { id: clientId, ...found };
}

function authorize( request, response ) {
	const key = ( request.headers.authorization || '' ).replace( /^Bearer /, '' );
	if ( [ 'pgk_readonly_development', 'pgk_readwrite_development' ].includes( key ) ) {
		return { key, scopes: key.includes( 'write' ) ? [ 'read', 'write' ] : [ 'read' ], podcastIds: null };
	}
	const access = oauth.tokens[ hash( key ) ];
	const grant = access && oauth.grants[ access.grant ];
	if ( grant && access.expires > Date.now() ) {
		grant.lastUsed = new Date().toISOString();
		return { key, scopes: [ 'read' ], podcastIds: grant.podcastIds };
	}
	response.setHeader( 'WWW-Authenticate', 'Bearer error="invalid_token"' );
	throw new Failure( 'unauthorized', key.startsWith( 'pgo_' ) ? 'This access token is invalid or expired.' : 'This API key is invalid or was revoked.' );
}

async function readBody( request ) {
	let body = '';
	for await ( const chunk of request ) {
		body += chunk;
	}
	return body;
}

async function oauthRoute( request, response, url, json ) {
	const fail = ( error ) => json( { error: error.error, error_description: error.message }, error.status );
	try {
		if ( url.pathname === '/api/oauth/register' && request.method === 'POST' ) {
			const meta = JSON.parse( ( await readBody( request ) ) || '{}' );
			const uris = Array.isArray( meta.redirect_uris ) ? meta.redirect_uris : [];
			if ( ! uris.length || ! uris.every( validRedirect ) ) {
				throw new OAuthError( 'invalid_redirect_uri', 'Redirect URIs must be WordPress admin addresses.' );
			}
			if ( ( meta.token_endpoint_auth_method || 'client_secret_basic' ) !== 'client_secret_basic' ) {
				throw new OAuthError( 'invalid_client_metadata', 'Only client_secret_basic is supported.' );
			}
			const clientId = token( 'pgc_' );
			const secret = token( 'pgs_' );
			const registered = { client_name: String( meta.client_name || '' ).slice( 0, 80 ), client_uri: meta.client_uri || '', redirect_uris: uris, grant_types: [ 'authorization_code', 'refresh_token' ], response_types: [ 'code' ], token_endpoint_auth_method: 'client_secret_basic', scope: 'read', software_id: meta.software_id, software_version: meta.software_version };
			oauth.clients[ clientId ] = { secretHash: hash( secret ), ...registered };
			save();
			return json( { client_id: clientId, client_secret: secret, client_id_issued_at: Math.floor( Date.now() / 1000 ), client_secret_expires_at: 0, ...registered }, 201 );
		}
		if ( url.pathname === '/api/oauth/token' && request.method === 'POST' ) {
			response.setHeader( 'Cache-Control', 'no-store' );
			const caller = client( request );
			const form = new URLSearchParams( await readBody( request ) );
			let grantId;
			if ( form.get( 'grant_type' ) === 'authorization_code' ) {
				const code = codes.get( hash( form.get( 'code' ) ) );
				codes.delete( hash( form.get( 'code' ) ) );
				const challenge = createHash( 'sha256' ).update( form.get( 'code_verifier' ) || '' ).digest( 'base64url' );
				if ( ! code || code.expires < Date.now() || code.clientId !== caller.id || code.redirectUri !== form.get( 'redirect_uri' ) || code.challenge !== challenge ) {
					throw new OAuthError( 'invalid_grant', 'The code is invalid, used, or expired.' );
				}
				const refresh = token( 'pgr_' );
				grantId = hash( refresh );
				oauth.grants[ grantId ] = { clientId: caller.id, podcastIds: code.podcastIds, created: new Date().toISOString() };
				return json( issue( grantId, refresh ) );
			}
			if ( form.get( 'grant_type' ) === 'refresh_token' ) {
				grantId = hash( form.get( 'refresh_token' ) );
				if ( oauth.grants[ grantId ]?.clientId !== caller.id ) {
					throw new OAuthError( 'invalid_grant', 'This refresh token is invalid or was revoked.' );
				}
				return json( issue( grantId ) );
			}
			throw new OAuthError( 'unsupported_grant_type', 'Use authorization_code or refresh_token.' );
		}
		if ( url.pathname === '/api/oauth/revoke' && request.method === 'POST' ) {
			const caller = client( request );
			const value = new URLSearchParams( await readBody( request ) ).get( 'token' );
			const grantId = oauth.grants[ hash( value ) ] ? hash( value ) : oauth.tokens[ hash( value ) ]?.grant;
			if ( grantId && oauth.grants[ grantId ]?.clientId === caller.id ) {
				revokeGrant( grantId );
			}
			return json( {} );
		}
	} catch ( error ) {
		if ( error instanceof OAuthError ) {
			return fail( error );
		}
		throw error;
	}
	return false;
}

function issue( grantId, refresh ) {
	const access = token( 'pgo_' );
	oauth.tokens[ hash( access ) ] = { grant: grantId, expires: Date.now() + TOKEN_TTL * 1000 };
	save();
	return { access_token: access, token_type: 'Bearer', expires_in: TOKEN_TTL, ...( refresh && { refresh_token: refresh } ), scope: 'read' };
}

function revokeGrant( grantId ) {
	delete oauth.grants[ grantId ];
	for ( const [ key, value ] of Object.entries( oauth.tokens ) ) {
		if ( value.grant === grantId ) {
			delete oauth.tokens[ key ];
		}
	}
	save();
}

function listReviews( podcastId, query ) {
	const list = ( name ) => query.get( name )?.split( ',' ).filter( Boolean );
	const limit = Number( query.get( 'limit' ) || 25 );
	const offset = Number( query.get( 'cursor' ) || 0 );
	const search = ( query.get( 'search' ) || '' ).toLowerCase();
	const found = reviews[ podcastId ].filter(
		( review ) =>
			( ! list( 'rating' ) || list( 'rating' ).includes( String( review.rating ) ) ) &&
			( ! list( 'platform' ) || list( 'platform' ).includes( review.platform ) ) &&
			( ! list( 'countryCode' ) || list( 'countryCode' ).includes( review.countryCode ) ) &&
			( ! list( 'tags' ) || list( 'tags' ).every( ( tag ) => review.tags.includes( tag ) ) ) &&
			( query.get( 'writtenOnly' ) !== 'true' || review.title || review.content ) &&
			( ! search || [ review.title, review.content, review.author?.name ].join( ' ' ).toLowerCase().includes( search ) )
	);
	found.sort( ( a, b ) => ( query.get( 'sortBy' ) === 'rating' ? b.rating - a.rating : 0 ) || b.date.localeCompare( a.date ) );
	const next = offset + limit;
	return { reviews: found.slice( offset, next ), page: { total: found.length, limit, nextCursor: next < found.length ? String( next ) : null } };
}

function landingPages( podcast ) {
	const slug = podcast.slug || podcast.id;
	const constellation = podcast.id === POD_A;
	const welcome = { videoUrl: '', message: '' };
	const ratings = { showRatings: true, showRatingsThreshold: 4 };
	return {
		love: { url: `${ SELF }/love/${ slug }`, suggestedMention: '', settings: { ...ratings, lovePageReviews: true, ...welcome } },
		follow: { url: `${ SELF }/follow/${ slug }`, suggestedMention: '', settings: { ...ratings, ...welcome, player: { enabled: false, source: 'latest' }, hosts: { enabled: false } }, playerEpisode: null, feedHosts: [] },
		feedback: { available: constellation, ...( constellation && { url: `${ SELF }/feedback/${ slug }` } ), settings: { voicemailMaxLength: 3, emailField: 'optional', ...welcome, thankYouMessage: '' } },
		sponsor: { available: constellation, ...( constellation && { url: `${ SELF }/sponsor/${ slug }` } ), enabled: constellation, visibility: 'public', opensForEveryone: constellation },
	};
}

/** The v3 API. Returns the response's data. */
export function v3( method, route, query, caller ) {
	if ( route === '/me' ) {
		return { user: { id: id( 'd', 1 ), email: 'sam@example.com', firstName: 'Sam', lastName: 'Rivers', timeZone: null }, apiKey: { scopes: caller.scopes }, accounts: [], defaultAccountId: id( 'd', 1 ) };
	}
	const allowed = podcasts.filter( ( podcast ) => ! caller.podcastIds || caller.podcastIds.includes( podcast.id ) );
	if ( route === '/podcasts' ) {
		return { podcasts: allowed };
	}
	const [ , podcastId, rest ] = /^\/podcasts\/([a-f\d]{24})(\/.*)$/.exec( route ) || [];
	const podcast = allowed.find( ( item ) => item.id === podcastId );
	if ( ! podcast ) {
		throw new Failure( 'not_found', 'Podcast not found.' );
	}
	if ( rest === '/widgets' ) {
		return { widgets: widgets.filter( ( item ) => item.podcastId === podcastId ) };
	}
	if ( rest === '/landing-pages' ) {
		return landingPages( podcast );
	}
	if ( rest === '/reviews' ) {
		return listReviews( podcastId, query );
	}
	const review = reviews[ podcastId ].find( ( item ) => rest === `/reviews/${ item.id }` );
	if ( ! review ) {
		throw new Failure( 'not_found', 'Review not found.' );
	}
	return review;
}

/** What the widget scripts load. */
function publicWidget( widgetId ) {
	const saved = widgets.find( ( item ) => item.id === widgetId );
	if ( ! saved ) {
		return null;
	}
	const podcast = podcasts.find( ( item ) => item.id === saved.podcastId );
	const url = `${ SELF }/${ saved.type }/${ podcast.slug }`;
	if ( saved.type === 'reviews' ) {
		// The real endpoint returns stored text as is. Leave out the hostile one.
		return { _id: widgetId, type: 'reviews', items: reviews[ podcast.id ].filter( ( item ) => item.rating === 5 && item.title && ! item.title.includes( '<' ) && item.platform !== 'podpage' ).slice( 0, 3 ) };
	}
	if ( saved.type === 'socialProof' ) {
		const { globalAverageRating: averageRating, ratings, countries } = podcast.engagementStats;
		return { _id: widgetId, type: saved.type, config: { template: saved.socialProof.template, color: '#172e43', podcast: { title: podcast.title, artwork: podcast.artworkUrl }, stats: { averageRating, ratings, countries }, cta: { kind: 'love', url: `${ SELF }/love/${ podcast.slug }` } } };
	}
	const config = { title: podcast.title, color: '#174b70', message: '', welcome: '', thankYou: 'Thank you!', emailField: 'optional', maxMinutes: 3, url, platforms: [ { slug: 'podchaser', name: 'Podchaser', url: 'https://www.podchaser.com' }, { slug: 'spotify', name: 'Spotify', url: 'https://open.spotify.com' } ], form: true, verificationUrl: 'about:blank' };
	return { _id: widgetId, type: saved.type, podcastId: podcast.id, [ saved.type ]: saved[ saved.type ], url: saved.embed.url, config };
}

async function script( name ) {
	try {
		return await readFile( path.join( APP_JS, name ) );
	} catch {
		const response = await fetch( `${ LIVE }/js/${ name }` );
		return Buffer.from( await response.arrayBuffer() );
	}
}

const escape = ( text ) => String( text ).replace( /[&<>"]/g, ( c ) => `&#${ c.charCodeAt( 0 ) };` );

async function handle( request, response ) {
	const url = new URL( request.url, SELF );
	const cors = { 'Access-Control-Allow-Origin': '*' };
	const json = ( body, status = 200 ) => {
		response.writeHead( status, { 'Content-Type': 'application/json', ...cors } );
		response.end( JSON.stringify( body ) );
	};
	const html = ( body ) => {
		response.writeHead( 200, { 'Content-Type': 'text/html; charset=utf-8' } );
		response.end( `<!doctype html><title>Mock Podgagement</title>${ body }` );
	};

	const widgetMatch = /^\/api\/v2\/widgets\/([a-f\d]{24})$/.exec( url.pathname );
	if ( widgetMatch ) {
		const result = publicWidget( widgetMatch[ 1 ] );
		return result ? json( { success: true, resultCount: 1, results: [ result ] } ) : json( { success: false }, 404 );
	}
	const reviewMatch = /^\/api\/v2\/reviews\/([a-f\d]{24})$/.exec( url.pathname );
	if ( reviewMatch ) {
		return json( { success: true, resultCount: 1, results: Object.values( reviews ).flat().filter( ( item ) => item.id === reviewMatch[ 1 ] ) } );
	}
	const pageMatch = /^\/api\/v2\/widgets\/(love|feedback)\/([a-f\d]{24})$/.exec( url.pathname );
	if ( pageMatch ) {
		// Popups ask by podcast, and get the settings without a widget around them.
		const saved = widgets.find( ( item ) => item.type === pageMatch[ 1 ] );
		return json( publicWidget( saved.id ).config );
	}

	if ( url.pathname.startsWith( '/js/' ) ) {
		const name = path.basename( url.pathname );
		const types = { '.css': 'text/css', '.json': 'application/json' };
		response.writeHead( 200, { 'Content-Type': types[ path.extname( name ) ] || 'text/javascript', ...cors } );
		return response.end( await script( name ) );
	}
	const artMatch = /^\/art\/(\w+)\/(\w+)$/.exec( url.pathname );
	if ( artMatch ) {
		response.writeHead( 200, { 'Content-Type': 'image/svg+xml' } );
		return response.end( decodeURIComponent( art( artMatch[ 1 ], '#' + artMatch[ 2 ] ).slice( 19 ) ) );
	}

	const oauthOff = process.env.OAUTH === 'off';
	if ( url.pathname === '/.well-known/oauth-authorization-server' && ! oauthOff ) {
		return json( metadata );
	}
	if ( url.pathname.startsWith( '/api/oauth/' ) && ! oauthOff ) {
		const answered = await oauthRoute( request, response, url, json );
		if ( answered !== false ) {
			return answered;
		}
	}
	if ( url.pathname === '/mock/expire-tokens' && request.method === 'POST' ) {
		Object.values( oauth.tokens ).forEach( ( value ) => ( value.expires = 0 ) );
		save();
		return json( { expired: true } );
	}
	if ( url.pathname === '/mock/revoke-grants' && request.method === 'POST' ) {
		Object.keys( oauth.grants ).forEach( revokeGrant );
		return json( { revoked: true } );
	}
	if ( url.pathname === '/oauth/authorize' && ! oauthOff ) {
		const query = Object.fromEntries( url.searchParams );
		const registered = oauth.clients[ query.client_id ];
		// Never redirect to an address the client didn't register.
		if ( ! registered || ! registered.redirect_uris.includes( query.redirect_uri ) ) {
			return html( '<h1>This connection request is invalid.</h1>' );
		}
		const back = new URL( query.redirect_uri );
		back.searchParams.set( 'state', query.state || '' );
		back.searchParams.set( 'iss', SELF );
		if ( query.response_type !== 'code' || query.code_challenge_method !== 'S256' || ! /^[\w-]{43}$/.test( query.code_challenge || '' ) || ! query.state ) {
			back.searchParams.set( 'error', 'invalid_request' );
		} else if ( query.decision === 'allow' ) {
			const code = randomBytes( 16 ).toString( 'hex' );
			const chosen = url.searchParams.getAll( 'podcast' );
			codes.set( hash( code ), { clientId: query.client_id, redirectUri: query.redirect_uri, challenge: query.code_challenge, podcastIds: query.scope_podcasts === 'all' ? null : chosen, expires: Date.now() + 600000 } );
			back.searchParams.set( 'code', code );
		} else if ( query.decision ) {
			back.searchParams.set( 'error', 'access_denied' );
		} else {
			const hidden = Object.entries( query ).map( ( [ name, value ] ) => `<input type="hidden" name="${ escape( name ) }" value="${ escape( value ) }">` ).join( '' );
			const choices = podcasts.map( ( { id: value, title } ) => `<p><label><input type="checkbox" name="podcast" value="${ value }" checked> ${ escape( title ) }</label></p>` ).join( '' );
			return html( `<h1>Connect ${ escape( back.host ) }?</h1><p>${ escape( registered.client_name ) }</p><form>${ hidden }<p><label><input type="radio" name="scope_podcasts" value="all" checked> All podcasts, including ones added later</label></p><p><label><input type="radio" name="scope_podcasts" value="chosen"> Only these:</label></p>${ choices }<button name="decision" value="allow">Connect</button> <button name="decision" value="deny">Cancel</button></form>` );
		}
		response.writeHead( 302, { Location: back.href } );
		return response.end();
	}

	const route = url.pathname.slice( '/api/v3'.length );
	try {
		const caller = authorize( request, response );
		return json( { data: v3( request.method, route, url.searchParams, caller ) } );
	} catch ( error ) {
		return json( { error: { code: error.code || 'internal_error', message: error.message } }, errors[ error.code ] || 500 );
	}
}

/** Compares this server's answers with the app's published spec. */
async function check() {
	const spec = await ( await fetch( `${ LIVE }/api/v3/openapi.json` ) ).json();
	const caller = { scopes: [ 'read' ], podcastIds: null };
	const problems = [];
	const compare = ( schema, value, at ) => {
		if ( ! schema ) {
			return;
		}
		if ( schema.anyOf ) {
			if ( value === null ? ! schema.anyOf.some( ( item ) => item.type === 'null' ) : false ) {
				problems.push( `${ at }: null isn't allowed` );
			}
			return;
		}
		const type = Array.isArray( value ) ? 'array' : typeof value;
		const expected = schema.type === 'integer' ? 'number' : schema.type;
		if ( expected && type !== expected ) {
			problems.push( `${ at }: ${ type } instead of ${ schema.type }` );
		} else if ( type === 'array' ) {
			value.forEach( ( item, index ) => compare( schema.items, item, `${ at }[${ index }]` ) );
		} else if ( type === 'object' && schema.properties ) {
			( schema.required || [] ).filter( ( key ) => value[ key ] === undefined ).forEach( ( key ) => problems.push( `${ at }.${ key }: missing` ) );
			Object.keys( value ).filter( ( key ) => value[ key ] !== undefined ).forEach( ( key ) => ( schema.properties[ key ] ? compare( schema.properties[ key ], value[ key ], `${ at }.${ key }` ) : problems.push( `${ at }.${ key }: not in the spec` ) ) );
		}
	};
	const routes = { '/me': '/me', '/podcasts': '/podcasts', '/podcasts/{podcastId}/widgets': `/podcasts/${ POD_A }/widgets`, '/podcasts/{podcastId}/landing-pages': `/podcasts/${ POD_A }/landing-pages`, '/podcasts/{podcastId}/reviews': `/podcasts/${ POD_A }/reviews`, '/podcasts/{podcastId}/reviews/{reviewId}': `/podcasts/${ POD_A }/reviews/${ id( 'f1', 1 ) }` };
	for ( const [ name, route ] of Object.entries( routes ) ) {
		const schema = spec.paths[ name ].get.responses[ 200 ].content[ 'application/json' ].schema.properties.data;
		compare( schema, JSON.parse( JSON.stringify( v3( 'GET', route, new URLSearchParams(), caller ) ) ), name );
	}
	process.stdout.write( problems.length ? problems.join( '\n' ) + '\n' : `All ${ Object.keys( routes ).length } routes match the live spec.\n` );
	process.exitCode = problems.length ? 1 : 0;
}

if ( process.argv.includes( '--check' ) ) {
	await check();
} else {
	createServer( ( request, response ) =>
		handle( request, response ).catch( ( error ) => {
			response.writeHead( 500 );
			response.end( String( error ) );
		} )
	).listen( PORT, () => process.stdout.write( `Mock Podgagement on ${ SELF }\n` ) );
}
