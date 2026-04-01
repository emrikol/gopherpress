=== GopherPress ===
Contributors: gopherpress
Tags: gopher, protocol, retro, ascii, rfc1436
Requires at least: 5.9
Tested up to: 6.9
Requires PHP: 8.0
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Serve your WordPress site over the Gopher protocol (RFC 1436). Because the web peaked in 1991.

== Description ==

GopherPress brings your WordPress site to the Gopher protocol — the pre-web distributed document system defined in RFC 1436 (March 1993). Your posts, pages, and categories become a proper Gopher hole, browsable with any Gopher client past or present.

**How it works**

GopherPress runs a lightweight PHP-based Gopher TCP daemon directly from WordPress. When a Gopher client connects, the daemon dispatches the selector to the same content layer that powers the HTTP endpoint, formats the response as Gopher wire-format text, and sends it back.

**Three ways to browse**

1. **Native Gopher daemon** — Start the daemon from the admin panel and point any Gopher client at `gopher://yoursite.com:7070/`. Requires `exec()` or `proc_open()` to be available on the server.

2. **HTTP REST endpoint** — Gopher content is always available at `/wp-json/gopherpress/v1/serve?selector=` regardless of whether the daemon is running. Works on managed hosts where process execution is disabled, and is what the local proxy uses under the hood.

3. **Local Node.js proxy** — Download `gopher-proxy.js` from the admin panel and run it locally. It bridges legacy Gopher clients to your site over HTTP, so you can use vintage software without opening a public TCP port.

**Admin panel**

The retro terminal-aesthetic admin page gives you:

* Start / Stop / Restart controls for the daemon
* Live status indicator (PID, uptime)
* Configurable port (default: 7070)
* Live-tailing log viewer
* HTTP endpoint URL with a one-click copy button
* Local proxy download and setup instructions
* A Gopher content preview for managed hosts where the daemon cannot run
* Rotating fun facts about the Gopher protocol

**Works on managed hosting**

On hosts where `exec()` and `proc_open()` are disabled (WordPress.com, WP Engine, etc.), the daemon simply cannot start — but your Gopher content is still fully accessible via the REST endpoint and the local proxy.

== Installation ==

1. Upload the `gopherpress` folder to the `/wp-content/plugins/` directory, or install the plugin through the WordPress plugin screen.
2. Activate the plugin through the **Plugins** screen in WordPress.
3. Navigate to the **GopherPress** menu item in the WordPress admin sidebar.
4. Set your desired port (default: 7070) and click **START** to launch the Gopher daemon.
5. Point a Gopher client at `gopher://yoursite.com:7070/`.

**Note:** Starting the daemon requires that `exec()` or `proc_open()` is available on your host. If neither is available, your content is still accessible via the REST endpoint and the local proxy.

== Frequently Asked Questions ==

= What is Gopher? =

Gopher is a distributed document retrieval protocol created at the University of Minnesota in 1991, defined in RFC 1436. It predates the World Wide Web and organizes content as hierarchical menus of text documents and binary files. Hundreds of Gopher servers still operate today, maintained by enthusiasts.

= What port does GopherPress use? =

The default port is 7070. You can change this in the admin panel. The well-known Gopher port is 70, but ports below 1024 typically require root privileges; 7070 works without them.

= Do I need to open a firewall port? =

Yes — if you want external Gopher clients to reach the daemon directly, you'll need to allow inbound TCP traffic on whichever port you configure. If that isn't possible, the local proxy or the REST endpoint will work instead.

= Does this work on managed WordPress hosting? =

Partially. The live Gopher daemon requires `exec()` or `proc_open()`, which many managed hosts disable. In that case, a notice is shown in the admin panel and the daemon controls are hidden. Your Gopher content is still fully available through the REST endpoint (`/wp-json/gopherpress/v1/serve`), and you can use the downloadable local Node.js proxy to browse it with a Gopher client.

= What Gopher clients can I use? =

Any RFC 1436-compliant Gopher client will work with the native daemon. Popular options include Lynx (`lynx gopher://yoursite.com:7070/`), Bombadillo, and various vintage clients. For the local proxy, point your client at `gopher://localhost:7070/`.

= Is the REST endpoint public? =

Yes. The Gopher protocol is an unauthenticated public protocol, so the REST endpoint mirrors that — it requires no authentication and serves the same content that the Gopher daemon would.

= Will this slow down my WordPress site? =

No. The Gopher daemon is a separate process that runs independently of PHP-FPM and Apache/nginx. The REST endpoint follows normal WordPress request handling and only responds to explicit requests to `/wp-json/gopherpress/v1/serve`.

== Changelog ==

= 1.0.0 =
* Initial release.
* Native PHP Gopher TCP daemon with Start / Stop / Restart controls.
* HTTP REST endpoint for managed hosting and proxy use.
* Downloadable Node.js local proxy (`gopher-proxy.js`).
* Retro terminal admin UI with live log viewer and rotating Gopher fun facts.
* Configurable port (default: 7070, range: 1024–65535).
* Graceful fallback with content preview when `exec()` / `proc_open()` are unavailable.

== Upgrade Notice ==

= 1.0.0 =
Initial release — no upgrade steps required.
