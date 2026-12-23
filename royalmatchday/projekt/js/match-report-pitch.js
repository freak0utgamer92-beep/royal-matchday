(function ($) {
	'use strict';

	$(document).on('click', '.match-pitch-node__stats', function (e) {
		e.preventDefault();
		var id = $(this).data('player-id');
		if (!id) {
			return;
		}
		var $src = $('#playerstatistics' + id);
		var html = $src.length ? $src.html() : '';
		var $modal = $('#matchPitchPlayerModal');
		if (!$modal.length) {
			return;
		}
		$modal.find('.match-pitch-modal-body').html(html);
		$modal.modal('show');
	});

	function switchMatchPitchTeam(team) {
		var $root = $('#matchPitchCenter');
		if (!$root.length) {
			return;
		}
		$root.find('.match-pitch-team-tab').each(function () {
			var $tab = $(this);
			var active = $tab.data('team') === team;
			$tab.toggleClass('is-active', active);
			$tab.attr('aria-selected', active ? 'true' : 'false');
		});
		$root.find('.match-pitch-panel').each(function () {
			var $panel = $(this);
			var active = $panel.data('team') === team;
			$panel.toggleClass('is-active', active);
			if (active) {
				$panel.removeAttr('hidden');
			} else {
				$panel.attr('hidden', 'hidden');
			}
		});
		$root.find('.match-pitch-formation-badge').each(function () {
			var $badge = $(this);
			var active = $badge.data('team') === team;
			$badge.toggleClass('is-active', active);
			if (active) {
				$badge.removeAttr('hidden');
			} else {
				$badge.attr('hidden', 'hidden');
			}
		});
	}

	function alignMatchPitchStages() {
		var $stages = $('#matchPitchCenter .match-pitch-stage');
		if (!$stages.length) {
			return;
		}
		$stages.css('min-height', '');
		if (window.innerWidth <= 767) {
			return;
		}
		var tallest = 0;
		$stages.each(function () {
			tallest = Math.max(tallest, $(this).outerHeight());
		});
		if (tallest) {
			$stages.css('min-height', tallest + 'px');
		}
	}

	$(document).on('click', '.match-pitch-team-tab', function (e) {
		e.preventDefault();
		var team = $(this).data('team');
		if (team) {
			switchMatchPitchTeam(team);
		}
	});

	$(function () {
		alignMatchPitchStages();
		if ($('#matchPitchCenter .match-pitch-team-tab.is-active').length) {
			return;
		}
		var $first = $('#matchPitchCenter .match-pitch-team-tab').first();
		if ($first.length) {
			switchMatchPitchTeam($first.data('team') || 'home');
		}
	});

	$(window).on('resize.matchPitchAlign', alignMatchPitchStages);
}(window.jQuery));
