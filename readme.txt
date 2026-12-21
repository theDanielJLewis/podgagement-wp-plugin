=== Podgagement ===
Contributors: podgagement, djosephdesign
Tags: podcast, reviews, ratings, testimonials, feedback
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Show your podcast's ratings, reviews, rankings, and feedback forms from Podgagement anywhere on your WordPress site.

== Description ==

Connect your site to your [Podgagement](https://podgagement.com) account, then put your podcast's ratings, reviews, and rankings where your visitors will see them. The plugin adds Podgagement's widget code for you, so there is nothing to paste into your theme.

= What you can add =

* **Any widget you made in Podgagement:** reviews, social proof, rankings, and rating or feedback forms.
* **A list or grid of reviews**, filtered by rating, country, platform, or tag. WordPress renders these itself, so they match your theme and search engines can read them.
* **One review** that you choose.
* **Your average rating**, with the number of ratings and countries.
* **A button** to your Love, Follow, Feedback, or Sponsor page. Love and Feedback can open in a popup.

Add them with blocks, sidebar widgets, or shortcodes.

= Copy any review =

Find a review under Podgagement > Reviews and press Copy review. Paste it into a post, an email, or your show notes with its formatting. You can also copy it as a Quote block, plain text, Markdown, HTML, a shortcode, or a link.

= More than one podcast =

Connect as many podcasts as your account has. Each block, widget, and shortcode can show a different one, or all of them together.

= Automatic placement =

Put a widget on many pages at once, such as a floating feedback button across the site or a review form after every episode. Choose a post type, category, or tag, so each podcast on your site gets its own.

= What you need =

A Podgagement account with at least one podcast. Some pages and widgets depend on your Podgagement plan.

== Installation ==

1. Install and activate the plugin.
2. Go to Podgagement > Settings and press Connect to Podgagement. Sign in, choose which podcasts this site can show, and approve. You can paste a read-only API key from your Podgagement account instead.
3. Check which podcasts this site shows.
4. Add a Podgagement block to a page, or go to Podgagement > Widgets or Podgagement > Reviews.

== Frequently Asked Questions ==

= Which shortcodes are there? =

Shortcodes use your default podcast unless you add `podcast="ID"`. Widgets only need their own ID. Podgagement > Widgets and Podgagement > Reviews have buttons that copy complete shortcodes for you. Podgagement > Shortcodes explains every option and has examples, with a picture of each, ready to copy for any of your podcasts.

* `[podgagement_widget id="WIDGET_ID"]` shows a widget you made in Podgagement. For a text link, `label=""` changes its words.
* `[podgagement_reviews]` shows reviews. Options: `count="6"`, `min_rating="4"`, `sort="newest"` or `"highest"`, `layout="list"` or `"grid"`, `columns="3"`, `country="us"`, `platform="applepodcasts"`, `tag=""`, `max_words="60"`, `show="rating,title,author,country,platform,date"`. Use `podcast="all"` to combine your podcasts.
* `[podgagement_review id="REVIEW_ID"]` shows one review.
* `[podgagement_rating]` shows your average rating. Options: `stars="yes"`, `count="yes"`, `countries="no"`.
* `[podgagement_stat stat="ratings"]` shows only a number, to use in a sentence. Choose `average`, `ratings`, `reviews`, `countries`, or `platforms`.
* `[podgagement_button page="love"]` links to a page. Options: `page="love"`, `"follow"`, `"feedback"`, or `"sponsor"`; `label=""`; `popup="yes"`; `style="button"` or `"link"`.

= How soon do new reviews appear? =

Reviews and ratings refresh about once an hour. To see them now, press Refresh from Podgagement in the plugin's settings. Changes to widgets you made in Podgagement show right away.

= What happens if Podgagement is down? =

Your site keeps showing the last reviews and ratings it received, and visitors never wait for Podgagement to answer.

= Who can use it? =

Administrators connect the account and change settings. Anyone who can write posts can see and copy reviews and add widgets for the podcasts you turned on.

= What can this site do in my Podgagement account? =

It can only read: the ratings, reviews, widgets, and pages of the podcasts you approved, and your name, email address, plan, and teams (the plugin shows only your name). It can't change anything, and it can't see your listeners' messages or sponsor inquiries. Your Podgagement account lists every connected site, and you can revoke one there at any time. Disconnecting in WordPress revokes it too.

= Can I keep credentials out of the database? =

Yes. Add `define( 'PODGAGEMENT_API_KEY', 'pgk_…' );` to wp-config.php with a read-only API key. Otherwise, the plugin encrypts what it saves using your site's security keys.

= Will it add stars to my Google results? =

No. Google doesn't show review stars for ratings a site collects about itself, so the plugin doesn't add that markup.

== Screenshots ==

1. Your average rating, a grid of reviews, and a button to rate the show, in your theme's style.
2. The Podcast reviews block in the editor. Choose how many reviews, which ones, and how they look.
3. Find any review and copy it into a post, an email, or your show notes.
4. Every widget you made in Podgagement, ready to add with a block, a sidebar widget, or a shortcode.
5. Examples of every shortcode, with a picture of each, ready to copy.
6. Connect your Podgagement account and choose which podcasts this site shows.
7. Automatic placement puts a widget on many pages at once.

== External services ==

This plugin connects to Podgagement, the service that holds your podcast's ratings, reviews, and widgets. It can't work without it. Nothing is sent to Podgagement until you press Connect, paste an API key, or add something from Podgagement to a page.

Podgagement uses these addresses:

* app.podgagement.com: your account, the API, the widget script, and some public pages
* lovethepodcast.com: your Love pages, where listeners rate and review
* followthepodcast.com: your Follow pages
* podcastfeedback.com: your Feedback pages

When each one is used:

* **Connecting:** when you press Connect, your server asks app.podgagement.com how to connect. The first time, it also registers your site there, sending its name, its address, the address of its settings screen, and the plugin's version. Your browser then goes to app.podgagement.com to sign in and approve. If you paste an API key instead, your server sends it there to check it. When you disconnect or delete the plugin, your server tells Podgagement to revoke access you approved this way.
* **Getting your reviews:** your server sends its access token or API key to app.podgagement.com when it gets your podcasts, reviews, and widgets: when you use the plugin's screens, and about once an hour while your site shows them. Access tokens last an hour, and your server gets new ones from Podgagement as needed.
* **Widgets:** your visitors' browsers load Podgagement's widget script from app.podgagement.com once you connect, or on a page where you embed a Podgagement address. Podgagement receives their IP address and browser details, as any website does. You can limit the script to pages with a Podgagement widget under Podgagement > Settings.
* **Links and popups:** a button or link you add can go to your Love, Follow, Feedback, or Sponsor page. Love and Feedback can open in a popup on your site, which loads them from Podgagement when a visitor presses the link.
* **Forms:** if a visitor sends a review, message, or voicemail, Podgagement receives what they enter. Its forms use Cloudflare Turnstile to block spam.

Podgagement: [Terms of Service](https://podgagement.com/terms-of-service/), [Privacy Policy](https://podgagement.com/privacy-policy/).
Cloudflare Turnstile: [Terms](https://www.cloudflare.com/website-terms/), [Privacy Policy](https://www.cloudflare.com/privacypolicy/).

**Podcast artwork:** the plugin's settings show each podcast's artwork, which the administrator's browser loads from wherever that podcast's host keeps it, such as Buzzsprout, Captivate, or Libsyn. That host receives the administrator's IP address and browser details. Visitors to your site don't load it from this plugin.

== Source code ==

The plugin includes its source. `build/editor.js` and `build/admin.js` are made from the files in `src` with [@wordpress/scripts](https://www.npmjs.com/package/@wordpress/scripts). Nothing else is compiled or minified. To build them yourself, install a current version of Node.js (24.15 or later works), then run these in the plugin's folder:

1. `npm install`
2. `npm run build`

== Changelog ==

= 1.0.1 =
* Added images and screenshots for WordPress plugin repo.

= 1.0.0 =
* First release.
