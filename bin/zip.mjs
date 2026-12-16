/** Packs what WordPress needs into dist/podgagement.zip. */
import { execFileSync } from 'node:child_process';
import { cpSync, mkdirSync, readFileSync, rmSync } from 'node:fs';
import path from 'node:path';

const root = path.dirname( import.meta.dirname );
const dist = path.join( root, 'dist' );
const folder = path.join( dist, 'podgagement' );

const read = ( file ) => readFileSync( path.join( root, file ), 'utf8' );
const versions = {
	'Version in podgagement.php': read( 'podgagement.php' ).match( /Version:\s+(\S+)/ )[ 1 ],
	PODGAGEMENT_VERSION: read( 'podgagement.php' ).match( /PODGAGEMENT_VERSION', '([^']+)/ )[ 1 ],
	'Stable tag in readme.txt': read( 'readme.txt' ).match( /Stable tag: (\S+)/ )[ 1 ],
	'package.json': JSON.parse( read( 'package.json' ) ).version,
};
if ( new Set( Object.values( versions ) ).size > 1 ) {
	throw new Error( `Versions don't match: ${ JSON.stringify( versions ) }` );
}

rmSync( dist, { recursive: true, force: true } );
mkdirSync( folder, { recursive: true } );
// "files" in package.json lists what ships. WordPress.org asks for the source of
// built files, so src goes too.
for ( const name of JSON.parse( read( 'package.json' ) ).files ) {
	cpSync( path.join( root, name ), path.join( folder, name ), { recursive: true, filter: ( file ) => ! file.endsWith( '.DS_Store' ) } );
}
execFileSync( 'zip', [ '-qr', 'podgagement.zip', 'podgagement' ], { cwd: dist } );
rmSync( folder, { recursive: true } );
console.log( 'dist/podgagement.zip' );
