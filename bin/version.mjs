/**
 * Sets or checks the plugin's version in every place it's written.
 *
 *   npm run bump 1.2.0                     Set it, and add a changelog heading to fill in.
 *   node bin/version.mjs --check 1.2.0     Fail unless every place says 1.2.0 and
 *                                          readme.txt has changelog notes for it.
 *
 * The release workflow runs --check against the tag, so a release can't ship
 * with a version that doesn't match its tag.
 */
import { execFileSync } from 'node:child_process';
import { readFileSync, writeFileSync } from 'node:fs';
import path from 'node:path';

const root = path.dirname( import.meta.dirname );
const file = ( name ) => path.join( root, name );
const read = ( name ) => readFileSync( file( name ), 'utf8' );

const args = process.argv.slice( 2 );
const check = args.includes( '--check' );
const version = args.find( ( arg ) => ! arg.startsWith( '--' ) )?.replace( /^v/, '' );

// Three parts, as npm requires: anything else would fail after the other files
// were already changed.
if ( ! version || ! /^\d+\.\d+\.\d+$/.test( version ) ) {
	fail( `Give a version like 1.2.0${ version ? `, not "${ version }"` : '' }.` );
}

// Each place the version is written: how to find it, and the text around it.
const places = [
	{ name: 'Version in podgagement.php', file: 'podgagement.php', pattern: /^(\s*\*\s*Version:\s+)(\S+)/m },
	{ name: 'PODGAGEMENT_VERSION', file: 'podgagement.php', pattern: /(define\( 'PODGAGEMENT_VERSION', ')([^']+)/ },
	{ name: 'Stable tag in readme.txt', file: 'readme.txt', pattern: /^(Stable tag:\s+)(\S+)/m },
	{ name: 'package.json', file: 'package.json', pattern: /^(\s*"version":\s*")([^"]+)/m },
];

if ( check ) {
	const problems = [];
	for ( const place of places ) {
		const found = read( place.file ).match( place.pattern )?.[ 2 ];
		if ( found !== version ) {
			problems.push( `${ place.name } is ${ found ?? 'missing' }, not ${ version }.` );
		}
	}
	if ( ! changelog( read( 'readme.txt' ), version ) ) {
		problems.push( `readme.txt has no changelog notes under "= ${ version } =".` );
	}
	if ( problems.length ) {
		fail( problems.join( '\n' ) );
	}
	console.log( `Version ${ version } is ready to release.` );
} else {
	for ( const place of places.filter( ( p ) => p.file !== 'package.json' ) ) {
		const text = read( place.file );
		if ( ! place.pattern.test( text ) ) {
			fail( `Couldn't find ${ place.name }.` );
		}
		writeFileSync( file( place.file ), text.replace( place.pattern, `$1${ version }` ) );
	}
	// npm updates package-lock.json too.
	execFileSync( 'npm', [ 'version', version, '--no-git-tag-version', '--allow-same-version' ], { cwd: root, stdio: 'ignore' } );

	let readme = read( 'readme.txt' );
	if ( ! readme.includes( `= ${ version } =` ) ) {
		readme = readme.replace( /^== Changelog ==\n+/m, ( heading ) => `${ heading }= ${ version } =\n\n` );
		writeFileSync( file( 'readme.txt' ), readme );
	}
	console.log( `Set the version to ${ version }.` );
	if ( ! changelog( readme, version ) ) {
		console.log( `Now write what changed under "= ${ version } =" in readme.txt.` );
	}
}

/** The changelog lines for a version in readme.txt, or nothing if it has none. */
function changelog( readme, wanted ) {
	const section = readme.split( /^== Changelog ==$/m )[ 1 ] ?? '';
	const start = section.indexOf( `= ${ wanted } =` );
	if ( start === -1 ) {
		return '';
	}
	const rest = section.slice( start ).split( '\n' ).slice( 1 );
	const end = rest.findIndex( ( line ) => /^=/.test( line ) );
	return rest
		.slice( 0, end === -1 ? undefined : end )
		.filter( ( line ) => /^\*\s+\S/.test( line ) )
		.join( '\n' );
}

function fail( message ) {
	console.error( message );
	process.exit( 1 );
}
