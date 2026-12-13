/**
 * Builds the Pro screens when the Pro overlay has any. A free clone has no
 * pro/ folder, so this is a no-op there.
 */
import { existsSync } from 'node:fs';
import { spawnSync } from 'node:child_process';
import { createRequire } from 'node:module';

if (
	! existsSync( 'pro/webpack.config.js' ) ||
	! existsSync( 'pro/admin-src/screens' )
) {
	process.exit( 0 );
}
const require = createRequire( import.meta.url );
const wpScriptsBin = require.resolve( '@wordpress/scripts/bin/wp-scripts.js' );
const run = spawnSync(
	process.execPath,
	[ wpScriptsBin, 'build', '--config', 'pro/webpack.config.js' ],
	{ stdio: 'inherit' }
);
process.exit( run.status ?? 1 );
