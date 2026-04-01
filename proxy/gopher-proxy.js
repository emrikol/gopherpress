#!/usr/bin/env node
/**
 * GopherPress Local Proxy
 *
 * A zero-dependency Node.js TCP server that bridges legacy Gopher clients
 * to a GopherPress-powered WordPress site over HTTP.
 *
 * How it works:
 *   1. Listens on localhost:PORT (default 7070)
 *   2. When a Gopher client connects and sends a selector line,
 *      forwards the selector to the remote site's REST endpoint:
 *        GET {url}/wp-json/gopherpress/v1/serve?selector={selector}
 *   3. Pipes the response body back to the Gopher client
 *   4. Closes the connection
 *
 * Usage:
 *   node gopher-proxy.js --url=https://yoursite.com [--port=7070]
 *
 * Examples:
 *   node gopher-proxy.js --url=https://example.com
 *   node gopher-proxy.js --url=http://localhost:8080 --port=7071
 *
 * Then point your Gopher client at: gopher://localhost:7070
 */

'use strict';

const net = require('net');
const http = require('http');
const https = require('https');

// ── CLI argument parsing ──────────────────────────────────────────────────

/**
 * Parses --key=value and --key value style arguments from process.argv.
 *
 * @return {Object} Parsed key→value map.
 */
function parseArgs() {
	const args = process.argv.slice(2);
	const result = {};

	for (let i = 0; i < args.length; i++) {
		const arg = args[i];

		if (arg.startsWith('--')) {
			const eqPos = arg.indexOf('=');

			if (eqPos !== -1) {
				// --key=value
				result[arg.slice(2, eqPos)] = arg.slice(eqPos + 1);
			} else if (i + 1 < args.length && !args[i + 1].startsWith('--')) {
				// --key value
				result[arg.slice(2)] = args[++i];
			} else {
				// --flag (boolean)
				result[arg.slice(2)] = true;
			}
		}
	}

	return result;
}

const args = parseArgs();
const remoteUrl = (args.url || '').replace(/\/$/, '');
const localPort = parseInt(args.port || '7070', 10);

if (!remoteUrl) {
	process.stderr.write('Error: --url is required.\n');
	process.stderr.write(
		'Usage: node gopher-proxy.js --url=https://yoursite.com [--port=7070]\n'
	);
	process.exit(1);
}

if (isNaN(localPort) || localPort < 1 || localPort > 65535) {
	process.stderr.write('Error: --port must be 1–65535.\n');
	process.exit(1);
}

// ── HTTP fetch ───────────────────────────────────────────────────────────

/**
 * Fetches Gopher content from the remote REST endpoint.
 *
 * @param {string}   selector Gopher selector string (may be empty for root).
 * @param {Function} callback Called with (bodyString) on success or error.
 * @return {void}
 */
function fetchGopherContent(selector, callback) {
	const endpoint = remoteUrl + '/wp-json/gopherpress/v1/serve';
	const fullUrl = endpoint + '?selector=' + encodeURIComponent(selector);
	const parsed = new URL(fullUrl);
	const driver = parsed.protocol === 'https:' ? https : http;

	const options = {
		hostname: parsed.hostname,
		port: parsed.port || (parsed.protocol === 'https:' ? 443 : 80),
		path: parsed.pathname + parsed.search,
		method: 'GET',
		headers: {
			'User-Agent': 'GopherPress-Proxy/1.0',
			Accept: 'text/plain',
		},
	};

	const req = driver.request(options, function (res) {
		let body = '';

		res.setEncoding('utf8');

		res.on('data', function (chunk) {
			body += chunk;
		});

		res.on('end', function () {
			if (res.statusCode !== 200) {
				log(
					'upstream HTTP ' +
						res.statusCode +
						' for selector: ' +
						selector
				);
				callback(
					'3HTTP ' +
						res.statusCode +
						' from remote\terror\terror.host\t0\r\n.\r\n'
				);
				return;
			}
			callback(body);
		});
	});

	req.on('error', function (err) {
		log('upstream error: ' + err.message);
		const msg =
			'3Proxy error: ' + err.message + '\terror\terror.host\t0\r\n.\r\n';
		callback(msg);
	});

	req.setTimeout(10000, function () {
		log('upstream timeout for selector: ' + selector);
		req.destroy();
		callback(
			'3Proxy error: request timed out\terror\terror.host\t0\r\n.\r\n'
		);
	});

	req.end();
}

// ── Logging ──────────────────────────────────────────────────────────────

/**
 * Writes a timestamped log line to stdout.
 *
 * @param {string} msg Message to log.
 * @return {void}
 */
function log(msg) {
	const ts = new Date().toISOString().replace('T', ' ').slice(0, 19);
	process.stdout.write('[' + ts + '] ' + msg + '\n');
}

// Connection counter for request IDs.
let connCount = 0;

// ── Menu rewriting ───────────────────────────────────────────────────────

/**
 * Rewrites the host and port fields in Gopher menu lines so that all links
 * point back to the local proxy instead of the remote server. Without this,
 * Gopher clients follow links by connecting directly to the remote host,
 * bypassing the proxy entirely.
 *
 * Only link lines are rewritten (any type except 'i' info lines and the
 * single-dot terminator). Info lines use the conventional fake host
 * "(NULL)" / port 0 and do not need rewriting.
 *
 * @param {string} body Raw Gopher menu response from the upstream REST endpoint.
 * @return {string} Response with host/port fields replaced by localhost:localPort.
 */
function rewriteMenuHosts(body) {
	return body
		.split('\r\n')
		.map(function (line) {
			if (line === '.' || line === '') {
				return line;
			}
			const type = line[0];
			if (!type || type === 'i') {
				return line;
			}
			const parts = line.split('\t');
			if (parts.length >= 4) {
				parts[2] = 'localhost';
				parts[3] = String(localPort);
			}
			return parts.join('\t');
		})
		.join('\r\n');
}

// ── TCP server ───────────────────────────────────────────────────────────

const server = net.createServer(function (socket) {
	let buffer = '';
	const id = ++connCount;
	const remote = socket.remoteAddress + ':' + socket.remotePort;

	log('#' + id + ' connect  ' + remote);

	socket.setEncoding('utf8');
	socket.setTimeout(10000);

	socket.on('data', function (chunk) {
		buffer += chunk;

		// Gopher: client sends exactly one line terminated by \r\n or \n.
		if (buffer.includes('\n')) {
			const selector = buffer.split('\n')[0].replace(/\r$/, '').trim();
			buffer = '';

			const display = selector === '' ? '(root)' : selector;
			log('#' + id + ' selector "' + display + '"');

			const started = Date.now();

			fetchGopherContent(selector, function (body) {
				const ms = Date.now() - started;
				const rewritten = rewriteMenuHosts(body);
				const lines = rewritten.split('\n').length - 1;
				log('#' + id + ' response ' + lines + ' lines  ' + ms + 'ms');

				if (!socket.destroyed) {
					socket.write(rewritten, 'utf8', function () {
						socket.end();
					});
				}
			});
		}
	});

	socket.on('close', function () {
		log('#' + id + ' closed   ' + remote);
	});

	socket.on('timeout', function () {
		log('#' + id + ' timeout  ' + remote);
		socket.destroy();
	});

	// Silently ignore client disconnects and ECONNRESET.
	socket.on('error', function (err) {
		log('#' + id + ' error    ' + err.message);
	});
});

server.on('error', function (err) {
	if (err.code === 'EADDRINUSE') {
		process.stderr.write(
			'Error: Port ' +
				localPort +
				' is already in use.\n' +
				'Try: node gopher-proxy.js --url=' +
				remoteUrl +
				' --port=' +
				(localPort + 1) +
				'\n'
		);
	} else {
		process.stderr.write('Server error: ' + err.message + '\n');
	}
	process.exit(1);
});

server.listen(localPort, '127.0.0.1', function () {
	const banner = [
		'',
		'  ____             _               ____',
		' / ___| ___  _ __ | |__   ___ _ __  |  _ \\ _ __ _____  ___   _',
		"| |  _ / _ \\| '_ \\| '_ \\ / _ \\ '__| | |_) | '__/ _ \\ \\/ / | | |",
		'| |_| | (_) | |_) | | | |  __/ |    |  __/| | | (_) >  <| |_| |',
		' \\____/\\___/| .__/|_| |_|\\___|_|    |_|   |_|  \\___/_/\\_\\\\__, |',
		'            |_|                                             |___/',
		'',
		'  Upstream : ' + remoteUrl,
		'  Local    : gopher://localhost:' + localPort,
		'',
		'  Press Ctrl+C to stop.',
		'',
	].join('\n');

	process.stdout.write(banner);
	log('proxy listening on port ' + localPort);
	log('forwarding to ' + remoteUrl);
});

// ── Graceful shutdown ─────────────────────────────────────────────────────

process.on('SIGINT', function () {
	process.stdout.write('\nGopherPress proxy stopped.\n');
	server.close(function () {
		process.exit(0);
	});
});

process.on('SIGTERM', function () {
	server.close(function () {
		process.exit(0);
	});
});
