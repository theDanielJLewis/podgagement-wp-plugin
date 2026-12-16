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
