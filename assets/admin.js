/**
 * GopherPress admin JavaScript.
 *
 * Handles status polling, Start/Stop/Restart controls, uptime counter,
 * log tail auto-refresh, gopher hole animation, and copy buttons.
 *
 * @package
 */

/* global gopherpress */

(function ($) {
	'use strict';

	// -------------------------------------------------------------------------
	// State
	// -------------------------------------------------------------------------

	/** Uptime in seconds, incremented locally between AJAX polls. */
	let uptimeSeconds = 0;

	/** Whether the server was running on the last status check. */
	let wasRunning = false;

	/** Gopher hole animation frame index. */
	let gopherFrame = 0;

	/** Gopher hole animation timer handle. */
	let gopherTimer = null;

	// -------------------------------------------------------------------------
	// ASCII art frames for the gopher hole animation
	// -------------------------------------------------------------------------

	const gopherFrames = [
		'  ______  \n /      \\ \n|        |\n \\______/ ',
		'  ______  \n /      \\ \n|  .  .  |\n \\______/ ',
		'  ______  \n /  ##  \\ \n| (o)(o) |\n \\  --  / \n  \\____/  ',
		'  ______  \n /  ##  \\ \n| (^)(^) |\n \\  vv  / \n  \\____/  \n  * POP * ',
	];

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	/**
	 * Formats a number of seconds as "Xh Ym Zs".
	 *
	 * @param {number} s Seconds.
	 * @return {string} Formatted uptime string.
	 */
	function formatUptime(s) {
		const h = Math.floor(s / 3600);
		const m = Math.floor((s % 3600) / 60);
		const sec = s % 60;
		const parts = [];
		if (h) {
			parts.push(h + 'h');
		}
		if (m || h) {
			parts.push(m + 'm');
		}
		parts.push(sec + 's');
		return 'Uptime: ' + parts.join(' ');
	}

	/**
	 * Posts an AJAX action and returns a jQuery Deferred.
	 *
	 * @param {string} action  WordPress AJAX action name.
	 * @param {Object} [extra] Extra POST data.
	 * @return {jQuery.jqXHR} jQuery XHR deferred object.
	 */
	function ajaxAction(action, extra) {
		return $.post(
			gopherpress.ajax_url,
			$.extend({ action, nonce: gopherpress.nonce }, extra || {})
		);
	}

	// -------------------------------------------------------------------------
	// Status polling
	// -------------------------------------------------------------------------

	/**
	 * Updates the UI from a status response object.
	 *
	 * @param {Object} status Status data returned by gopherpress_status AJAX.
	 * @return {void}
	 */
	function applyStatus(status) {
		const running = !!status.running;

		// Dot + text.
		$('#gp-status-dot')
			.toggleClass('running', running)
			.toggleClass('stopped', !running);
		$('#gp-status-text').text(
			running ? gopherpress.strings.online : gopherpress.strings.offline
		);

		// PID + uptime.
		$('#gp-pid').text(running ? 'PID: ' + status.pid : '');
		uptimeSeconds = running ? status.uptime || 0 : 0;
		$('#gp-uptime').text(running ? formatUptime(uptimeSeconds) : '');

		// Buttons.
		$('#gp-btn-start').prop('disabled', running);
		$('#gp-btn-stop').prop('disabled', !running);
		$('#gp-btn-restart').prop('disabled', !running);

		// Gopher URL.
		if (running && status.url) {
			$('#gp-url').text(status.url).attr('href', status.url);
			if (!$('#gp-url').is(':visible')) {
				$('.gp-url-row').show();
			}
		}

		// Log tail.
		if (status.log_tail) {
			const $log = $('#gp-log');
			$log.text(status.log_tail);
			$log.scrollTop($log[0].scrollHeight);
		}

		// Auto-restart detection: server was running but now stopped.
		if (wasRunning && !running) {
			appendLog(gopherpress.strings.auto_restart);
			$('#gp-btn-start').trigger('click');
		}

		wasRunning = running;
	}

	/**
	 * Fetches current daemon status and updates the UI.
	 *
	 * @return {void}
	 */
	function pollStatus() {
		ajaxAction('gopherpress_status').done(function (response) {
			applyStatus(response);
		});
	}

	/**
	 * Appends a line to the log viewer.
	 *
	 * @param {string} line Text to append.
	 * @return {void}
	 */
	function appendLog(line) {
		const $log = $('#gp-log');
		$log.text($log.text() + '\n' + line);
		$log.scrollTop($log[0].scrollHeight);
	}

	// -------------------------------------------------------------------------
	// Gopher hole animation
	// -------------------------------------------------------------------------

	/**
	 * Plays the gopher-emerges-from-hole ASCII animation.
	 *
	 * @return {void}
	 */
	function playGopherAnimation() {
		const $hole = $('#gp-gopher-hole');
		const $pre = $('#gp-gopher-frames');

		gopherFrame = 0;
		$hole.addClass('visible');
		$pre.text(gopherFrames[0]);

		gopherTimer = setInterval(function () {
			gopherFrame++;
			if (gopherFrame < gopherFrames.length) {
				$pre.text(gopherFrames[gopherFrame]);
			} else {
				clearInterval(gopherTimer);
				setTimeout(function () {
					$hole.removeClass('visible');
				}, 1200);
			}
		}, 280);
	}

	// -------------------------------------------------------------------------
	// Button handlers
	// -------------------------------------------------------------------------

	$('#gp-btn-start').on('click', function () {
		const $btn = $(this);
		$btn.prop('disabled', true).text(gopherpress.strings.starting);

		ajaxAction('gopherpress_start')
			.done(function (response) {
				$btn.text('START');
				if (response.success) {
					playGopherAnimation();
				} else {
					appendLog(
						'ERROR: ' + (response.message || 'Failed to start.')
					);
				}
				pollStatus();
			})
			.fail(function () {
				$btn.text('START').prop('disabled', false);
				appendLog('ERROR: AJAX request failed.');
			});
	});

	$('#gp-btn-stop').on('click', function () {
		const $btn = $(this);
		$btn.prop('disabled', true).text(gopherpress.strings.stopping);

		ajaxAction('gopherpress_stop')
			.done(function () {
				$btn.text('STOP');
				pollStatus();
			})
			.fail(function () {
				$btn.text('STOP').prop('disabled', false);
			});
	});

	$('#gp-btn-restart').on('click', function () {
		const $btn = $(this);
		$btn.prop('disabled', true).text(gopherpress.strings.restarting);

		ajaxAction('gopherpress_restart')
			.done(function (response) {
				$btn.text('RESTART');
				if (response.success) {
					playGopherAnimation();
				}
				pollStatus();
			})
			.fail(function () {
				$btn.text('RESTART').prop('disabled', false);
			});
	});

	$('#gp-btn-save-port').on('click', function () {
		const $btn = $(this);
		const port = parseInt($('#gp-port-input').val(), 10);

		$btn.prop('disabled', true).text(gopherpress.strings.saving);

		ajaxAction('gopherpress_save_port', { port })
			.done(function (response) {
				if (response.success) {
					$btn.text(gopherpress.strings.saved);
					setTimeout(function () {
						$btn.text('SAVE').prop('disabled', false);
					}, 1500);
				} else {
					appendLog('ERROR: ' + response.message);
					$btn.text('SAVE').prop('disabled', false);
				}
			})
			.fail(function () {
				$btn.text('SAVE').prop('disabled', false);
			});
	});

	$('#gp-btn-save-wrap').on('click', function () {
		const $btn = $(this);
		const width = parseInt($('#gp-wrap-input').val(), 10);

		$btn.prop('disabled', true).text(gopherpress.strings.saving);

		ajaxAction('gopherpress_save_wrap_width', { width })
			.done(function (response) {
				if (response.success) {
					$btn.text(gopherpress.strings.saved);
					setTimeout(function () {
						$btn.text('SAVE').prop('disabled', false);
					}, 1500);
				} else {
					appendLog('ERROR: ' + response.message);
					$btn.text('SAVE').prop('disabled', false);
				}
			})
			.fail(function () {
				$btn.text('SAVE').prop('disabled', false);
			});
	});

	// -------------------------------------------------------------------------
	// Copy button
	// -------------------------------------------------------------------------

	$('.gp-btn-copy').on('click', function () {
		const $btn = $(this);
		const targetId = $btn.data('copy');
		const text = $('#' + targetId).text();

		if (navigator.clipboard) {
			navigator.clipboard.writeText(text).then(function () {
				$btn.text('COPIED!');
				setTimeout(function () {
					$btn.text('COPY');
				}, 1500);
			});
		}
	});

	// -------------------------------------------------------------------------
	// Toggle (Show/Hide) button
	// -------------------------------------------------------------------------

	$('.gp-btn-toggle').on('click', function () {
		const $btn = $(this);
		const targetId = $btn.data('target');
		const $target = $('#' + targetId);
		const hidden = $target.prop('hidden');

		$target.prop('hidden', !hidden);
		$btn.text(hidden ? 'HIDE' : 'SHOW');
	});

	// -------------------------------------------------------------------------
	// Uptime counter (ticks locally between polls)
	// -------------------------------------------------------------------------

	setInterval(function () {
		if (uptimeSeconds > 0) {
			uptimeSeconds++;
			$('#gp-uptime').text(formatUptime(uptimeSeconds));
		}
	}, 1000);

	// -------------------------------------------------------------------------
	// Status poll every 5 seconds + immediate initial poll
	// -------------------------------------------------------------------------

	setInterval(pollStatus, 5000);
	pollStatus();
})(jQuery);
