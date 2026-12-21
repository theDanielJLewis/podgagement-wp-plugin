# Podgagement for WordPress

Connects a WordPress site to a Podgagement account. [`readme.txt`](readme.txt) describes the features, shortcodes, and settings.

## Develop

You need Node 24.15+, Composer, and Docker.

```sh
npm install && composer install
npm run build          # or `npm start` to rebuild on change
npm run mock-api       # in another terminal
npm run env start      # http://localhost:8897, admin / password
```

The development site uses the mock API in `tests/mock-api`, never a real account. It's also a small OAuth server, so the Connect button works. To paste a key instead, use `pgk_readonly_development`. To test token refresh and revocation, `curl -X POST localhost:4010/mock/expire-tokens` or `/mock/revoke-grants`. `OAUTH=off npm run mock-api` acts like an app without OAuth.

To use a local copy of the app instead, run `npx wp-env run cli wp config set PODGAGEMENT_APP_URL http://localhost:3000 --type=constant`. To go back to the mock, run `npx wp-env run cli wp config delete PODGAGEMENT_APP_URL`. Disconnect the plugin before switching.

To use a real API, set `PODGAGEMENT_APP_URL` in `tests/mu-plugins/podgagement-dev.php`.

| Command | What it does |
| --- | --- |
| `npm run test:php` | PHP tests (needs `npm run env start`) |
| `npm run lint:js`, `npm run lint:php` | Check code style |
| `node tests/mock-api/server.mjs --check` | Compare the mock with Podgagement's live API description |
| `npm run zip` | Build `dist/podgagement.zip` to install or submit |
| `npm run check:zip` | Build the zip, then run every Plugin Check test on it. Do this before submitting |

## Release

Publishing a GitHub release deploys it to WordPress.org ([`release.yml`](.github/workflows/release.yml)). The workflow builds the zip from the tag, runs Plugin Check on it, commits it to SVN `trunk`, copies `trunk` to `tags/<version>`, and attaches the zip to the release. Pre-releases aren't deployed.

1. On a branch, run `npm run bump 1.2.0`. It sets the version in `podgagement.php` (both places), `readme.txt`'s Stable tag, and `package.json`, and adds a `= 1.2.0 =` heading to the changelog.
2. Write the changelog under that heading, update `Tested up to` if needed, and merge the PR.
3. Publish a release on `master` with the tag `v1.2.0`: `gh release create v1.2.0 --target master --generate-notes`, or use GitHub's Releases page.

The workflow stops before deploying if the tag doesn't match every version in the code, if `readme.txt` has no changelog notes for it, or if Plugin Check finds an error. To retry a failed deploy, or to test one without committing (dry run), run the workflow from the Actions tab with the tag.

To change only `readme.txt` or the WordPress.org images between releases, merge the change, then run **Update WordPress.org readme and assets** from the Actions tab ([`wordpress-org-readme.yml`](.github/workflows/wordpress-org-readme.yml)). It won't run while `master` holds an unreleased version.

**WordPress.org images** go in `.wordpress-org/` (not `assets/`, which ships in the plugin): `banner-772x250.png`, `banner-1544x500.png`, `icon-128x128.png`, `icon-256x256.png` (or `icon.svg`), and `screenshot-1.png` and so on, captioned in order by a `== Screenshots ==` section in `readme.txt`. See [How your plugin assets work](https://developer.wordpress.org/plugins/wordpress-org/plugin-assets/).

**Setup, once.** Both workflows use the `wordpress.org` environment (Settings > Environments). Give it two secrets: `SVN_USERNAME`, a WordPress.org username with commit access to the plugin (case matters), and `SVN_PASSWORD`, the SVN password generated at [Account & Security](https://profiles.wordpress.org/me/profile/edit/group/3/?screen=svn-password), not the account password. Add required reviewers to the environment if a person should approve each deploy.

## How it works

- **Two kinds of output.** Widgets made in Podgagement are empty elements that Podgagement's script fills in. Reviews, ratings, and buttons are HTML that WordPress renders from the API.
- **Caching** (`class-repository.php`). Visitors get saved copies. Old copies refresh in the background with WP-Cron, and stay if Podgagement can't be reached.
- **Review text is untrusted.** Anyone can write a review. Print it only through `Reviews::escape()`, which also stops shortcodes from running.
- **Connecting** (`class-oauth.php`, `class-connect.php`). Standard OAuth 2.1, as described in podgagement-app's `docs/oauth.md`:
  - The plugin reads `/.well-known/oauth-authorization-server`, registers the site as a confidential client (RFC 7591) the first time, and sends the person to approve with PKCE.
  - It checks `state` and `iss`, then trades the code for an hour-long access token and a refresh token, which don't rotate.
  - It refreshes before expiry, or once after a 401, and revokes on disconnect.
  - Nothing contacts Podgagement before someone presses Connect or pastes a key, which WordPress.org requires. If the metadata can't be loaded then, the settings screen asks for a key instead.
- **Secrets** (API key, client secret, tokens) are encrypted with a key derived from the site's salts (`Options::encrypt()`).
