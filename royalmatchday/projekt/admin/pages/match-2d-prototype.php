<?php

if (!$admin['r_admin'] && !$admin['r_demo']) {
	throw new Exception(getMessage('error_access_denied'));
}

?>
<div class="kfm-wrap" style="max-width: 1440px; margin: 0 auto; padding: 12px 0;">
	<div class="kfm-2d-prototype-container">
		<!-- Match Center Header -->
		<header class="kfm-match-header">
			<div class="kfm-team-block kfm-team-home">
				<div class="kfm-team-crest kfm-crest-bayern">FCB</div>
				<div class="kfm-team-info">
					<h2>FC Bayern München</h2>
					<span class="kfm-team-role">Heimmannschaft · 4-3-3</span>
				</div>
			</div>

			<div class="kfm-score-board">
				<div class="kfm-score-display">
					<span class="kfm-score-num" id="homeScore">0</span>
					<span class="kfm-score-divider">:</span>
					<span class="kfm-score-num" id="guestScore">0</span>
				</div>
				<div class="kfm-match-meta">
					<span class="kfm-live-badge"><span class="kfm-pulse-dot"></span> LIVE</span>
					<span class="kfm-clock" id="matchClock">00:00</span>
					<span class="kfm-competition">1. Bundesliga · TouchLines 2D Engine</span>
				</div>
			</div>

			<div class="kfm-team-block kfm-team-guest">
				<div class="kfm-team-info" style="text-align:right">
					<h2>Borussia Dortmund</h2>
					<span class="kfm-team-role">Gastmannschaft · 4-3-3</span>
				</div>
				<div class="kfm-team-crest kfm-crest-bvb">BVB</div>
			</div>
		</header>

		<!-- Control Bar -->
		<div class="kfm-control-bar">
			<div class="kfm-view-modes">
				<button type="button" class="kfm-btn is-active" id="btnView2D" onclick="setMatchView('2d')">
					<i class="fa-solid fa-futbol"></i> 2D-Spielfeld
				</button>
				<button type="button" class="kfm-btn" id="btnViewTicker" onclick="setMatchView('ticker')">
					<i class="fa-solid fa-bars-staggered"></i> Reiner Liveticker
				</button>
				<button type="button" class="kfm-btn" id="btnViewBoth" onclick="setMatchView('both')">
					<i class="fa-solid fa-table-columns"></i> Geteilte Ansicht
				</button>
			</div>

			<div class="kfm-momentum-wrapper">
				<span class="kfm-momentum-label">MOMENTUM</span>
				<div class="kfm-momentum-track">
					<div class="kfm-momentum-home" id="momentumHomeBar" style="width: 50%;"></div>
					<div class="kfm-momentum-away" id="momentumAwayBar" style="width: 50%;"></div>
				</div>
			</div>

			<div class="kfm-actions">
				<button type="button" class="kfm-btn" onclick="restartLiveMatch()">
					<i class="fa-solid fa-rotate-left"></i> Anstoß / Neustart
				</button>
				<button type="button" class="kfm-btn kfm-btn-gold" onclick="toggleFullscreenPitch()">
					<i class="fa-solid fa-expand"></i> Vollbild
				</button>
			</div>
		</div>

		<!-- Main Layout -->
		<div class="kfm-match-layout" id="matchLayout">
			<div class="kfm-pitch-wrapper" id="pitchWrapper">
				<canvas id="matchPitchCanvas" width="1050" height="680"></canvas>
				<div class="kfm-pitch-overlay-bottom">
					<div class="kfm-ball-owner">
						<i class="fa-solid fa-circle-dot"></i> Ballbesitz: <strong id="ballOwnerName">FC Bayern München</strong>
					</div>
					<div class="kfm-pitch-legend">
						<span><span class="kfm-dot kfm-dot-fcb"></span> Bayern München (Rot)</span>
						<span><span class="kfm-dot kfm-dot-bvb"></span> Bor. Dortmund (Gelb)</span>
					</div>
				</div>
			</div>

			<div class="kfm-side-panel-wrapper" id="sidePanelWrapper">
				<div class="kfm-panel">
					<div class="kfm-panel-header">
						<i class="fa-solid fa-chart-simple"></i> Match-Statistiken (Live)
					</div>
					<div class="kfm-panel-body">
						<div class="kfm-stat-row">
							<span>Ballbesitz</span>
							<span class="kfm-stat-val" id="statPossession">50% - 50%</span>
						</div>
						<div class="kfm-stat-row">
							<span>Torschüsse</span>
							<span class="kfm-stat-val" id="statShots">0 - 0</span>
						</div>
						<div class="kfm-stat-row">
							<span>Gespielte Pässe</span>
							<span class="kfm-stat-val" id="statPasses">0 - 0</span>
						</div>
						<div class="kfm-stat-row">
							<span>Gewonnene Tacklings</span>
							<span class="kfm-stat-val" id="statDuels">0 - 0</span>
						</div>
					</div>
				</div>

				<div class="kfm-panel">
					<div class="kfm-panel-header">
						<i class="fa-solid fa-comment-dots"></i> Live-Spielbericht
					</div>
					<div class="kfm-panel-body" style="padding: 10px;">
						<ul class="kfm-ticker-list" id="tickerFeed"></ul>
					</div>
				</div>
			</div>
		</div>
	</div>
</div>

<style>
.kfm-2d-prototype-container {
	background: #0b1325;
	color: #e2e8f0;
	padding: 20px;
	border-radius: 12px;
	box-shadow: 0 12px 36px rgba(0,0,0,0.6);
}
.kfm-match-header {
	display: flex;
	justify-content: space-between;
	align-items: center;
	background: linear-gradient(135deg, #0f1c38 0%, #172a54 100%);
	padding: 16px 24px;
	border-radius: 10px;
	border: 1px solid rgba(212, 175, 55, 0.3);
	box-shadow: 0 4px 16px rgba(0,0,0,0.35);
	margin-bottom: 16px;
	flex-wrap: wrap;
	gap: 16px;
}
.kfm-team-block {
	display: flex;
	align-items: center;
	gap: 14px;
	flex: 1;
	min-width: 200px;
}
.kfm-team-home { justify-content: flex-start; }
.kfm-team-guest { justify-content: flex-end; }
.kfm-team-crest {
	width: 54px;
	height: 54px;
	border-radius: 50%;
	display: flex;
	align-items: center;
	justify-content: center;
	font-weight: 900;
	font-size: 16px;
	letter-spacing: 1px;
	box-shadow: 0 4px 12px rgba(0,0,0,0.4);
}
.kfm-crest-bayern {
	background: radial-gradient(circle, #dc2626 0%, #991b1b 100%);
	color: #ffffff;
	border: 2px solid #ffffff;
}
.kfm-crest-bvb {
	background: radial-gradient(circle, #facc15 0%, #ca8a04 100%);
	color: #111827;
	border: 2px solid #111827;
}
.kfm-team-info h2 {
	margin: 0;
	font-size: 19px;
	font-weight: 800;
	letter-spacing: 0.5px;
}
.kfm-team-role {
	font-size: 12px;
	color: #94a3b8;
	text-transform: uppercase;
	letter-spacing: 1px;
}
.kfm-score-board {
	display: flex;
	flex-direction: column;
	align-items: center;
	justify-content: center;
	min-width: 220px;
}
.kfm-score-display {
	display: flex;
	align-items: center;
	gap: 12px;
}
.kfm-score-num {
	font-size: 42px;
	font-weight: 900;
	color: #ffffff;
	font-family: monospace;
	text-shadow: 0 0 16px rgba(255,255,255,0.4);
}
.kfm-score-divider {
	font-size: 32px;
	font-weight: 300;
	color: #64748b;
}
.kfm-match-meta {
	display: flex;
	align-items: center;
	gap: 8px;
	margin-top: 4px;
}
.kfm-live-badge {
	background: #dc2626;
	color: #ffffff;
	font-size: 10px;
	font-weight: 800;
	padding: 2px 7px;
	border-radius: 4px;
	letter-spacing: 0.8px;
	display: inline-flex;
	align-items: center;
	gap: 4px;
}
.kfm-pulse-dot {
	width: 6px;
	height: 6px;
	background: #ffffff;
	border-radius: 50%;
	animation: kfmPulse 1.2s infinite;
}
@keyframes kfmPulse {
	0%, 100% { opacity: 1; transform: scale(1); }
	50% { opacity: 0.4; transform: scale(0.7); }
}
.kfm-clock {
	font-weight: 800;
	color: #facc15;
	font-size: 14px;
	font-family: monospace;
}
.kfm-competition {
	font-size: 11px;
	color: #94a3b8;
}

/* Control Bar */
.kfm-control-bar {
	display: flex;
	justify-content: space-between;
	align-items: center;
	background: #111e3b;
	padding: 10px 18px;
	border-radius: 8px;
	margin-bottom: 16px;
	border: 1px solid rgba(255,255,255,0.08);
	flex-wrap: wrap;
	gap: 12px;
}
.kfm-view-modes, .kfm-actions {
	display: flex;
	gap: 8px;
	align-items: center;
}
.kfm-btn {
	background: #1e293b;
	color: #cbd5e1;
	border: 1px solid rgba(255,255,255,0.12);
	padding: 6px 14px;
	border-radius: 6px;
	cursor: pointer;
	font-size: 13px;
	font-weight: 600;
	display: inline-flex;
	align-items: center;
	gap: 6px;
	transition: all 0.2s;
}
.kfm-btn:hover {
	background: #334155;
	color: #ffffff;
	border-color: rgba(255,255,255,0.3);
}
.kfm-btn.is-active {
	background: #2563eb;
	color: #ffffff;
	border-color: #3b82f6;
	box-shadow: 0 0 10px rgba(37,99,235,0.4);
}
.kfm-btn-gold {
	background: linear-gradient(135deg, #d4af37 0%, #aa820a 100%);
	color: #0b1325;
	border: 1px solid #ffd700;
	font-weight: 700;
}
.kfm-btn-gold:hover {
	background: linear-gradient(135deg, #ffd700 0%, #d4af37 100%);
	box-shadow: 0 0 12px rgba(212,175,55,0.5);
	color: #0b1325;
}

/* Momentum Bar */
.kfm-momentum-wrapper {
	display: flex;
	align-items: center;
	gap: 10px;
	flex: 1;
	max-width: 380px;
	background: rgba(0,0,0,0.3);
	padding: 4px 12px;
	border-radius: 20px;
	border: 1px solid rgba(255,255,255,0.06);
}
.kfm-momentum-label {
	font-size: 10px;
	font-weight: 800;
	letter-spacing: 1px;
	color: #94a3b8;
}
.kfm-momentum-track {
	flex: 1;
	height: 8px;
	background: #1e293b;
	border-radius: 4px;
	overflow: hidden;
	display: flex;
}
.kfm-momentum-home {
	background: #ef4444;
	height: 100%;
	transition: width 0.3s ease;
}
.kfm-momentum-away {
	background: #facc15;
	height: 100%;
	transition: width 0.3s ease;
}

/* Pitch & Layout */
.kfm-match-layout {
	display: grid;
	grid-template-columns: 1fr 340px;
	gap: 16px;
	align-items: start;
}
@media (max-width: 1100px) {
	.kfm-match-layout {
		grid-template-columns: 1fr;
	}
}
.kfm-pitch-wrapper {
	position: relative;
	background: #06110a;
	border-radius: 8px;
	overflow: hidden;
	border: 1px solid rgba(255,255,255,0.1);
	box-shadow: 0 8px 24px rgba(0,0,0,0.6);
}
#matchPitchCanvas {
	display: block;
	width: 100%;
	height: auto;
	aspect-ratio: 1050 / 680;
	background: #143820;
}
.kfm-pitch-overlay-bottom {
	position: absolute;
	bottom: 10px;
	left: 12px;
	right: 12px;
	display: flex;
	justify-content: space-between;
	align-items: center;
	pointer-events: none;
	z-index: 10;
	flex-wrap: wrap;
	gap: 8px;
}
.kfm-ball-owner {
	background: rgba(11, 19, 37, 0.88);
	backdrop-filter: blur(6px);
	padding: 5px 12px;
	border-radius: 6px;
	font-size: 12px;
	color: #e2e8f0;
	border: 1px solid rgba(255,255,255,0.12);
}
.kfm-ball-owner i { color: #60a5fa; }
.kfm-pitch-legend {
	display: flex;
	gap: 12px;
	background: rgba(11, 19, 37, 0.88);
	padding: 4px 10px;
	border-radius: 6px;
	font-size: 11.5px;
	color: #cbd5e1;
	border: 1px solid rgba(255,255,255,0.12);
}
.kfm-dot {
	display: inline-block;
	width: 10px;
	height: 10px;
	border-radius: 50%;
	vertical-align: middle;
	margin-right: 4px;
}
.kfm-dot-fcb { background: #ef4444; border: 1px solid #ffffff; }
.kfm-dot-bvb { background: #facc15; border: 1px solid #111827; }

/* Panels & Ticker */
.kfm-panel {
	background: #101c36;
	border: 1px solid rgba(255,255,255,0.08);
	border-radius: 8px;
	overflow: hidden;
	margin-bottom: 16px;
}
.kfm-panel-header {
	background: #152445;
	padding: 10px 14px;
	font-weight: 700;
	font-size: 13px;
	color: #f1f5f9;
	border-bottom: 1px solid rgba(255,255,255,0.08);
	display: flex;
	align-items: center;
	gap: 8px;
}
.kfm-panel-header i { color: #d4af37; }
.kfm-panel-body {
	padding: 14px;
}
.kfm-ticker-list {
	list-style: none;
	padding: 0;
	margin: 0;
	max-height: 380px;
	overflow-y: auto;
	display: flex;
	flex-direction: column;
	gap: 8px;
}
.kfm-ticker-item {
	background: #14213d;
	border-radius: 6px;
	padding: 8px 10px;
	font-size: 12.5px;
	line-height: 1.4;
	border-left: 3px solid #64748b;
	display: flex;
	gap: 8px;
	align-items: flex-start;
	animation: kfmFadeIn 0.3s ease;
}
.kfm-ticker-item.is-goal {
	border-left-color: #eab308;
	background: rgba(234, 179, 8, 0.12);
	font-weight: 700;
	color: #fef08a;
}
.kfm-ticker-item.is-shot {
	border-left-color: #38bdf8;
	background: rgba(56, 189, 248, 0.08);
}
.kfm-ticker-item.is-duel {
	border-left-color: #10b981;
}
.kfm-tick-time {
	font-weight: 800;
	color: #facc15;
	min-width: 24px;
	font-size: 11px;
}
@keyframes kfmFadeIn {
	from { opacity: 0; transform: translateY(-4px); }
	to { opacity: 1; transform: translateY(0); }
}

/* Stats */
.kfm-stat-row {
	display: flex;
	justify-content: space-between;
	font-size: 12px;
	color: #94a3b8;
	margin-bottom: 6px;
}
.kfm-stat-val { font-weight: 700; color: #ffffff; }
</style>

<!-- TouchLines Engine Bundle (Inlined, pure JS, no CLI required) -->
<script>
"use strict";
(() => {
  // src/Data/roles.json
  var roles_default = {
    GK: {
      mainRole: "GK",
      position: { x: 50, y: 95 },
      dpWeights: { shooting: 0, passing: 0.15, defending: 0.3, technical: 0.25, physical: 0.3 },
      attrWeights: {
        passing: 0.6,
        vision: 0,
        finishing: 0,
        dribbling: 0,
        speed: 0,
        acceleration: 0,
        tackling: 0,
        pressing: 0,
        stamina: 0,
        heading: 0,
        strength: 0,
        reflex: 1,
        jump: 1
      },
      engine: {
        ballSupportScale: 0.1,
        yRange: 8,
        bounds: { minX: 2, maxX: 16 },
        carryBias: 0,
        offBallBias: 0,
        offBallCarryDeltas: { clearance: 0, progress: 0, angle: 0, crowd: 0, dropLaneBias: 0, widthBias: 0 },
        offBallIntentWeights: { offer_support: 0, hold_space: 0, make_run: 0 },
        defensiveIntentWeights: { hold_shape: 0, track_mark: 0, press_holder: 0, step_into_carry_lane: 0 }
      }
    },
    CB: {
      mainRole: "Defender",
      position: { x: 50, y: 78 },
      dpWeights: { shooting: 0, passing: 0.1, defending: 0.45, technical: 0.3, physical: 0.15 },
      attrWeights: {
        passing: 0.7,
        vision: 0.6,
        finishing: 0.2,
        dribbling: 0.3,
        speed: 0.7,
        acceleration: 0.7,
        tackling: 1,
        pressing: 0.8,
        stamina: 0.7,
        heading: 1,
        strength: 1,
        reflex: 0,
        jump: 0
      },
      engine: {
        ballSupportScale: 0.2,
        yRange: 14,
        bounds: { minX: 8, maxX: 50 },
        carryBias: 0.15,
        offBallBias: 0.1,
        offBallCarryDeltas: { clearance: 0.18, progress: -0.22, angle: -0.05, crowd: 0.12, dropLaneBias: 0, widthBias: 0 },
        offBallIntentWeights: { offer_support: 0.3, hold_space: 0.8, make_run: 0.05 },
        defensiveIntentWeights: { hold_shape: 0.7, track_mark: 0.5, press_holder: 0.5, step_into_carry_lane: 0.5 }
      }
    },
    LB: {
      mainRole: "Defender",
      position: { x: 15, y: 75 },
      dpWeights: { shooting: 0.05, passing: 0.2, defending: 0.3, technical: 0.2, physical: 0.25 },
      attrWeights: {
        passing: 0.8,
        vision: 0.6,
        finishing: 0.3,
        dribbling: 0.6,
        speed: 0.9,
        acceleration: 0.9,
        tackling: 0.8,
        pressing: 0.8,
        stamina: 0.9,
        heading: 0.5,
        strength: 0.6,
        reflex: 0,
        jump: 0
      },
      engine: {
        ballSupportScale: 0.1,
        yRange: 50,
        bounds: { minX: 5, maxX: 65 },
        carryBias: 0.4,
        offBallBias: 0.15,
        offBallCarryDeltas: { clearance: 0.15, progress: -0.2, angle: -0.05, crowd: 0.1, dropLaneBias: 0.05, widthBias: 0.15 },
        offBallIntentWeights: { offer_support: 0.45, hold_space: 0.55, make_run: 0.2 },
        defensiveIntentWeights: { hold_shape: 0.7, track_mark: 0.5, press_holder: 0.5, step_into_carry_lane: 0.5 }
      }
    },
    RB: {
      mainRole: "Defender",
      position: { x: 85, y: 75 },
      dpWeights: { shooting: 0.05, passing: 0.2, defending: 0.3, technical: 0.2, physical: 0.25 },
      attrWeights: {
        passing: 0.8,
        vision: 0.6,
        finishing: 0.3,
        dribbling: 0.6,
        speed: 0.9,
        acceleration: 0.9,
        tackling: 0.8,
        pressing: 0.8,
        stamina: 0.9,
        heading: 0.5,
        strength: 0.6,
        reflex: 0,
        jump: 0
      },
      engine: {
        ballSupportScale: 0.1,
        yRange: 28,
        bounds: { minX: 5, maxX: 65 },
        carryBias: 0.4,
        offBallBias: 0.15,
        offBallCarryDeltas: { clearance: 0.15, progress: -0.2, angle: -0.05, crowd: 0.1, dropLaneBias: 0.05, widthBias: 0.15 },
        offBallIntentWeights: { offer_support: 0.45, hold_space: 0.55, make_run: 0.2 },
        defensiveIntentWeights: { hold_shape: 0.7, track_mark: 0.5, press_holder: 0.5, step_into_carry_lane: 0.5 }
      }
    },
    LWB: {
      mainRole: "Defender",
      position: { x: 12, y: 62 },
      dpWeights: { shooting: 0.05, passing: 0.25, defending: 0.2, technical: 0.2, physical: 0.3 },
      attrWeights: {
        passing: 0.8,
        vision: 0.7,
        finishing: 0.4,
        dribbling: 0.8,
        speed: 1,
        acceleration: 1,
        tackling: 0.7,
        pressing: 0.8,
        stamina: 1,
        heading: 0.4,
        strength: 0.5,
        reflex: 0,
        jump: 0
      },
      engine: {
        ballSupportScale: 0.2,
        yRange: 32,
        bounds: { minX: 5, maxX: 90 },
        carryBias: 0.6,
        offBallBias: 0.25,
        offBallCarryDeltas: { clearance: 0.12, progress: -0.15, angle: -0.05, crowd: 0.08, dropLaneBias: 0.05, widthBias: 0.3 },
        offBallIntentWeights: { offer_support: 0.4, hold_space: 0.6, make_run: 0.3 },
        defensiveIntentWeights: { hold_shape: 0.7, track_mark: 0.5, press_holder: 0.5, step_into_carry_lane: 0.5 }
      }
    },
    RWB: {
      mainRole: "Defender",
      position: { x: 88, y: 62 },
      dpWeights: { shooting: 0.05, passing: 0.25, defending: 0.2, technical: 0.2, physical: 0.3 },
      attrWeights: {
        passing: 0.8,
        vision: 0.7,
        finishing: 0.4,
        dribbling: 0.8,
        speed: 1,
        acceleration: 1,
        tackling: 0.7,
        pressing: 0.8,
        stamina: 1,
        heading: 0.4,
        strength: 0.5,
        reflex: 0,
        jump: 0
      },
      engine: {
        ballSupportScale: 0.2,
        yRange: 32,
        bounds: { minX: 5, maxX: 90 },
        carryBias: 0.6,
        offBallBias: 0.25,
        offBallCarryDeltas: { clearance: 0.12, progress: -0.15, angle: -0.05, crowd: 0.08, dropLaneBias: 0.05, widthBias: 0.3 },
        offBallIntentWeights: { offer_support: 0.4, hold_space: 0.6, make_run: 0.3 },
        defensiveIntentWeights: { hold_shape: 0.7, track_mark: 0.5, press_holder: 0.5, step_into_carry_lane: 0.5 }
      }
    },
    CDM: {
      mainRole: "Midfielder",
      position: { x: 50, y: 62 },
      dpWeights: { shooting: 0.05, passing: 0.25, defending: 0.4, technical: 0.2, physical: 0.1 },
      attrWeights: {
        passing: 0.8,
        vision: 0.7,
        finishing: 0.3,
        dribbling: 0.5,
        speed: 0.6,
        acceleration: 0.6,
        tackling: 1,
        pressing: 1,
        stamina: 0.9,
        heading: 0.7,
        strength: 0.8,
        reflex: 0,
        jump: 0
      },
      engine: {
        ballSupportScale: 0.2,
        yRange: 18,
        bounds: { minX: 18, maxX: 68 },
        carryBias: 0.3,
        offBallBias: 0.3,
        offBallCarryDeltas: { clearance: 0.15, progress: -0.15, angle: -0.05, crowd: 0.1, dropLaneBias: 0.95, widthBias: 0 },
        offBallIntentWeights: { offer_support: 0.7, hold_space: 0.65, make_run: 0.1 },
        defensiveIntentWeights: { hold_shape: 0.5, track_mark: 0.5, press_holder: 0.7, step_into_carry_lane: 0.5 }
      }
    },
    CM: {
      mainRole: "Midfielder",
      position: { x: 50, y: 52 },
      dpWeights: { shooting: 0.1, passing: 0.35, defending: 0.15, technical: 0.25, physical: 0.15 },
      attrWeights: {
        passing: 0.9,
        vision: 0.8,
        finishing: 0.5,
        dribbling: 0.6,
        speed: 0.7,
        acceleration: 0.7,
        tackling: 0.7,
        pressing: 0.8,
        stamina: 1,
        heading: 0.5,
        strength: 0.6,
        reflex: 0,
        jump: 0
      },
      engine: {
        ballSupportScale: 0.35,
        yRange: 28,
        bounds: { minX: 22, maxX: 85 },
        carryBias: 0.5,
        offBallBias: 0.6,
        offBallCarryDeltas: { clearance: 0.12, progress: -0.1, angle: -0.05, crowd: 0.05, dropLaneBias: 0.8, widthBias: 0 },
        offBallIntentWeights: { offer_support: 0.7, hold_space: 0.5, make_run: 0.3 },
        defensiveIntentWeights: { hold_shape: 0.5, track_mark: 0.5, press_holder: 0.7, step_into_carry_lane: 0.5 }
      }
    },
    CAM: {
      mainRole: "Midfielder",
      position: { x: 50, y: 40 },
      dpWeights: { shooting: 0.2, passing: 0.35, defending: 0.05, technical: 0.3, physical: 0.1 },
      attrWeights: {
        passing: 1,
        vision: 1,
        finishing: 0.7,
        dribbling: 0.8,
        speed: 0.6,
        acceleration: 0.7,
        tackling: 0.3,
        pressing: 0.5,
        stamina: 0.7,
        heading: 0.4,
        strength: 0.4,
        reflex: 0,
        jump: 0
      },
      engine: {
        ballSupportScale: 0.4,
        yRange: 24,
        bounds: { minX: 28, maxX: 90 },
        carryBias: 0.5,
        offBallBias: 0.8,
        offBallCarryDeltas: { clearance: 0, progress: 0.05, angle: 0, crowd: 0, dropLaneBias: 0.5, widthBias: 0 },
        offBallIntentWeights: { offer_support: 0.55, hold_space: 0.4, make_run: 0.55 },
        defensiveIntentWeights: { hold_shape: 0.5, track_mark: 0.5, press_holder: 0.5, step_into_carry_lane: 0.5 }
      }
    },
    LM: {
      mainRole: "Midfielder",
      position: { x: 15, y: 48 },
      dpWeights: { shooting: 0.15, passing: 0.25, defending: 0.1, technical: 0.2, physical: 0.3 },
      attrWeights: {
        passing: 0.7,
        vision: 0.7,
        finishing: 0.7,
        dribbling: 0.9,
        speed: 1,
        acceleration: 1,
        tackling: 0.4,
        pressing: 0.6,
        stamina: 0.8,
        heading: 0.4,
        strength: 0.5,
        reflex: 0,
        jump: 0
      },
      engine: {
        ballSupportScale: 0.35,
        yRange: 20,
        bounds: { minX: 16, maxX: 75 },
        carryBias: 0.8,
        offBallBias: 0.7,
        offBallCarryDeltas: { clearance: 0.1, progress: -0.08, angle: -0.05, crowd: 0.05, dropLaneBias: 0.15, widthBias: 0.2 },
        offBallIntentWeights: { offer_support: 0.55, hold_space: 0.55, make_run: 0.4 },
        defensiveIntentWeights: { hold_shape: 0.5, track_mark: 0.5, press_holder: 0.5, step_into_carry_lane: 0.5 }
      }
    },
    RM: {
      mainRole: "Midfielder",
      position: { x: 85, y: 48 },
      dpWeights: { shooting: 0.15, passing: 0.25, defending: 0.1, technical: 0.2, physical: 0.3 },
      attrWeights: {
        passing: 0.7,
        vision: 0.7,
        finishing: 0.7,
        dribbling: 0.9,
        speed: 1,
        acceleration: 1,
        tackling: 0.4,
        pressing: 0.6,
        stamina: 0.9,
        heading: 0.4,
        strength: 0.5,
        reflex: 0,
        jump: 0
      },
      engine: {
        ballSupportScale: 0.35,
        yRange: 20,
        bounds: { minX: 16, maxX: 75 },
        carryBias: 0.8,
        offBallBias: 0.7,
        offBallCarryDeltas: { clearance: 0.1, progress: -0.08, angle: -0.05, crowd: 0.05, dropLaneBias: 0.15, widthBias: 0.2 },
        offBallIntentWeights: { offer_support: 0.55, hold_space: 0.55, make_run: 0.4 },
        defensiveIntentWeights: { hold_shape: 0.5, track_mark: 0.5, press_holder: 0.5, step_into_carry_lane: 0.5 }
      }
    },
    LW: {
      mainRole: "Forward",
      position: { x: 15, y: 28 },
      dpWeights: { shooting: 0.3, passing: 0.2, defending: 0.05, technical: 0.2, physical: 0.25 },
      attrWeights: {
        passing: 0.7,
        vision: 0.7,
        finishing: 0.8,
        dribbling: 1,
        speed: 1,
        acceleration: 1,
        tackling: 0.3,
        pressing: 0.5,
        stamina: 0.8,
        heading: 0.3,
        strength: 0.4,
        reflex: 0,
        jump: 0
      },
      engine: {
        ballSupportScale: 0.1,
        yRange: 22,
        bounds: { minX: 35, maxX: 105 },
        carryBias: 0.9,
        offBallBias: 0.9,
        offBallCarryDeltas: { clearance: -0.05, progress: 0.1, angle: -0.05, crowd: -0.05, dropLaneBias: 0.05, widthBias: 0.35 },
        offBallIntentWeights: { offer_support: 0.4, hold_space: 0.55, make_run: 0.65 },
        defensiveIntentWeights: { hold_shape: 0.5, track_mark: 0.5, press_holder: 0.5, step_into_carry_lane: 0.5 }
      }
    },
    RW: {
      mainRole: "Forward",
      position: { x: 85, y: 28 },
      dpWeights: { shooting: 0.3, passing: 0.2, defending: 0.05, technical: 0.2, physical: 0.25 },
      attrWeights: {
        passing: 0.7,
        vision: 0.7,
        finishing: 0.8,
        dribbling: 1,
        speed: 1,
        acceleration: 1,
        tackling: 0.3,
        pressing: 0.5,
        stamina: 0.8,
        heading: 0.3,
        strength: 0.4,
        reflex: 0,
        jump: 0
      },
      engine: {
        ballSupportScale: 0.1,
        yRange: 22,
        bounds: { minX: 35, maxX: 105 },
        carryBias: 0.9,
        offBallBias: 0.9,
        offBallCarryDeltas: { clearance: -0.05, progress: 0.1, angle: -0.05, crowd: -0.05, dropLaneBias: 0.05, widthBias: 0.35 },
        offBallIntentWeights: { offer_support: 0.4, hold_space: 0.55, make_run: 0.65 },
        defensiveIntentWeights: { hold_shape: 0.5, track_mark: 0.5, press_holder: 0.5, step_into_carry_lane: 0.5 }
      }
    },
    ST: {
      mainRole: "Forward",
      position: { x: 50, y: 20 },
      dpWeights: { shooting: 0.45, passing: 0.1, defending: 0.05, technical: 0.25, physical: 0.15 },
      attrWeights: {
        passing: 0.4,
        vision: 0.4,
        finishing: 1,
        dribbling: 0.6,
        speed: 0.8,
        acceleration: 0.8,
        tackling: 0.2,
        pressing: 0.7,
        stamina: 0.7,
        heading: 0.8,
        strength: 0.8,
        reflex: 0,
        jump: 0
      },
      engine: {
        ballSupportScale: 0.5,
        yRange: 22,
        bounds: { minX: 40, maxX: 110 },
        carryBias: 0.6,
        offBallBias: 1,
        offBallCarryDeltas: { clearance: -0.1, progress: 0.15, angle: 0.05, crowd: -0.05, dropLaneBias: 0, widthBias: 0 },
        offBallIntentWeights: { offer_support: 0.3, hold_space: 0.4, make_run: 0.8 },
        defensiveIntentWeights: { hold_shape: 0.1, track_mark: 0.5, press_holder: 0.5, step_into_carry_lane: 0.5 }
      }
    }
  };

  // src/GameEngine/Domain/roleEngineData.ts
  var roles = roles_default;
  function roleEngine(role) {
    return roles[role].engine;
  }

  // src/GameEngine/Configs/CarryConfig.ts
  var CARRY_CONFIG = {
    /** Yards ahead along the lane direction used for target crowding check. */
    LOOKAHEAD_DISTANCE: 10,
    /** Radius around the lane target position in which opponents count as crowding. */
    TARGET_CROWD_RADIUS: 8,
    /** Minimum total score a lane must reach for a carry to be chosen over a pass. */
    MIN_TOTAL_SCORE: 0.45,
    // ── Lane base score weights ──────────────────────────────────────────────
    CLEARANCE_WEIGHT: 0.4,
    PROGRESS_WEIGHT: 0.35,
    ANGLE_WEIGHT: 0.15,
    CROWD_PENALTY_WEIGHT: 0.3,
    // ── Player modifier weights ──────────────────────────────────────────────
    ROLE_BIAS_WEIGHT: 0.1,
    VISION_WEIGHT: 0.14,
    // ── Pressure thresholds / penalties ─────────────────────────────────────
    HARD_PRESSURE_DISTANCE: 4,
    // yards — opponent this close = hard pressure
    MEDIUM_PRESSURE_DISTANCE: 8,
    // yards — opponent this close = medium pressure
    HARD_PRESSURE_PENALTY: 0.4,
    MEDIUM_PRESSURE_PENALTY: 0.18,
    /** Maximum total pressure penalty (capped so stacking doesn't fully zero score). */
    MAX_PRESSURE_PENALTY: 0.65,
    // ── Vision modifier ──────────────────────────────────────────────────────
    /** Fraction by which high vision reduces the crowd penalty. */
    VISION_CROWD_REDUCTION: 0.25,
    // ── Role-fit penalty ─────────────────────────────────────────────────────
    /**
     * Score deducted per yard the projected lane target is outside the player's
     * role bounds. Penalises a CM carrying to 95 yds without hard-stopping them.
     * Clear-run-on-goal bypasses this — score is forced to 1.0 separately.
     */
    ROLE_FIT_PENALTY_SCALE: 0.05,
    // ── Byline penalty ───────────────────────────────────────────────────────
    /** Yards from the end line at which forward carry score starts decaying. */
    BYLINE_PENALTY_START: 10,
    /**
     * Maximum score penalty applied to a perfectly forward lane at the end line.
     * Lateral lanes (cross, cutback) are unaffected — only the forward component is penalised.
     */
    BYLINE_MAX_PENALTY: 0.8,
    // ── Clear run on goal ────────────────────────────────────────────────────
    /**
     * Lateral corridor width in yards. An outfield defender within this lateral
     * distance of the carrier — and ahead of them — blocks a clear run on goal.
     * Only the GK is allowed ahead without triggering a block.
     */
    CLEAR_RUN_CORRIDOR: 14,
    // ── Forward path clearness (crowd-grid based) ───────────────────────────
    /**
     * Number of grid rows on each side of the carrier's row to include in the
     * forward path scan. Total scanned band = 2 × FORWARD_PATH_ROW_BAND + 1 rows.
     * With CELL_H ≈ 1.85 yd at 64×40 resolution, a band of 4 ≈ ±7.5 yd vertical
     * corridor — covers a defender directly ahead plus immediate channel mates.
     */
    FORWARD_PATH_ROW_BAND: 4,
    /**
     * Defending-team density (sum across forward corridor cells) at which the
     * forward path is considered fully blocked → clearness = 0.
     *
     * One defender's full footprint sums to 4×2 + 12×1 + 20×0.5 = 30. When the
     * footprint sits entirely inside the scanned corridor, it contributes ~30 to
     * the density. Saturating at 30 means a single well-aligned defender fully
     * blocks the path; a defender at the edge of the corridor only contributes
     * the slice that overlaps, so partial blockers correctly produce a partial
     * clearness value rather than an all-or-nothing flip.
     */
    PATH_DENSITY_SATURATION: 30
  };

  // src/GameEngine/Configs/PassConfig.ts
  var PASS_CONFIG = {
    /** Minimum total score a candidate must reach to be considered a good pass. */
    MIN_PASS_SCORE: 0.39,
    // ── Base score weights ───────────────────────────────────────────────────
    // Positive weights sum to 1.0 so baseScore cannot exceed 1.0.
    // Ratios preserved from original (7 : 6 : 4 : 6).
    PROGRESS_WEIGHT: 0.3,
    LANE_WEIGHT: 0.26,
    RECEIVER_SPACE_WEIGHT: 0.18,
    DISTANCE_PENALTY_WEIGHT: 0.13,
    GOAL_PROXIMITY_WEIGHT: 0.26,
    // ── Player modifier weights ──────────────────────────────────────────────
    PASSING_SKILL_WEIGHT: 0.15,
    VISION_WEIGHT: 0.15,
    RECEIVER_CONTROL_WEIGHT: 0.1,
    // ── Spatial preference (width) ───────────────────────────────────────────
    WIDTH_PREFERENCE_WEIGHT: 0.15,
    // ── Internal scoring constants ───────────────────────────────────────────
    /** Yards — a pass this far or longer gets the maximum distance penalty. */
    MAX_PASS_DISTANCE: 50,
    /**
     * Yards — perpendicular clearance at which a lane is fully open.
     * Below BLOCK_RADIUS → blocked; above CLEAR_RADIUS → fully open.
     */
    BLOCK_RADIUS: 3,
    CLEAR_RADIUS: 7,
    /** Yards — opponents within this radius around the receiver count as pressure. */
    RECEIVER_SPACE_RADIUS: 8,
    /**
     * Soft horizon for the goal-proximity score. Replaces the old hard cliff at
     * `PITCH_LENGTH/3`. Inside this distance a quadratic ramp rewards proximity
     * to goal; beyond it the bonus is 0. Wider value = softer cliff.
     *
     * 55 yds reaches roughly the halfway-line area when shooting at the far goal,
     * so a pass into space at x=74 (Team A) — previously zero-credited — now gets
     * partial goal threat. See `getGoalProximityBonus` in PassLanes.ts and
     * `goalThreatScore` in ThroughBallCells.ts.
     */
    GOAL_PROXIMITY_HORIZON: 55,
    /**
     * Exponent for proportional target selection in startPass().
     * Scores are raised to this power before weighted random roll.
     * Higher = stronger bias toward the top lane; lower = more even distribution.
     * 3 → [0.9,0.4,0.3] gives ~89/8/3%; [0.9,0.8,0.7] gives ~46/32/22%.
     */
    PASS_SELECTION_EXPONENT: 3
  };

  // src/GameEngine/Configs/AttackConfig.ts
  var POSSESSION_PUSH_UP = {
    /** Game-seconds to reach full push-up effect (linear ramp). */
    BASE_SECONDS: 10,
    /** Maximum yards of forward shift at full effect. */
    MAX_YARDS: 28
  };
  var PUSH_UP_ROLE_BIAS = {
    GK: 0,
    CB: 0.9,
    LB: 0.8,
    RB: 0.8,
    LWB: 0.65,
    RWB: 0.65,
    CDM: 0.6,
    CM: 0.5,
    LM: 0.4,
    RM: 0.4,
    CAM: 0.2,
    LW: 0.08,
    RW: 0.08,
    ST: 0,
    CF: 0
  };
  var ATTACK_CONFIG = {
    /** 0..1 — how wide the team stretches when attacking. */
    ATTACK_WIDTH: 0.6,
    /** Yards — optimal spacing between support players. */
    SUPPORT_DISTANCE: 12,
    /** 0..1 — frequency of forward attacking runs (future use). */
    RUN_FREQUENCY: 0.4,
    /** 0..1 — how freely players move away from their formation anchor. */
    POSITIONAL_FREEDOM: 0.5,
    /** 0..1 — how strongly nearby players drift toward the ball to create support. */
    BALL_INFLUENCE_WEIGHT: 0.6,
    /** 0..1 — how strongly players push away from close teammates to maintain spacing. */
    SPACING_WEIGHT: 0.3,
    /** 0..1 — how well attackers correct their position to stay onside (1 = perfect, 0 = oblivious). */
    OFFSIDE_AWARENESS: 0.85,
    /** Yards — how far behind the offside line attackers aim to sit (small = aggressive, large = safe). */
    OFFSIDE_MARGIN: 1
  };
  var PASS_WEIGHT_DEFAULTS = {
    PROGRESS_WEIGHT: PASS_CONFIG.PROGRESS_WEIGHT,
    LANE_WEIGHT: PASS_CONFIG.LANE_WEIGHT,
    RECEIVER_SPACE_WEIGHT: PASS_CONFIG.RECEIVER_SPACE_WEIGHT,
    DISTANCE_PENALTY_WEIGHT: PASS_CONFIG.DISTANCE_PENALTY_WEIGHT,
    GOAL_PROXIMITY_WEIGHT: PASS_CONFIG.GOAL_PROXIMITY_WEIGHT,
    MIN_PASS_SCORE: PASS_CONFIG.MIN_PASS_SCORE
  };
  var BUILD_UP_PASS = {
    // All positive weights (PROGRESS + LANE + SPACE + GOAL) sum to 1.0 per style.
    // Ratios preserved; DISTANCE_PENALTY and MIN_PASS_SCORE scaled by the same factor.
    possession: {
      // Original positives summed to 1.30; scale factor 1/1.30.
      // Ratios: PROGRESS=GOAL=0.15, LANE=SPACE=0.50 → 3:10:10:3.
      PROGRESS_WEIGHT: 0.12,
      LANE_WEIGHT: 0.38,
      RECEIVER_SPACE_WEIGHT: 0.38,
      DISTANCE_PENALTY_WEIGHT: 0.19,
      GOAL_PROXIMITY_WEIGHT: 0.12,
      MIN_PASS_SCORE: 0.38
    },
    balanced: { ...PASS_WEIGHT_DEFAULTS },
    direct: {
      // Original positives summed to 1.35; scale factor 1/1.35.
      // Ratios: PROGRESS=0.60, LANE=0.20, SPACE=0.15, GOAL=0.40 → 12:4:3:8.
      PROGRESS_WEIGHT: 0.44,
      LANE_WEIGHT: 0.15,
      RECEIVER_SPACE_WEIGHT: 0.11,
      DISTANCE_PENALTY_WEIGHT: 0.04,
      GOAL_PROXIMITY_WEIGHT: 0.3,
      MIN_PASS_SCORE: 0.26
    }
  };
  var TEAM_PASS_WEIGHTS = {
    A: { ...PASS_WEIGHT_DEFAULTS },
    B: { ...PASS_WEIGHT_DEFAULTS }
  };
  function getTeamPassConfig(team) {
    return { ...PASS_CONFIG, ...TEAM_PASS_WEIGHTS[team] };
  }
  var CARRY_WEIGHT_DEFAULTS = {
    CLEARANCE_WEIGHT: CARRY_CONFIG.CLEARANCE_WEIGHT,
    PROGRESS_WEIGHT: CARRY_CONFIG.PROGRESS_WEIGHT,
    ANGLE_WEIGHT: CARRY_CONFIG.ANGLE_WEIGHT,
    CROWD_PENALTY_WEIGHT: CARRY_CONFIG.CROWD_PENALTY_WEIGHT,
    MIN_TOTAL_SCORE: CARRY_CONFIG.MIN_TOTAL_SCORE
  };
  var BUILD_UP_CARRY = {
    direct: {
      CLEARANCE_WEIGHT: 0.25,
      PROGRESS_WEIGHT: 0.5,
      ANGLE_WEIGHT: 0.15,
      CROWD_PENALTY_WEIGHT: 0.15,
      MIN_TOTAL_SCORE: 0.35
    },
    balanced: { ...CARRY_WEIGHT_DEFAULTS },
    possession: {
      // Higher clearance weight so truly open lanes score above MIN_TOTAL_SCORE (0.55).
      // Moderate carries (clearance ~0.60) still fail the threshold — only clearly
      // open space qualifies. Progress is de-emphasised; possession carries sideways
      // or slightly backward when space is genuinely there.
      CLEARANCE_WEIGHT: 0.65,
      PROGRESS_WEIGHT: 0.15,
      ANGLE_WEIGHT: 0.1,
      CROWD_PENALTY_WEIGHT: 0.45,
      MIN_TOTAL_SCORE: 0.55
    }
  };
  var TEAM_CARRY_WEIGHTS = {
    A: { ...CARRY_WEIGHT_DEFAULTS },
    B: { ...CARRY_WEIGHT_DEFAULTS }
  };
  function getTeamCarryConfig(team) {
    return { ...CARRY_CONFIG, ...TEAM_CARRY_WEIGHTS[team] };
  }
  var TEAM_ATTACK_WIDTH = {
    A: ATTACK_CONFIG.ATTACK_WIDTH,
    B: ATTACK_CONFIG.ATTACK_WIDTH
  };
  var TEAM_BUILD_UP = {
    A: "balanced",
    B: "balanced"
  };
  var TEAM_WIDTH = {
    A: "normal",
    B: "normal"
  };
  var TEAM_TACTICAL_STYLE = {
    A: "balanced",
    B: "balanced"
  };
  function getTeamBuildUp(team) {
    return TEAM_BUILD_UP[team];
  }
  function getTeamWidth(team) {
    return TEAM_WIDTH[team];
  }
  function getTeamTacticalStyle(team) {
    return TEAM_TACTICAL_STYLE[team];
  }

  // src/GameEngine/Configs/IntentConfig.ts
  var NO_EFFECT = {};
  var INTENT_EFFECTS = {
    balanced: NO_EFFECT,
    counter_attack: {
      pass: {
        PROGRESS_WEIGHT: 2.2,
        DISTANCE_PENALTY_WEIGHT: 0.4,
        LANE_WEIGHT: 0.8
      },
      carry: {
        PROGRESS_WEIGHT: 0.7,
        CLEARANCE_WEIGHT: 0.7,
        ANGLE_WEIGHT: 0.7,
        CROWD_PENALTY_WEIGHT: 1.3,
        MIN_TOTAL_SCORE: 1.4
      },
      shoot: { scoreBonus: 0.05 },
      offBall: {
        make_run: 1.4,
        hold_space: 0.8,
        offer_support: 0.8
      }
    },
    switch_play: {
      carry: {
        PROGRESS_WEIGHT: 0.5,
        ANGLE_WEIGHT: 0.5
      },
      carryLanes: [{ dir: "far_flank", scoreBonus: 0.4 }],
      passTarget: { kind: "far_flank", weight: 0.6 }
    },
    hold_shape: NO_EFFECT,
    press_now: {
      defense: {
        pressingStyleOverride: "high_press"
      }
    }
  };
  function getIntentEffects(intent) {
    return INTENT_EFFECTS[intent] ?? NO_EFFECT;
  }
  function applyPassIntent(weights, intent) {
    const mults = getIntentEffects(intent).pass;
    if (!mults) return weights;
    const out = { ...weights };
    for (const [k, mult] of Object.entries(mults)) {
      out[k] = out[k] * mult;
    }
    return out;
  }
  function applyCarryIntent(weights, intent) {
    const mults = getIntentEffects(intent).carry;
    if (!mults) return weights;
    const out = { ...weights };
    for (const [k, mult] of Object.entries(mults)) {
      out[k] = out[k] * mult;
    }
    return out;
  }
  function applyOffBallIntent(scores, intent) {
    const mults = getIntentEffects(intent).offBall;
    if (!mults) return scores;
    const out = { ...scores };
    for (const [k, mult] of Object.entries(mults)) {
      out[k] = out[k] * mult;
    }
    return out;
  }
  function getShootIntentBonus(intent) {
    return getIntentEffects(intent).shoot?.scoreBonus ?? 0;
  }
  function getExtraCarryLanes(intent) {
    return getIntentEffects(intent).carryLanes ?? [];
  }
  function getPassTargetBias(intent) {
    return getIntentEffects(intent).passTarget ?? null;
  }
  function getPressingStyleOverride(intent) {
    return getIntentEffects(intent).defense?.pressingStyleOverride ?? null;
  }

  // src/GameEngine/Domain/pitch.ts
  var PITCH_LENGTH = 115;
  var PITCH_WIDTH = 74;
  var GOAL_Y_MIN = 33;
  var GOAL_Y_MAX = 41;
  var PITCH_MID_X = PITCH_LENGTH / 2;
  var PENALTY_AREA_DEPTH = 18;
  var PENALTY_AREA_Y_MIN = (PITCH_WIDTH - 44) / 2;
  var PENALTY_AREA_Y_MAX = PITCH_WIDTH - PENALTY_AREA_Y_MIN;
  function isInGoalScoreArea(x, y, ownGoalX) {
    if (Math.abs(x - ownGoalX) > PENALTY_AREA_DEPTH) return false;
    if (y < PENALTY_AREA_Y_MIN || y > PENALTY_AREA_Y_MAX) return false;
    return true;
  }

  // src/GameEngine/FormationSlots.ts
  function resolveBasePosition(slotIndex, attackDir, formation, phase) {
    const slots = phase === "attacking" ? formation.attacking : formation.defending;
    const slot = slots[slotIndex];
    if (!slot) return { x: 57, y: 37 };
    return attackDir === -1 ? { x: PITCH_LENGTH - slot.x, y: slot.y } : { x: slot.x, y: slot.y };
  }

  // src/GameEngine/Configs/DefenseConfig.ts
  var DEFAULTS = {
    /** 0..1 — how deep the team defends. 0 = own box, 1 = high line. */
    DEFENSIVE_LINE_HEIGHT: 0.5,
    /** 0..1 — how far up the field players trigger pressing shape. */
    PRESSING_LINE_HEIGHT: 0.55,
    /** 0..1 — how much the block narrows toward the pitch center Y when defending. */
    HORIZONTAL_COMPACTNESS: 0.6,
    /** 0..1 — how tightly the defensive lines stack vertically. */
    VERTICAL_COMPACTNESS: 0.6,
    /** 0..1 — probability modifier for step-out pressing (applied in DecisionTree). */
    PRESS_INTENSITY: 0.5,
    /** Yds/s — max speed burst from acceleration when actively pressing (scales by 0..1 accel). */
    PRESS_ACCEL_SPEED_BOOST: 0.8,
    // reduced 20% — matches CARRY_ACCEL_SPEED_BOOST
    /** 0..1 — aggression level for tackle attempts (applied in DecisionTree). */
    TACKLE_AGGRESSION: 0.4,
    /** 0..1 — how strongly the block follows the ball's lateral (Y) position. */
    BLOCK_SHIFT_WEIGHT: 0.8,
    /** 0..1 — how much defenders shift X toward blocking central passing lanes. */
    LANE_BLOCK_WEIGHT: 0.4,
    /** 0..1 — max pull strength toward mark when threat is highest (opponent near own goal). */
    MARK_PULL_MAX: 0.9,
    /** 0..1 — min pull strength toward mark when threat is lowest (opponent far from goal). */
    MARK_PULL_MIN: 0.3,
    /** 0..1 — where on the ball→mark lane to position when threat is high (1 = at the mark). */
    MARK_LANE_T_CLOSE: 0.75,
    /** 0..1 — where on the ball→mark lane to position when threat is low (0 = at the ball). */
    MARK_LANE_T_FAR: 0.3,
    /** Yards from own goal at which threat reaches 0. */
    THREAT_HORIZON: 100
  };
  var TEAM_CONFIGS = {
    A: { ...DEFAULTS },
    B: { ...DEFAULTS }
  };
  var TEAM_TACTIC_KEYS = {
    A: { pressingStyle: "mid_block", defensiveLine: "normal" },
    B: { pressingStyle: "mid_block", defensiveLine: "normal" }
  };
  function getDefenseTacticKeys(team) {
    return TEAM_TACTIC_KEYS[team];
  }
  function getDefenseConfig(team) {
    return TEAM_CONFIGS[team];
  }
  var DEFENSE_CONFIG = TEAM_CONFIGS.A;

  // src/GameEngine/Suport/DebugLog.ts
  var MAX_ENTRIES = 150;
  var nextId = 0;
  var enabled = false;
  var log = [];
  var listeners = /* @__PURE__ */ new Set();
  function isDebugEnabled() {
    return enabled;
  }
  function debugLog(category, message, extra) {
    if (!enabled) return;
    log.push({ id: nextId++, time: Date.now(), category, message, ...extra });
    if (log.length > MAX_ENTRIES) log.shift();
    notify();
  }
  function notify() {
    const snapshot = [...log];
    listeners.forEach((fn) => fn(snapshot));
  }

  // src/GameEngine/Infrastructure/EventBus.ts
  var TypedEventBus = class {
    listeners = /* @__PURE__ */ new Map();
    on(event, fn) {
      if (!this.listeners.has(event)) this.listeners.set(event, /* @__PURE__ */ new Set());
      this.listeners.get(event).add(fn);
      return () => this.listeners.get(event)?.delete(fn);
    }
    emit(event, payload) {
      this.listeners.get(event)?.forEach((fn) => fn(payload));
    }
  };
  var gameBus = new TypedEventBus();

  // src/GameEngine/Configs/DefensiveIntentConfig.ts
  var INTENT_PRESSING_STYLE = {
    low_block: { hold_shape: 1.4, track_mark: 1.2, press_holder: 0.3, step_into_carry_lane: 0.6 },
    mid_block: { hold_shape: 1, track_mark: 1, press_holder: 1, step_into_carry_lane: 1 },
    high_press: { hold_shape: 0.5, track_mark: 0.8, press_holder: 1.8, step_into_carry_lane: 1.2 }
  };
  var INTENT_DEFENSIVE_LINE = {
    deep: { hold_shape: 1.3, track_mark: 1.2, press_holder: 0.6, step_into_carry_lane: 1.1 },
    normal: { hold_shape: 1, track_mark: 1, press_holder: 1, step_into_carry_lane: 1 },
    high: { hold_shape: 0.7, track_mark: 0.9, press_holder: 1.4, step_into_carry_lane: 0.9 }
  };
  var DEFENSIVE_INTENT_CONFIG = {
    /**
     * Lateral distance used to decide if the ball carrier is in this defender's
     * general zone — drives holderInMyCorridor and the step_into_carry_lane penalty.
     * Wide enough to cover a defender's zone of responsibility (~1.5 pitch lanes).
     */
    CORRIDOR_HALF_WIDTH: 12,
    // yds — lateral width for holderInMyCorridor
    /**
     * Narrower threshold for isBlockingCarryLane — the defender must be literally
     * in the carry path (goal-side AND laterally close) to hand off from
     * step_into_carry_lane to press_holder.
     */
    CARRY_BLOCK_WIDTH: 6,
    // yds — lateral width for isBlockingCarryLane
    CARRY_LANE_LOOKAHEAD: 15,
    // yds — how far ahead to project holder's path
    PRESS_SCORE_THRESHOLD: 0.35,
    // minimum press_holder score to trigger press
    /**
     * Within this distance a defender presses regardless of mark assignment.
     * Prevents abandoning a chase when already right next to the ball holder
     * due to the greedy mark-reassignment algorithm stealing the "holder is my mark"
     * condition mid-pursuit.
     */
    OPPORTUNISTIC_PRESS_RANGE: 6,
    // yds
    /**
     * At full patience (patienceT=1), the opportunistic press range grows by this
     * many yards, letting more defenders become eligible to press even when the
     * holder isn't their assigned mark.
     * effectiveRange = OPPORTUNISTIC_PRESS_RANGE + patienceT² × this
     */
    PATIENCE_OPPORTUNISTIC_BONUS: 20,
    // yds
    /**
     * Patience effects (press boost, shape penalty, opportunistic range expansion)
     * fade linearly to zero at this distance from the ball holder.
     * Defenders beyond this radius keep their shape regardless of how long the
     * opponent has held the ball.
     */
    PATIENCE_INFLUENCE_RADIUS: 25,
    // yds
    /**
     * Press catchability falloff distance (yards). When the defender's projection
     * onto the holder→goal axis is this many yards BEHIND the holder, press_holder
     * eligibility falls to PRESS_CATCHABILITY_FLOOR. Defenders ahead of the holder
     * (positive projection) keep full eligibility — they can intercept the path.
     * Defenders behind cannot catch a forward-moving carrier and shouldn't press.
     */
    PRESS_CATCHABILITY_FALLOFF: 5,
    // yds
    /** Floor multiplier for defenders far behind the holder along the progression axis. */
    PRESS_CATCHABILITY_FLOOR: 0.1
  };
  var POSSESSION_PATIENCE = {
    /** Seconds until the quadratic ramp reaches t=1 (full effect). */
    BASE_SECONDS: 15,
    /** Maximum boost applied to press_holder score at t=1. */
    PRESS_BOOST_MAX: 0.8,
    /** Maximum reduction applied to hold_shape score at t=1. */
    SHAPE_PENALTY_MAX: 0.4
  };
  var PRESS_HOLDER_SCORING = {
    /** Weak at outer edge of press range — must close distance for a strong press score. */
    DISTANCE_AT_EDGE: 0.12,
    DISTANCE_ON_HOLDER: 1,
    /** Brings press into same ballpark as other intents (order of magnitude ~1–8). */
    INTENT_SCALE: 2
  };
  var CROWD_AWARE_DEFENSE = {
    // ── Press saturation ─────────────────────────────────────────────────────
    /**
     * Pressers above this 3×3 crowd-sample value (≈ 1.5 defenders near holder)
     * trigger damping for further-away defenders. The closest one keeps full
     * score regardless — there must always be at least one presser.
     */
    PRESS_SAT_THRESHOLD: 25,
    /** Approx 3×3 crowd contribution per nearby player — used to convert sample → count. */
    PRESS_SAT_PER_PLAYER: 17,
    /** Per excess defender, max fraction of press_holder/step score removed (at full distance). */
    PRESS_SAT_DAMP_PER: 0.4,
    /** Floor multiplier — even fully oversaturated and far away, score keeps this much. */
    PRESS_SAT_FLOOR: 0.2,
    // ── Effective press load (replaces raw crowd-grid sample for saturation) ─
    /** Radius (yds) within which a teammate can contribute to press load. */
    PRESS_LOAD_RADIUS: 8,
    /** Yards goal-side of the holder at which along-goal effectiveness saturates to 1. */
    PRESS_LOAD_ALONG_FULL: 6,
    /** Yards perpendicular to the holder→own-goal line at which effectiveness drops to 0. */
    PRESS_LOAD_LATERAL_RANGE: 8,
    /**
     * Score added by a single perfectly-effective presser at point-blank range.
     * Calibrated to match PRESS_SAT_PER_PLAYER so PRESS_SAT_THRESHOLD keeps its meaning.
     */
    PRESS_LOAD_PER_PLAYER: 17,
    // ── Mark danger / isolation ─────────────────────────────────────────────
    /** Max boost added to track_mark score for a fully dangerous + isolated mark. */
    MARK_DANGER_BOOST_MAX: 0.5,
    /**
     * Below this attacker-crowd "extra" value (over self ≈ 17), the mark is
     * considered fully isolated. At 1.5× this value the mark is fully crowded.
     */
    ISOLATION_FULL_RANGE: 25,
    // ── Mark assignment ─────────────────────────────────────────────────────
    /**
     * Squared-yards of cost reduction at full danger (markDangerScore = 1).
     * Equivalent to a defender being able to be ~9 yds farther from a
     * dangerous opponent and still preferring them over a safer closer one.
     */
    ASSIGN_DANGER_DISCOUNT: 80
  };

  // src/GameEngine/Infrastructure/CrowdGrid.ts
  var GRID_COLS = 64;
  var GRID_ROWS = 40;
  var SCORE_CORE = 2;
  var SCORE_MID = 1;
  var SCORE_OUTER = 0.5;
  var CELL_W = PITCH_LENGTH / GRID_COLS;
  var CELL_H = PITCH_WIDTH / GRID_ROWS;
  function createMatrix() {
    const m = new Array(GRID_ROWS);
    for (let r = 0; r < GRID_ROWS; r++) m[r] = new Array(GRID_COLS).fill(0);
    return m;
  }
  function getCellIndex(x, y) {
    const col = Math.max(0, Math.min(GRID_COLS - 1, Math.floor(x / CELL_W)));
    const row = Math.max(0, Math.min(GRID_ROWS - 1, Math.floor(y / CELL_H)));
    return { col, row };
  }
  function getInfluenceAnchor(x, y) {
    return {
      col: Math.round(x / CELL_W) - 1,
      row: Math.round(y / CELL_H) - 1
    };
  }
  function applyInfluence(grid, anchorCol, anchorRow) {
    for (let dr = -2; dr <= 3; dr++) {
      for (let dc = -2; dc <= 3; dc++) {
        const r = anchorRow + dr;
        const c = anchorCol + dc;
        if (r < 0 || r >= GRID_ROWS || c < 0 || c >= GRID_COLS) continue;
        const inCore = dr >= 0 && dr <= 1 && dc >= 0 && dc <= 1;
        const inMid = dr >= -1 && dr <= 2 && dc >= -1 && dc <= 2;
        const v = inCore ? SCORE_CORE : inMid ? SCORE_MID : SCORE_OUTER;
        grid[r][c] += v;
      }
    }
  }
  function computeCrowdGrid(state) {
    const teamA = createMatrix();
    const teamB = createMatrix();
    const teamAOutfield = createMatrix();
    const teamBOutfield = createMatrix();
    for (const p of state.players) {
      const { col, row } = getInfluenceAnchor(p.x, p.y);
      if (p.team === "A") {
        applyInfluence(teamA, col, row);
        if (p.role !== "GK") applyInfluence(teamAOutfield, col, row);
      } else {
        applyInfluence(teamB, col, row);
        if (p.role !== "GK") applyInfluence(teamBOutfield, col, row);
      }
    }
    const crowd = createMatrix();
    for (let r = 0; r < GRID_ROWS; r++) {
      for (let c = 0; c < GRID_COLS; c++) {
        crowd[r][c] = teamA[r][c] + teamB[r][c];
      }
    }
    return { teamA, teamB, crowd, teamAOutfield, teamBOutfield };
  }
  function sampleCellSum(grid, x, y, radius = 1) {
    const { col, row } = getCellIndex(x, y);
    let total = 0;
    for (let dr = -radius; dr <= radius; dr++) {
      for (let dc = -radius; dc <= radius; dc++) {
        const r = row + dr, c = col + dc;
        if (r < 0 || r >= GRID_ROWS || c < 0 || c >= GRID_COLS) continue;
        total += grid[r][c];
      }
    }
    return total;
  }
  var SAMPLE_PER_PLAYER_3x3 = 17;
  function selfFootprintContribution(sampleX, sampleY, selfX, selfY, radius = 1) {
    const { col: sCol, row: sRow } = getCellIndex(sampleX, sampleY);
    const { col: aCol, row: aRow } = getInfluenceAnchor(selfX, selfY);
    let total = 0;
    for (let dr = -radius; dr <= radius; dr++) {
      for (let dc = -radius; dc <= radius; dc++) {
        const r = sRow + dr;
        const c = sCol + dc;
        if (r < 0 || r >= GRID_ROWS || c < 0 || c >= GRID_COLS) continue;
        const drP = r - aRow;
        const dcP = c - aCol;
        if (drP < -2 || drP > 3 || dcP < -2 || dcP > 3) continue;
        const inCore = drP >= 0 && drP <= 1 && dcP >= 0 && dcP <= 1;
        const inMid = drP >= -1 && drP <= 2 && dcP >= -1 && dcP <= 2;
        total += inCore ? SCORE_CORE : inMid ? SCORE_MID : SCORE_OUTER;
      }
    }
    return total;
  }
  function sampleCellSumExcluding(grid, sampleX, sampleY, selfX, selfY, radius = 1) {
    const sum = sampleCellSum(grid, sampleX, sampleY, radius);
    const self = selfFootprintContribution(sampleX, sampleY, selfX, selfY, radius);
    return Math.max(0, sum - self);
  }

  // src/GameEngine/Domain/PositionalAwareness.ts
  function tackleAngleModifier(tackler, holder) {
    const goalX = holder.attackDir === 1 ? PITCH_LENGTH : 0;
    const goalY = (GOAL_Y_MIN + GOAL_Y_MAX) / 2;
    const fx = goalX - holder.x;
    const fy = goalY - holder.y;
    const fLen = Math.hypot(fx, fy);
    const forwardX = fLen > 1e-3 ? fx / fLen : holder.attackDir;
    const forwardY = fLen > 1e-3 ? fy / fLen : 0;
    const tx = tackler.x - holder.x;
    const ty = tackler.y - holder.y;
    const tLen = Math.hypot(tx, ty);
    if (tLen < 0.01) return 0.3;
    const dot = tx / tLen * forwardX + ty / tLen * forwardY;
    if (dot > 0.5) return 0.3;
    if (dot < -0.5) return -0.3;
    return 0.1;
  }
  function getInterceptionPerpDist(defender, ballPos, receiver, corridor) {
    const vx = receiver.x - ballPos.x;
    const vy = receiver.y - ballPos.y;
    const lenSq = vx * vx + vy * vy;
    if (lenSq < 0.01) return null;
    const ox = defender.x - ballPos.x;
    const oy = defender.y - ballPos.y;
    const t = (ox * vx + oy * vy) / lenSq;
    if (t < 0.05 || t > 0.95) return null;
    const nearX = ballPos.x + t * vx;
    const nearY = ballPos.y + t * vy;
    const perpDist = Math.sqrt((defender.x - nearX) ** 2 + (defender.y - nearY) ** 2);
    return perpDist <= corridor ? perpDist : null;
  }

  // src/GameEngine/Infrastructure/ActionOutcomes.ts
  var SHOT_SPEED = 2;
  var TACKLE_COOLDOWN = 1.2;
  var CARRY_ACCEL_SPEED_BOOST = 0.8;
  var TACKLE_RANGE = 2;
  var BASE_INTERCEPTION_CORRIDOR = 3;
  var SPEED_CORRIDOR_FACTOR = 2;
  var ACCEL_CORRIDOR_FACTOR = 2;
  var MAX_INTERCEPTION_CORRIDOR = BASE_INTERCEPTION_CORRIDOR + SPEED_CORRIDOR_FACTOR + ACCEL_CORRIDOR_FACTOR;
  function playerInterceptionCorridor(player) {
    const { speed, acceleration } = player.runtimeStats.withoutBall;
    return BASE_INTERCEPTION_CORRIDOR + speed * SPEED_CORRIDOR_FACTOR + acceleration * ACCEL_CORRIDOR_FACTOR;
  }
  var DUEL_RECOVERY_SPEED_FACTOR = 0.35;
  var DUEL_TACKLE_WIN_RECOVERY = 0.3;
  var DUEL_TACKLE_LOSS_RECOVERY = 1.5;
  var DUEL_TACKLE_FAILED_RECOVERY = 1;
  var DUEL_DRIBBLE_WIN_RECOVERY = 0.4;
  var DUEL_DRIBBLE_LOSS_RECOVERY = 1;
  function computeShotAim(shooter) {
    const { shootAccuracy } = shooter.runtimeStats.withBall;
    const toX = shooter.attackDir === 1 ? PITCH_LENGTH : 0;
    const spread = (GOAL_Y_MAX - GOAL_Y_MIN) * (1 - shootAccuracy);
    const aimCenter = (GOAL_Y_MIN + GOAL_Y_MAX) / 2;
    const halfRange = (GOAL_Y_MAX - GOAL_Y_MIN) / 2 + spread;
    const toY = aimCenter + (Math.random() * 2 - 1) * halfRange;
    return { toX, toY };
  }
  function computeOpenAngle(sx, sy, goalX) {
    const ax = goalX - sx, ay = GOAL_Y_MIN - sy;
    const bx = goalX - sx, by = GOAL_Y_MAX - sy;
    const dot = ax * bx + ay * by;
    const cross = Math.abs(ax * by - ay * bx);
    return Math.atan2(cross, dot);
  }
  var MAX_OPEN_ANGLE = Math.PI / 4;
  var XG_DIST_SCALE = 40;
  var XG_DIST_POWER = 10;
  var XG_PRESS_RADIUS = 5;
  var XG_PRESSURE_SCALE = 0.6;
  var XG_PRESSURE_FLOOR = 0.1;
  var GK_DISTANCE_SCALE = 20;
  var SHOOTER_EFFECT_MIN = 0.85;
  var SHOOTER_EFFECT_MAX = 1.2;
  var GK_EFFECT_MIN = 0.55;
  var GK_EFFECT_MAX = 0.9;
  var GK_MIN_COME_OUT = 0.5;
  var GK_MAX_COME_OUT = 6;
  var GK_COME_OUT_DIST = 20;
  var GK_MAX_POSITION_DEVIATION = 8;
  function clamp(v, lo, hi) {
    return v < lo ? lo : v > hi ? hi : v;
  }
  function computeXG(dist, openAngle, pressure) {
    const distFactor = Math.exp(-Math.pow(dist / XG_DIST_SCALE, XG_DIST_POWER));
    const angleFactor = clamp(openAngle / MAX_OPEN_ANGLE, 0.2, 1);
    const pressureFactor = clamp(1 - pressure * XG_PRESSURE_SCALE, XG_PRESSURE_FLOOR, 1);
    return clamp(distFactor * angleFactor * pressureFactor, 0, 1);
  }
  function computeWeightedPressure(shooter, defenders) {
    const attStr = (shooter.runtimeStats.withBall.strength || 0.5) * 10;
    const attStr2 = attStr * attStr || 0.01;
    let total = 0;
    for (const def of defenders) {
      if (def.recoveryTime > 0) continue;
      const d = Math.hypot(def.x - shooter.x, def.y - shooter.y);
      if (d >= XG_PRESS_RADIUS) continue;
      const linear = 1 - d / XG_PRESS_RADIUS;
      const distFactor = linear * linear;
      const defStr = (def.runtimeStats.withoutBall.strength || 0.5) * 10;
      const defStr2 = defStr * defStr;
      const strengthRatio = defStr2 / (defStr2 + attStr2);
      total += distFactor * strengthRatio;
    }
    return total;
  }
  function computeShooterEffect(shooter) {
    const val = SHOOTER_EFFECT_MIN + shooter.runtimeStats.withBall.shootAccuracy * (SHOOTER_EFFECT_MAX - SHOOTER_EFFECT_MIN) / 0.95;
    return clamp(val, SHOOTER_EFFECT_MIN, SHOOTER_EFFECT_MAX);
  }
  function computeGKPositionQuality(gk, ballPos) {
    const goalX = gk.attackDir === 1 ? 0 : PITCH_LENGTH;
    const goalCenterY = (GOAL_Y_MIN + GOAL_Y_MAX) / 2;
    const dx = ballPos.x - goalX;
    const dy = ballPos.y - goalCenterY;
    const dist = Math.sqrt(dx * dx + dy * dy);
    if (dist < 0.01) return 1;
    const comeOut = GK_MIN_COME_OUT + (GK_MAX_COME_OUT - GK_MIN_COME_OUT) * Math.max(0, 1 - dist / GK_COME_OUT_DIST);
    const optX = goalX + dx / dist * comeOut;
    const optY = goalCenterY + dy / dist * comeOut;
    const deviation = Math.hypot(gk.x - optX, gk.y - optY);
    return Math.max(0, 1 - deviation / GK_MAX_POSITION_DEVIATION);
  }
  function computeGKEffect(gk, distToGoal, ballPos) {
    const closeWeight = clamp(1 - distToGoal / GK_DISTANCE_SCALE, 0, 1);
    const farWeight = 1 - closeWeight;
    const { gkPositioning, gkReflex, gkDiving } = gk.runtimeStats.withoutBall;
    const posQuality = computeGKPositionQuality(gk, ballPos);
    const gkSkill = gkPositioning * posQuality * 0.5 + (gkReflex * closeWeight + gkDiving * farWeight) * 0.5;
    return clamp(1 - gkSkill * 0.45, GK_EFFECT_MIN, GK_EFFECT_MAX);
  }
  function resolveShot(shooter, gk, shot) {
    const inPosts = shot.toY >= GOAL_Y_MIN && shot.toY <= GOAL_Y_MAX;
    if (!inPosts) return { isGoal: false, goalChance: 0, inPosts };
    const shooterEffect = computeShooterEffect(shooter);
    const gkEffect = gk ? computeGKEffect(gk, Math.hypot(shooter.x - shot.toX, shooter.y - shot.toY), { x: shooter.x, y: shooter.y }) : 1;
    const goalChance = clamp(shot.xg * shooterEffect * gkEffect, 0, 1);
    return { isGoal: Math.random() < goalChance, goalChance, inPosts };
  }
  var DRIBBLE_ATTEMPT_RANGE = 8;
  var DRIBBLE_RESOLUTION_RANGE = 2;
  var DRIBBLE_MIN_BIAS = 0.25;
  function resolveDribble(attacker, defender, pressingLoad = 0) {
    const holderStrength = attacker.runtimeStats.withBall.strength ?? 0.5;
    const suppression = pressingLoad * (1 - holderStrength);
    const effectiveDribbling = attacker.runtimeStats.withBall.dribbling * (1 - suppression);
    const attackerScore = effectiveDribbling;
    const defenderScore = defender.runtimeStats.withoutBall.tackling * 0.85;
    const winProb = attackerScore / (attackerScore + defenderScore + 1e-3);
    return { attackerWins: Math.random() < winProb, winProb };
  }
  function resolveLooseBallDuel(a, b, arrivalGap) {
    const score = (p, distAdv) => {
      const wb = p.runtimeStats.withBall;
      const wnb = p.runtimeStats.withoutBall;
      const arrivalBonus = distAdv ? Math.max(0, 0.1 * (1 - Math.min(1, arrivalGap / 2))) : 0;
      return (wnb.strength ?? 0.5) * 0.4 + wb.dribbling * 0.25 + wnb.acceleration * 0.2 + arrivalBonus + 0.15;
    };
    const sA = score(a, true);
    const sB = score(b, false);
    const probA = sA / (sA + sB + 1e-3);
    return { winnerId: Math.random() < probA ? a.id : b.id, probA };
  }
  function resolveTackle(tackler, holder, pressingLoad = 0) {
    const base = tackler.runtimeStats.withoutBall.tackleChance;
    const rawAngle = tackleAngleModifier(tackler, holder);
    const defStr = tackler.runtimeStats.withoutBall.strength ?? 0.5;
    const attStr = holder.runtimeStats.withBall.strength ?? 0.5;
    const strengthAdv = Math.max(-1, Math.min(1, defStr - attStr));
    const FRONT_BONUS = 0.3;
    const gap = FRONT_BONUS - rawAngle;
    const angleMod = rawAngle + strengthAdv * gap * 0.5;
    const holderStrength = holder.runtimeStats.withBall.strength ?? 0.5;
    const suppression = pressingLoad * (1 - holderStrength);
    const effectiveDribbling = holder.runtimeStats.withBall.dribbling * (1 - suppression);
    const dribbleReduction = 1 - effectiveDribbling * 0.4;
    const MAX_PRESS_TACKLE_BONUS = 0.2;
    const pressBonus = suppression * MAX_PRESS_TACKLE_BONUS;
    const chance = Math.max(0, Math.min(1, (base + angleMod + pressBonus) * dribbleReduction));
    const success = Math.random() < chance;
    return { success, chance };
  }
  function resolveInterception(interceptor, perpDist, corridor, passerSkill = 0) {
    const baseChance = interceptor.runtimeStats.withoutBall.interceptionChance;
    const distFactor = Math.sqrt(Math.max(0, 1 - perpDist / corridor));
    const passerFactor = 1 - passerSkill * 0.4;
    const chance = baseChance * distFactor * passerFactor;
    const success = Math.random() < chance;
    return { success, chance };
  }

  // src/GameEngine/Domain/DefensivePositioning.ts
  var PITCH_CENTER_Y = 37;
  var PRESS_RANGE_TACTIC_DELTA_YARDS = {
    low_block: -4,
    mid_block: 0,
    high_press: 4
  };
  function effectivePressingStyle(team, intent) {
    const baseStyle = getDefenseTacticKeys(team).pressingStyle;
    return getPressingStyleOverride(intent) ?? baseStyle;
  }
  function outOfZoneDistance(pos, bounds) {
    const dx = Math.max(0, bounds.minX - pos.x, pos.x - bounds.maxX);
    const dy = Math.max(0, bounds.minY - pos.y, pos.y - bounds.maxY);
    return Math.hypot(dx, dy);
  }
  function effectivePressRange(player, intent = "balanced") {
    const base = player.runtimeStats.withoutBall.pressRange;
    const pressingStyle = effectivePressingStyle(player.team, intent);
    return base + PRESS_RANGE_TACTIC_DELTA_YARDS[pressingStyle];
  }
  var _intentCache = {};
  var DEPTH_OFFSET_BASE = 10;
  var DEPTH_OFFSET_RANGE = 40;
  var X_TRACK_WEIGHT = 0.6;
  var MARK_FAR_DISTANCE = 15;
  var OUT_OF_ZONE_RANGE = 15;
  var OUT_OF_ZONE_PENALTY_MAX = 0.5;
  var ASSIGN_ZONE_COST_WEIGHT = 0.5;
  var MARK_PASS_REACH = 25;
  var FRONT_DEF_LATERAL_LIMIT = 25;
  var FRONT_DEF_DEPTH_LIMIT = 40;
  var MARK_ROLE_PRIORITY = {
    Defender: 0,
    Midfielder: 1,
    Forward: 2
  };
  function assignMarkTargets(allPlayers, defendingTeam, crowdGrid = null) {
    const defenders = allPlayers.filter((p) => p.team === defendingTeam && p.role !== "GK");
    const opponents = allPlayers.filter((p) => p.team !== defendingTeam && p.role !== "GK");
    if (defenders.length === 0 || opponents.length === 0) return /* @__PURE__ */ new Map();
    const oppDangerById = /* @__PURE__ */ new Map();
    {
      const cfg = getDefenseConfig(defendingTeam);
      const defAttackDir = defenders[0].attackDir;
      const defGoalX = defAttackDir === 1 ? 0 : PITCH_LENGTH;
      const attackerOutfield = crowdGrid ? defendingTeam === "A" ? crowdGrid.teamBOutfield : crowdGrid.teamAOutfield : null;
      for (const opp of opponents) {
        oppDangerById.set(opp.id, computeOppDanger(opp, defGoalX, cfg.THREAT_HORIZON, attackerOutfield));
      }
    }
    const sortedDefenders = [...defenders].sort((a, b) => {
      const pa = MARK_ROLE_PRIORITY[a.mainRole] ?? 9;
      const pb = MARK_ROLE_PRIORITY[b.mainRole] ?? 9;
      return pa - pb;
    });
    const assignments = /* @__PURE__ */ new Map();
    const assignedOpps = /* @__PURE__ */ new Set();
    for (const def of sortedDefenders) {
      let bestOppId = -1;
      let bestCost2 = Infinity;
      for (const opp of opponents) {
        if (assignedOpps.has(opp.id)) continue;
        const cost = markAssignmentCost(def, opp, oppDangerById.get(opp.id) ?? 0);
        if (cost < bestCost2) {
          bestCost2 = cost;
          bestOppId = opp.id;
        }
      }
      if (bestOppId !== -1) {
        assignments.set(def.id, bestOppId);
        assignedOpps.add(bestOppId);
      }
    }
    const playerById = new Map(allPlayers.map((p) => [p.id, p]));
    const defIds = [...assignments.keys()];
    const MAX_SWAP_PASSES = 20;
    let improved = true;
    let passCount = 0;
    let bestCost = computeAssignmentCost(assignments, playerById, defIds, oppDangerById);
    while (improved && passCount < MAX_SWAP_PASSES) {
      improved = false;
      passCount++;
      for (let i = 0; i < defIds.length; i++) {
        for (let j = i + 1; j < defIds.length; j++) {
          const defA = playerById.get(defIds[i]);
          const defB = playerById.get(defIds[j]);
          const oppAId = assignments.get(defIds[i]);
          const oppBId = assignments.get(defIds[j]);
          const oppA = playerById.get(oppAId);
          const oppB = playerById.get(oppBId);
          const currentCost = markAssignmentCost(defA, oppA) + markAssignmentCost(defB, oppB);
          const swappedCost = markAssignmentCost(defA, oppB) + markAssignmentCost(defB, oppA);
          if (swappedCost < currentCost - 1e-6) {
            assignments.set(defIds[i], oppBId);
            assignments.set(defIds[j], oppAId);
            improved = true;
          }
        }
      }
      const newCost = computeAssignmentCost(assignments, playerById, defIds, oppDangerById);
      if (!(newCost < bestCost - 1e-6)) break;
      bestCost = newCost;
    }
    return assignments;
  }
  function markAssignmentCost(def, opp, oppDanger = 0) {
    const dx = def.x - opp.x;
    const dy = def.y - opp.y;
    const distSq2 = dx * dx + dy * dy;
    const outDist = outOfZoneDistance(opp, def.bounds);
    return distSq2 + outDist * outDist * ASSIGN_ZONE_COST_WEIGHT - oppDanger * CROWD_AWARE_DEFENSE.ASSIGN_DANGER_DISCOUNT;
  }
  function computeAssignmentCost(assignments, playerById, defIds, oppDangerById) {
    let total = 0;
    for (const defId of defIds) {
      const def = playerById.get(defId);
      const oppId = assignments.get(defId);
      if (oppId === void 0) continue;
      const opp = playerById.get(oppId);
      if (!def || !opp) continue;
      total += markAssignmentCost(def, opp, oppDangerById.get(opp.id) ?? 0);
    }
    return total;
  }
  function computeOppDanger(opp, defendingTeamGoalX, threatHorizon, attackerOutfield) {
    const distFromOwnGoal = Math.abs(opp.x - defendingTeamGoalX);
    const threat = Math.max(0, 1 - distFromOwnGoal / threatHorizon);
    if (threat <= 0) return 0;
    let isolation = 0.5;
    if (attackerOutfield) {
      const extra = sampleCellSumExcluding(attackerOutfield, opp.x, opp.y, opp.x, opp.y, 1);
      isolation = Math.max(0, 1 - extra / CROWD_AWARE_DEFENSE.ISOLATION_FULL_RANGE);
    }
    return threat * isolation;
  }
  function computeDefensiveShapeAnchor(player, ballPos, formation, cfg) {
    const base = resolveBasePosition(player.slotIndex, player.attackDir, formation, "defending");
    const ownGoalX = player.attackDir === 1 ? 0 : PITCH_LENGTH;
    let rawX = base.x;
    if (player.role !== "GK") {
      const depthOffset = (1 - cfg.DEFENSIVE_LINE_HEIGHT) * DEPTH_OFFSET_RANGE + DEPTH_OFFSET_BASE;
      const distBallFromOwnGoal = Math.abs(ballPos.x - ownGoalX);
      const ballDistScale = Math.min(1, distBallFromOwnGoal / 55);
      const scaledDepthOffset = depthOffset * ballDistScale;
      const ballLineX = ballPos.x - player.attackDir * scaledDepthOffset;
      rawX += (ballLineX - rawX) * X_TRACK_WEIGHT;
    }
    const blockShiftY = (ballPos.y - base.y) * cfg.BLOCK_SHIFT_WEIGHT * 0.15;
    let rawY = base.y + blockShiftY;
    rawY += (PITCH_CENTER_Y - rawY) * cfg.HORIZONTAL_COMPACTNESS * 0.12;
    const ballSide = ballPos.x - ownGoalX;
    if (Math.abs(ballSide) > 0.1) {
      const laneTarget = ownGoalX + ballSide * 0.7;
      rawX += (laneTarget - rawX) * cfg.LANE_BLOCK_WEIGHT * 0.15;
    }
    return { x: rawX, y: rawY };
  }
  function computeTrackMarkTarget(shapeAnchor, player, ballHolder, markTarget, cfg) {
    const ownGoalX = player.attackDir === 1 ? 0 : PITCH_LENGTH;
    const distFromOwnGoal = Math.abs(markTarget.x - ownGoalX);
    const threat = Math.max(0, 1 - distFromOwnGoal / cfg.THREAT_HORIZON);
    const threatCurved = 1 - Math.pow(1 - threat, 1.5);
    const laneT = cfg.MARK_LANE_T_FAR + (cfg.MARK_LANE_T_CLOSE - cfg.MARK_LANE_T_FAR) * threatCurved;
    const laneX = ballHolder.x + (markTarget.x - ballHolder.x) * laneT;
    const laneY = ballHolder.y + (markTarget.y - ballHolder.y) * laneT;
    const targetX = markTarget.x + (laneX - markTarget.x) * threat;
    const targetY = markTarget.y + (laneY - markTarget.y) * threat;
    let pull = cfg.MARK_PULL_MIN + (cfg.MARK_PULL_MAX - cfg.MARK_PULL_MIN) * threatCurved;
    const markDist = Math.hypot(markTarget.x - player.x, markTarget.y - player.y);
    if (markDist > MARK_FAR_DISTANCE) {
      pull = Math.min(cfg.MARK_PULL_MAX, pull * 1.3);
    }
    const rawX = shapeAnchor.x + (targetX - shapeAnchor.x) * pull;
    const rawY = shapeAnchor.y + (targetY - shapeAnchor.y) * pull;
    return { x: rawX, y: rawY, threat, pull };
  }
  function computeCarryLaneIntercept(player, ballHolder, ownGoalX, lookahead) {
    const goalDx = ownGoalX - ballHolder.x;
    const dist = Math.abs(goalDx);
    if (dist < 0.01) return { x: ballHolder.x, y: ballHolder.y };
    const ndx = goalDx / dist;
    const projX = ballHolder.x + ndx * lookahead;
    const projY = ballHolder.y;
    return {
      x: projX,
      y: projY * 0.7 + player.y * 0.3
    };
  }
  function computeFrontBlocker(player, ballHolder, allPlayers) {
    const count = allPlayers.filter((p) => {
      if (p.team !== player.team) return false;
      if (p.role === "GK") return false;
      if (p.id === player.id) return false;
      const isGoalSide = player.attackDir === 1 ? p.x < ballHolder.x : p.x > ballHolder.x;
      if (!isGoalSide) return false;
      const lateralDist = Math.abs(p.y - ballHolder.y);
      if (lateralDist > FRONT_DEF_LATERAL_LIMIT) return false;
      const depth = Math.abs(p.x - ballHolder.x);
      if (depth > FRONT_DEF_DEPTH_LIMIT) return false;
      return true;
    }).length;
    return Math.min(1, count / 2);
  }
  function computeCarryLaneUrgency(holderThreat, holderInMyCorridor, frontBlocker, canGetGoalSideOfHolder) {
    let urgency = holderThreat * 0.35;
    if (holderInMyCorridor) urgency += 0.25;
    urgency += (1 - frontBlocker) * 0.7;
    if (canGetGoalSideOfHolder) urgency += 0.1;
    return Math.min(1, urgency);
  }
  function buildDefensiveIntentContext(player, ballHolder, markTarget, allPlayers, formation, ballPos, cfg, crowdGrid, teamIntent) {
    const ownGoalX = player.attackDir === 1 ? 0 : PITCH_LENGTH;
    const shapeAnchor = formation ? computeDefensiveShapeAnchor(player, ballPos, formation, cfg) : { x: player.x, y: player.y };
    const distToHolder = ballHolder ? Math.hypot(ballHolder.x - player.x, ballHolder.y - player.y) : Infinity;
    const distToMark = markTarget ? Math.hypot(markTarget.x - player.x, markTarget.y - player.y) : Infinity;
    const holderThreat = ballHolder ? Math.max(0, 1 - Math.abs(ballHolder.x - ownGoalX) / cfg.THREAT_HORIZON) : 0;
    const markThreat = markTarget ? Math.max(0, 1 - Math.abs(markTarget.x - ownGoalX) / cfg.THREAT_HORIZON) : 0;
    const holderInMyCorridor = ballHolder != null && Math.abs(ballHolder.y - player.y) < DEFENSIVE_INTENT_CONFIG.CORRIDOR_HALF_WIDTH;
    const canGetGoalSideOfHolder = ballHolder != null && (player.attackDir === 1 ? player.x <= ballHolder.x : player.x >= ballHolder.x);
    const frontBlocker = ballHolder != null ? computeFrontBlocker(player, ballHolder, allPlayers) : 0;
    const markIsGoalSideDanger = markTarget != null && (player.attackDir === 1 ? markTarget.x < player.x : markTarget.x > player.x);
    const markIsPassReachable = markTarget != null && ballHolder != null && Math.hypot(markTarget.x - ballHolder.x, markTarget.y - ballHolder.y) < MARK_PASS_REACH;
    const markDistFactor = markTarget != null && isFinite(distToMark) ? Math.min(1, Math.max(0, (distToMark - MARK_FAR_DISTANCE) / 20)) : 0;
    const carryLaneUrgency = computeCarryLaneUrgency(
      holderThreat,
      holderInMyCorridor,
      frontBlocker,
      canGetGoalSideOfHolder
    );
    const isBlockingCarryLane = ballHolder != null && canGetGoalSideOfHolder && Math.abs(player.y - ballHolder.y) < DEFENSIVE_INTENT_CONFIG.CARRY_BLOCK_WIDTH;
    let pressLoad = 0;
    let effectivePressLoad = 0;
    let markDangerScore = 0;
    if (crowdGrid && ballHolder) {
      const defenderOutfield = player.team === "A" ? crowdGrid.teamAOutfield : crowdGrid.teamBOutfield;
      pressLoad = sampleCellSumExcluding(defenderOutfield, ballHolder.x, ballHolder.y, player.x, player.y, 1);
    }
    if (ballHolder) {
      effectivePressLoad = computeEffectivePressLoad(player, ballHolder, allPlayers);
    }
    if (markTarget) {
      const attackerOutfield = crowdGrid ? player.team === "A" ? crowdGrid.teamBOutfield : crowdGrid.teamAOutfield : null;
      markDangerScore = computeOppDanger(markTarget, ownGoalX, cfg.THREAT_HORIZON, attackerOutfield);
    }
    const roleWeights = roleEngine(player.role).defensiveIntentWeights;
    return {
      player,
      ballHolder,
      markTarget,
      shapeAnchor,
      cfg,
      allPlayers,
      formation,
      ballPos,
      ownGoalX,
      teamIntent,
      distToHolder,
      distToMark,
      holderThreat,
      markThreat,
      holderInMyCorridor,
      canGetGoalSideOfHolder,
      frontBlocker,
      markIsGoalSideDanger,
      markIsPassReachable,
      markDistFactor,
      carryLaneUrgency,
      isBlockingCarryLane,
      rolePressBias: roleWeights.press_holder,
      roleCarryLaneBias: roleWeights.step_into_carry_lane,
      roleMarkBias: roleWeights.track_mark,
      pressLoad,
      effectivePressLoad,
      markDangerScore
    };
  }
  function computeEffectivePressLoad(player, ballHolder, allPlayers) {
    const {
      PRESS_LOAD_RADIUS,
      PRESS_LOAD_ALONG_FULL,
      PRESS_LOAD_LATERAL_RANGE,
      PRESS_LOAD_PER_PLAYER
    } = CROWD_AWARE_DEFENSE;
    const ownGoalX = player.attackDir === 1 ? 0 : PITCH_LENGTH;
    const goalCenterY = (GOAL_Y_MIN + GOAL_Y_MAX) / 2;
    const gx = ownGoalX - ballHolder.x;
    const gy = goalCenterY - ballHolder.y;
    const gLen = Math.hypot(gx, gy);
    if (gLen < 1e-6) return 0;
    const goalDirX = gx / gLen;
    const goalDirY = gy / gLen;
    let load = 0;
    for (const d of allPlayers) {
      if (d.team !== player.team) continue;
      if (d.id === player.id) continue;
      if (d.role === "GK") continue;
      const dx = d.x - ballHolder.x;
      const dy = d.y - ballHolder.y;
      const dist = Math.hypot(dx, dy);
      if (dist >= PRESS_LOAD_RADIUS) continue;
      const along = dx * goalDirX + dy * goalDirY;
      const lateral = Math.abs(dx * -goalDirY + dy * goalDirX);
      const alongFactor = Math.max(0, Math.min(1, along / PRESS_LOAD_ALONG_FULL));
      const lateralFactor = Math.max(0, 1 - lateral / PRESS_LOAD_LATERAL_RANGE);
      const effectiveness = alongFactor * lateralFactor;
      if (effectiveness <= 0) continue;
      const proximity = 1 - dist / PRESS_LOAD_RADIUS;
      load += proximity * effectiveness * PRESS_LOAD_PER_PLAYER;
    }
    return load;
  }
  function pressSaturationFactor(pressLoad, distToHolder, pressRangeYds) {
    const {
      PRESS_SAT_THRESHOLD,
      PRESS_SAT_PER_PLAYER,
      PRESS_SAT_DAMP_PER,
      PRESS_SAT_FLOOR
    } = CROWD_AWARE_DEFENSE;
    if (pressLoad <= PRESS_SAT_THRESHOLD) return 1;
    const excess = (pressLoad - PRESS_SAT_THRESHOLD) / PRESS_SAT_PER_PLAYER;
    const proximityFactor = Math.max(0, Math.min(1, distToHolder / Math.max(pressRangeYds, 1e-6)));
    const damping = 1 - excess * proximityFactor * PRESS_SAT_DAMP_PER;
    return Math.max(PRESS_SAT_FLOOR, damping);
  }
  function scoreHoldShapeIntent(ctx, w, press, line, patienceT) {
    let s = w.hold_shape * press.hold_shape * line.hold_shape;
    if (ctx.holderThreat < 0.25) s *= 1.15;
    if (ctx.markTarget) {
      const nearGoalFactor = Math.max(0.35, 1 - ctx.markThreat * 0.65);
      s *= nearGoalFactor;
    }
    if (ctx.holderInMyCorridor && ctx.distToHolder < 20) s *= 0.75;
    s *= 1 - patienceT * patienceT * POSSESSION_PATIENCE.SHAPE_PENALTY_MAX;
    return s;
  }
  function scoreTrackMarkIntent(ctx, w, press, line) {
    let s = w.track_mark * press.track_mark * line.track_mark;
    s *= 0.6 + ctx.markThreat * 0.4;
    if (ctx.markDistFactor > 0) s *= 1 + ctx.markDistFactor * 0.5;
    if (ctx.markIsGoalSideDanger) s *= 1.2;
    if (ctx.markIsPassReachable) s *= 1.15;
    if (!ctx.markTarget) s *= 0.2;
    s *= Math.max(0.5, 1 - ctx.carryLaneUrgency * 0.35);
    if (ctx.markTarget) {
      const outDist = outOfZoneDistance(ctx.markTarget, ctx.player.bounds);
      if (outDist > 0) {
        const zonePenalty = Math.min(1, outDist / OUT_OF_ZONE_RANGE);
        const threatRelief = 1 - ctx.markThreat;
        const effectivePenalty = zonePenalty * threatRelief * OUT_OF_ZONE_PENALTY_MAX;
        s *= 1 - effectivePenalty;
      }
    }
    s *= 1 + ctx.markDangerScore * CROWD_AWARE_DEFENSE.MARK_DANGER_BOOST_MAX;
    return s;
  }
  function scorePressHolderIntent(ctx, w, press, line, pressRangeYds, holderIsMyMark, patienceT, rawPatienceT) {
    let s = w.press_holder * press.press_holder * line.press_holder;
    const effectiveOpportunisticRange = DEFENSIVE_INTENT_CONFIG.OPPORTUNISTIC_PRESS_RANGE + rawPatienceT * rawPatienceT * DEFENSIVE_INTENT_CONFIG.PATIENCE_OPPORTUNISTIC_BONUS;
    const opportunisticPress = ctx.distToHolder < effectiveOpportunisticRange;
    if (!ctx.ballHolder || !holderIsMyMark && !ctx.isBlockingCarryLane && !opportunisticPress) return 0;
    const maxPressRange = opportunisticPress ? Math.max(pressRangeYds, effectiveOpportunisticRange) : pressRangeYds;
    if (ctx.distToHolder > maxPressRange) return 0;
    const { DISTANCE_AT_EDGE, DISTANCE_ON_HOLDER, INTENT_SCALE } = PRESS_HOLDER_SCORING;
    const r = Math.max(maxPressRange, 1e-6);
    const edgeToHolderT = ctx.distToHolder / r;
    const distanceFactor = DISTANCE_AT_EDGE + (DISTANCE_ON_HOLDER - DISTANCE_AT_EDGE) * (1 - edgeToHolderT);
    s *= distanceFactor;
    s *= 0.25 + ctx.holderThreat * 0.75;
    s *= INTENT_SCALE;
    s *= 1 + patienceT * patienceT * POSSESSION_PATIENCE.PRESS_BOOST_MAX;
    {
      const goalX = ctx.ballHolder.attackDir === 1 ? PITCH_LENGTH : 0;
      const goalY = (GOAL_Y_MIN + GOAL_Y_MAX) / 2;
      const fx = goalX - ctx.ballHolder.x;
      const fy = goalY - ctx.ballHolder.y;
      const fLen = Math.hypot(fx, fy);
      const forwardX = fLen > 1e-3 ? fx / fLen : ctx.ballHolder.attackDir;
      const forwardY = fLen > 1e-3 ? fy / fLen : 0;
      const dx = ctx.player.x - ctx.ballHolder.x;
      const dy = ctx.player.y - ctx.ballHolder.y;
      const along = dx * forwardX + dy * forwardY;
      const catchabilityFactor = Math.max(
        DEFENSIVE_INTENT_CONFIG.PRESS_CATCHABILITY_FLOOR,
        Math.min(1, 1 + along / DEFENSIVE_INTENT_CONFIG.PRESS_CATCHABILITY_FALLOFF)
      );
      s *= catchabilityFactor;
    }
    s *= pressSaturationFactor(ctx.pressLoad, ctx.distToHolder, pressRangeYds);
    return s;
  }
  function scoreStepIntoCarryLaneIntent(ctx, w, press, line) {
    if (!ctx.ballHolder) return { score: 0, carryLaneBonus: 0 };
    if (ctx.isBlockingCarryLane) {
      return { score: 0, carryLaneBonus: 0 };
    }
    let s = w.step_into_carry_lane * press.step_into_carry_lane * line.step_into_carry_lane;
    s *= 0.1 + ctx.holderThreat * 0.9;
    s *= Math.max(0.1, 1 - ctx.frontBlocker * 0.9);
    if (!ctx.holderInMyCorridor) s *= Math.min(1, 0.4 + ctx.holderThreat * 0.6);
    if (ctx.canGetGoalSideOfHolder) {
      s *= 1.3;
    } else {
      const yardsBeind = Math.abs(ctx.ballHolder.x - ctx.player.x);
      const behindPenalty = Math.max(0.2, 1 - yardsBeind / 20);
      s *= behindPenalty;
    }
    const carryLaneBonus = 0.4;
    s *= 1.4;
    s *= pressSaturationFactor(ctx.effectivePressLoad, ctx.distToHolder, effectivePressRange(ctx.player, ctx.teamIntent));
    return { score: s, carryLaneBonus };
  }
  function selectDefensiveIntent(ctx, possessionTime) {
    const tacticKeys = getDefenseTacticKeys(ctx.player.team);
    const pressingStyle = effectivePressingStyle(ctx.player.team, ctx.teamIntent);
    const pressMult = INTENT_PRESSING_STYLE[pressingStyle];
    const lineMult = INTENT_DEFENSIVE_LINE[tacticKeys.defensiveLine];
    const pressRangeYds = effectivePressRange(ctx.player, ctx.teamIntent);
    const holderIsMyMark = ctx.ballHolder != null && ctx.markTarget != null && ctx.ballHolder.id === ctx.markTarget.id;
    const w = roleEngine(ctx.player.role).defensiveIntentWeights;
    const rawPatienceT = Math.min(1, possessionTime / POSSESSION_PATIENCE.BASE_SECONDS);
    const proximityFactor = Number.isFinite(ctx.distToHolder) ? Math.max(0, 1 - ctx.distToHolder / DEFENSIVE_INTENT_CONFIG.PATIENCE_INFLUENCE_RADIUS) : 0;
    const patienceT = rawPatienceT * proximityFactor;
    const holdShapeScore = scoreHoldShapeIntent(ctx, w, pressMult, lineMult, patienceT);
    const trackMarkScore = scoreTrackMarkIntent(ctx, w, pressMult, lineMult);
    const pressHolderScore = scorePressHolderIntent(ctx, w, pressMult, lineMult, pressRangeYds, holderIsMyMark, patienceT, rawPatienceT);
    const { score: stepIntoCarryLaneScore, carryLaneBonus } = scoreStepIntoCarryLaneIntent(ctx, w, pressMult, lineMult);
    const scores = {
      hold_shape: holdShapeScore,
      track_mark: trackMarkScore,
      press_holder: pressHolderScore,
      step_into_carry_lane: stepIntoCarryLaneScore
    };
    let best = "hold_shape";
    let bestScore = -Infinity;
    const order = [
      "press_holder",
      "step_into_carry_lane",
      "track_mark",
      "hold_shape"
    ];
    for (const intent of order) {
      if (scores[intent] > bestScore) {
        bestScore = scores[intent];
        best = intent;
      }
    }
    return { intent: best, scores, carryLaneBonus };
  }
  function evaluateDefensiveDecision(player, ballHolder, allPlayers, possessionTime, crowdGrid = null, teamIntent = "balanced") {
    const cfg = getDefenseConfig(player.team);
    const markAssignments = assignMarkTargets(allPlayers, player.team, crowdGrid);
    const markTargetId = markAssignments.get(player.id);
    const markTarget = markTargetId !== void 0 ? allPlayers.find((p) => p.id === markTargetId) ?? null : null;
    const ctx = buildDefensiveIntentContext(
      player,
      ballHolder,
      markTarget,
      allPlayers,
      null,
      { x: ballHolder.x, y: ballHolder.y },
      cfg,
      crowdGrid,
      teamIntent
    );
    const { intent, scores, carryLaneBonus } = selectDefensiveIntent(ctx, possessionTime);
    _intentCache[player.id] = intent;
    if (isDebugEnabled()) {
      gameBus.emit("defensiveScores", {
        playerId: player.id,
        playerName: player.name,
        chosenIntent: intent,
        scores,
        holderThreat: ctx.holderThreat,
        markThreat: ctx.markThreat,
        carryLaneBonus
      });
    }
    switch (intent) {
      case "press_holder":
        return { type: "press", targetId: ballHolder.id };
      case "track_mark":
        return { type: "track_mark", markTargetId: markTargetId ?? -1 };
      case "hold_shape":
        return { type: "hold_shape" };
      case "step_into_carry_lane":
        return { type: "step_into_carry_lane" };
    }
  }
  function computeGKSemicirclePosition(gk, ballPos) {
    const goalX = gk.attackDir === 1 ? 0 : PITCH_LENGTH;
    const goalCenterY = (GOAL_Y_MIN + GOAL_Y_MAX) / 2;
    const dx = ballPos.x - goalX;
    const dy = ballPos.y - goalCenterY;
    const dist = Math.sqrt(dx * dx + dy * dy);
    const comeOut = GK_MIN_COME_OUT + (GK_MAX_COME_OUT - GK_MIN_COME_OUT) * Math.max(0, 1 - dist / GK_COME_OUT_DIST);
    let rawX;
    let rawY;
    if (dist > 0.01) {
      rawX = goalX + dx / dist * comeOut;
      rawY = goalCenterY + dy / dist * comeOut;
    } else {
      rawX = goalX + gk.attackDir * comeOut;
      rawY = goalCenterY;
    }
    const { bounds } = gk;
    return {
      x: Math.max(bounds.minX, Math.min(bounds.maxX, rawX)),
      y: Math.max(bounds.minY, Math.min(bounds.maxY, rawY))
    };
  }
  function computeDefensivePosition(player, ballPos, allPlayers, formation, ballHolderId, playerDecision, markTargetId) {
    const { bounds } = player;
    const cfg = getDefenseConfig(player.team);
    const ownGoalX = player.attackDir === 1 ? 0 : PITCH_LENGTH;
    if (player.role === "GK") {
      return computeGKSemicirclePosition(player, ballPos);
    }
    if (playerDecision === "tackle") {
      const anchor = computeDefensiveShapeAnchor(player, ballPos, formation, cfg);
      return {
        x: Math.max(bounds.minX, Math.min(bounds.maxX, anchor.x)),
        y: Math.max(bounds.minY, Math.min(bounds.maxY, anchor.y))
      };
    }
    const intent = _intentCache[player.id] ?? "hold_shape";
    const shapeAnchor = computeDefensiveShapeAnchor(player, ballPos, formation, cfg);
    const ballHolder = allPlayers.find((p) => p.id === ballHolderId) ?? null;
    const markTarget = markTargetId !== void 0 ? allPlayers.find((p) => p.id === markTargetId) ?? null : null;
    let rawX = shapeAnchor.x;
    let rawY = shapeAnchor.y;
    if (intent === "track_mark" && ballHolder && markTarget) {
      const result = computeTrackMarkTarget(shapeAnchor, player, ballHolder, markTarget, cfg);
      rawX = result.x;
      rawY = result.y;
    }
    if (intent === "step_into_carry_lane" && ballHolder) {
      const intercept = computeCarryLaneIntercept(
        player,
        ballHolder,
        ownGoalX,
        DEFENSIVE_INTENT_CONFIG.CARRY_LANE_LOOKAHEAD
      );
      rawX = intercept.x;
      rawY = intercept.y;
    }
    const useSoftBounds = intent === "track_mark" || intent === "step_into_carry_lane";
    const minX = useSoftBounds ? 0 : bounds.minX;
    const maxX = useSoftBounds ? PITCH_LENGTH : bounds.maxX;
    const minY = useSoftBounds ? 0 : bounds.minY;
    const maxY = useSoftBounds ? PITCH_WIDTH : bounds.maxY;
    return {
      x: Math.max(minX, Math.min(maxX, rawX)),
      y: Math.max(minY, Math.min(maxY, rawY))
    };
  }

  // src/GameEngine/Domain/CarryLaneEval.ts
  function getClearanceScore(player, dirX, dirY, opponents) {
    const vision = player.runtimeStats.withBall.carryVision;
    if (vision <= 0) return 0;
    let minDist = vision;
    for (const opp of opponents) {
      const odx = opp.x - player.x;
      const ody = opp.y - player.y;
      const dist = Math.sqrt(odx * odx + ody * ody);
      if (dist > vision || dist < 0.1) continue;
      const dot = odx / dist * dirX + ody / dist * dirY;
      if (dot < 0) continue;
      const angle = Math.acos(Math.max(-1, Math.min(1, dot)));
      if (angle <= Math.PI / 4) minDist = Math.min(minDist, dist);
    }
    return Math.min(1, minDist / vision);
  }
  function getProgressScore(player, dirX) {
    return Math.max(0, dirX * player.attackDir);
  }
  function getAngleScore(player, dirX, dirY, goalTargetY) {
    const goalX = player.attackDir === 1 ? PITCH_LENGTH : 0;
    const tgDx = goalX - player.x;
    const tgDy = goalTargetY - player.y;
    const tgDist = Math.sqrt(tgDx * tgDx + tgDy * tgDy);
    if (tgDist < 0.01) return 1;
    return Math.max(0, dirX * (tgDx / tgDist) + dirY * (tgDy / tgDist));
  }
  function getCrowdPenalty(targetX, targetY, opponents, visionNorm) {
    let count = 0;
    for (const opp of opponents) {
      const d = Math.sqrt((opp.x - targetX) ** 2 + (opp.y - targetY) ** 2);
      if (d <= CARRY_CONFIG.TARGET_CROWD_RADIUS) count++;
    }
    const raw = Math.min(1, count / 3);
    return raw * (1 - visionNorm * CARRY_CONFIG.VISION_CROWD_REDUCTION);
  }
  function getVisionBonus(player, progressScore, angleScore) {
    const visionNorm = Math.min(1, player.runtimeStats.withBall.carryVision / 18);
    return visionNorm * ((progressScore + angleScore) / 2) * CARRY_CONFIG.VISION_WEIGHT;
  }
  function getPressurePenalty(player, opponents) {
    const fwd = player.attackDir;
    let penalty = 0;
    for (const opp of opponents) {
      const dx = opp.x - player.x;
      const dy = opp.y - player.y;
      const dist = Math.sqrt(dx * dx + dy * dy);
      if (dist >= CARRY_CONFIG.MEDIUM_PRESSURE_DISTANCE || dist < 0.01) continue;
      const forwardDot = dx / dist * fwd;
      const distFactor = 1 - dist / CARRY_CONFIG.MEDIUM_PRESSURE_DISTANCE;
      const dirWeight = Math.max(0, (forwardDot + 1) / 2);
      penalty += CARRY_CONFIG.HARD_PRESSURE_PENALTY * distFactor * dirWeight;
    }
    return Math.min(penalty, CARRY_CONFIG.MAX_PRESSURE_PENALTY);
  }
  function evaluateCarryLaneBreakdown(player, dirX, dirY, goalTargetY, opponents, cfg) {
    const targetX = player.x + dirX * cfg.LOOKAHEAD_DISTANCE;
    const targetY = player.y + dirY * cfg.LOOKAHEAD_DISTANCE;
    const visionNorm = Math.min(1, player.runtimeStats.withBall.carryVision / 18);
    const clearanceScore = getClearanceScore(player, dirX, dirY, opponents);
    const progressScore = getProgressScore(player, dirX);
    const angleScore = getAngleScore(player, dirX, dirY, goalTargetY);
    const crowdPenalty = getCrowdPenalty(targetX, targetY, opponents, visionNorm);
    const baseScore = clearanceScore * cfg.CLEARANCE_WEIGHT + progressScore * cfg.PROGRESS_WEIGHT + angleScore * cfg.ANGLE_WEIGHT - crowdPenalty * cfg.CROWD_PENALTY_WEIGHT;
    const roleBias = roleEngine(player.role).carryBias;
    const visionBonus = getVisionBonus(player, progressScore, angleScore);
    const pressurePenalty = getPressurePenalty(player, opponents);
    const playerModifier = (roleBias * CARRY_CONFIG.ROLE_BIAS_WEIGHT + visionBonus) * clearanceScore - pressurePenalty;
    return {
      clearanceScore,
      progressScore,
      angleScore,
      crowdPenalty,
      roleBias,
      visionBonus,
      pressurePenalty,
      baseScore,
      playerModifier,
      score: baseScore + playerModifier
    };
  }
  function rot(dx, dy, angle) {
    return {
      dx: dx * Math.cos(angle) - dy * Math.sin(angle),
      dy: dx * Math.sin(angle) + dy * Math.cos(angle)
    };
  }

  // src/GameEngine/Domain/RuntimeLineup.ts
  var STAMINA_COST = {
    move: 0.0106,
    pass: 0.0267,
    shot: 0.1334,
    tackle: 0.1334,
    interception: 0.1334,
    gkSave: 0.2666,
    carry: 0.1334,
    press: 0.16
  };
  function clampEnergy(n) {
    return Math.max(0, Math.min(100, n));
  }
  var FATIGUE_MAX_REDUCTION_PHYSICAL = 0.55;
  var FATIGUE_MAX_REDUCTION_SEMI = 0.35;
  var FATIGUE_MAX_REDUCTION_TECH = 0.2;
  var FATIGUE_CURVE_POWER = 0.75;
  function getFatigueFactor(energy, maxReduction) {
    const lost = Math.max(0, Math.min(100, 100 - energy)) / 100;
    return Math.max(0, 1 - maxReduction * Math.pow(lost, FATIGUE_CURVE_POWER));
  }
  function consumeEnergy(energy, stamina, action, dtGame) {
    const base = STAMINA_COST[action];
    const reduction = stamina * 0.05;
    const cost = base * (1 - reduction) * dtGame;
    return clampEnergy(energy - cost);
  }
  function getRuntimeLineup(base, player) {
    const physicalRed = getFatigueFactor(player.energy, FATIGUE_MAX_REDUCTION_PHYSICAL);
    const semiRed = getFatigueFactor(player.energy, FATIGUE_MAX_REDUCTION_SEMI);
    const techRed = getFatigueFactor(player.energy, FATIGUE_MAX_REDUCTION_TECH);
    return {
      withBall: {
        ...base.withBall,
        carrySpeed: base.withBall.carrySpeed * physicalRed,
        speed: base.withBall.speed * physicalRed,
        acceleration: base.withBall.acceleration * physicalRed,
        passingSkill: base.withBall.passingSkill * techRed,
        vision: base.withBall.vision * techRed,
        firstTouch: base.withBall.firstTouch * techRed,
        dribbling: base.withBall.dribbling * techRed
      },
      withoutBall: {
        ...base.withoutBall,
        pressSpeed: base.withoutBall.pressSpeed * physicalRed,
        speed: base.withoutBall.speed * physicalRed,
        acceleration: base.withoutBall.acceleration * physicalRed,
        tackleChance: base.withoutBall.tackleChance * semiRed,
        tackling: base.withoutBall.tackling * semiRed,
        interceptionChance: base.withoutBall.interceptionChance * semiRed
      }
    };
  }
  function normalizeGamePlayer(p) {
    if (p.runtimeStats != null && p.baseStats != null && typeof p.energy === "number" && typeof p.stamina === "number") {
      return p;
    }
    const legacy = p;
    const baseStats = legacy.baseStats ?? legacy.stats;
    if (!baseStats) return p;
    const energy = typeof legacy.energy === "number" ? legacy.energy : 100;
    const stamina = typeof legacy.stamina === "number" ? legacy.stamina : 7;
    return {
      ...legacy,
      baseStats,
      runtimeStats: getRuntimeLineup(baseStats, { energy }),
      energy,
      stamina
    };
  }
  function applyStaminaCost(players, playerId, action) {
    return players.map((p) => {
      if (p.id !== playerId) return p;
      const pl = normalizeGamePlayer(p);
      if (pl.baseStats == null) return p;
      const energy = consumeEnergy(pl.energy, pl.stamina, action, 1);
      return { ...pl, energy, runtimeStats: getRuntimeLineup(pl.baseStats, { energy }) };
    });
  }

  // src/GameEngine/Domain/PassLanes.ts
  function getLaneScore(from, to, opponents, widthTactic = "normal") {
    const vx = to.x - from.x;
    const vy = to.y - from.y;
    const lenSq = vx * vx + vy * vy;
    if (lenSq < 1) return 1;
    const tacticFloor = widthTactic === "narrow" ? 0.25 : widthTactic === "normal" ? 0.4 : 0.55;
    const passDist = Math.sqrt(lenSq);
    const shortFactor = Math.max(tacticFloor, Math.min(1, passDist / 30));
    const blockR = PASS_CONFIG.BLOCK_RADIUS * shortFactor;
    const clearR = PASS_CONFIG.CLEAR_RADIUS * shortFactor;
    let minPerpDist = Infinity;
    for (const opp of opponents) {
      const ox = opp.x - from.x;
      const oy = opp.y - from.y;
      const t = (ox * vx + oy * vy) / lenSq;
      if (t < 0.1 || t > 1) continue;
      const perpDist = Math.sqrt((ox - t * vx) ** 2 + (oy - t * vy) ** 2);
      minPerpDist = Math.min(minPerpDist, perpDist);
    }
    if (minPerpDist === Infinity) return 1;
    return Math.max(0, Math.min(1, (minPerpDist - blockR) / (clearR - blockR)));
  }
  function getProgressScore2(holder, receiver) {
    const dx = (receiver.x - holder.x) * holder.attackDir;
    return Math.max(0, Math.min(1, (dx + 30) / 60));
  }
  function getReceiverSpaceScore(receiver, opponents) {
    let count = 0;
    let minDist = Infinity;
    for (const opp of opponents) {
      const d = Math.sqrt((opp.x - receiver.x) ** 2 + (opp.y - receiver.y) ** 2);
      if (d < PASS_CONFIG.RECEIVER_SPACE_RADIUS) count++;
      minDist = Math.min(minDist, d);
    }
    const crowdingPenalty = Math.min(1, count / 3);
    const nearestScore = Math.min(1, minDist / PASS_CONFIG.RECEIVER_SPACE_RADIUS);
    return (1 - crowdingPenalty) * 0.5 + nearestScore * 0.5;
  }
  function getDistancePenalty(holder, receiver) {
    const dist = Math.sqrt((receiver.x - holder.x) ** 2 + (receiver.y - holder.y) ** 2);
    return Math.min(1, dist / PASS_CONFIG.MAX_PASS_DISTANCE);
  }
  var VISION_RANGE_MIN_HORIZON = 25;
  function getVisionRangePenalty(holder, receiver) {
    const vision = holder.runtimeStats.withBall.vision;
    const horizon = VISION_RANGE_MIN_HORIZON + vision * (PASS_CONFIG.MAX_PASS_DISTANCE - VISION_RANGE_MIN_HORIZON);
    const dist = Math.sqrt((receiver.x - holder.x) ** 2 + (receiver.y - holder.y) ** 2);
    const overrun = dist - horizon;
    return overrun <= 0 ? 0 : Math.min(1, overrun / horizon);
  }
  function getGoalProximityBonus(holder, receiver) {
    const goalX = holder.attackDir === 1 ? PITCH_LENGTH : 0;
    const receiverDist = Math.abs(goalX - receiver.x);
    if (receiverDist > PASS_CONFIG.GOAL_PROXIMITY_HORIZON) return 0;
    const proximity = 1 - receiverDist / PASS_CONFIG.GOAL_PROXIMITY_HORIZON;
    const distFactor = proximity * proximity;
    const openAngle = computeOpenAngle(receiver.x, receiver.y, goalX);
    const angleFactor = Math.min(1, openAngle / MAX_OPEN_ANGLE);
    return distFactor * 0.35 + angleFactor * proximity * 0.65;
  }
  function getWidthScore(_receiver) {
    return 0;
  }
  function getFarFlankScore(holder, receiver) {
    const holderFromCentre = holder.y - PITCH_WIDTH / 2;
    const receiverFromCentre = receiver.y - PITCH_WIDTH / 2;
    if (holderFromCentre === 0) return 0;
    const onFarSide = Math.sign(receiverFromCentre) === -Math.sign(holderFromCentre);
    if (!onFarSide) return 0;
    return Math.min(1, Math.abs(receiverFromCentre) / (PITCH_WIDTH / 2));
  }
  function scorePassToReceiverBreakdown(holder, receiver, opponents, intent = "balanced") {
    const baseCfg = getTeamPassConfig(holder.team);
    const cfg = { ...baseCfg, ...applyPassIntent(baseCfg, intent) };
    const widthTactic = getTeamWidth(holder.team);
    const laneScore = getLaneScore(holder, receiver, opponents, widthTactic);
    const progressScore = getProgressScore2(holder, receiver);
    const receiverSpaceScore = getReceiverSpaceScore(receiver, opponents);
    const distancePenalty = getDistancePenalty(holder, receiver);
    const goalProximityBonus = getGoalProximityBonus(holder, receiver);
    const visionRangePenalty = getVisionRangePenalty(holder, receiver);
    const baseScore = progressScore * cfg.PROGRESS_WEIGHT + laneScore * cfg.LANE_WEIGHT + receiverSpaceScore * cfg.RECEIVER_SPACE_WEIGHT + goalProximityBonus * cfg.GOAL_PROXIMITY_WEIGHT - distancePenalty * cfg.DISTANCE_PENALTY_WEIGHT - visionRangePenalty * cfg.DISTANCE_PENALTY_WEIGHT;
    const rawModifier = holder.runtimeStats.withBall.passingSkill * PASS_CONFIG.PASSING_SKILL_WEIGHT + holder.runtimeStats.withBall.vision * PASS_CONFIG.VISION_WEIGHT + receiver.runtimeStats.withBall.firstTouch * PASS_CONFIG.RECEIVER_CONTROL_WEIGHT;
    const playerModifier = rawModifier * laneScore;
    const tacticalModifier = getWidthScore(receiver) * PASS_CONFIG.WIDTH_PREFERENCE_WEIGHT;
    const passTargetBias = getPassTargetBias(intent);
    let passTargetBonus = 0;
    if (passTargetBias && passTargetBias.kind === "far_flank") {
      passTargetBonus = getFarFlankScore(holder, receiver) * passTargetBias.weight;
    }
    return {
      laneScore,
      progressScore,
      receiverSpaceScore,
      distancePenalty,
      goalProximityBonus,
      visionRangePenalty,
      baseScore,
      playerModifier,
      tacticalModifier,
      passTargetBonus,
      score: Math.max(0, baseScore + playerModifier + tacticalModifier + passTargetBonus)
    };
  }
  function scorePassToReceiver(holder, receiver, opponents, intent = "balanced") {
    return scorePassToReceiverBreakdown(holder, receiver, opponents, intent).score;
  }
  function evaluatePassLanes(holder, teammates, opponents, intent = "balanced") {
    const baseCfg = getTeamPassConfig(holder.team);
    const cfg = { ...baseCfg, ...applyPassIntent(baseCfg, intent) };
    return teammates.map((receiver) => {
      const bd = scorePassToReceiverBreakdown(holder, receiver, opponents, intent);
      return {
        toId: receiver.id,
        toX: receiver.x,
        toY: receiver.y,
        open: bd.score >= cfg.MIN_PASS_SCORE,
        score: bd.score,
        switchPass: bd.passTargetBonus > 0
      };
    });
  }

  // src/GameEngine/Configs/OffBallConfig.ts
  var INTENT_BUILD_UP = {
    possession: { offer_support: 1.4, hold_space: 1.2, make_run: 0.6 },
    balanced: { offer_support: 1, hold_space: 1, make_run: 1 },
    direct: { offer_support: 0.8, hold_space: 0.7, make_run: 1.5 }
  };
  var INTENT_WIDTH = {
    narrow: { offer_support: 1, hold_space: 0.95, make_run: 1 },
    normal: { offer_support: 1, hold_space: 1, make_run: 1 },
    wide: { offer_support: 1, hold_space: 1.15, make_run: 1 }
  };
  var OFF_BALL_CONFIG = {
    // ── Decision threshold ────────────────────────────────────────────────────
    /** Below this best-cell score → create_space (offensive roles) or idle. */
    MIN_SCORE_THRESHOLD: 0.2,
    // ── Context thresholds (intent selection) ─────────────────────────────────
    /** Pass score below this → strong offer_support boost. */
    LOW_PASS_SCORE: 0.35,
    /** Yards radius for counting nearby opponents (local pressure signal). */
    LOCAL_PRESSURE_RADIUS: 6,
    // ── Separation / clustering (used by score formulas + same-role penalty) ──
    /** Yards — optimal spacing baseline used by same-role cluster penalty. */
    IDEAL_SPACING: 15,
    /** Score reduction per same-role teammate inside IDEAL_SPACING (× 2 in formula). */
    CLUSTER_PENALTY_PER_PLAYER: 0.35,
    // ── Role-fit ──────────────────────────────────────────────────────────────
    /** Weight of role-fit penalty subtracted from the cell score. */
    ROLE_FIT_WEIGHT: 0.2,
    /** Per-yard penalty scale for cells outside role bounds. */
    ROLE_FIT_PENALTY_SCALE: 0.05,
    // ── Crowd grid sampling ───────────────────────────────────────────────────
    /** Yards between candidate cells inside the search window. */
    CANDIDATE_STEP: 4,
    /** "Player count" that maps to full teammate-saturation (separation = 0). */
    SEPARATION_NORM_PLAYERS: 1.5,
    /** "Player count" that maps to full opponent-saturation (markFreedom = 0). */
    MARK_NORM_PLAYERS: 1.5,
    // ── Per-intent search radii (yards) ───────────────────────────────────────
    /** offer_support — radius around the midway-to-ball anchor. */
    SUPPORT_SEARCH_RADIUS: 12,
    /** hold_space — radius around the formation slot anchor. */
    HOLD_SEARCH_RADIUS: 16,
    /** make_run — radius around the player (anchor is biased forward). */
    RUN_SEARCH_RADIUS: 20,
    // ── offer_support cell-score weights ─────────────────────────────────────
    SUPPORT_PASS_W: 0.55,
    SUPPORT_MARK_W: 0.25,
    SUPPORT_SEP_W: 0.2,
    // ── hold_space cell-score weights ────────────────────────────────────────
    HOLD_SEP_W: 0.5,
    HOLD_SLOT_W: 0.3,
    HOLD_MARK_W: 0.2,
    /** Yards — beyond this distance from the slot the slot bonus reaches 0. */
    HOLD_SLOT_SOFT_RADIUS: 18,
    // ── make_run cell-score weights ──────────────────────────────────────────
    RUN_PROGRESS_W: 0.5,
    RUN_CLEAR_W: 0.35,
    RUN_SEP_W: 0.15,
    // ── Formation pull (used by gameState.ts movement execution) ─────────────
    /** 0..1 — how strongly the formation slot pulls the off-ball target back. */
    FORMATION_PULL: 0.3,
    // ── Lookahead (used by gameState.ts movement execution) ──────────────────
    /** Yards — minimum projection distance (low vision). */
    BASE_LOOKAHEAD: 8,
    /** Yards — maximum projection distance (full vision). */
    MAX_LOOKAHEAD: 16,
    // ── Ball advance penalty (make_run intent shaping) ───────────────────────
    /** Yards ahead of holder — make_run penalty starts here. */
    MAX_ADVANCE_THRESHOLD: 10,
    /** Yards ahead of holder — penalty reaches floor here. */
    MAX_ADVANCE_AHEAD: 30,
    /** Minimum score multiplier at full advance. */
    MAX_ADVANCE_FLOOR: 0.1
  };

  // src/GameEngine/Domain/OffBallMovement.ts
  var ALL_INTENTS = ["offer_support", "hold_space", "make_run"];
  var CREATE_SPACE_MIN_BIAS = 0.5;
  function getOffBallBias(role) {
    return roleEngine(role).offBallBias;
  }
  function buildContext(player, ballHolder, allPlayers, opponents, offsideLine, intent, crowdGrid) {
    const relativeAdvance = (player.x - ballHolder.x) * player.attackDir;
    const isAheadOfBall = relativeAdvance > 0;
    let pressureCount = 0;
    for (const opp of opponents) {
      const d = Math.sqrt((opp.x - player.x) ** 2 + (opp.y - player.y) ** 2);
      if (d < OFF_BALL_CONFIG.LOCAL_PRESSURE_RADIUS) pressureCount++;
    }
    const localPressure = Math.min(1, pressureCount / 2);
    const teammatesGrid = player.team === "A" ? crowdGrid.teamAOutfield : crowdGrid.teamBOutfield;
    const opponentsGrid = player.team === "A" ? crowdGrid.teamBOutfield : crowdGrid.teamAOutfield;
    return {
      player,
      ballHolder,
      allPlayers,
      opponents,
      offsideLine,
      intent,
      teammatesGrid,
      opponentsGrid,
      currentPassScore: scorePassToReceiver(ballHolder, player, opponents, intent),
      isAheadOfBall,
      relativeAdvance,
      localPressure,
      buildUpTactic: getTeamBuildUp(player.team),
      widthTactic: getTeamWidth(player.team),
      attackDir: player.attackDir
    };
  }
  function selectOffBallIntent(ctx) {
    const roleWeights = roleEngine(ctx.player.role).offBallIntentWeights;
    const buildUpMult = INTENT_BUILD_UP[ctx.buildUpTactic];
    const widthMult = INTENT_WIDTH[ctx.widthTactic];
    const movementUrgency = Math.max(0, 1 - ctx.currentPassScore);
    const scores = {
      offer_support: 0,
      hold_space: 0,
      make_run: 0
    };
    for (const i of ALL_INTENTS) {
      scores[i] = roleWeights[i] * buildUpMult[i] * widthMult[i];
    }
    if (ctx.currentPassScore < OFF_BALL_CONFIG.LOW_PASS_SCORE) {
      scores.offer_support *= 1 + (1 - ctx.currentPassScore) * 1.5;
    }
    scores.offer_support *= 0.4 + ctx.localPressure * 0.6 + movementUrgency * 0.5;
    scores.hold_space *= 0.6 + (1 - movementUrgency) * 0.6 + (1 - ctx.localPressure) * 0.3;
    if (ctx.ballHolder.justReceivedTicks > 0) {
      const distToHolder = Math.sqrt(
        (ctx.player.x - ctx.ballHolder.x) ** 2 + (ctx.player.y - ctx.ballHolder.y) ** 2
      );
      if (distToHolder < 15) scores.make_run += 0.35;
    }
    if (ctx.relativeAdvance > OFF_BALL_CONFIG.MAX_ADVANCE_THRESHOLD) {
      const excess = ctx.relativeAdvance - OFF_BALL_CONFIG.MAX_ADVANCE_THRESHOLD;
      const range = OFF_BALL_CONFIG.MAX_ADVANCE_AHEAD - OFF_BALL_CONFIG.MAX_ADVANCE_THRESHOLD;
      const t = Math.min(1, excess / range);
      scores.make_run *= 1 - t * 0.9;
    }
    if (ctx.relativeAdvance < -20) scores.make_run *= 0.5;
    const finalScores = applyOffBallIntent(scores, ctx.intent);
    let best = "offer_support";
    let bestScore = -Infinity;
    for (const i of ALL_INTENTS) {
      if (finalScores[i] > bestScore) {
        bestScore = finalScores[i];
        best = i;
      }
    }
    return { intent: best, scores: finalScores };
  }
  function getAnchor(intent, ctx) {
    const { player, ballHolder, attackDir } = ctx;
    switch (intent) {
      case "offer_support": {
        return {
          x: player.x * 0.6 + ballHolder.x * 0.4,
          y: player.y * 0.6 + ballHolder.y * 0.4,
          searchRadius: OFF_BALL_CONFIG.SUPPORT_SEARCH_RADIUS
        };
      }
      case "hold_space": {
        return {
          x: player.basePosition.x,
          y: player.basePosition.y,
          searchRadius: OFF_BALL_CONFIG.HOLD_SEARCH_RADIUS
        };
      }
      case "make_run": {
        const fwd = OFF_BALL_CONFIG.RUN_SEARCH_RADIUS * 0.5;
        return {
          x: player.x + attackDir * fwd,
          y: player.y,
          searchRadius: OFF_BALL_CONFIG.RUN_SEARCH_RADIUS
        };
      }
    }
  }
  function generateGridCandidates(anchor) {
    const step = OFF_BALL_CONFIG.CANDIDATE_STEP;
    const r = anchor.searchRadius;
    const out = [];
    for (let dx = -r; dx <= r; dx += step) {
      for (let dy = -r; dy <= r; dy += step) {
        const x = anchor.x + dx;
        const y = anchor.y + dy;
        if (x < 1 || x > PITCH_LENGTH - 1) continue;
        if (y < 1 || y > PITCH_WIDTH - 1) continue;
        out.push({ x, y });
      }
    }
    return out;
  }
  function densityCount(grid, x, y, excludeSelf = null) {
    const sum = excludeSelf ? sampleCellSumExcluding(grid, x, y, excludeSelf.x, excludeSelf.y, 1) : sampleCellSum(grid, x, y, 1);
    return sum / SAMPLE_PER_PLAYER_3x3;
  }
  function getRoleFitPenalty(player, target) {
    const xOverrun = Math.max(
      0,
      target.x - player.bounds.maxX,
      player.bounds.minX - target.x
    );
    const yOverrun = Math.max(
      0,
      target.y - player.bounds.maxY,
      player.bounds.minY - target.y
    );
    return (xOverrun + yOverrun) * OFF_BALL_CONFIG.ROLE_FIT_PENALTY_SCALE;
  }
  function getOffsidePenalty(target, ctx) {
    if (ctx.offsideLine === null) return 0;
    const safeX = ctx.offsideLine - ctx.attackDir * ATTACK_CONFIG.OFFSIDE_MARGIN;
    const overrun = (target.x - safeX) * ctx.attackDir;
    return overrun > 0 ? overrun * ATTACK_CONFIG.OFFSIDE_AWARENESS * 0.15 : 0;
  }
  function sameRolePenalty(target, ctx) {
    let pen = 0;
    for (const p of ctx.allPlayers) {
      if (p.id === ctx.player.id || p.team !== ctx.player.team || p.role !== ctx.player.role) continue;
      const d = Math.sqrt((p.x - target.x) ** 2 + (p.y - target.y) ** 2);
      if (d < OFF_BALL_CONFIG.IDEAL_SPACING) {
        pen += (1 - d / OFF_BALL_CONFIG.IDEAL_SPACING) * OFF_BALL_CONFIG.CLUSTER_PENALTY_PER_PLAYER * 2;
      }
    }
    return pen;
  }
  function scoreCell(intent, target, ctx) {
    const teammatesNear = densityCount(ctx.teammatesGrid, target.x, target.y, ctx.player);
    const opponentsNear = densityCount(ctx.opponentsGrid, target.x, target.y);
    const separation = Math.max(0, 1 - teammatesNear / OFF_BALL_CONFIG.SEPARATION_NORM_PLAYERS);
    const markFreedom = Math.max(0, 1 - opponentsNear / OFF_BALL_CONFIG.MARK_NORM_PLAYERS);
    const roleFitPen = getRoleFitPenalty(ctx.player, target) * OFF_BALL_CONFIG.ROLE_FIT_WEIGHT;
    const offsidePen = getOffsidePenalty(target, ctx);
    const sameRolePen = sameRolePenalty(target, ctx);
    switch (intent) {
      case "offer_support": {
        const passQ = scorePassToCell(ctx.ballHolder, target, ctx.opponents, ctx.intent);
        return passQ * OFF_BALL_CONFIG.SUPPORT_PASS_W + markFreedom * OFF_BALL_CONFIG.SUPPORT_MARK_W + separation * OFF_BALL_CONFIG.SUPPORT_SEP_W - roleFitPen - sameRolePen - offsidePen;
      }
      case "hold_space": {
        const slotDx = target.x - ctx.player.basePosition.x;
        const slotDy = target.y - ctx.player.basePosition.y;
        const slotDist = Math.sqrt(slotDx * slotDx + slotDy * slotDy);
        const slotProx = Math.max(0, 1 - slotDist / OFF_BALL_CONFIG.HOLD_SLOT_SOFT_RADIUS);
        return separation * OFF_BALL_CONFIG.HOLD_SEP_W + slotProx * OFF_BALL_CONFIG.HOLD_SLOT_W + markFreedom * OFF_BALL_CONFIG.HOLD_MARK_W - roleFitPen - sameRolePen - offsidePen;
      }
      case "make_run": {
        const dxFwd = (target.x - ctx.player.x) * ctx.attackDir;
        const forwardProg = Math.max(0, dxFwd) / OFF_BALL_CONFIG.RUN_SEARCH_RADIUS;
        const teammateLight = separation * 0.5 + 0.5;
        return forwardProg * OFF_BALL_CONFIG.RUN_PROGRESS_W + markFreedom * OFF_BALL_CONFIG.RUN_CLEAR_W + teammateLight * OFF_BALL_CONFIG.RUN_SEP_W - roleFitPen - sameRolePen - offsidePen;
      }
    }
  }
  function scorePassToCell(from, target, opponents, intent) {
    const synthetic = {
      ...from,
      x: target.x,
      y: target.y,
      runtimeStats: {
        ...from.runtimeStats,
        withBall: { ...from.runtimeStats.withBall, firstTouch: 0.5 }
      }
    };
    return scorePassToReceiver(from, synthetic, opponents, intent);
  }
  function createSpaceDirection(player, allPlayers) {
    let nearestOpp = null;
    let nearestDist = Infinity;
    for (const p of allPlayers) {
      if (p.team === player.team) continue;
      const d = Math.sqrt((p.x - player.x) ** 2 + (p.y - player.y) ** 2);
      if (d < nearestDist) {
        nearestDist = d;
        nearestOpp = p;
      }
    }
    if (!nearestOpp || nearestDist < 0.1) return { dx: player.attackDir, dy: 0 };
    let awayDx = player.x - nearestOpp.x;
    let awayDy = player.y - nearestOpp.y;
    const len = Math.sqrt(awayDx * awayDx + awayDy * awayDy);
    awayDx /= len;
    awayDy /= len;
    return { dx: awayDx, dy: awayDy };
  }
  function evaluateOffBall(player, ballHolder, allPlayers, offsideLine, teamIntent = "balanced", crowdGrid = null) {
    if (crowdGrid == null) return { type: "idle" };
    const opponents = allPlayers.filter((p) => p.team !== player.team);
    const ctx = buildContext(player, ballHolder, allPlayers, opponents, offsideLine, teamIntent, crowdGrid);
    const { intent, scores: intentScores } = selectOffBallIntent(ctx);
    const anchor = getAnchor(intent, ctx);
    const candidates = generateGridCandidates(anchor);
    let bestScore = -Infinity;
    let bestTarget = { x: player.x + ctx.attackDir, y: player.y };
    for (const cell of candidates) {
      const s = scoreCell(intent, cell, ctx);
      if (s > bestScore) {
        bestScore = s;
        bestTarget = cell;
      }
    }
    if (bestScore < OFF_BALL_CONFIG.MIN_SCORE_THRESHOLD) {
      const roleBias = getOffBallBias(player.role);
      if (roleBias >= CREATE_SPACE_MIN_BIAS) {
        const away = createSpaceDirection(player, allPlayers);
        if (isDebugEnabled()) {
          gameBus.emit("offBallScores", {
            playerId: player.id,
            playerName: player.name,
            bestScore,
            intent,
            intentScores,
            decision: "create_space",
            currentPassScore: ctx.currentPassScore
          });
        }
        return { type: "create_space", dx: away.dx, dy: away.dy };
      }
      if (isDebugEnabled()) {
        gameBus.emit("offBallScores", {
          playerId: player.id,
          playerName: player.name,
          bestScore,
          intent,
          intentScores,
          decision: "idle",
          currentPassScore: ctx.currentPassScore
        });
      }
      return { type: "idle" };
    }
    const ddx = bestTarget.x - player.x;
    const ddy = bestTarget.y - player.y;
    const ddist = Math.sqrt(ddx * ddx + ddy * ddy);
    const dirX = ddist > 0.1 ? ddx / ddist : ctx.attackDir;
    const dirY = ddist > 0.1 ? ddy / ddist : 0;
    if (isDebugEnabled()) {
      gameBus.emit("offBallScores", {
        playerId: player.id,
        playerName: player.name,
        bestScore,
        intent,
        intentScores,
        decision: "support_run",
        currentPassScore: ctx.currentPassScore
      });
    }
    return { type: "support_run", dx: dirX, dy: dirY };
  }

  // src/GameEngine/Configs/ThroughBallConfig.ts
  var THROUGH_BALL_CONFIG = {
    // ── Phase 1 cull thresholds ────────────────────────────────────────────────
    /** Cell must be at least this many yards ahead of the passer in attack dir. */
    MIN_FORWARD_PROGRESS: 5,
    /**
     * The intended runner must currently be at least this many yards BEHIND the
     * cell in attack direction — i.e. they must run *forward* onto it. A cell
     * that is level with or behind the attacker isn't a through ball; it's a
     * sideways/backward pass into space. Setting this slightly negative would
     * tolerate "the run was already starting" cases, but 2 yards forward is the
     * minimum to call it a through ball.
     */
    MIN_RUNNER_FORWARD_PROGRESS: 2,
    /** Vision = 0 sees this far for through-ball purposes. */
    VISION_HORIZON_MIN: 25,
    /** Vision = 1.0 sees this far. */
    VISION_HORIZON_MAX: 60,
    /** Cell density (opponent footprint, 3×3 sample) above which the cell is too crowded. */
    MAX_OPP_DENSITY: 12,
    // ── Phase 2 fine-score weights ─────────────────────────────────────────────
    /**
     * Race margin — necessary signal (we must reach before the defender) but
     * NOT the primary discriminator vs a regular pass. A pass to feet doesn't
     * need a race; only path-clearness sets a TB apart. So race is moderate.
     */
    W_RACE: 0.35,
    /** Open space — derived from the crowd grid. */
    W_SPACE: 0.2,
    /** Passer skill — vision + passingSkill blend. */
    W_SKILL: 0.1,
    /**
     * Path clearness — TB-only factor and the *primary* discriminator vs a
     * regular pass. Rewards cells with no defenders between them and the goal,
     * i.e. "the runner is through the line once they collect". This is what
     * makes a TB structurally different from a pass-to-feet — Santos with a
     * clean run scores high here; Santos with a CB ahead scores low.
     *
     * Heaviest TB weight: it's the answer to "does this play put the runner
     * through?" Without a strong path bonus, a tight pass to feet always wins
     * because race+space+goal saturate equally well for both pass kinds.
     */
    W_PATH: 0.4,
    /** Lane risk — penalty for opponents along the ball's flight path. */
    W_LANE_RISK: 0.1,
    /** Offside risk — soft penalty for cells past offside that the *intended runner* couldn't legally reach. */
    W_OFFSIDE: 0.05,
    /**
     * Goal-threat BUFF — multiplicative reward, NOT an additive weight and NOT a
     * penalty. Final cell score = viability × (1 + GOAL_THREAT_BUFF × goalThreat),
     * where goalThreat ∈ [0,1] blends goal proximity + open shooting angle.
     *
     * Why a buff and not a penalty: we sometimes WANT a pure progression ball into
     * open space with no immediate goal threat (e.g. springing a runner from
     * midfield). Penalising the bad-angle corner would kill those plays. Instead
     * we leave low-threat cells at their full viability and *lift* the cells that
     * also create a genuine goal threat above them. At GOAL_THREAT_BUFF = 0.6 a
     * cell with perfect goal threat (1.0) scores 1.6× a same-viability cell with
     * zero threat — enough to flip a central, good-angle cell ahead of a clean but
     * dead-corner channel, without ever pushing a no-threat progression ball below
     * the selection threshold.
     */
    GOAL_THREAT_BUFF: 0.6,
    // ── Path-clearness sampling ───────────────────────────────────────────────
    /** Y-axis cell band around the cell row to sample for forward-path defenders. */
    PATH_ROW_BAND: 5,
    /** Defending-grid density above which path-clearness saturates to 0. */
    PATH_DENSITY_SATURATION: 30,
    // ── Race / sprint mechanics ───────────────────────────────────────────────
    /**
     * Sprint speed boost from acceleration when chasing a loose ball.
     * Press uses 1.0 (PRESS_ACCEL_SPEED_BOOST); through-ball chase is more
     * urgent so we use a higher value.
     */
    SPRINT_ACCEL_BOOST: 1.5,
    /** Top-end speed contribution on a through-ball chase (yds/s per unit speed stat). */
    SPRINT_TOP_BOOST: 0.5,
    /** Race margin (s) at which we score 1.0 — being 1.0 s faster than the closest defender is decisive. */
    RACE_FAVOUR_HORIZON: 1,
    /** Race deficit (s) at which we score 0 — being 1.5 s slower fades the cell to zero. */
    RACE_LOSS_HORIZON: 1.5,
    // ── Space normalisation ───────────────────────────────────────────────────
    /** Crowd-grid 3×3 sum at which `spaceQualityScore` saturates to 0. */
    SPACE_DENSITY_SAT: 30,
    // ── Final compression ─────────────────────────────────────────────────────
    /** Raw cell score that maps to compressed score 0.632 (matches PASS_STRONG_RAW = 1). */
    THROUGH_BALL_STRONG_RAW: 0.9,
    /** Top-N candidate cells surfaced for debug overlay / event payload. */
    MAX_CANDIDATES: 30,
    // ── Pass-error model (Phase 3) ────────────────────────────────────────────
    /** Yards — std-dev radius of landing-point Gaussian noise at passingSkill = 0. */
    MAX_THROUGH_BALL_ERROR: 3,
    // ── Phase 4 chase commit ──────────────────────────────────────────────────
    /** Maximum chasers committed per team. */
    MAX_CHASERS_PER_TEAM: 2,
    /** Threshold (seconds): a candidate's ETA must be within (bestEta + this) to commit. */
    ETA_HORIZON: 0.6,
    /** Minimum role chase weight to be eligible to commit at all. */
    ROLE_CHASE_THRESHOLD: 0.1,
    // ── Phase 5 loose-ball resolution ────────────────────────────────────────
    /** Yards — a player within this distance of the loose ball can pick it up. */
    LOOSE_BALL_TOUCH_RADIUS: 0.5,
    /** Yards — both arrivals within this AND on opposing teams → contested duel. */
    DUEL_RADIUS: 2,
    /** Yards — arrival gap below which we duel instead of clean pickup. */
    DUEL_GAP_TRIGGER: 1,
    // ── Loose-ball drift physics ─────────────────────────────────────────────
    /**
     * Yds/s — initial residual speed when the through ball lands. The ball keeps
     * trickling forward in the same direction so it never appears frozen mid-pitch.
     * Slow enough that a chasing attacker reaches it within a tick or two, but
     * visible enough to feel realistic.
     */
    LOOSE_BALL_INITIAL_SPEED: 4,
    /**
     * Yds/s² — friction-style deceleration applied each tick (real seconds).
     * From INITIAL_SPEED=4 with DECEL=2 the ball comes to rest in ~2 real seconds.
     */
    LOOSE_BALL_DECELERATION: 2
  };
  var CHASE_LOOSE_BALL_WEIGHT_ATTACK = {
    GK: 0,
    CB: 0.05,
    LB: 0.2,
    RB: 0.2,
    LWB: 0.3,
    RWB: 0.3,
    CDM: 0.3,
    CM: 0.55,
    CAM: 0.8,
    LM: 0.55,
    RM: 0.55,
    LW: 0.95,
    RW: 0.95,
    ST: 1
  };
  var CHASE_LOOSE_BALL_WEIGHT_DEFEND = {
    GK: 0,
    // gated by goal-area check at commit time
    CB: 0.95,
    LB: 0.85,
    RB: 0.85,
    LWB: 0.8,
    RWB: 0.8,
    CDM: 0.85,
    CM: 0.7,
    CAM: 0.4,
    LM: 0.55,
    RM: 0.55,
    LW: 0.3,
    RW: 0.3,
    ST: 0.1
  };

  // src/GameEngine/Domain/Offside.ts
  function computeOffsideLine(attackDir, allPlayers, attackingTeam, ballX) {
    const defenders = allPlayers.filter((p) => p.team !== attackingTeam);
    if (defenders.length < 2) return null;
    const sorted = defenders.slice().sort((a, b) => a.x * attackDir - b.x * attackDir);
    const secondLastX = sorted[sorted.length - 2].x;
    return attackDir === 1 ? Math.max(PITCH_MID_X, ballX, secondLastX) : Math.min(PITCH_MID_X, ballX, secondLastX);
  }

  // src/GameEngine/Domain/ThroughBallCells.ts
  function effectiveSprintSpeed(p) {
    const wb = p.runtimeStats.withoutBall;
    return wb.pressSpeed + wb.acceleration * THROUGH_BALL_CONFIG.SPRINT_ACCEL_BOOST + wb.speed * THROUGH_BALL_CONFIG.SPRINT_TOP_BOOST;
  }
  function etaToCell(p, cx, cy) {
    const dist = Math.hypot(cx - p.x, cy - p.y);
    const speed = effectiveSprintSpeed(p);
    if (speed < 0.01) return Infinity;
    return dist / speed;
  }
  function raceMarginScore(margin) {
    if (margin > 0) {
      return Math.min(1, margin / THROUGH_BALL_CONFIG.RACE_FAVOUR_HORIZON);
    }
    return Math.max(0, 0.5 + margin / THROUGH_BALL_CONFIG.RACE_LOSS_HORIZON);
  }
  function spaceQualityScore(crowd, cx, cy) {
    const density = sampleCellSum(crowd, cx, cy, 1);
    return 1 - Math.min(1, density / THROUGH_BALL_CONFIG.SPACE_DENSITY_SAT);
  }
  function goalThreatScore(holder, cx, cy) {
    const goalX = holder.attackDir === 1 ? PITCH_LENGTH : 0;
    const dist = Math.abs(goalX - cx);
    if (dist > PASS_CONFIG.GOAL_PROXIMITY_HORIZON) return 0;
    const proximity = 1 - dist / PASS_CONFIG.GOAL_PROXIMITY_HORIZON;
    const angle = computeOpenAngle(cx, cy, goalX);
    const angleFac = Math.min(1, angle / MAX_OPEN_ANGLE);
    return angleFac * (0.4 + 0.6 * proximity);
  }
  function pathClearScoreForCell(cx, cy, attackDir, defOutfield) {
    const me = { col: Math.floor(cx / CELL_W), row: Math.floor(cy / CELL_H) };
    const startCol = attackDir === 1 ? me.col + 1 : 0;
    const endCol = attackDir === 1 ? GRID_COLS : me.col;
    if (endCol <= startCol) return 1;
    const rowBand = THROUGH_BALL_CONFIG.PATH_ROW_BAND;
    const r0 = Math.max(0, me.row - rowBand);
    const r1 = Math.min(GRID_ROWS - 1, me.row + rowBand);
    let total = 0;
    for (let r = r0; r <= r1; r++) {
      for (let c = startCol; c < endCol; c++) total += defOutfield[r][c];
    }
    return 1 - Math.min(1, total / THROUGH_BALL_CONFIG.PATH_DENSITY_SATURATION);
  }
  function passerSkillScore(holder) {
    const wb = holder.runtimeStats.withBall;
    return wb.passingSkill * 0.5 + wb.vision * 0.5;
  }
  function laneRiskPenalty(holder, cx, cy, opponents) {
    const vx = cx - holder.x;
    const vy = cy - holder.y;
    const lenSq = vx * vx + vy * vy;
    if (lenSq < 1) return 0;
    const blockR = PASS_CONFIG.BLOCK_RADIUS;
    const clearR = PASS_CONFIG.CLEAR_RADIUS;
    let minPerp = Infinity;
    for (const opp of opponents) {
      if (opp.role === "GK") continue;
      const ox = opp.x - holder.x;
      const oy = opp.y - holder.y;
      const t = (ox * vx + oy * vy) / lenSq;
      if (t < 0.1 || t > 1) continue;
      const perp = Math.hypot(ox - t * vx, oy - t * vy);
      if (perp < minPerp) minPerp = perp;
    }
    if (minPerp === Infinity) return 0;
    return 1 - Math.max(0, Math.min(1, (minPerp - blockR) / (clearR - blockR)));
  }
  function offsideRiskPenalty(holder, bestAttacker, offsideLine) {
    if (!bestAttacker || offsideLine === null) return 0;
    const overrun = (bestAttacker.x - offsideLine) * holder.attackDir;
    return overrun > 0 ? Math.min(1, overrun / 5) : 0;
  }
  function buildTeamSlice(holder, allPlayers, grid) {
    const myTeam = holder.team;
    return {
      attackers: allPlayers.filter((p) => p.team === myTeam && p.id !== holder.id && p.role !== "GK"),
      defenders: allPlayers.filter((p) => p.team !== myTeam && p.role !== "GK"),
      defendersAll: allPlayers.filter((p) => p.team !== myTeam),
      oppMatrix: grid ? myTeam === "A" ? grid.teamB : grid.teamA : null,
      crowdMatrix: grid ? grid.crowd : null,
      defOutfieldMatrix: grid ? myTeam === "A" ? grid.teamBOutfield : grid.teamAOutfield : null
    };
  }
  function enumerateCandidateCells(holder, allPlayers, grid, offsideLine) {
    const slice = buildTeamSlice(holder, allPlayers, grid);
    if (slice.attackers.length === 0) return [];
    const visionHorizon = THROUGH_BALL_CONFIG.VISION_HORIZON_MIN + holder.runtimeStats.withBall.vision * (THROUGH_BALL_CONFIG.VISION_HORIZON_MAX - THROUGH_BALL_CONFIG.VISION_HORIZON_MIN);
    const survivors = [];
    for (let r = 1; r < GRID_ROWS - 1; r++) {
      for (let c = 1; c < GRID_COLS - 1; c++) {
        const cx = (c + 0.5) * CELL_W;
        const cy = (r + 0.5) * CELL_H;
        const forwardOffset = (cx - holder.x) * holder.attackDir;
        if (forwardOffset < THROUGH_BALL_CONFIG.MIN_FORWARD_PROGRESS) continue;
        const inOpponentHalf = holder.attackDir === 1 ? cx > PITCH_MID_X : cx < PITCH_MID_X;
        if (!inOpponentHalf) continue;
        const distToPasser = Math.hypot(cx - holder.x, cy - holder.y);
        if (distToPasser > visionHorizon) continue;
        if (slice.oppMatrix) {
          const oppDensity = sampleCellSum(slice.oppMatrix, cx, cy, 1);
          if (oppDensity > THROUGH_BALL_CONFIG.MAX_OPP_DENSITY) continue;
        }
        let bestAttackerId = null;
        let bestAttacker = null;
        let bestAttackerEta = Infinity;
        for (const a of slice.attackers) {
          const runnerForwardProgress = (cx - a.x) * holder.attackDir;
          if (runnerForwardProgress < THROUGH_BALL_CONFIG.MIN_RUNNER_FORWARD_PROGRESS) continue;
          const eta = etaToCell(a, cx, cy);
          if (eta < bestAttackerEta) {
            bestAttackerEta = eta;
            bestAttackerId = a.id;
            bestAttacker = a;
          }
        }
        if (!bestAttacker) continue;
        let bestDefenderId = null;
        let bestDefenderEta = Infinity;
        for (const d of slice.defendersAll) {
          const eta = etaToCell(d, cx, cy);
          if (eta < bestDefenderEta) {
            bestDefenderEta = eta;
            bestDefenderId = d.id;
          }
        }
        const raceMargin = bestDefenderEta - bestAttackerEta;
        const raceScore = bestAttacker ? raceMarginScore(raceMargin) : 0;
        const spaceScore = slice.crowdMatrix ? spaceQualityScore(slice.crowdMatrix, cx, cy) : 0.5;
        const goalScore = goalThreatScore(holder, cx, cy);
        const skillScore = passerSkillScore(holder);
        const pathScore = slice.defOutfieldMatrix ? pathClearScoreForCell(cx, cy, holder.attackDir, slice.defOutfieldMatrix) : 0.5;
        const laneRisk = laneRiskPenalty(holder, cx, cy, slice.defendersAll);
        const offsideRisk = offsideRiskPenalty(holder, bestAttacker, offsideLine);
        const cfg = THROUGH_BALL_CONFIG;
        const viability = raceScore * cfg.W_RACE + spaceScore * cfg.W_SPACE + skillScore * cfg.W_SKILL + pathScore * cfg.W_PATH - laneRisk * cfg.W_LANE_RISK - offsideRisk * cfg.W_OFFSIDE;
        const score = Math.max(0, viability) * (1 + cfg.GOAL_THREAT_BUFF * goalScore * raceScore);
        survivors.push({
          col: c,
          row: r,
          x: cx,
          y: cy,
          score,
          components: {
            raceMarginScore: raceScore,
            spaceQualityScore: spaceScore,
            goalThreatScore: goalScore,
            passerSkillScore: skillScore,
            pathClearScore: pathScore,
            laneRiskPenalty: laneRisk,
            offsideRiskPenalty: offsideRisk,
            bestAttackerId,
            bestAttackerEta,
            bestDefenderId,
            bestDefenderEta,
            raceMargin
          }
        });
      }
    }
    survivors.sort((a, b) => b.score - a.score);
    return survivors.slice(0, THROUGH_BALL_CONFIG.MAX_CANDIDATES);
  }

  // src/GameEngine/Domain/DecisionTree.ts
  function isPlayerInRecovery(player) {
    return player.recoveryTime > 0;
  }
  var EMPTY_DECISION_MEMORY = { path: null, decision: null, commitTicks: 0 };
  var COMMIT_TICKS = {
    shoot: 0,
    carry: 5,
    pass: 0,
    through_ball: 0,
    dribble: 4,
    tackle: 0,
    press: 8,
    support_run: 5,
    create_space: 5,
    chase_loose_ball: 6,
    hold_shape: 8,
    track_mark: 10,
    step_into_carry_lane: 6,
    idle: 0
  };
  function compress(raw, strongRaw = 1) {
    return 1 - Math.exp(-raw / strongRaw);
  }
  var SHOOT_STRONG_RAW = 1.8;
  var CARRY_STRONG_RAW = 0.8;
  var PASS_STRONG_RAW = 1;
  var DRIBBLE_STRONG_RAW = 0.8;
  var THROUGH_BALL_STRONG_RAW = 0.9;
  var MAX_ADVANCE_SOFTENING = 0.75;
  function forwardPathClearness(player, defendingOutfield) {
    if (defendingOutfield == null) return 0;
    const cfg = getTeamCarryConfig(player.team);
    const me = getCellIndex(player.x, player.y);
    const startCol = player.attackDir === 1 ? me.col + 1 : 0;
    const endCol = player.attackDir === 1 ? GRID_COLS : me.col;
    if (endCol <= startCol) return 1;
    const rowBand = cfg.FORWARD_PATH_ROW_BAND;
    const r0 = Math.max(0, me.row - rowBand);
    const r1 = Math.min(GRID_ROWS - 1, me.row + rowBand);
    let total = 0;
    for (let r = r0; r <= r1; r++) {
      for (let c = startCol; c < endCol; c++) total += defendingOutfield[r][c];
    }
    return 1 - Math.min(1, total / cfg.PATH_DENSITY_SATURATION);
  }
  function getBestCarryLane(player, opponents, allPlayers, defendingOutfield, intent = "balanced") {
    const baseCfg = getTeamCarryConfig(player.team);
    const cfg = { ...baseCfg, ...applyCarryIntent(baseCfg, intent) };
    const teammates = allPlayers.filter((p) => p.team === player.team && p.role !== "GK");
    const avgX = teammates.length > 0 ? teammates.reduce((s, p) => s + p.x, 0) / teammates.length : player.x;
    const teamAdvanceFactor = player.attackDir === 1 ? Math.max(0, Math.min(1, (avgX - PITCH_LENGTH / 2) / (PITCH_LENGTH / 2))) : Math.max(0, Math.min(1, (PITCH_LENGTH / 2 - avgX) / (PITCH_LENGTH / 2)));
    const rolePenaltyScale = 1 - teamAdvanceFactor * MAX_ADVANCE_SOFTENING;
    const goalX = player.attackDir === 1 ? PITCH_LENGTH : 0;
    const goalTargetY = Math.max(GOAL_Y_MIN, Math.min(GOAL_Y_MAX, player.y));
    const tgDx = goalX - player.x;
    const tgDy = goalTargetY - player.y;
    const tgDist = Math.sqrt(tgDx * tgDx + tgDy * tgDy);
    if (tgDist < 0.01) return null;
    const baseDx = tgDx / tgDist;
    const baseDy = tgDy / tgDist;
    const lanes = [
      { dx: baseDx, dy: baseDy },
      rot(baseDx, baseDy, -Math.PI / 6),
      rot(baseDx, baseDy, +Math.PI / 6)
    ];
    for (const extra of getExtraCarryLanes(intent)) {
      if (extra.dir === "far_flank") {
        const towardFar = player.y < PITCH_WIDTH / 2 ? 1 : -1;
        const fdx = player.attackDir * 0.2;
        const fdy = towardFar;
        const mag = Math.sqrt(fdx * fdx + fdy * fdy);
        lanes.push({ dx: fdx / mag, dy: fdy / mag, scoreBonus: extra.scoreBonus });
      }
    }
    let bestLane = null;
    let bestScore = cfg.MIN_TOTAL_SCORE;
    const clearness = forwardPathClearness(player, defendingOutfield);
    const penaltyDamper = 1 - clearness;
    for (const lane of lanes) {
      const breakdown = evaluateCarryLaneBreakdown(player, lane.dx, lane.dy, goalTargetY, opponents, cfg);
      const rawScore = breakdown.score;
      const targetX = player.x + lane.dx * cfg.LOOKAHEAD_DISTANCE;
      const targetY = player.y + lane.dy * cfg.LOOKAHEAD_DISTANCE;
      const xOverrun = Math.max(0, targetX - player.bounds.maxX, player.bounds.minX - targetX);
      const yOverrun = Math.max(0, targetY - player.bounds.maxY, player.bounds.minY - targetY);
      const rolePenalty = (xOverrun + yOverrun) * cfg.ROLE_FIT_PENALTY_SCALE * rolePenaltyScale * penaltyDamper;
      const endLineX = player.attackDir === 1 ? PITCH_LENGTH : 0;
      const distToEndLine = (endLineX - player.x) * player.attackDir;
      const forwardComp = Math.max(0, lane.dx * player.attackDir);
      let bylinePenalty = 0;
      if (distToEndLine < cfg.BYLINE_PENALTY_START && forwardComp > 0) {
        const t = 1 - distToEndLine / cfg.BYLINE_PENALTY_START;
        bylinePenalty = t * forwardComp * cfg.BYLINE_MAX_PENALTY * penaltyDamper;
      }
      const score = rawScore - rolePenalty - bylinePenalty + (lane.scoreBonus ?? 0);
      if (score > bestScore) {
        bestScore = score;
        bestLane = { dx: lane.dx, dy: lane.dy, score, breakdown, rolePenalty, bylinePenalty, laneBonus: lane.scoreBonus ?? 0, rawScore };
      }
    }
    return bestLane;
  }
  var MIN_ACTION_SCORE = 0.15;
  var SHOOT_THRESHOLD = {
    ST: 0.25,
    LW: 0.3,
    RW: 0.3,
    CAM: 0.29,
    LM: 0.42,
    RM: 0.42,
    CM: 0.5,
    CDM: 0.6,
    LWB: 0.65,
    RWB: 0.65,
    LB: 0.72,
    RB: 0.72,
    CB: 0.78,
    GK: 9.99
    // effectively never
  };
  function evalShoot(player, opponents, intent) {
    const goalX = player.attackDir === 1 ? PITCH_LENGTH : 0;
    const dist = Math.abs(goalX - player.x);
    const openAngle = computeOpenAngle(player.x, player.y, goalX);
    const pressure = computeWeightedPressure(player, opponents);
    const xg = computeXG(dist, openAngle, pressure);
    const threshold = SHOOT_THRESHOLD[player.role] ?? 0.5;
    const roleScore = compress(xg / threshold, SHOOT_STRONG_RAW);
    const xgFloor = xg * xg;
    const intentBonus = getShootIntentBonus(intent);
    const score = Math.max(roleScore, xgFloor) + intentBonus;
    return {
      type: "shoot",
      score,
      shootBreakdown: {
        dist,
        openAngle,
        pressure,
        xg,
        threshold,
        roleScore,
        xgFloor,
        intentBonus,
        score
      }
    };
  }
  function evalPass(player, opponents, allPlayers, intent) {
    const teammates = allPlayers.filter((p) => p.team === player.team && p.id !== player.id);
    if (teammates.length === 0) {
      return {
        type: "pass",
        score: 0,
        passBreakdown: {
          toId: null,
          laneScore: 0,
          progressScore: 0,
          receiverSpaceScore: 0,
          distancePenalty: 0,
          goalProximityBonus: 0,
          visionRangePenalty: 0,
          passTargetBonus: 0,
          baseScore: 0,
          playerModifier: 0,
          tacticalModifier: 0,
          rawScore: 0,
          score: 0
        }
      };
    }
    const lanes = evaluatePassLanes(player, teammates, opponents, intent);
    const best = lanes.reduce((a, b) => b.score > a.score ? b : a);
    const bestReceiver = teammates.find((p) => p.id === best.toId);
    const breakdown = bestReceiver ? scorePassToReceiverBreakdown(player, bestReceiver, opponents, intent) : null;
    const score = compress(best.score, PASS_STRONG_RAW);
    return {
      type: "pass",
      score,
      targetId: best.toId,
      passBreakdown: breakdown ? { toId: best.toId, rawScore: best.score, ...breakdown } : {
        toId: best.toId,
        laneScore: 0,
        progressScore: 0,
        receiverSpaceScore: 0,
        distancePenalty: 0,
        goalProximityBonus: 0,
        visionRangePenalty: 0,
        baseScore: 0,
        playerModifier: 0,
        tacticalModifier: 0,
        passTargetBonus: 0,
        rawScore: best.score,
        score: best.score
      }
    };
  }
  function evalCarry(player, outfieldOpponents, allPlayers, defendingOutfield, intent) {
    const lane = getBestCarryLane(player, outfieldOpponents, allPlayers, defendingOutfield, intent);
    if (!lane) return { type: "carry", score: 0, carryBreakdown: null };
    const score = compress(lane.score, CARRY_STRONG_RAW);
    const b = lane.breakdown;
    return {
      type: "carry",
      score,
      dx: lane.dx,
      dy: lane.dy,
      carryBreakdown: {
        dx: lane.dx,
        dy: lane.dy,
        clearanceScore: b.clearanceScore,
        progressScore: b.progressScore,
        angleScore: b.angleScore,
        crowdPenalty: b.crowdPenalty,
        roleBias: b.roleBias,
        visionBonus: b.visionBonus,
        pressurePenalty: b.pressurePenalty,
        baseScore: b.baseScore,
        playerModifier: b.playerModifier,
        rolePenalty: lane.rolePenalty,
        bylinePenalty: lane.bylinePenalty,
        laneBonus: lane.laneBonus,
        rawScore: lane.rawScore,
        score: lane.score
      }
    };
  }
  function evalThroughBall(player, allPlayers, crowdGrid, cachedCells = null) {
    let cells;
    if (cachedCells !== null) {
      cells = cachedCells;
    } else {
      const offsideLine = computeOffsideLine(player.attackDir, allPlayers, player.team, player.x);
      cells = enumerateCandidateCells(player, allPlayers, crowdGrid, offsideLine);
    }
    if (cells.length === 0) {
      return { action: { type: "through_ball", score: 0 }, cells };
    }
    const best = cells[0];
    const score = compress(best.score, THROUGH_BALL_STRONG_RAW);
    return {
      action: {
        type: "through_ball",
        score,
        cellX: best.x,
        cellY: best.y,
        intendedRunnerId: best.components.bestAttackerId
      },
      cells
    };
  }
  function evalDribble(player, opponents) {
    const roleTendency = roleEngine(player.role).carryBias;
    if (roleTendency < DRIBBLE_MIN_BIAS) {
      return {
        type: "dribble",
        score: 0,
        dribbleBreakdown: { targetId: null, roleTendency, forwardBlock: 0, rawScore: 0, score: 0 }
      };
    }
    let closestDist = Infinity;
    let closest = null;
    for (const opp of opponents) {
      if (opp.recoveryTime > 0) continue;
      const d = Math.sqrt((opp.x - player.x) ** 2 + (opp.y - player.y) ** 2);
      if (d < closestDist) {
        closestDist = d;
        closest = opp;
      }
    }
    if (!closest || closestDist > DRIBBLE_ATTEMPT_RANGE) {
      return {
        type: "dribble",
        score: 0,
        dribbleBreakdown: {
          targetId: closest?.id ?? null,
          roleTendency,
          forwardBlock: 0,
          rawScore: 0,
          score: 0
        }
      };
    }
    const fwdDx = (closest.x - player.x) * player.attackDir;
    const fwdDist = Math.sqrt((closest.x - player.x) ** 2 + (closest.y - player.y) ** 2);
    const forwardBlock = fwdDist > 0 ? Math.max(0, fwdDx / fwdDist) : 0;
    const raw = roleTendency * 0.6 + forwardBlock * 0.4;
    const score = compress(raw, DRIBBLE_STRONG_RAW);
    return {
      type: "dribble",
      score,
      targetId: closest.id,
      dribbleBreakdown: { targetId: closest.id, roleTendency, forwardBlock, rawScore: raw, score }
    };
  }
  function decideBallHolder(player, allPlayers, crowdGrid, intent, tbCachedCells = null) {
    const opponents = allPlayers.filter((p) => p.team !== player.team && !isPlayerInRecovery(p));
    const outfieldOpponents = opponents.filter((p) => p.role !== "GK");
    const defendingOutfield = crowdGrid == null ? null : player.team === "A" ? crowdGrid.teamBOutfield : crowdGrid.teamAOutfield;
    const sh = evalShoot(player, opponents, intent);
    const ps = evalPass(player, opponents, allPlayers, intent);
    const ca = evalCarry(player, outfieldOpponents, allPlayers, defendingOutfield, intent);
    const dr = evalDribble(player, outfieldOpponents);
    const tbResult = evalThroughBall(player, allPlayers, crowdGrid, tbCachedCells);
    const tb = tbResult.action;
    const actions = [sh, ca, ps, dr, tb];
    const best = actions.reduce((a, b) => b.score > a.score ? b : a);
    if (isDebugEnabled()) {
      const shootBd = sh.shootBreakdown ?? {
        dist: 0,
        openAngle: 0,
        pressure: 0,
        xg: 0,
        threshold: 0,
        roleScore: 0,
        xgFloor: 0,
        intentBonus: 0,
        score: 0
      };
      const passBd = ps.passBreakdown ?? {
        toId: null,
        laneScore: 0,
        progressScore: 0,
        receiverSpaceScore: 0,
        distancePenalty: 0,
        goalProximityBonus: 0,
        visionRangePenalty: 0,
        passTargetBonus: 0,
        baseScore: 0,
        playerModifier: 0,
        tacticalModifier: 0,
        rawScore: 0,
        score: 0
      };
      const dribbleBd = dr.dribbleBreakdown ?? {
        targetId: null,
        roleTendency: 0,
        forwardBlock: 0,
        rawScore: 0,
        score: 0
      };
      gameBus.emit("decisionScores", {
        playerName: player.name,
        playerId: player.id,
        shoot: sh.score,
        pass: ps.score,
        carry: ca.score,
        dribble: dr.score,
        throughBall: tb.score,
        best: best.type,
        breakdowns: {
          shoot: shootBd,
          pass: passBd,
          carry: ca.carryBreakdown ?? null,
          dribble: dribbleBd
        }
      });
      gameBus.emit("throughBallScores", {
        playerId: player.id,
        playerName: player.name,
        bestScore: tbResult.cells.length > 0 ? tbResult.cells[0].score : 0,
        cells: tbResult.cells.map((c) => ({
          x: c.x,
          y: c.y,
          score: c.score,
          raceMargin: c.components.raceMargin,
          bestAttackerId: c.components.bestAttackerId,
          bestAttackerEta: c.components.bestAttackerEta,
          bestDefenderId: c.components.bestDefenderId,
          bestDefenderEta: c.components.bestDefenderEta,
          raceMarginScore: c.components.raceMarginScore,
          spaceQualityScore: c.components.spaceQualityScore,
          goalThreatScore: c.components.goalThreatScore,
          passerSkillScore: c.components.passerSkillScore,
          pathClearScore: c.components.pathClearScore,
          laneRiskPenalty: c.components.laneRiskPenalty,
          offsideRiskPenalty: c.components.offsideRiskPenalty
        }))
      });
    }
    if (best.score < MIN_ACTION_SCORE) {
      const lane = getBestCarryLane(player, outfieldOpponents, allPlayers, defendingOutfield, intent);
      if (lane) return { type: "carry", dx: lane.dx, dy: lane.dy };
      return { type: "pass" };
    }
    switch (best.type) {
      case "shoot":
        return { type: "shoot" };
      case "pass":
        return { type: "pass" };
      case "carry":
        return { type: "carry", dx: best.dx, dy: best.dy };
      case "dribble":
        return { type: "dribble", targetId: best.targetId };
      case "through_ball":
        return {
          type: "through_ball",
          cellX: best.cellX,
          cellY: best.cellY,
          intendedRunnerId: best.intendedRunnerId ?? null
        };
    }
  }
  function decide(player, ballHolder, hasBall, ballInFlight, allPlayers, offsideLine, possessionTime, setPiece = null, crowdGrid = null, teamIntent = { A: "balanced", B: "balanced" }, tbCachedCells = null) {
    if (hasBall) {
      if (setPiece && player.id === setPiece.takerId) {
        return { type: "pass" };
      }
      return decideBallHolder(player, allPlayers, crowdGrid, teamIntent[player.team], tbCachedCells);
    }
    if (player.team === ballHolder.team) {
      if (player.role === "GK") return { type: "idle" };
      return evaluateOffBall(player, ballHolder, allPlayers, offsideLine, teamIntent[player.team], crowdGrid);
    }
    const dx = ballHolder.x - player.x;
    const dy = ballHolder.y - player.y;
    const dist = Math.sqrt(dx * dx + dy * dy);
    if (isPlayerInRecovery(player)) {
      return { type: "idle" };
    }
    if (dist <= TACKLE_RANGE) {
      return { type: "tackle", targetId: ballHolder.id };
    }
    if (player.role === "GK") {
      return { type: "idle" };
    }
    return evaluateDefensiveDecision(player, ballHolder, allPlayers, possessionTime, crowdGrid, teamIntent[player.team]);
  }

  // src/GameEngine/Domain/AttackingPositioning.ts
  function computeAttackingPosition(player, ballPos, allPlayers, formation, offsideLine, possessionTime = 0) {
    const { ballSupportScale, bounds } = player;
    const base = resolveBasePosition(player.slotIndex, player.attackDir, formation, "attacking");
    const anchorX = base.x;
    const anchorY = base.y;
    let rawX = anchorX;
    let rawY = anchorY;
    const distToBall = Math.sqrt(
      (ballPos.x - player.x) ** 2 + (ballPos.y - player.y) ** 2
    );
    const influenceRange = ATTACK_CONFIG.SUPPORT_DISTANCE * 2;
    const proximityFactor = Math.max(0, 1 - distToBall / influenceRange);
    const influenceWeight = ballSupportScale * ATTACK_CONFIG.BALL_INFLUENCE_WEIGHT * proximityFactor;
    rawY += (ballPos.y - anchorY) * influenceWeight;
    rawX += (ballPos.x - anchorX) * influenceWeight * 0.25;
    const teammates = allPlayers.filter((p) => p.team === player.team && p.id !== player.id);
    let pushX = 0;
    let pushY = 0;
    for (const tm of teammates) {
      const dx = player.x - tm.x;
      const dy = player.y - tm.y;
      const dist = Math.sqrt(dx * dx + dy * dy);
      if (dist < 0.1 || dist >= ATTACK_CONFIG.SUPPORT_DISTANCE) continue;
      const strength = (ATTACK_CONFIG.SUPPORT_DISTANCE - dist) / ATTACK_CONFIG.SUPPORT_DISTANCE;
      pushX += dx / dist * strength;
      pushY += dy / dist * strength;
    }
    rawX += pushX * ATTACK_CONFIG.SPACING_WEIGHT;
    rawY += pushY * ATTACK_CONFIG.SPACING_WEIGHT;
    rawX = anchorX + (rawX - anchorX) * ATTACK_CONFIG.POSITIONAL_FREEDOM;
    rawY = anchorY + (rawY - anchorY) * ATTACK_CONFIG.POSITIONAL_FREEDOM;
    const pushUpT = Math.min(1, possessionTime / POSSESSION_PUSH_UP.BASE_SECONDS);
    const pushUpBias = PUSH_UP_ROLE_BIAS[player.role] ?? 0;
    if (pushUpBias > 0 && pushUpT > 0) {
      rawX += player.attackDir * pushUpT * POSSESSION_PUSH_UP.MAX_YARDS * pushUpBias;
    }
    if (offsideLine !== null) {
      const fwd = player.attackDir;
      const safeX = offsideLine - fwd * ATTACK_CONFIG.OFFSIDE_MARGIN;
      const overrun = (rawX - safeX) * fwd;
      if (overrun > 0) {
        rawX -= overrun * ATTACK_CONFIG.OFFSIDE_AWARENESS * fwd;
      }
    }
    return {
      x: Math.max(0, Math.min(PITCH_LENGTH, rawX)),
      y: Math.max(bounds.minY, Math.min(bounds.maxY, rawY))
    };
  }

  // src/GameEngine/Domain/Positioning.ts
  function computeTargetPosition(player, phase, ballPos, allPlayers, formation, ballHolderId, playerDecision, offsideLine, markTargetId, possessionTime) {
    return phase === "defending" ? computeDefensivePosition(player, ballPos, allPlayers, formation, ballHolderId ?? -1, playerDecision, markTargetId) : computeAttackingPosition(player, ballPos, allPlayers, formation, offsideLine ?? null, possessionTime ?? 0);
  }

  // src/GameEngine/Domain/TeamLineup.ts
  var PRESS_RANGE_BASE_YARDS = 8;
  function teamLineup(raw, role) {
    return {
      withBall: {
        // ── Shooting ─────────────────────────────────────────────────────
        shootAccuracy: role === "GK" ? 0 : Math.min(0.95, raw.finishing / 10),
        // ── Carrying ─────────────────────────────────────────────────────
        // GK: carryVision/Chance = 0 → bestCarryLane always returns null → always passes
        carrySpeed: 5 + raw.speed / 10 * 4,
        // ~5–9 yds/s; acceleration burst added separately in gameState
        carryVision: role === "GK" ? 0 : 6 + raw.vision * 1.2,
        // ~7–18 yds
        speed: raw.speed / 10,
        // 0..1 normalised
        acceleration: raw.acceleration / 10,
        // 0..1 normalised
        // ── Passing ──────────────────────────────────────────────────────
        passingSkill: raw.passing / 10,
        // 0..1 — execution quality
        vision: raw.vision / 10,
        // 0..1 — spot best options
        firstTouch: raw.dribbling / 10,
        // 0..1 — receiver control (from dribbling on roster)
        dribbling: raw.dribbling / 10,
        // 0..1 — 1v1 dribble resolution
        strength: (raw.strength ?? 5) / 10
        // 0..1 — resists press pressure when shooting
      },
      withoutBall: {
        // ── Pressing ────────────────────────────────────────────────────
        pressSpeed: 5 + raw.speed / 10 * 4,
        // ~5–9 yds/s; acceleration burst added separately in gameState
        pressRange: PRESS_RANGE_BASE_YARDS,
        speed: raw.speed / 10,
        // 0..1 normalised
        acceleration: raw.acceleration / 10,
        // 0..1 normalised
        // ── Tackling ────────────────────────────────────────────────────
        tackleChance: 0.1 + raw.tackling * 0.07,
        // ~0.17–0.80
        tackling: raw.tackling / 10,
        // 0..1 floorless — symmetric with withBall.dribbling for 1v1 duels
        // ── Interception (pressing awareness + vision) ──────────────────
        interceptionChance: 0.05 + raw.pressing * 0.05 + raw.vision * 0.02,
        // ~0.17–0.75
        // ── GK attributes (0 for non-GKs) ───────────────────────────────
        gkPositioning: role === "GK" ? raw.pressing / 10 : 0,
        gkReflex: role === "GK" ? raw.reflex / 10 : 0,
        gkDiving: role === "GK" ? raw.jump / 10 : 0,
        strength: (raw.strength ?? 5) / 10
        // 0..1 — physical presence when pressing
      }
    };
  }

  // src/GameInterface/positionHelpers.ts
  var MAIN_ROLE_MAP = {
    // Main roles pass through unchanged
    GK: "GK",
    Defender: "Defender",
    Midfielder: "Midfielder",
    Forward: "Forward",
    // Detailed roles
    CB: "Defender",
    LB: "Defender",
    RB: "Defender",
    LWB: "Defender",
    RWB: "Defender",
    CDM: "Midfielder",
    DM: "Midfielder",
    CM: "Midfielder",
    CAM: "Midfielder",
    AM: "Midfielder",
    LM: "Midfielder",
    RM: "Midfielder",
    LW: "Forward",
    RW: "Forward",
    ST: "Forward",
    CF: "Forward"
  };
  function getMainRole(pos) {
    return MAIN_ROLE_MAP[pos] ?? "Forward";
  }

  // src/Domain/Player.ts
  var MAIN_ROLE_TO_SPECIFICS = {
    GK: ["GK"],
    Defender: ["CB", "LB", "RB", "LWB", "RWB"],
    Midfielder: ["CDM", "CM", "CAM", "LM", "RM"],
    Forward: ["LW", "RW", "ST"]
  };
  var Player = class _Player {
    constructor(overallRating, age) {
      this.overallRating = overallRating;
      this.age = age;
    }
    overallRating;
    age;
    /**
     * Weighted score for a single specific role (e.g. "CB", "CM").
     * Uses a quadratic mean (power mean, p=2) so high-end attributes outweigh
     * mid-range ones — e.g. acc 9 + speed 5 scores higher than acc 8 + speed 6,
     * because a point at the top of the scale is harder to get than one in the middle.
     */
    static scoreForRole(stats, role) {
      const R = roles_default;
      const weights = R[role]?.attrWeights ?? R["CM"]?.attrWeights ?? {};
      let wSum = 0;
      let wTotal = 0;
      for (const [attr, val] of Object.entries(stats)) {
        const w = weights[attr] ?? 0;
        wSum += val * val * w;
        wTotal += w;
      }
      return wTotal > 0 ? Math.sqrt(wSum / wTotal) : 5;
    }
    /**
     * Weighted score for a role. If a main role (GK / Defender / Midfielder / Forward) is
     * passed, returns the best score across every specific role in that band. Specific roles
     * are scored directly.
     */
    static weightedScore(stats, position) {
      const specifics = MAIN_ROLE_TO_SPECIFICS[position];
      if (specifics) {
        let best = 0;
        for (const role of specifics) {
          const s = _Player.scoreForRole(stats, role);
          if (s > best) best = s;
        }
        return best;
      }
      return _Player.scoreForRole(stats, position);
    }
    /** Computes a player's overall AVG — best weighted score across their main role's specifics. */
    static computeOverallAvg(player) {
      const main = getMainRole(player.positions[0] ?? "CM");
      return _Player.weightedScore(player.stats, main);
    }
    /**
     * Returns the player's cached overall AVG, computing and storing it on first access.
     * The cache is invalidated whenever stats change (see `PlayerDevelopment.applyDevelopment`).
     */
    static overallAvg(player) {
      if (typeof player.overallAvg === "number") return player.overallAvg;
      const v = _Player.computeOverallAvg(player);
      player.overallAvg = v;
      return v;
    }
    /** Form band from last 5 ratings average; empty list uses 6.0 baseline. */
    static formToStatus(recentRatings) {
      const avg = recentRatings.length > 0 ? recentRatings.reduce((a, b) => a + b, 0) / recentRatings.length : 6;
      if (avg >= 7.5) return 5;
      if (avg >= 7) return 4;
      if (avg >= 6.5) return 3;
      if (avg >= 6) return 2;
      return 1;
    }
    static moraleToStatus(morale) {
      if (morale >= 85) return 5;
      if (morale >= 70) return 4;
      if (morale >= 50) return 3;
      if (morale >= 30) return 2;
      return 1;
    }
    /** `points` is the accumulated training score (0–5). Maps directly to intensity bands. */
    static trainingToStatus(points) {
      if (points > 4) return 5;
      if (points > 2) return 4;
      if (points > 1) return 3;
      if (points > 0) return 2;
      return 1;
    }
    /**
     * Estimated value in millions of £ (float), before rounding to whole pounds.
     *
     * Age curve is biased toward youth: a 19-year-old with decent ability commands
     * a steep premium over the same rating at peak, reflecting years of expected
     * growth. Veterans decline sharply after 30.
     */
    get valueMillions() {
      const base = this.overallRating * this.overallRating * 0.8;
      const a = this.age;
      const ageFactor = a <= 19 ? 2.4 : a <= 21 ? 2 : a <= 23 ? 1.6 : a <= 25 ? 1.3 : a <= 28 ? 1 : a <= 30 ? 0.75 : a <= 32 ? 0.5 : a <= 34 ? 0.3 : 0.15;
      return base * ageFactor;
    }
    /** Estimated transfer value in whole pounds. */
    get price() {
      return Math.round(this.valueMillions) * 1e6;
    }
    /** Short label for cards / lists (e.g. `"12.5M"`). */
    get priceLabel() {
      const v = this.valueMillions;
      if (v >= 100) return `${Math.round(v)}M`;
      return `${v.toFixed(1)}M`;
    }
    /** Weekly wage label (e.g. `"45k"`). */
    get salaryLabel() {
      const weekly = Math.round(this.overallRating * this.overallRating * 350);
      if (weekly >= 1e3) return `${(weekly / 1e3).toFixed(0)}k`;
      return `${weekly}`;
    }
  };

  // src/Domain/PlayerBuffs.ts
  var LEVEL_EFFECT = {
    1: { neg2: 25, neg1: 40, zero: 35, pos1: 0, pos2: 0 },
    2: { neg2: 10, neg1: 35, zero: 45, pos1: 10, pos2: 0 },
    3: { neg2: 0, neg1: 15, zero: 70, pos1: 15, pos2: 0 },
    4: { neg2: 0, neg1: 5, zero: 55, pos1: 30, pos2: 10 },
    5: { neg2: 0, neg1: 0, zero: 40, pos1: 40, pos2: 20 }
  };
  var FORM_BIAS = {
    1: { neg: 10, pos: -10 },
    2: { neg: 5, pos: -5 },
    3: { neg: 0, pos: 0 },
    4: { neg: -5, pos: 5 },
    5: { neg: -10, pos: 10 }
  };
  var TRAINING_ATTRS = [
    "speed",
    "acceleration",
    "stamina",
    "strength",
    "jump",
    "tackling",
    "pressing"
  ];
  var MORALE_ATTRS = [
    "passing",
    "vision",
    "finishing",
    "dribbling",
    "heading"
  ];
  var TRAINING_TARGET_COUNT = 2;
  var MORALE_TARGET_COUNT = 2;
  var TRAINING_APPLY_CHANCE = 0.6;
  var MORALE_APPLY_CHANCE = 0.7;
  function clampStat(n) {
    return n < 0 ? 0 : n > 10 ? 10 : n;
  }
  function applyFormBias(table, formLevel) {
    const bias = FORM_BIAS[formLevel];
    const t = { ...table };
    if (bias.pos > 0) {
      let move = bias.pos;
      const takeNeg1 = Math.min(t.neg1, move);
      t.neg1 -= takeNeg1;
      t.pos1 += takeNeg1;
      move -= takeNeg1;
      const takeNeg2 = Math.min(t.neg2, move);
      t.neg2 -= takeNeg2;
      t.pos2 += takeNeg2;
    }
    if (bias.neg > 0) {
      let move = bias.neg;
      const takePos1 = Math.min(t.pos1, move);
      t.pos1 -= takePos1;
      t.neg1 += takePos1;
      move -= takePos1;
      const takePos2 = Math.min(t.pos2, move);
      t.pos2 -= takePos2;
      t.neg2 += takePos2;
    }
    return t;
  }
  function roll(table, random01 = Math.random) {
    const r = random01() * 100;
    if (r < table.neg2) return -2;
    if (r < table.neg2 + table.neg1) return -1;
    if (r < table.neg2 + table.neg1 + table.zero) return 0;
    if (r < table.neg2 + table.neg1 + table.zero + table.pos1) return 1;
    return 2;
  }
  function pickRandomSubset(items, count, random01) {
    const copy = [...items];
    for (let i = copy.length - 1; i > 0; i--) {
      const j = Math.floor(random01() * (i + 1));
      [copy[i], copy[j]] = [copy[j], copy[i]];
    }
    return copy.slice(0, Math.min(count, copy.length));
  }
  function applyTraining(trainingLevel, formLevel, deltas, random01) {
    const base = LEVEL_EFFECT[trainingLevel];
    const table = applyFormBias(base, formLevel);
    const targets = pickRandomSubset(TRAINING_ATTRS, TRAINING_TARGET_COUNT, random01);
    for (const attr of targets) {
      if (random01() < TRAINING_APPLY_CHANCE) {
        deltas[attr] = (deltas[attr] ?? 0) + roll(table, random01);
      }
    }
  }
  function applyMorale(moraleLevel, formLevel, deltas, random01) {
    const base = LEVEL_EFFECT[moraleLevel];
    const table = applyFormBias(base, formLevel);
    const targets = pickRandomSubset(MORALE_ATTRS, MORALE_TARGET_COUNT, random01);
    for (const attr of targets) {
      if (random01() < MORALE_APPLY_CHANCE) {
        deltas[attr] = (deltas[attr] ?? 0) + roll(table, random01);
      }
    }
  }
  function computeBuffedStats(stats, trainingLevel, moraleLevel, formLevel, random01 = Math.random) {
    const deltas = {};
    applyTraining(trainingLevel, formLevel, deltas, random01);
    applyMorale(moraleLevel, formLevel, deltas, random01);
    const out = { ...stats };
    for (const key of Object.keys(stats)) {
      const delta = deltas[key] ?? 0;
      out[key] = clampStat(stats[key] + delta);
    }
    return out;
  }

  // src/GameEngine/Domain/SetPieceLayouts.ts
  var f433 = {
    formationId: "4-3-3",
    kickOff: { slots: [
      { role: "GK", x: 10, y: 37 },
      { role: "LB", x: 36, y: 11 },
      { role: "CB", x: 38, y: 28 },
      { role: "CB", x: 38, y: 46 },
      { role: "RB", x: 36, y: 63 },
      { role: "CM", x: 50, y: 24 },
      { role: "CM", x: 50, y: 50 },
      { role: "CAM", x: 45, y: 37 },
      { role: "LW", x: 55, y: 9 },
      { role: "ST", x: 57, y: 37 },
      // ball taker — closest to center circle
      { role: "RW", x: 55, y: 65 }
    ] },
    kickOffDefend: { slots: [
      { role: "GK", x: 5, y: 37 },
      { role: "LB", x: 13, y: 11 },
      { role: "CB", x: 14, y: 28 },
      { role: "CB", x: 14, y: 46 },
      { role: "RB", x: 13, y: 63 },
      { role: "CM", x: 38, y: 24 },
      { role: "CM", x: 38, y: 50 },
      { role: "CAM", x: 36, y: 37 },
      { role: "LW", x: 50, y: 8 },
      { role: "ST", x: 45, y: 37 },
      { role: "RW", x: 50, y: 66 }
    ] },
    goalKick: { slots: [
      { role: "GK", x: 5, y: 37 },
      // taker — closest to ball at goal
      { role: "LB", x: 13, y: 11 },
      { role: "CB", x: 15, y: 28 },
      { role: "CB", x: 15, y: 46 },
      { role: "RB", x: 13, y: 63 },
      { role: "CM", x: 38, y: 24 },
      { role: "CM", x: 38, y: 50 },
      { role: "CAM", x: 50, y: 37 },
      { role: "LW", x: 55, y: 11 },
      { role: "ST", x: 60, y: 37 },
      { role: "RW", x: 55, y: 63 }
    ] },
    corner_Attack: { slots: [
      { role: "LW", x: PITCH_LENGTH, y: 3 },
      // taker at corner flag
      { role: "ST", x: 103, y: 37 },
      // central aerial threat
      { role: "CAM", x: 100, y: 28 },
      // near post run
      { role: "CM", x: 97, y: 50 },
      // back post run
      { role: "CB", x: 93, y: 28 },
      // late arrival
      { role: "CB", x: 90, y: 46 },
      // support
      { role: "CM", x: 88, y: 20 },
      // edge of box
      { role: "RW", x: 80, y: 65 },
      // outside box
      { role: "LB", x: 75, y: 12 },
      // safety
      { role: "RB", x: 75, y: 62 },
      // safety
      { role: "GK", x: 10, y: 37 }
      // stays back
    ] },
    corner_Defend: { slots: [
      { role: "GK", x: 5, y: 37 },
      // organizing
      { role: "LB", x: 10, y: 12 },
      // near post
      { role: "CB", x: 9, y: 28 },
      // goal line
      { role: "CB", x: 9, y: 46 },
      // goal line
      { role: "RB", x: 10, y: 62 },
      // near post
      { role: "CM", x: 18, y: 22 },
      // edge of box
      { role: "CM", x: 18, y: 52 },
      // edge of box
      { role: "CAM", x: 22, y: 37 },
      // center box
      { role: "LW", x: 35, y: 8 },
      // counter threat
      { role: "ST", x: 55, y: 37 },
      // halfway (counter)
      { role: "RW", x: 35, y: 66 }
      // counter threat
    ] },
    throwIn_Attack: { slots: [
      { role: "LW", x: 70, y: 2 },
      // taker near touchline
      { role: "ST", x: 75, y: 37 },
      { role: "CAM", x: 72, y: 25 },
      { role: "CM", x: 65, y: 30 },
      { role: "CM", x: 65, y: 50 },
      { role: "CB", x: 40, y: 32 },
      { role: "CB", x: 40, y: 42 },
      { role: "LB", x: 30, y: 12 },
      { role: "RB", x: 30, y: 62 },
      { role: "RW", x: 70, y: 65 },
      { role: "GK", x: 10, y: 37 }
    ] },
    throwIn_Defend: { slots: [
      { role: "GK", x: 10, y: 37 },
      { role: "LB", x: 15, y: 11 },
      { role: "CB", x: 18, y: 28 },
      { role: "CB", x: 18, y: 46 },
      { role: "RB", x: 15, y: 63 },
      { role: "CM", x: 40, y: 24 },
      { role: "CM", x: 40, y: 50 },
      { role: "CAM", x: 45, y: 37 },
      { role: "LW", x: 50, y: 11 },
      { role: "ST", x: 55, y: 37 },
      { role: "RW", x: 50, y: 63 }
    ] },
    freeKick_Attack: { slots: [
      { role: "ST", x: 103, y: 37 },
      // aerial target
      { role: "CAM", x: 103, y: 28 },
      // near post
      { role: "LW", x: 100, y: 46 },
      // taker or target
      { role: "RW", x: 100, y: 28 },
      // target
      { role: "CM", x: 95, y: 20 },
      // edge of box
      { role: "CM", x: 95, y: 54 },
      // edge of box
      { role: "CB", x: 90, y: 32 },
      // comes up
      { role: "CB", x: 90, y: 42 },
      // comes up
      { role: "LB", x: 75, y: 12 },
      // safety
      { role: "RB", x: 75, y: 62 },
      // safety
      { role: "GK", x: 10, y: 37 }
      // stays back
    ] },
    freeKick_Defend: { slots: [
      { role: "GK", x: 5, y: 37 },
      // organizing wall
      { role: "LB", x: 10, y: 15 },
      // wall / defense
      { role: "CB", x: 8, y: 28 },
      // goal line
      { role: "CB", x: 8, y: 46 },
      // goal line
      { role: "RB", x: 10, y: 59 },
      // wall / defense
      { role: "CM", x: 20, y: 22 },
      // mark attacker
      { role: "CM", x: 20, y: 52 },
      // mark attacker
      { role: "CAM", x: 25, y: 37 },
      // cover zone
      { role: "LW", x: 35, y: 8 },
      // counter threat
      { role: "ST", x: 55, y: 37 },
      // halfway
      { role: "RW", x: 35, y: 66 }
      // counter threat
    ] },
    offside_fk: { slots: [
      { role: "GK", x: 8, y: 37 },
      { role: "LB", x: 22, y: 13 },
      // wide outlet
      { role: "CB", x: 25, y: 28 },
      // likely taker
      { role: "CB", x: 25, y: 46 },
      // likely taker
      { role: "RB", x: 22, y: 61 },
      // wide outlet
      { role: "CM", x: 42, y: 26 },
      // short support
      { role: "CM", x: 42, y: 48 },
      // short support
      { role: "CAM", x: 52, y: 37 },
      // central receiver
      { role: "LW", x: 62, y: 12 },
      // stretch high
      { role: "ST", x: 68, y: 37 },
      // pinned high
      { role: "RW", x: 62, y: 62 }
      // stretch high
    ] }
  };
  var f442 = {
    formationId: "4-4-2",
    kickOff: { slots: [
      { role: "GK", x: 10, y: 37 },
      { role: "LB", x: 36, y: 11 },
      { role: "CB", x: 38, y: 28 },
      { role: "CB", x: 38, y: 46 },
      { role: "RB", x: 36, y: 63 },
      { role: "LM", x: 52, y: 9 },
      { role: "CM", x: 50, y: 24 },
      { role: "CM", x: 50, y: 50 },
      { role: "RM", x: 52, y: 65 },
      { role: "ST", x: 57, y: 28 },
      // ball taker
      { role: "ST", x: 57, y: 46 }
      // partner
    ] },
    kickOffDefend: { slots: [
      { role: "GK", x: 5, y: 37 },
      { role: "LB", x: 13, y: 11 },
      { role: "CB", x: 14, y: 28 },
      { role: "CB", x: 14, y: 46 },
      { role: "RB", x: 13, y: 63 },
      { role: "LM", x: 40, y: 9 },
      { role: "CM", x: 38, y: 24 },
      { role: "CM", x: 38, y: 50 },
      { role: "RM", x: 40, y: 65 },
      { role: "ST", x: 60, y: 28 },
      // circle rule will push to edge if inside
      { role: "ST", x: 60, y: 46 }
    ] },
    goalKick: { slots: [
      { role: "GK", x: 5, y: 37 },
      // taker
      { role: "LB", x: 13, y: 11 },
      { role: "CB", x: 15, y: 28 },
      { role: "CB", x: 15, y: 46 },
      { role: "RB", x: 13, y: 63 },
      { role: "LM", x: 55, y: 9 },
      { role: "CM", x: 38, y: 24 },
      { role: "CM", x: 38, y: 50 },
      { role: "RM", x: 55, y: 65 },
      { role: "ST", x: 60, y: 28 },
      { role: "ST", x: 60, y: 46 }
    ] },
    corner_Attack: { slots: [
      { role: "LM", x: PITCH_LENGTH, y: 3 },
      // taker
      { role: "ST", x: 103, y: 37 },
      // central aerial
      { role: "ST", x: 100, y: 28 },
      // near post
      { role: "CM", x: 97, y: 50 },
      // back post
      { role: "CM", x: 90, y: 28 },
      // edge of box
      { role: "CB", x: 88, y: 46 },
      // arrives late
      { role: "CB", x: 85, y: 22 },
      // late support
      { role: "RM", x: 80, y: 65 },
      // outside box
      { role: "LB", x: 75, y: 18 },
      // safety
      { role: "RB", x: 75, y: 56 },
      // safety
      { role: "GK", x: 10, y: 37 }
      // stays back
    ] },
    corner_Defend: { slots: [
      { role: "GK", x: 5, y: 37 },
      { role: "LB", x: 10, y: 12 },
      { role: "CB", x: 9, y: 28 },
      { role: "CB", x: 9, y: 46 },
      { role: "RB", x: 10, y: 62 },
      { role: "LM", x: 22, y: 8 },
      // counter threat
      { role: "CM", x: 18, y: 22 },
      { role: "CM", x: 18, y: 52 },
      { role: "RM", x: 22, y: 66 },
      // counter threat
      { role: "ST", x: 55, y: 28 },
      // halfway (counter)
      { role: "ST", x: 55, y: 46 }
      // halfway (counter)
    ] },
    throwIn_Attack: { slots: [
      { role: "LM", x: 70, y: 2 },
      // taker
      { role: "ST", x: 75, y: 28 },
      { role: "ST", x: 72, y: 46 },
      { role: "CM", x: 65, y: 28 },
      { role: "CM", x: 65, y: 46 },
      { role: "RM", x: 70, y: 72 },
      { role: "CB", x: 40, y: 30 },
      { role: "CB", x: 40, y: 44 },
      { role: "LB", x: 30, y: 12 },
      { role: "RB", x: 30, y: 62 },
      { role: "GK", x: 10, y: 37 }
    ] },
    throwIn_Defend: { slots: [
      { role: "GK", x: 10, y: 37 },
      { role: "LB", x: 15, y: 11 },
      { role: "CB", x: 18, y: 28 },
      { role: "CB", x: 18, y: 46 },
      { role: "RB", x: 15, y: 63 },
      { role: "LM", x: 50, y: 9 },
      { role: "CM", x: 40, y: 24 },
      { role: "CM", x: 40, y: 50 },
      { role: "RM", x: 50, y: 65 },
      { role: "ST", x: 55, y: 28 },
      { role: "ST", x: 55, y: 46 }
    ] },
    freeKick_Attack: { slots: [
      { role: "ST", x: 103, y: 37 },
      { role: "ST", x: 100, y: 28 },
      { role: "CM", x: 95, y: 50 },
      { role: "CM", x: 95, y: 24 },
      { role: "LM", x: 100, y: 46 },
      // taker or target
      { role: "RM", x: 98, y: 30 },
      { role: "CB", x: 88, y: 37 },
      { role: "CB", x: 85, y: 44 },
      { role: "LB", x: 75, y: 12 },
      { role: "RB", x: 75, y: 62 },
      { role: "GK", x: 10, y: 37 }
    ] },
    freeKick_Defend: { slots: [
      { role: "GK", x: 5, y: 37 },
      { role: "LB", x: 10, y: 15 },
      { role: "CB", x: 8, y: 28 },
      { role: "CB", x: 8, y: 46 },
      { role: "RB", x: 10, y: 59 },
      { role: "LM", x: 35, y: 8 },
      { role: "CM", x: 20, y: 22 },
      { role: "CM", x: 20, y: 52 },
      { role: "RM", x: 35, y: 66 },
      { role: "ST", x: 55, y: 28 },
      { role: "ST", x: 55, y: 46 }
    ] },
    offside_fk: { slots: [
      { role: "GK", x: 8, y: 37 },
      { role: "LB", x: 22, y: 13 },
      { role: "CB", x: 25, y: 28 },
      // likely taker
      { role: "CB", x: 25, y: 46 },
      // likely taker
      { role: "RB", x: 22, y: 61 },
      { role: "LM", x: 50, y: 11 },
      // wide outlet
      { role: "CM", x: 42, y: 26 },
      { role: "CM", x: 42, y: 48 },
      { role: "RM", x: 50, y: 63 },
      // wide outlet
      { role: "ST", x: 66, y: 30 },
      // pinned high
      { role: "ST", x: 66, y: 44 }
      // pinned high
    ] }
  };
  var f352 = {
    formationId: "3-5-2",
    kickOff: { slots: [
      { role: "GK", x: 10, y: 37 },
      { role: "CB", x: 38, y: 18 },
      { role: "CB", x: 38, y: 37 },
      { role: "CB", x: 38, y: 56 },
      { role: "LWB", x: 50, y: 8 },
      { role: "CM", x: 50, y: 26 },
      { role: "CDM", x: 45, y: 37 },
      { role: "CM", x: 50, y: 48 },
      { role: "RWB", x: 50, y: 66 },
      { role: "ST", x: 57, y: 28 },
      // ball taker
      { role: "ST", x: 57, y: 46 }
      // partner
    ] },
    kickOffDefend: { slots: [
      { role: "GK", x: 5, y: 37 },
      { role: "CB", x: 14, y: 18 },
      { role: "CB", x: 14, y: 37 },
      { role: "CB", x: 14, y: 56 },
      { role: "LWB", x: 38, y: 8 },
      { role: "CDM", x: 32, y: 37 },
      { role: "CM", x: 38, y: 26 },
      { role: "CM", x: 38, y: 48 },
      { role: "RWB", x: 38, y: 66 },
      { role: "ST", x: 60, y: 28 },
      // circle rule will push to edge if inside
      { role: "ST", x: 60, y: 46 }
    ] },
    goalKick: { slots: [
      { role: "GK", x: 5, y: 37 },
      // taker
      { role: "CB", x: 15, y: 18 },
      { role: "CB", x: 15, y: 37 },
      { role: "CB", x: 15, y: 56 },
      { role: "LWB", x: 13, y: 8 },
      { role: "CM", x: 38, y: 24 },
      { role: "CDM", x: 28, y: 37 },
      { role: "CM", x: 38, y: 50 },
      { role: "RWB", x: 13, y: 66 },
      { role: "ST", x: 60, y: 28 },
      { role: "ST", x: 60, y: 46 }
    ] },
    corner_Attack: { slots: [
      { role: "LWB", x: PITCH_LENGTH, y: 3 },
      // taker at corner
      { role: "ST", x: 103, y: 37 },
      { role: "ST", x: 100, y: 28 },
      { role: "CM", x: 97, y: 50 },
      { role: "CM", x: 93, y: 20 },
      { role: "CDM", x: 90, y: 37 },
      { role: "CB", x: 88, y: 46 },
      { role: "CB", x: 85, y: 56 },
      { role: "CB", x: 85, y: 20 },
      { role: "RWB", x: 78, y: 66 },
      { role: "GK", x: 10, y: 37 }
    ] },
    corner_Defend: { slots: [
      { role: "GK", x: 5, y: 37 },
      { role: "CB", x: 9, y: 18 },
      { role: "CB", x: 8, y: 37 },
      { role: "CB", x: 9, y: 56 },
      { role: "LWB", x: 12, y: 8 },
      { role: "CM", x: 18, y: 24 },
      { role: "CDM", x: 16, y: 37 },
      { role: "CM", x: 18, y: 50 },
      { role: "RWB", x: 12, y: 66 },
      { role: "ST", x: 55, y: 28 },
      { role: "ST", x: 55, y: 46 }
    ] },
    throwIn_Attack: { slots: [
      { role: "LWB", x: 70, y: 2 },
      // taker
      { role: "ST", x: 75, y: 28 },
      { role: "ST", x: 72, y: 46 },
      { role: "CM", x: 65, y: 26 },
      { role: "CDM", x: 62, y: 37 },
      { role: "CM", x: 65, y: 48 },
      { role: "CB", x: 45, y: 18 },
      { role: "CB", x: 45, y: 37 },
      { role: "CB", x: 45, y: 56 },
      { role: "RWB", x: 70, y: 72 },
      { role: "GK", x: 10, y: 37 }
    ] },
    throwIn_Defend: { slots: [
      { role: "GK", x: 10, y: 37 },
      { role: "CB", x: 18, y: 18 },
      { role: "CB", x: 18, y: 37 },
      { role: "CB", x: 18, y: 56 },
      { role: "LWB", x: 13, y: 8 },
      { role: "CM", x: 40, y: 24 },
      { role: "CDM", x: 30, y: 37 },
      { role: "CM", x: 40, y: 50 },
      { role: "RWB", x: 13, y: 66 },
      { role: "ST", x: 55, y: 28 },
      { role: "ST", x: 55, y: 46 }
    ] },
    freeKick_Attack: { slots: [
      { role: "ST", x: 103, y: 28 },
      { role: "ST", x: 100, y: 46 },
      { role: "CM", x: 98, y: 37 },
      // taker zone
      { role: "CM", x: 95, y: 20 },
      { role: "CDM", x: 92, y: 55 },
      { role: "CB", x: 88, y: 28 },
      { role: "CB", x: 85, y: 46 },
      { role: "CB", x: 82, y: 37 },
      { role: "LWB", x: 78, y: 8 },
      { role: "RWB", x: 78, y: 66 },
      { role: "GK", x: 10, y: 37 }
    ] },
    freeKick_Defend: { slots: [
      { role: "GK", x: 5, y: 37 },
      { role: "CB", x: 8, y: 18 },
      { role: "CB", x: 7, y: 37 },
      { role: "CB", x: 8, y: 56 },
      { role: "LWB", x: 10, y: 8 },
      { role: "CM", x: 20, y: 24 },
      { role: "CDM", x: 16, y: 37 },
      { role: "CM", x: 20, y: 50 },
      { role: "RWB", x: 10, y: 66 },
      { role: "ST", x: 55, y: 28 },
      { role: "ST", x: 55, y: 46 }
    ] },
    offside_fk: { slots: [
      { role: "GK", x: 8, y: 37 },
      { role: "CB", x: 25, y: 18 },
      // likely taker
      { role: "CB", x: 25, y: 37 },
      // likely taker
      { role: "CB", x: 25, y: 56 },
      // likely taker
      { role: "LWB", x: 48, y: 10 },
      // wide outlet
      { role: "CM", x: 42, y: 26 },
      { role: "CDM", x: 38, y: 37 },
      // short support
      { role: "CM", x: 42, y: 48 },
      { role: "RWB", x: 48, y: 64 },
      // wide outlet
      { role: "ST", x: 66, y: 30 },
      // pinned high
      { role: "ST", x: 66, y: 44 }
      // pinned high
    ] }
  };
  var REGISTRY = [f433, f442, f352];
  function getFormationSetPieces(formationId) {
    return REGISTRY.find((l) => l.formationId === formationId) ?? null;
  }
  function generateKickoffLayout(formation) {
    const CENTRE_LINE = 57;
    return {
      slots: formation.defending.map((slot) => ({
        role: slot.role,
        x: Math.min(slot.x, CENTRE_LINE),
        y: slot.y
      }))
    };
  }

  // src/GameEngine/Domain/SetPiecePositioning.ts
  var CENTRE_X = PITCH_MID_X;
  var CENTRE_Y = 37;
  var CIRCLE_RADIUS = 10.5;
  function applySetPieceToTeam(players, teamId, layout) {
    const teamPlayers = players.filter((p) => p.team === teamId);
    if (teamPlayers.length === 0 || layout.slots.length === 0) return players;
    const attackDir = teamPlayers[0].attackDir;
    const roleSlots = /* @__PURE__ */ new Map();
    for (const slot of layout.slots) {
      const list = roleSlots.get(slot.role) ?? [];
      list.push(slot);
      roleSlots.set(slot.role, list);
    }
    const sorted = [...teamPlayers].sort((a, b) => a.slotIndex - b.slotIndex);
    const roleIndex = /* @__PURE__ */ new Map();
    const updates = /* @__PURE__ */ new Map();
    for (const player of sorted) {
      const slots = roleSlots.get(player.role);
      if (!slots) continue;
      const idx = roleIndex.get(player.role) ?? 0;
      roleIndex.set(player.role, idx + 1);
      if (idx >= slots.length) continue;
      const slot = slots[idx];
      const engineX = attackDir === 1 ? slot.x : PITCH_LENGTH - slot.x;
      updates.set(player.id, { x: engineX, y: slot.y });
    }
    return players.map((p) => {
      const pos = updates.get(p.id);
      if (!pos) return p;
      return { ...p, x: pos.x, y: pos.y, targetPosition: { x: pos.x, y: pos.y } };
    });
  }
  function enforceKickoffCircleRule(players, defendingTeam) {
    return players.map((p) => {
      if (p.team !== defendingTeam) return p;
      const dx = p.x - CENTRE_X;
      const dy = p.y - CENTRE_Y;
      const dist = Math.sqrt(dx * dx + dy * dy);
      if (dist >= CIRCLE_RADIUS) return p;
      const normX = dist < 0.01 ? p.attackDir === -1 ? 1 : -1 : dx / dist;
      const normY = dist < 0.01 ? 0 : dy / dist;
      const newX = CENTRE_X + normX * CIRCLE_RADIUS;
      const newY = CENTRE_Y + normY * CIRCLE_RADIUS;
      return { ...p, x: newX, y: newY, targetPosition: { x: newX, y: newY } };
    });
  }

  // src/GameEngine/Domain/AiSubstitution.ts
  var AI_SUB_CHECK_INTERVAL = 300;
  var LOW_ENERGY_THRESHOLD = 40;
  var CRITICAL_ENERGY_THRESHOLD = 25;
  function evaluateAiSubstitutions(state, team) {
    if (state.matchPhase !== "secondHalf") return [];
    const subsRemaining = team === "A" ? state.subsRemainingA : state.subsRemainingB;
    if (subsRemaining <= 0) return [];
    const bench = team === "A" ? state.benchA : state.benchB;
    if (bench.length === 0) return [];
    const onPitch = state.players.filter((p) => p.team === team && p.role !== "GK");
    const usedBenchIds = /* @__PURE__ */ new Set();
    const subs = [];
    const candidates = onPitch.filter((p) => p.energy < LOW_ENERGY_THRESHOLD).sort((a, b) => a.energy - b.energy);
    for (const tired of candidates) {
      if (subs.length >= subsRemaining) break;
      const slotRole = tired.role;
      const availableBench = bench.filter((p) => !usedBenchIds.has(p.id));
      if (availableBench.length === 0) break;
      const best = findBestBenchForRole(availableBench, slotRole);
      if (!best) continue;
      const worthSub = tired.energy < CRITICAL_ENERGY_THRESHOLD || best.energy > tired.energy + 20;
      if (!worthSub) continue;
      subs.push({ outId: tired.id, inId: best.id });
      usedBenchIds.add(best.id);
    }
    return subs;
  }
  function findBestBenchForRole(bench, role) {
    if (bench.length === 0) return null;
    const exactMatch = bench.filter((p) => p.role === role).sort((a, b) => scoreForRole(b, role) - scoreForRole(a, role));
    if (exactMatch[0]) return exactMatch[0];
    const mainRoleMatch = bench.filter((p) => sameMainRole(p.role, role)).sort((a, b) => scoreForRole(b, role) - scoreForRole(a, role));
    if (mainRoleMatch[0]) return mainRoleMatch[0];
    return bench.sort((a, b) => scoreForRole(b, role) - scoreForRole(a, role))[0] ?? null;
  }
  function scoreForRole(player, role) {
    const statScore = player.baseStats.withBall.speed + player.baseStats.withBall.passingSkill + player.baseStats.withoutBall.tackleChance;
    return statScore * (player.energy / 100);
  }
  var MAIN_ROLE_BANDS = {
    GK: "GK",
    LB: "DEF",
    CB: "DEF",
    RB: "DEF",
    LWB: "DEF",
    RWB: "DEF",
    CDM: "MID",
    CM: "MID",
    CAM: "MID",
    LM: "MID",
    RM: "MID",
    LW: "FWD",
    RW: "FWD",
    ST: "FWD"
  };
  function sameMainRole(roleA, roleB) {
    return (MAIN_ROLE_BANDS[roleA] ?? roleA) === (MAIN_ROLE_BANDS[roleB] ?? roleB);
  }
  function shouldCheckAiSubs(matchTime, dt) {
    const prev = matchTime - dt;
    const cur = matchTime;
    return Math.floor(prev / AI_SUB_CHECK_INTERVAL) !== Math.floor(cur / AI_SUB_CHECK_INTERVAL);
  }

  // src/GameEngine/Domain/IntentDetection.ts
  var COUNTER_ATTACK_MAX_OPPONENTS_IN_ATTACKING_40 = 5;
  var SWITCH_PLAY_WIDE_THRESHOLD = 18;
  var SWITCH_PLAY_FAR_CHANNEL_WIDTH = 19;
  var SWITCH_PLAY_FAR_X_WINDOW = 22;
  var SWITCH_PLAY_FAR_MAX_OPPONENTS = 1;
  var SWITCH_PLAY_PROBABILITY = {
    possession: 0.45,
    balanced: 0.35,
    high_press: 0.35,
    counter_attack: 0.12,
    direct_play: 0.12
  };
  var SWITCH_PLAY_DEFAULT_PROBABILITY = 0.35;
  function detectTeamIntent(state, team, opts) {
    const allowSwitchPlay = opts?.allowSwitchPlay ?? true;
    const style = getTeamTacticalStyle(team);
    const holder = state.players.find((p) => p.id === state.ballHolderId);
    const hasBall = holder?.team === team;
    if (allowSwitchPlay && hasBall && shouldSwitchPlay(state, team, style)) return "switch_play";
    if (style === "counter_attack") {
      return detectCounterAttackTacticIntent(state, team);
    }
    return "balanced";
  }
  function shouldSwitchPlay(state, team, style) {
    if (!isSwitchPlayOpportunity(state, team)) return false;
    const probability = SWITCH_PLAY_PROBABILITY[style] ?? SWITCH_PLAY_DEFAULT_PROBABILITY;
    const seed = Math.round(state.matchTime - state.possessionTime);
    return seededRandom(team, seed) < probability;
  }
  function isSwitchPlayOpportunity(state, team) {
    const holder = state.players.find((p) => p.id === state.ballHolderId);
    if (!holder || holder.team !== team) return false;
    const fromCentre = holder.y - PITCH_WIDTH / 2;
    if (Math.abs(fromCentre) < SWITCH_PLAY_WIDE_THRESHOLD) return false;
    const holderOnTopSide = fromCentre < 0;
    const opponentTeam = team === "A" ? "B" : "A";
    let oppInFarFlank = 0;
    for (const p of state.players) {
      if (p.team !== opponentTeam) continue;
      const inFarChannel = holderOnTopSide ? p.y > PITCH_WIDTH - SWITCH_PLAY_FAR_CHANNEL_WIDTH : p.y < SWITCH_PLAY_FAR_CHANNEL_WIDTH;
      if (!inFarChannel) continue;
      if (Math.abs(p.x - holder.x) > SWITCH_PLAY_FAR_X_WINDOW) continue;
      oppInFarFlank++;
      if (oppInFarFlank > SWITCH_PLAY_FAR_MAX_OPPONENTS) return false;
    }
    return true;
  }
  function seededRandom(team, seed) {
    const salt = team === "A" ? 0.1234 : 0.8765;
    const x = Math.sin(seed * 12.9898 + salt * 78.233) * 43758.5453;
    return x - Math.floor(x);
  }
  function detectCounterAttackTacticIntent(state, team) {
    const holder = state.players.find((p) => p.id === state.ballHolderId);
    const hasBall = holder?.team === team;
    if (hasBall) {
      if (isCounterAttackOpportunity(state, team)) return "counter_attack";
      return "balanced";
    }
    if (isPressNowOpportunity(state, team)) return "press_now";
    return "hold_shape";
  }
  function isCounterAttackOpportunity(state, team) {
    const holder = state.players.find((p) => p.id === state.ballHolderId);
    if (!holder || holder.team !== team) return false;
    const opponentTeam = team === "A" ? "B" : "A";
    let playersInAttacking40 = 0;
    for (const p of state.players) {
      if (p.team !== opponentTeam) continue;
      if ((p.x - 75) * p.attackDir > 0) {
        playersInAttacking40++;
      }
    }
    return playersInAttacking40 > COUNTER_ATTACK_MAX_OPPONENTS_IN_ATTACKING_40;
  }
  function isPressNowOpportunity(state, team) {
    const holder = state.players.find((p) => p.id === state.ballHolderId);
    if (!holder || holder.team === team) return false;
    const sample = state.players.find((p) => p.team === team && p.role !== "GK");
    if (!sample) return false;
    const ownGoalX = sample.attackDir === 1 ? 0 : PITCH_LENGTH;
    return isInGoalScoreArea(holder.x, holder.y, ownGoalX);
  }

  // src/GameEngine/Domain/gameState.ts
  var OFFSIDE_CONFIG = {
    /** Set to false to disable offside enforcement (useful for testing). */
    ENABLED: true
  };
  var PRESS_INTERCEPT_MAX_LOOKAHEAD = 14;
  var REAL_HALF_DURATION = 150;
  var TIME_SCALE = 2700 / REAL_HALF_DURATION;
  var HALF_DURATION = 2700;
  var PRESENTATION_DURATION = 4;
  var INTENT_REEVAL_INTERVAL = 3;
  function mirrorBounds(b) {
    return { minX: PITCH_LENGTH - b.maxX, maxX: PITCH_LENGTH - b.minX, minY: b.minY, maxY: b.maxY };
  }
  var ROLE_POSITIONS = {
    GK: ["GK"],
    LB: ["LB", "LWB", "CB", "RB"],
    RB: ["RB", "RWB", "CB", "LB"],
    CB: ["CB", "LB", "RB"],
    LWB: ["LWB", "LB", "LM", "CB"],
    RWB: ["RWB", "RB", "RM", "CB"],
    CDM: ["CDM", "CM", "DM"],
    CM: ["CM", "CAM", "AM", "CDM"],
    CAM: ["CAM", "AM", "CM", "LM", "RM"],
    LM: ["LM", "LW", "CM"],
    RM: ["RM", "RW", "CM"],
    LW: ["LW", "LM", "CM", "ST"],
    RW: ["RW", "RM", "CM", "ST"],
    ST: ["ST", "CF", "CAM", "LW", "RW"]
  };
  function pickForRole(players, role, used) {
    const preferences = ROLE_POSITIONS[role] ?? [role];
    for (const pos of preferences) {
      const found = players.find((p) => !used.has(p.id) && p.positions.includes(pos));
      if (found) return found;
    }
    return players.find((p) => !used.has(p.id)) ?? players[0];
  }
  var POSITION_TO_ROLE = {
    GK: "GK",
    CB: "CB",
    LB: "LB",
    RB: "RB",
    LWB: "LWB",
    RWB: "RWB",
    CDM: "CDM",
    DM: "CDM",
    CM: "CM",
    CAM: "CAM",
    AM: "CAM",
    LM: "LM",
    RM: "RM",
    LW: "LW",
    RW: "RW",
    ST: "ST",
    CF: "ST",
    // Abstract labels from API Football pipeline
    Defender: "CB",
    Midfielder: "CM",
    Forward: "ST",
    Attacker: "ST"
  };
  function toValidPlayerRole(pos) {
    return POSITION_TO_ROLE[pos] ?? "CM";
  }
  function buildGamePlayerForSlot(rp, slotDef, slotIndex, formation, team, engineId) {
    const attackDir = team === "A" ? 1 : -1;
    const buffed = computeBuffedStats(
      rp.stats,
      Player.trainingToStatus(rp.seasonLog?.trainingSessions ?? 0),
      Player.moraleToStatus(rp.seasonLog?.morale ?? 70),
      Player.formToStatus(rp.seasonLog?.recentRatings ?? [])
    );
    const roleEng = roleEngine(slotDef.role);
    const startPos = resolveBasePosition(slotIndex, attackDir, formation, "attacking");
    const yRange = slotDef.yRange ?? roleEng.yRange;
    const slotY = startPos.y;
    const xBoundsA = roleEng.bounds;
    const xBounds = team === "A" ? xBoundsA : mirrorBounds({ ...xBoundsA, minY: 0, maxY: 74 });
    const bounds = {
      minX: xBounds.minX,
      maxX: xBounds.maxX,
      minY: Math.max(0, slotY - yRange),
      maxY: Math.min(PITCH_WIDTH, slotY + yRange)
    };
    const baseStats = teamLineup(buffed, slotDef.role);
    const energy = Math.max(0, Math.min(100, rp.seasonLog?.fitness ?? 100));
    return {
      id: engineId,
      rosterId: rp.id,
      name: rp.name,
      team,
      role: slotDef.role,
      attackDir,
      x: startPos.x,
      y: startPos.y,
      baseStats,
      runtimeStats: getRuntimeLineup(baseStats, { energy }),
      energy,
      startEnergy: energy,
      stamina: buffed.stamina,
      ballSupportScale: roleEng.ballSupportScale,
      slotIndex,
      basePosition: startPos,
      targetPosition: startPos,
      bounds,
      recoveryTime: 0,
      justReceivedTicks: 0,
      decisionMemory: EMPTY_DECISION_MEMORY
    };
  }
  function buildTeam(players, formation, team, idOffset, lineup) {
    const used = /* @__PURE__ */ new Set();
    const byId = new Map(players.map((p) => [p.id, p]));
    const starters = formation.attacking.map((slotDef, i) => {
      const lineupId = lineup?.[i];
      const rp = lineupId && byId.has(lineupId) && !used.has(lineupId) ? byId.get(lineupId) : pickForRole(players, slotDef.role, used);
      used.add(rp.id);
      return buildGamePlayerForSlot(rp, slotDef, i, formation, team, idOffset + i + 1);
    });
    const bench = [];
    let benchIdOffset = idOffset + 100;
    for (const rp of players) {
      if (used.has(rp.id)) continue;
      const naturalRole = toValidPlayerRole(rp.positions?.[0] ?? "CM");
      const roleEng = roleEngine(naturalRole);
      const attackDir = team === "A" ? 1 : -1;
      const buffed = computeBuffedStats(
        rp.stats,
        Player.trainingToStatus(rp.seasonLog?.trainingSessions ?? 0),
        Player.moraleToStatus(rp.seasonLog?.morale ?? 70),
        Player.formToStatus(rp.seasonLog?.recentRatings ?? [])
      );
      const baseStats = teamLineup(buffed, naturalRole);
      const energy = Math.max(0, Math.min(100, rp.seasonLog?.fitness ?? 100));
      const dummyPos = { x: 0, y: 0 };
      const dummyBounds = { minX: 0, maxX: PITCH_LENGTH, minY: 0, maxY: PITCH_WIDTH };
      bench.push({
        id: benchIdOffset++,
        rosterId: rp.id,
        name: rp.name,
        team,
        role: naturalRole,
        attackDir,
        x: dummyPos.x,
        y: dummyPos.y,
        baseStats,
        runtimeStats: getRuntimeLineup(baseStats, { energy }),
        energy,
        startEnergy: energy,
        stamina: buffed.stamina,
        ballSupportScale: roleEng.ballSupportScale,
        slotIndex: -1,
        basePosition: dummyPos,
        targetPosition: dummyPos,
        bounds: dummyBounds,
        recoveryTime: 0,
        justReceivedTicks: 0,
        decisionMemory: EMPTY_DECISION_MEMORY
      });
    }
    return { starters, bench, usedIds: used };
  }
  function createMatchState(playersA, formationA, playersB, formationB, lineupA, lineupB) {
    const teamAResult = buildTeam(playersA, formationA, "A", 0, lineupA);
    const teamBResult = buildTeam(playersB, formationB, "B", 200, lineupB);
    const teamA = teamAResult.starters;
    const teamB = teamBResult.starters;
    const spA = getFormationSetPieces(formationA.id);
    const spB = getFormationSetPieces(formationB.id);
    const kickoffLayoutA = spA?.kickOff ?? generateKickoffLayout(formationA);
    const kickoffDefendLayoutB = spB?.kickOffDefend ?? generateKickoffLayout(formationB);
    let players = [...teamA, ...teamB];
    players = applySetPieceToTeam(players, "A", kickoffLayoutA);
    players = applySetPieceToTeam(players, "B", kickoffDefendLayoutB);
    players = enforceKickoffCircleRule(players, "B");
    const kickoffHolder = players.find((p) => p.team === "A" && p.role === "ST") ?? teamA[teamA.length - 1];
    return {
      players,
      benchA: teamAResult.bench,
      benchB: teamBResult.bench,
      substitutions: [],
      subsRemainingA: 5,
      subsRemainingB: 5,
      pendingSubsA: [],
      pendingSubsB: [],
      formationA,
      formationB,
      ballHolderId: kickoffHolder.id,
      pass: null,
      shot: null,
      looseBall: null,
      score: { A: 0, B: 0 },
      tackleCooldown: 0,
      setPiece: { type: "kickoff", takerId: kickoffHolder.id, countdown: 2 },
      decisions: {},
      matchPhase: "preMatch",
      matchTime: 0,
      extraTimeFirst: Math.floor(Math.random() * 6) * 60,
      extraTimeSecond: Math.floor(Math.random() * 6) * 60,
      presentationCountdown: PRESENTATION_DURATION,
      possessionTime: 0,
      lastPasserId: null,
      teamIntent: { A: "balanced", B: "balanced" },
      throughBallCellsCache: null
    };
  }
  function performSubstitution(state, team, outPlayerId, inPlayerId) {
    const bench = team === "A" ? state.benchA : state.benchB;
    const outPlayer = state.players.find((p) => p.id === outPlayerId && p.team === team);
    const inPlayer = bench.find((p) => p.id === inPlayerId);
    if (!outPlayer || !inPlayer) return state;
    const formation = team === "A" ? state.formationA : state.formationB;
    const slotDef = formation.attacking[outPlayer.slotIndex];
    const role = slotDef?.role ?? outPlayer.role;
    const newBaseStats = inPlayer.baseStats;
    const incoming = {
      ...inPlayer,
      role,
      slotIndex: outPlayer.slotIndex,
      attackDir: outPlayer.attackDir,
      x: outPlayer.x,
      y: outPlayer.y,
      basePosition: outPlayer.basePosition,
      targetPosition: outPlayer.targetPosition,
      bounds: outPlayer.bounds,
      ballSupportScale: roleEngine(role).ballSupportScale,
      baseStats: newBaseStats,
      runtimeStats: getRuntimeLineup(newBaseStats, { energy: inPlayer.energy }),
      decisionMemory: EMPTY_DECISION_MEMORY,
      recoveryTime: 0,
      justReceivedTicks: 0
    };
    const matchMinute = Math.floor(
      state.matchTime / 2700 * 45 + (state.matchPhase === "secondHalf" ? 45 : 0)
    );
    const record = {
      team,
      playerOutId: outPlayerId,
      playerOutName: outPlayer.name,
      playerOutRosterId: outPlayer.rosterId,
      playerOutEnergy: outPlayer.energy,
      playerInId: inPlayerId,
      playerInName: inPlayer.name,
      playerInRosterId: inPlayer.rosterId,
      matchMinute
    };
    gameBus.emit("playerSubstituted", { outId: outPlayerId, inId: inPlayerId, team });
    let ballHolderId = state.ballHolderId;
    if (ballHolderId === outPlayerId) {
      const nearest = state.players.filter((p) => p.team === team && p.id !== outPlayerId).sort((a, b) => distSq(a, outPlayer) - distSq(b, outPlayer));
      ballHolderId = nearest[0]?.id ?? ballHolderId;
    }
    const newPlayers = state.players.map((p) => p.id === outPlayerId ? incoming : p);
    const newBench = bench.filter((p) => p.id !== inPlayerId);
    return {
      ...state,
      players: newPlayers,
      benchA: team === "A" ? newBench : state.benchA,
      benchB: team === "B" ? newBench : state.benchB,
      subsRemainingA: team === "A" ? state.subsRemainingA - 1 : state.subsRemainingA,
      subsRemainingB: team === "B" ? state.subsRemainingB - 1 : state.subsRemainingB,
      substitutions: [...state.substitutions, record],
      ballHolderId
    };
  }
  function flushPendingSubs(state, team) {
    const pending = team === "A" ? state.pendingSubsA : state.pendingSubsB;
    if (pending.length === 0) return state;
    let s = {
      ...state,
      pendingSubsA: team === "A" ? [] : state.pendingSubsA,
      pendingSubsB: team === "B" ? [] : state.pendingSubsB
    };
    for (const req of pending) {
      const subsLeft = team === "A" ? s.subsRemainingA : s.subsRemainingB;
      if (subsLeft <= 0) break;
      s = performSubstitution(s, team, req.outId, req.inId);
    }
    return s;
  }
  function distSq(a, b) {
    return (a.x - b.x) ** 2 + (a.y - b.y) ** 2;
  }
  function onPossessionTransfer(state, prevHolderId) {
    if (state.ballHolderId === prevHolderId) return state;
    const prev = state.players.find((p) => p.id === prevHolderId);
    const next = state.players.find((p) => p.id === state.ballHolderId);
    if (!next) return state;
    if (prev && prev.team === next.team) return state;
    return reevaluateTeamIntents(state);
  }
  function reevaluateTeamIntents(state, opts) {
    const includeSwitchPlay = opts?.includeSwitchPlay ?? true;
    const intentA = recomputeTeamIntent(state, "A", includeSwitchPlay);
    const intentB = recomputeTeamIntent(state, "B", includeSwitchPlay);
    const changed = state.teamIntent.A !== intentA || state.teamIntent.B !== intentB;
    const teamIntent = changed ? { A: intentA, B: intentB } : state.teamIntent;
    if (changed) {
      gameBus.emit("teamIntentChanged", { teamIntent });
    }
    return { ...state, teamIntent, lastIntentEvalTime: state.matchTime };
  }
  function recomputeTeamIntent(state, team, includeSwitchPlay) {
    if (!includeSwitchPlay && state.teamIntent[team] === "switch_play") {
      return "switch_play";
    }
    return detectTeamIntent(state, team, { allowSwitchPlay: includeSwitchPlay });
  }
  function teamHasBall(state, teamId) {
    const holder = state.players.find((p) => p.id === state.ballHolderId);
    if (!holder) return false;
    if (state.pass) {
      if (state.pass.kind === "through" || state.pass.toId === null) {
        const passer = state.players.find((p) => p.id === state.pass.fromId);
        return passer?.team === teamId;
      }
      const receiver = state.players.find((p) => p.id === state.pass.toId);
      return receiver?.team === teamId;
    }
    if (state.looseBall) {
      return state.looseBall.fromTeamLastTouch === teamId;
    }
    return holder.team === teamId;
  }
  function shouldDrainStamina(state) {
    if (state.matchPhase !== "firstHalf" && state.matchPhase !== "secondHalf") return false;
    if (state.setPiece && state.setPiece.countdown > 0) return false;
    return true;
  }
  function resolveStaminaAction(p, ballHolderId, holderTeam, dec) {
    if (p.id === ballHolderId) {
      if (dec?.type === "carry" || dec?.type === "dribble") return "carry";
      if (dec?.type === "pass") return "pass";
      if (dec?.type === "shoot") return "shot";
      return "move";
    }
    if (p.team !== holderTeam && dec?.type === "press") return "press";
    return "move";
  }
  function getTeammates(state, playerId) {
    const player = state.players.find((p) => p.id === playerId);
    return state.players.filter((p) => p.team === player.team && p.id !== playerId);
  }
  function resetToKickoff(state, kickoffTeam) {
    const resetPlayers = state.players.map((p) => ({
      ...p,
      x: p.basePosition.x,
      y: p.basePosition.y,
      targetPosition: { ...p.basePosition }
    }));
    let positioned = resetPlayers;
    const defendingTeam = kickoffTeam === "A" ? "B" : "A";
    const spA = getFormationSetPieces(state.formationA.id);
    const spB = getFormationSetPieces(state.formationB.id);
    const attackLayoutA = spA?.kickOff ?? generateKickoffLayout(state.formationA);
    const attackLayoutB = spB?.kickOff ?? generateKickoffLayout(state.formationB);
    const defendLayoutA = spA?.kickOffDefend ?? generateKickoffLayout(state.formationA);
    const defendLayoutB = spB?.kickOffDefend ?? generateKickoffLayout(state.formationB);
    positioned = applySetPieceToTeam(positioned, "A", kickoffTeam === "A" ? attackLayoutA : defendLayoutA);
    positioned = applySetPieceToTeam(positioned, "B", kickoffTeam === "B" ? attackLayoutB : defendLayoutB);
    positioned = enforceKickoffCircleRule(positioned, defendingTeam);
    const kickoffHolder = positioned.find((p) => p.team === kickoffTeam && p.role === "ST") ?? positioned.find((p) => p.team === kickoffTeam) ?? positioned[0];
    gameBus.emit("kickOff", { team: kickoffTeam, phase: "afterGoal" });
    const prevHolderId = state.ballHolderId;
    return onPossessionTransfer({
      ...state,
      players: positioned,
      ballHolderId: kickoffHolder.id,
      pass: null,
      shot: null,
      looseBall: null,
      setPiece: { type: "kickoff", takerId: kickoffHolder.id, countdown: 2 },
      possessionTime: 0,
      lastPasserId: null
    }, prevHolderId);
  }
  function switchSides(state) {
    const switched = state.players.map((p) => {
      const recoveryRate = 0.3 + p.stamina / 10 * 0.3;
      const recoveredEnergy = Math.min(p.startEnergy, p.energy + (p.startEnergy - p.energy) * recoveryRate);
      const energyChanged = recoveredEnergy !== p.energy;
      return {
        ...p,
        attackDir: -p.attackDir,
        x: PITCH_LENGTH - p.x,
        basePosition: { x: PITCH_LENGTH - p.basePosition.x, y: p.basePosition.y },
        targetPosition: { x: PITCH_LENGTH - p.targetPosition.x, y: p.targetPosition.y },
        bounds: {
          minX: PITCH_LENGTH - p.bounds.maxX,
          maxX: PITCH_LENGTH - p.bounds.minX,
          minY: p.bounds.minY,
          maxY: p.bounds.maxY
        },
        energy: recoveredEnergy,
        runtimeStats: energyChanged ? getRuntimeLineup(p.baseStats, { energy: recoveredEnergy }) : p.runtimeStats
      };
    });
    let positioned = switched;
    const spA2 = getFormationSetPieces(state.formationA.id);
    const spB2 = getFormationSetPieces(state.formationB.id);
    positioned = applySetPieceToTeam(positioned, "A", spA2?.kickOffDefend ?? generateKickoffLayout(state.formationA));
    positioned = applySetPieceToTeam(positioned, "B", spB2?.kickOff ?? generateKickoffLayout(state.formationB));
    positioned = enforceKickoffCircleRule(positioned, "A");
    const kickoffHolder = positioned.find((p) => p.team === "B" && p.role === "ST") ?? positioned.find((p) => p.team === "B");
    gameBus.emit("kickOff", { team: "B", phase: "secondHalf" });
    const prevHolderId = state.ballHolderId;
    return onPossessionTransfer({
      ...state,
      players: positioned,
      ballHolderId: kickoffHolder.id,
      pass: null,
      shot: null,
      looseBall: null,
      matchPhase: "secondHalf",
      matchTime: 0,
      presentationCountdown: 0,
      setPiece: { type: "kickoff", takerId: kickoffHolder.id, countdown: 2 },
      possessionTime: 0,
      lastPasserId: null
    }, prevHolderId);
  }
  function startShot(state) {
    const shooter = state.players.find((p) => p.id === state.ballHolderId);
    const { toX, toY } = computeShotAim(shooter);
    const goalX = shooter.attackDir === 1 ? PITCH_LENGTH : 0;
    const dist = Math.abs(goalX - shooter.x);
    const openAngle = computeOpenAngle(shooter.x, shooter.y, goalX);
    const defenders = state.players.filter((p) => p.team !== shooter.team);
    const pressure = computeWeightedPressure(shooter, defenders);
    const xg = computeXG(dist, openAngle, pressure);
    gameBus.emit("shot", { player: shooter.id, xg });
    return {
      ...state,
      shot: { shooterId: shooter.id, fromX: shooter.x, fromY: shooter.y, toX, toY, t: 0, xg },
      // Clear any active set piece — once the ball is struck, play is live
      setPiece: null
    };
  }
  function checkReceiverOffside(holder, receiver, allPlayers) {
    if (!OFFSIDE_CONFIG.ENABLED) return false;
    const fwd = holder.attackDir;
    const line = computeOffsideLine(fwd, allPlayers, holder.team, holder.x);
    if (line === null) return false;
    return fwd === 1 ? receiver.x > line : receiver.x < line;
  }
  function startPass(state) {
    const holder = state.players.find((p) => p.id === state.ballHolderId);
    const teammates = getTeammates(state, holder.id);
    if (teammates.length === 0) return state;
    const opponents = state.players.filter((p) => p.team !== holder.team);
    const intent = state.teamIntent[holder.team];
    const lanes = evaluatePassLanes(holder, teammates, opponents, intent);
    const top3 = [...lanes].sort((a, b) => b.score - a.score).slice(0, 3);
    const k = PASS_CONFIG.PASS_SELECTION_EXPONENT;
    const weights = top3.map((l) => Math.pow(Math.max(0, l.score), k));
    const total = weights.reduce((s, w) => s + w, 0);
    let chosen = top3[0];
    if (total > 0) {
      let roll2 = Math.random() * total;
      for (let i = 0; i < top3.length; i++) {
        roll2 -= weights[i];
        if (roll2 <= 0) {
          chosen = top3[i];
          break;
        }
      }
    }
    const to = state.players.find((p) => p.id === chosen.toId);
    const receiverOffside = checkReceiverOffside(holder, to, state.players);
    const distance = Math.sqrt((to.x - holder.x) ** 2 + (to.y - holder.y) ** 2);
    gameBus.emit("passAttempted", { player: holder.id, toId: to.id, distance });
    if (chosen.switchPass) gameBus.emit("switchPlayPass", { player: holder.id, toId: to.id });
    return {
      ...state,
      pass: {
        fromId: state.ballHolderId,
        toId: to.id,
        toX: to.x,
        toY: to.y,
        kind: "regular",
        t: 0,
        distance,
        receiverOffside,
        intendedRunnerId: null
      },
      setPiece: null
    };
  }
  function chaseSprintSpeed(p) {
    const wb = p.runtimeStats.withoutBall;
    return wb.pressSpeed + wb.acceleration * THROUGH_BALL_CONFIG.SPRINT_ACCEL_BOOST + wb.speed * THROUGH_BALL_CONFIG.SPRINT_TOP_BOOST;
  }
  function commitLooseBallChasers(state, passerId, toX, toY) {
    const passer = state.players.find((p) => p.id === passerId);
    if (!passer) return state;
    const passerTeam = passer.team;
    const collect = (team, isAttacking) => {
      const out = [];
      for (const p of state.players) {
        if (p.team !== team) continue;
        if (p.id === passerId) continue;
        if (isPlayerInRecovery(p)) continue;
        const weights = isAttacking ? CHASE_LOOSE_BALL_WEIGHT_ATTACK : CHASE_LOOSE_BALL_WEIGHT_DEFEND;
        let weight = weights[p.role];
        if (p.role === "GK") {
          const ownGoalX = p.attackDir === 1 ? 0 : PITCH_LENGTH;
          weight = isInGoalScoreArea(toX, toY, ownGoalX) ? 1 : 0;
        }
        if (weight < THROUGH_BALL_CONFIG.ROLE_CHASE_THRESHOLD) continue;
        const dist = Math.hypot(p.x - toX, p.y - toY);
        const speed = chaseSprintSpeed(p);
        const eta = speed > 0.01 ? dist / speed : Infinity;
        out.push({ id: p.id, team, eta, role: p.role });
      }
      out.sort((a, b) => a.eta - b.eta);
      return out;
    };
    const teamA = collect("A", passerTeam === "A");
    const teamB = collect("B", passerTeam === "B");
    const pickTop = (arr) => {
      if (arr.length === 0) return [];
      const bestEta = arr[0].eta;
      return arr.filter((c) => c.eta - bestEta <= THROUGH_BALL_CONFIG.ETA_HORIZON).slice(0, THROUGH_BALL_CONFIG.MAX_CHASERS_PER_TEAM);
    };
    const chasers = [...pickTop(teamA), ...pickTop(teamB)];
    if (chasers.length === 0) return state;
    if (isDebugEnabled()) {
      gameBus.emit("chaseCommit", {
        toX,
        toY,
        chasers: chasers.map((c) => ({ id: c.id, team: c.team, eta: c.eta }))
      });
    }
    const newDecisions = { ...state.decisions };
    const newPlayers = state.players.map((p) => {
      const c = chasers.find((x) => x.id === p.id);
      if (!c) return p;
      const chaseDecision = { type: "chase_loose_ball", toX, toY };
      newDecisions[p.id] = chaseDecision;
      const path = p.team === passerTeam ? "TEAM_WITH_BALL" : "TEAM_WITHOUT_BALL";
      return {
        ...p,
        decisionMemory: {
          path,
          decision: chaseDecision,
          commitTicks: COMMIT_TICKS.chase_loose_ball
        }
      };
    });
    return { ...state, decisions: newDecisions, players: newPlayers };
  }
  function startThroughBall(state, decision) {
    const holder = state.players.find((p) => p.id === state.ballHolderId);
    const skill = holder.runtimeStats.withBall.passingSkill;
    const sigma = (1 - skill) * THROUGH_BALL_CONFIG.MAX_THROUGH_BALL_ERROR / 2;
    const u1 = Math.max(1e-6, Math.random());
    const u2 = Math.random();
    const z0 = Math.sqrt(-2 * Math.log(u1)) * Math.cos(2 * Math.PI * u2);
    const z1 = Math.sqrt(-2 * Math.log(u1)) * Math.sin(2 * Math.PI * u2);
    const landingX = decision.cellX + z0 * sigma;
    const landingY = decision.cellY + z1 * sigma;
    const intendedRunner = decision.intendedRunnerId ? state.players.find((p) => p.id === decision.intendedRunnerId) ?? null : null;
    const runnerOffside = intendedRunner ? checkReceiverOffside(holder, intendedRunner, state.players) : false;
    const distance = Math.sqrt((landingX - holder.x) ** 2 + (landingY - holder.y) ** 2);
    gameBus.emit("passAttempted", { player: holder.id, toId: holder.id, distance });
    gameBus.emit("throughBallStarted", {
      player: holder.id,
      toX: landingX,
      toY: landingY,
      intendedRunnerId: decision.intendedRunnerId
    });
    debugLog("throughBall", `${holder.name} plays through ball to (${landingX.toFixed(0)}, ${landingY.toFixed(0)})`, {
      playerId: holder.id,
      data: { intendedRunnerId: decision.intendedRunnerId, distance: Math.round(distance) }
    });
    const stateWithPass = {
      ...state,
      pass: {
        fromId: state.ballHolderId,
        toId: null,
        toX: landingX,
        toY: landingY,
        kind: "through",
        t: 0,
        distance,
        receiverOffside: runnerOffside,
        intendedRunnerId: decision.intendedRunnerId
      },
      setPiece: null
    };
    return commitLooseBallChasers(stateWithPass, holder.id, landingX, landingY);
  }
  function nearestPlayerTo(pool, pos) {
    return pool.reduce((best, p) => {
      const d = (p.x - pos.x) ** 2 + (p.y - pos.y) ** 2;
      const bd = (best.x - pos.x) ** 2 + (best.y - pos.y) ** 2;
      return d < bd ? p : best;
    });
  }
  function oobLayoutFor(kind, side, layouts) {
    if (kind === "throw_in") return side === "attack" ? layouts.throwIn_Attack : layouts.throwIn_Defend;
    if (kind === "corner") return side === "attack" ? layouts.corner_Attack : layouts.corner_Defend;
    return side === "attack" ? layouts.goalKick : layouts.kickOffDefend;
  }
  function oobCountdownFor(kind) {
    if (kind === "throw_in") return 1.5;
    if (kind === "corner") return 2;
    return 1;
  }
  function computeOOBRestartPosition(kind, exitX, exitY, awardedTeam, players) {
    if (kind === "throw_in") {
      const x2 = Math.max(0, Math.min(PITCH_LENGTH, exitX));
      const y = exitY < 0 ? 0 : PITCH_WIDTH;
      return { x: x2, y };
    }
    if (kind === "corner") {
      const x2 = exitX < 0 ? 0 : PITCH_LENGTH;
      const y = exitY < PITCH_WIDTH / 2 ? 0 : PITCH_WIDTH;
      return { x: x2, y };
    }
    const someAwardedPlayer = players.find((p) => p.team === awardedTeam);
    const attackDir = someAwardedPlayer?.attackDir ?? 1;
    const ownGoalX = attackDir === 1 ? 0 : PITCH_LENGTH;
    const x = ownGoalX === 0 ? 6 : PITCH_LENGTH - 6;
    return { x, y: 37 };
  }
  function pickOOBTaker(kind, awardedTeam, position, players) {
    const team = players.filter((p) => p.team === awardedTeam);
    if (kind === "goal_kick") {
      return team.find((p) => p.role === "GK") ?? nearestPlayerTo(team, position);
    }
    if (kind === "corner") {
      const isLeftSide = position.y === 0;
      const preferred = isLeftSide ? ["LW", "LM", "LWB", "LB"] : ["RW", "RM", "RWB", "RB"];
      for (const role of preferred) {
        const found = team.find((p) => p.role === role);
        if (found) return found;
      }
      return nearestPlayerTo(team, position);
    }
    const outfield = team.filter((p) => p.role !== "GK");
    return nearestPlayerTo(outfield.length > 0 ? outfield : team, position);
  }
  function resolveOOBSetPiece(s, kind, awardedTeam, exitX, exitY, fromPasserId) {
    const oppositeTeam = awardedTeam === "A" ? "B" : "A";
    const position = computeOOBRestartPosition(kind, exitX, exitY, awardedTeam, s.players);
    const taker = pickOOBTaker(kind, awardedTeam, position, s.players);
    const awFmt = awardedTeam === "A" ? s.formationA : s.formationB;
    const opFmt = awardedTeam === "A" ? s.formationB : s.formationA;
    const aLay = getFormationSetPieces(awFmt.id);
    const oLay = getFormationSetPieces(opFmt.id);
    let players = s.players;
    if (aLay) players = applySetPieceToTeam(players, awardedTeam, oobLayoutFor(kind, "attack", aLay));
    if (oLay) players = applySetPieceToTeam(players, oppositeTeam, oobLayoutFor(kind, "defend", oLay));
    players = players.map(
      (p) => p.id === taker.id ? { ...p, x: position.x, y: position.y, targetPosition: { x: position.x, y: position.y } } : p
    );
    gameBus.emit("throughBallLostInRace", { player: fromPasserId, defenderWinnerId: taker.id });
    debugLog("throughBall", `Ball OOB at (${exitX.toFixed(1)}, ${exitY.toFixed(1)}) \u2192 ${kind} for team ${awardedTeam} (taker ${taker.name})`, {
      playerId: taker.id,
      data: { fromId: fromPasserId, kind, restart: position }
    });
    const prevHolderId = s.ballHolderId;
    return {
      state: onPossessionTransfer({
        ...s,
        players,
        looseBall: null,
        ballHolderId: taker.id,
        possessionTime: 0,
        lastPasserId: null,
        setPiece: {
          type: kind,
          takerId: taker.id,
          countdown: oobCountdownFor(kind),
          position
        }
      }, prevHolderId),
      passCompleted: false,
      tackled: false,
      goalScored: null
    };
  }
  function handleLooseBall(s, dt) {
    const cfg = THROUGH_BALL_CONFIG;
    let lb = s.looseBall;
    let { x, y, vx, vy } = lb;
    const speed = Math.hypot(vx, vy);
    if (speed > 0) {
      const newSpeed = Math.max(0, speed - cfg.LOOSE_BALL_DECELERATION * dt);
      const factor = newSpeed / speed;
      vx *= factor;
      vy *= factor;
      x += lb.vx * dt;
      y += lb.vy * dt;
    }
    if (x < 0 || x > PITCH_LENGTH || y < 0 || y > PITCH_WIDTH) {
      const passer2 = s.players.find((p) => p.id === lb.fromPasserId);
      const passerDir = passer2?.attackDir ?? 1;
      const awardedTeam = lb.fromTeamLastTouch === "A" ? "B" : "A";
      let kind;
      if (y < 0 || y > PITCH_WIDTH) {
        kind = "throw_in";
      } else {
        const overOpponentsGoal = passerDir === 1 && x > PITCH_LENGTH || passerDir === -1 && x < 0;
        kind = overOpponentsGoal ? "goal_kick" : "corner";
      }
      return resolveOOBSetPiece(s, kind, awardedTeam, x, y, lb.fromPasserId);
    }
    s = { ...s, looseBall: { ...lb, x, y, vx, vy } };
    lb = s.looseBall;
    const passer = s.players.find((p) => p.id === lb.fromPasserId);
    const ranked = s.players.filter((p) => !isPlayerInRecovery(p)).map((p) => ({ p, dist: Math.hypot(p.x - lb.x, p.y - lb.y) })).sort((a, b) => a.dist - b.dist);
    const inTouch = ranked.filter((r) => r.dist <= cfg.LOOSE_BALL_TOUCH_RADIUS);
    if (inTouch.length === 0) {
      return { state: s, passCompleted: false, tackled: false, goalScored: null };
    }
    let winner;
    let duelLost = false;
    if (inTouch.length >= 2 && inTouch[0].p.team !== inTouch[1].p.team && inTouch[1].dist <= cfg.DUEL_RADIUS && inTouch[1].dist - inTouch[0].dist <= cfg.DUEL_GAP_TRIGGER) {
      const a = inTouch[0].p;
      const b = inTouch[1].p;
      const gap = inTouch[1].dist - inTouch[0].dist;
      const { winnerId, probA } = resolveLooseBallDuel(a, b, gap);
      winner = winnerId === a.id ? a : b;
      debugLog("throughBall", `Loose-ball duel: ${a.name} vs ${b.name} \u2192 ${winner.name} (probA=${probA.toFixed(2)})`, {
        playerId: winner.id,
        data: { fromId: lb.fromPasserId, gap: Math.round(gap * 10) / 10 }
      });
      s = {
        ...s,
        players: s.players.map((p) => {
          if (p.id === a.id || p.id === b.id) return { ...p, recoveryTime: DUEL_TACKLE_WIN_RECOVERY };
          return p;
        })
      };
      if (winner.team !== lb.fromTeamLastTouch) {
        gameBus.emit("throughBallLostInDuel", { player: lb.fromPasserId, defenderWinnerId: winner.id });
        duelLost = true;
      }
    } else {
      winner = inTouch[0].p;
    }
    const flaggedOffside = lb.receiverOffside && lb.intendedRunnerId !== null && winner.id === lb.intendedRunnerId;
    if (flaggedOffside) {
      gameBus.emit("offsideCalled", { team: winner.team, receiverId: winner.id });
      gameBus.emit("throughBallLostInFlight", { player: lb.fromPasserId, interceptorId: winner.id });
      const defenders = s.players.filter((p) => p.team !== winner.team);
      const nearestDefender = defenders.reduce((best, p) => {
        const d = (p.x - lb.x) ** 2 + (p.y - lb.y) ** 2;
        const bd = (best.x - lb.x) ** 2 + (best.y - lb.y) ** 2;
        return d < bd ? p : best;
      });
      const prevHolderId2 = s.ballHolderId;
      return {
        state: onPossessionTransfer({
          ...s,
          looseBall: null,
          ballHolderId: nearestDefender.id,
          possessionTime: 0,
          lastPasserId: null,
          setPiece: { type: "offside_fk", takerId: nearestDefender.id, countdown: 2, position: { x: lb.x, y: lb.y } }
        }, prevHolderId2),
        passCompleted: false,
        tackled: false,
        goalScored: null
      };
    }
    const wonByTeam = winner.team === lb.fromTeamLastTouch;
    void passer;
    if (wonByTeam) {
      const isIntended = lb.intendedRunnerId === winner.id;
      gameBus.emit("throughBallCompleted", { player: lb.fromPasserId, winnerId: winner.id, intendedRunnerId: lb.intendedRunnerId });
      debugLog("throughBall", `Loose ball collected by ${winner.name}${isIntended ? " (intended runner)" : ""}`, {
        playerId: winner.id,
        data: { fromId: lb.fromPasserId }
      });
      return {
        state: {
          ...s,
          ballHolderId: winner.id,
          looseBall: null,
          lastPasserId: lb.fromPasserId,
          players: s.players.map((p) => p.id === winner.id ? { ...p, justReceivedTicks: 4 } : p)
        },
        passCompleted: true,
        tackled: false,
        goalScored: null
      };
    }
    if (!duelLost) {
      gameBus.emit("throughBallLostInRace", { player: lb.fromPasserId, defenderWinnerId: winner.id });
    }
    debugLog("throughBall", `Loose ball won by defender ${winner.name}`, {
      playerId: winner.id,
      data: { fromId: lb.fromPasserId }
    });
    const prevHolderId = s.ballHolderId;
    return {
      state: onPossessionTransfer(
        { ...s, looseBall: null, ballHolderId: winner.id, possessionTime: 0, lastPasserId: null },
        prevHolderId
      ),
      passCompleted: false,
      tackled: true,
      goalScored: null
    };
  }
  function tickState(state, dt, passSpeed = 0.85) {
    const noop = (s2) => ({ state: s2, passCompleted: false, tackled: false, goalScored: null });
    if (state.matchPhase === "preMatch") {
      const countdown = state.presentationCountdown - dt;
      if (countdown <= 0) {
        gameBus.emit("matchStart", { extraTime: Math.round(state.extraTimeFirst / 60) });
        gameBus.emit("kickOff", { team: "A", phase: "firstHalf" });
        return noop({ ...state, matchPhase: "firstHalf", presentationCountdown: 0 });
      }
      return noop({ ...state, presentationCountdown: countdown });
    }
    if (state.matchPhase === "halfTime") {
      const countdown = state.presentationCountdown - dt;
      if (countdown <= 0) {
        return noop(switchSides(state));
      }
      let htState = { ...state, presentationCountdown: countdown };
      if (htState.pendingSubsA.length > 0 || htState.pendingSubsB.length > 0) {
        htState = flushPendingSubs(htState, "A");
        htState = flushPendingSubs(htState, "B");
      }
      return noop(htState);
    }
    if (state.matchPhase === "matchEnd") {
      return noop(state);
    }
    const newMatchTime = state.matchTime + dt * TIME_SCALE;
    const extraTime = state.matchPhase === "firstHalf" ? state.extraTimeFirst : state.extraTimeSecond;
    const halfEnd = HALF_DURATION + extraTime;
    if (!state.testMode && newMatchTime >= halfEnd) {
      if (state.matchPhase === "firstHalf") {
        gameBus.emit("halfTime", {
          score: state.score,
          extraTime: Math.round(state.extraTimeSecond / 60)
        });
        return noop({
          ...state,
          matchTime: newMatchTime,
          matchPhase: "halfTime",
          presentationCountdown: PRESENTATION_DURATION,
          pass: null,
          shot: null,
          looseBall: null
        });
      } else {
        gameBus.emit("matchEnd", { score: state.score });
        return noop({ ...state, matchTime: newMatchTime, matchPhase: "matchEnd" });
      }
    }
    if (state.setPiece && state.setPiece.countdown > 0) {
      const nextCountdown = Math.max(0, state.setPiece.countdown - dt);
      let frozenState = {
        ...state,
        matchTime: newMatchTime,
        setPiece: { ...state.setPiece, countdown: nextCountdown }
      };
      if (frozenState.pendingSubsA.length > 0 || frozenState.pendingSubsB.length > 0) {
        frozenState = flushPendingSubs(frozenState, "A");
        frozenState = flushPendingSubs(frozenState, "B");
      }
      return noop(frozenState);
    }
    let s = {
      ...state,
      matchTime: newMatchTime,
      tackleCooldown: Math.max(0, state.tackleCooldown - dt),
      // Drain per-player recovery debuffs
      players: state.players.map((p) => {
        const updates = {};
        if (p.recoveryTime > 0) updates.recoveryTime = Math.max(0, p.recoveryTime - dt);
        if (p.justReceivedTicks > 0) updates.justReceivedTicks = p.justReceivedTicks - 1;
        return Object.keys(updates).length > 0 ? { ...p, ...updates } : p;
      })
    };
    if (s.pendingSubsA.length > 0 || s.pendingSubsB.length > 0) {
      const currentHolder = s.players.find((p) => p.id === s.ballHolderId);
      if (currentHolder?.role === "GK" && s.pass === null && s.shot === null) {
        s = flushPendingSubs(s, "A");
        s = flushPendingSubs(s, "B");
      }
    }
    if (s.matchPhase === "secondHalf" && shouldCheckAiSubs(s.matchTime, dt * TIME_SCALE)) {
      const subsB = evaluateAiSubstitutions(s, "B");
      if (subsB.length > 0) {
        s = { ...s, pendingSubsB: [...s.pendingSubsB, ...subsB] };
      }
    }
    const holder = s.players.find((p) => p.id === s.ballHolderId);
    const inFlight = s.pass !== null || s.shot !== null;
    s = { ...s, possessionTime: (state.possessionTime ?? 0) + dt };
    const lastEval = s.lastIntentEvalTime ?? 0;
    if (s.matchTime - lastEval >= INTENT_REEVAL_INTERVAL) {
      s = reevaluateTeamIntents(s, { includeSwitchPlay: false });
    }
    const ballPos = getBallPos(s);
    const attackingTeam = holder.team;
    const defendingTeam = attackingTeam === "A" ? "B" : "A";
    const offsideLine = computeOffsideLine(
      holder.attackDir,
      s.players,
      attackingTeam,
      ballPos.x
    );
    const crowdGrid = computeCrowdGrid(s);
    const TB_CACHE_REFRESH_TICKS = 2;
    let tbCachedCells = null;
    let nextTbCache = s.throughBallCellsCache ?? null;
    if (!inFlight && holder.role !== "GK") {
      const cache = s.throughBallCellsCache;
      const sameHolder = cache != null && cache.holderId === s.ballHolderId;
      const fresh = sameHolder && cache.ticksSinceRefresh < TB_CACHE_REFRESH_TICKS;
      if (fresh) {
        tbCachedCells = cache.cells;
        nextTbCache = { ...cache, ticksSinceRefresh: cache.ticksSinceRefresh + 1 };
      } else {
        tbCachedCells = enumerateCandidateCells(holder, s.players, crowdGrid, offsideLine);
        nextTbCache = {
          holderId: s.ballHolderId,
          ticksSinceRefresh: 1,
          cells: tbCachedCells
        };
      }
    } else if (s.throughBallCellsCache != null) {
      nextTbCache = null;
    }
    s = { ...s, throughBallCellsCache: nextTbCache };
    const newDecisions = {};
    const updatedMemory = {};
    const tbInFlight = s.pass?.kind === "through";
    const looseBallSit = s.looseBall != null;
    const chaseTarget = tbInFlight ? { x: s.pass.toX, y: s.pass.toY } : looseBallSit ? { x: s.looseBall.x, y: s.looseBall.y } : null;
    for (const p of s.players) {
      const isBallHolder = p.id === s.ballHolderId;
      const currentPath = isBallHolder ? "BALL_HOLDER" : p.team === holder.team ? "TEAM_WITH_BALL" : "TEAM_WITHOUT_BALL";
      const mem = p.decisionMemory ?? EMPTY_DECISION_MEMORY;
      if (chaseTarget && !isBallHolder && mem.decision?.type === "chase_loose_ball") {
        const chaseDecision = {
          type: "chase_loose_ball",
          toX: chaseTarget.x,
          toY: chaseTarget.y
        };
        newDecisions[p.id] = chaseDecision;
        updatedMemory[p.id] = {
          path: currentPath,
          decision: chaseDecision,
          commitTicks: COMMIT_TICKS.chase_loose_ball
        };
        continue;
      }
      const pathChanged = mem.path !== currentPath;
      if (!isBallHolder && !pathChanged && mem.commitTicks > 0 && mem.decision !== null) {
        newDecisions[p.id] = mem.decision;
        updatedMemory[p.id] = { ...mem, commitTicks: mem.commitTicks - 1 };
        continue;
      }
      const fresh = decide(
        p,
        holder,
        isBallHolder,
        inFlight,
        s.players,
        offsideLine,
        s.possessionTime,
        s.setPiece,
        crowdGrid,
        s.teamIntent,
        isBallHolder ? tbCachedCells : null
      );
      newDecisions[p.id] = fresh;
      updatedMemory[p.id] = { path: currentPath, decision: fresh, commitTicks: COMMIT_TICKS[fresh.type] };
    }
    const playersWithMemory = s.players.map((p) => ({
      ...p,
      decisionMemory: updatedMemory[p.id] ?? p.decisionMemory
    }));
    s = { ...s, decisions: newDecisions, players: playersWithMemory };
    if (shouldDrainStamina(s)) {
      s = {
        ...s,
        players: s.players.map((p) => {
          const pl = normalizeGamePlayer(p);
          if (pl.baseStats == null) return p;
          const dec = newDecisions[pl.id];
          const action = resolveStaminaAction(pl, s.ballHolderId, holder.team, dec);
          const energy = consumeEnergy(pl.energy, pl.stamina, action, dt * TIME_SCALE);
          if (energy === pl.energy) return p;
          const oldLost = 100 - pl.energy;
          const newLost = 100 - energy;
          const factorsChanged = Math.floor(oldLost / 10) !== Math.floor(newLost / 10) || Math.floor(oldLost / 20) !== Math.floor(newLost / 20) || Math.floor(oldLost / 40) !== Math.floor(newLost / 40);
          if (!factorsChanged) return { ...pl, energy };
          return { ...pl, energy, runtimeStats: getRuntimeLineup(pl.baseStats, { energy }) };
        })
      };
    }
    {
      const markAssignments = assignMarkTargets(s.players, defendingTeam);
      const movedPlayers = s.players.map((player) => {
        if (player.id === s.ballHolderId) return player;
        if (s.shot !== null && player.role === "GK") {
          const shooter = s.players.find((p) => p.id === s.shot.shooterId);
          if (shooter && player.team !== shooter.team) {
            const gkTarget = { x: s.shot.toX, y: s.shot.toY };
            const dx2 = gkTarget.x - player.x;
            const dy2 = gkTarget.y - player.y;
            const dist2 = Math.sqrt(dx2 * dx2 + dy2 * dy2);
            if (dist2 < 0.01) return { ...player, targetPosition: gkTarget };
            const recoveryMult2 = player.recoveryTime > 0 ? DUEL_RECOVERY_SPEED_FACTOR : 1;
            const step2 = Math.min(player.runtimeStats.withoutBall.pressSpeed * recoveryMult2 * dt, dist2);
            return {
              ...player,
              x: player.x + dx2 / dist2 * step2,
              y: player.y + dy2 / dist2 * step2,
              targetPosition: gkTarget
            };
          }
        }
        const decision = s.decisions[player.id];
        const phase = teamHasBall(s, player.team) ? "attacking" : "defending";
        const isPressing = decision?.type === "press";
        const isOffBallRun = phase === "attacking" && (decision?.type === "support_run" || decision?.type === "create_space");
        const isChasingLooseBall = decision?.type === "chase_loose_ball";
        const formation = player.team === "A" ? s.formationA : s.formationB;
        let target;
        if (isChasingLooseBall && decision.type === "chase_loose_ball") {
          const sprintSpeed = player.runtimeStats.withoutBall.pressSpeed + player.runtimeStats.withoutBall.acceleration * THROUGH_BALL_CONFIG.SPRINT_ACCEL_BOOST + player.runtimeStats.withoutBall.speed * THROUGH_BALL_CONFIG.SPRINT_TOP_BOOST;
          const targetPt = {
            x: Math.max(0, Math.min(PITCH_LENGTH, decision.toX)),
            y: Math.max(0, Math.min(PITCH_WIDTH, decision.toY))
          };
          const cdx = targetPt.x - player.x;
          const cdy = targetPt.y - player.y;
          const cdist = Math.hypot(cdx, cdy);
          if (cdist < 0.01) return { ...player, targetPosition: targetPt };
          const recoveryMult2 = player.recoveryTime > 0 ? DUEL_RECOVERY_SPEED_FACTOR : 1;
          const step2 = Math.min(sprintSpeed * recoveryMult2 * dt, cdist);
          return {
            ...player,
            x: player.x + cdx / cdist * step2,
            y: player.y + cdy / cdist * step2,
            targetPosition: targetPt
          };
        }
        if (isPressing) {
          const holderDecision = s.decisions[holder.id];
          if (holderDecision?.type === "carry") {
            const { dx: cdx, dy: cdy } = holderDecision;
            const holderCarrySpeed = holder.runtimeStats.withBall.carrySpeed;
            const presserSpeed = player.runtimeStats.withoutBall.pressSpeed + player.runtimeStats.withoutBall.acceleration * getDefenseConfig(player.team).PRESS_ACCEL_SPEED_BOOST;
            const distToHolder = Math.hypot(holder.x - player.x, holder.y - player.y);
            const lookahead = Math.min(
              distToHolder * holderCarrySpeed / (holderCarrySpeed + presserSpeed),
              PRESS_INTERCEPT_MAX_LOOKAHEAD
            );
            target = {
              x: Math.max(0, Math.min(PITCH_LENGTH, holder.x + cdx * lookahead)),
              y: Math.max(0, Math.min(PITCH_WIDTH, holder.y + cdy * lookahead))
            };
          } else {
            target = { x: holder.x, y: holder.y };
          }
        } else if (isOffBallRun && (decision?.type === "support_run" || decision?.type === "create_space")) {
          const visionNorm = Math.min(1, player.runtimeStats.withBall.carryVision / 18);
          const roleBias = getOffBallBias(player.role);
          const baseLookahead = OFF_BALL_CONFIG.BASE_LOOKAHEAD + (OFF_BALL_CONFIG.MAX_LOOKAHEAD - OFF_BALL_CONFIG.BASE_LOOKAHEAD) * visionNorm;
          const lookahead = baseLookahead * roleBias;
          const rawX = player.x + decision.dx * lookahead;
          const rawY = player.y + decision.dy * lookahead;
          const base = resolveBasePosition(player.slotIndex, player.attackDir, formation, "attacking");
          const pushUpT = Math.min(1, s.possessionTime / POSSESSION_PUSH_UP.BASE_SECONDS);
          const pushUpBias = PUSH_UP_ROLE_BIAS[player.role] ?? 0;
          const pushedBaseX = base.x + player.attackDir * pushUpT * POSSESSION_PUSH_UP.MAX_YARDS * pushUpBias;
          const pull = 1 - OFF_BALL_CONFIG.FORMATION_PULL;
          let tx = pushedBaseX + (rawX - pushedBaseX) * pull;
          const ty = base.y + (rawY - base.y) * pull;
          if (offsideLine !== null) {
            const fwd = player.attackDir;
            const safeX = offsideLine - fwd * ATTACK_CONFIG.OFFSIDE_MARGIN;
            if ((tx - safeX) * fwd > 0) {
              tx = safeX;
            }
          }
          target = {
            x: Math.max(0, Math.min(PITCH_LENGTH, tx)),
            y: Math.max(0, Math.min(PITCH_WIDTH, ty))
          };
        } else {
          const committedMarkId = decision?.type === "track_mark" ? decision.markTargetId : void 0;
          const markTargetId = committedMarkId ?? markAssignments.get(player.id);
          target = computeTargetPosition(player, phase, ballPos, s.players, formation, s.ballHolderId, decision?.type, offsideLine, markTargetId, s.possessionTime);
        }
        const dx = target.x - player.x;
        const dy = target.y - player.y;
        const dist = Math.sqrt(dx * dx + dy * dy);
        if (dist < 0.01) return { ...player, targetPosition: target };
        const baseSpeed = player.runtimeStats.withoutBall.pressSpeed;
        const holderJustReceived = holder.justReceivedTicks > 0 && isOffBallRun && (holder.x - player.x) ** 2 + (holder.y - player.y) ** 2 < 225;
        const accelBurst = isPressing ? player.runtimeStats.withoutBall.acceleration * getDefenseConfig(player.team).PRESS_ACCEL_SPEED_BOOST : holderJustReceived ? player.runtimeStats.withoutBall.acceleration * CARRY_ACCEL_SPEED_BOOST : 0;
        const recoveryMult = player.recoveryTime > 0 ? DUEL_RECOVERY_SPEED_FACTOR : 1;
        const step = Math.min((baseSpeed + accelBurst) * recoveryMult * dt, dist);
        return {
          ...player,
          x: player.x + dx / dist * step,
          y: player.y + dy / dist * step,
          targetPosition: target
        };
      });
      s = { ...s, players: movedPlayers };
    }
    if (s.shot) {
      const newT2 = s.shot.t + dt * SHOT_SPEED;
      if (newT2 >= 1) {
        const { toY, shooterId } = s.shot;
        const shooter = s.players.find((p) => p.id === shooterId);
        const defendingGK = s.players.find((p) => p.team !== shooter.team && p.role === "GK") ?? null;
        const { isGoal, inPosts, goalChance } = resolveShot(shooter, defendingGK, s.shot);
        gameBus.emit("shotResolved", { player: shooter.id, xg: s.shot.xg, goalChance, isGoal, inPosts });
        if (inPosts && isGoal) {
          const newScore = { ...s.score, [shooter.team]: s.score[shooter.team] + 1 };
          const assistId = s.lastPasserId !== null && s.lastPasserId !== shooter.id ? s.lastPasserId : void 0;
          gameBus.emit("goalScored", { team: shooter.team, score: newScore, scorerId: shooter.id, assistId });
          const concedingTeam = shooter.team === "A" ? "B" : "A";
          return {
            state: resetToKickoff({ ...s, score: newScore }, concedingTeam),
            passCompleted: false,
            tackled: false,
            goalScored: shooter.team
          };
        } else if (!inPosts && !defendingGK) {
          return {
            state: { ...s, shot: null, ballHolderId: shooter.id },
            passCompleted: false,
            tackled: false,
            goalScored: null
          };
        } else {
          const gkOwner = defendingGK ?? shooter;
          const gkFormation = gkOwner.team === "A" ? s.formationA : s.formationB;
          const goalKickLayout = getFormationSetPieces(gkFormation.id)?.goalKick;
          let gkPlayers = s.players;
          if (defendingGK && inPosts && !isGoal) {
            gkPlayers = applyStaminaCost(gkPlayers, defendingGK.id, "gkSave");
          }
          if (goalKickLayout && defendingGK) gkPlayers = applySetPieceToTeam(gkPlayers, defendingGK.team, goalKickLayout);
          const newHolder = defendingGK ?? shooter;
          const prevHolderId = s.ballHolderId;
          return {
            state: onPossessionTransfer({
              ...s,
              shot: null,
              ballHolderId: newHolder.id,
              possessionTime: 0,
              lastPasserId: null,
              players: gkPlayers,
              setPiece: { type: "goal_kick", takerId: newHolder.id, countdown: 1 }
            }, prevHolderId),
            passCompleted: false,
            tackled: false,
            goalScored: null
          };
        }
      }
      return {
        state: { ...s, shot: { ...s.shot, t: newT2 } },
        passCompleted: false,
        tackled: false,
        goalScored: null
      };
    }
    if (s.looseBall) {
      return handleLooseBall(s, dt);
    }
    if (!s.pass) {
      if (s.tackleCooldown === 0) {
        const updatedHolder = s.players.find((p) => p.id === s.ballHolderId);
        let tackler = null;
        let closestDist = Infinity;
        const holderDec = s.decisions[s.ballHolderId];
        const dribbleTargetId = holderDec?.type === "dribble" ? holderDec.targetId : null;
        for (const player of s.players) {
          if (player.team === updatedHolder.team) continue;
          if (player.id === dribbleTargetId) continue;
          if (isPlayerInRecovery(player)) continue;
          const d = distSq(player, updatedHolder);
          const dec = s.decisions[player.id]?.type;
          const canTackle = dec === "tackle" || dec === "press" && d <= TACKLE_RANGE * TACKLE_RANGE;
          if (canTackle && d < closestDist) {
            tackler = player;
            closestDist = d;
          }
        }
        if (tackler !== null) {
          s = {
            ...s,
            tackleCooldown: TACKLE_COOLDOWN,
            players: applyStaminaCost(s.players, tackler.id, "tackle")
          };
          const tacklerNow = s.players.find((p) => p.id === tackler.id);
          const PRESS_LOAD_RADIUS = 8;
          let pressingLoad = 0;
          for (const p of s.players) {
            if (p.team === updatedHolder.team) continue;
            if (p.id === tackler.id) continue;
            if (isPlayerInRecovery(p)) continue;
            const d = Math.sqrt((p.x - updatedHolder.x) ** 2 + (p.y - updatedHolder.y) ** 2);
            if (d >= PRESS_LOAD_RADIUS) continue;
            const decType = s.decisions[p.id]?.type;
            const weight = decType === "press" ? 1 : 0.5;
            pressingLoad += weight * (1 - d / PRESS_LOAD_RADIUS);
          }
          pressingLoad = Math.min(1, pressingLoad);
          const { success, chance } = resolveTackle(tacklerNow, updatedHolder, pressingLoad);
          gameBus.emit("tackle", { player: tackler.id, targetId: updatedHolder.id, success, chance });
          if (success) {
            const prevHolderId = s.ballHolderId;
            s = onPossessionTransfer({
              ...s,
              ballHolderId: tackler.id,
              possessionTime: 0,
              lastPasserId: null,
              players: s.players.map((p) => {
                if (p.id === tackler.id) return { ...p, recoveryTime: DUEL_TACKLE_WIN_RECOVERY };
                if (p.id === updatedHolder.id) return { ...p, recoveryTime: DUEL_TACKLE_LOSS_RECOVERY };
                return p;
              })
            }, prevHolderId);
            return { state: s, passCompleted: false, tackled: true, goalScored: null };
          } else {
            s = {
              ...s,
              players: s.players.map(
                (p) => p.id === tackler.id ? { ...p, recoveryTime: DUEL_TACKLE_FAILED_RECOVERY } : p
              )
            };
          }
        }
      }
    }
    if (!s.pass) {
      const holderDecision = s.decisions[s.ballHolderId];
      if (holderDecision?.type === "shoot") {
        return { state: startShot(s), passCompleted: false, tackled: false, goalScored: null };
      }
      if (holderDecision?.type === "through_ball") {
        return { state: startThroughBall(s, holderDecision), passCompleted: false, tackled: false, goalScored: null };
      }
      {
        const carrier0 = s.players.find((p) => p.id === s.ballHolderId);
        if (carrier0.justReceivedTicks > 0) {
          let nearestOpp = null;
          let nearestDistSq = Infinity;
          for (const p of s.players) {
            if (p.team === carrier0.team) continue;
            const dSq = (p.x - carrier0.x) ** 2 + (p.y - carrier0.y) ** 2;
            if (dSq < nearestDistSq) {
              nearestDistSq = dSq;
              nearestOpp = p;
            }
          }
          if (nearestOpp && nearestDistSq < 36) {
            const odx = carrier0.x - nearestOpp.x;
            const ody = carrier0.y - nearestOpp.y;
            const olen = Math.sqrt(odx * odx + ody * ody);
            if (olen >= 0.01) {
              const burstSpeed = carrier0.runtimeStats.withBall.carrySpeed * (0.4 + carrier0.runtimeStats.withBall.dribbling * 0.6);
              const step = burstSpeed * dt;
              const newX = Math.max(0, Math.min(PITCH_LENGTH, carrier0.x + odx / olen * step));
              const newY = Math.max(0, Math.min(PITCH_WIDTH, carrier0.y + ody / olen * step));
              const updated = { ...carrier0, x: newX, y: newY, targetPosition: { x: newX, y: newY } };
              s = { ...s, players: s.players.map((p) => p.id === updated.id ? updated : p) };
              return { state: s, passCompleted: false, tackled: false, goalScored: null };
            }
          }
        }
      }
      if (holderDecision?.type === "carry") {
        const carrier = s.players.find((p) => p.id === s.ballHolderId);
        const wb = carrier.runtimeStats.withBall;
        const isUnderPressure = s.players.some(
          (p) => p.team !== carrier.team && (s.decisions[p.id]?.type === "press" || s.decisions[p.id]?.type === "tackle")
        );
        const accelBurst = isUnderPressure ? wb.acceleration * CARRY_ACCEL_SPEED_BOOST : 0;
        const recoveryMult = carrier.recoveryTime > 0 ? DUEL_RECOVERY_SPEED_FACTOR : 1;
        const step = (wb.carrySpeed + accelBurst) * recoveryMult * dt;
        const newX = Math.max(0, Math.min(PITCH_LENGTH, carrier.x + holderDecision.dx * step));
        const newY = Math.max(0, Math.min(PITCH_WIDTH, carrier.y + holderDecision.dy * step));
        const updatedCarrier = { ...carrier, x: newX, y: newY, targetPosition: { x: newX, y: newY } };
        s = { ...s, players: s.players.map((p) => p.id === updatedCarrier.id ? updatedCarrier : p) };
        return { state: s, passCompleted: false, tackled: false, goalScored: null };
      }
      if (holderDecision?.type === "dribble") {
        const attacker = s.players.find((p) => p.id === s.ballHolderId);
        const defender = s.players.find((p) => p.id === holderDecision.targetId) ?? null;
        if (defender) {
          const ddx = defender.x - attacker.x;
          const ddy = defender.y - attacker.y;
          const dist = Math.sqrt(ddx * ddx + ddy * ddy);
          if (dist > DRIBBLE_RESOLUTION_RANGE) {
            const recoveryMult = attacker.recoveryTime > 0 ? DUEL_RECOVERY_SPEED_FACTOR : 1;
            const step = Math.min(attacker.runtimeStats.withBall.carrySpeed * recoveryMult * dt, dist);
            const newX = Math.max(0, Math.min(PITCH_LENGTH, attacker.x + ddx / dist * step));
            const newY = Math.max(0, Math.min(PITCH_WIDTH, attacker.y + ddy / dist * step));
            const updatedAttacker = { ...attacker, x: newX, y: newY, targetPosition: { x: defender.x, y: defender.y } };
            s = { ...s, players: s.players.map((p) => p.id === updatedAttacker.id ? updatedAttacker : p) };
            return { state: s, passCompleted: false, tackled: false, goalScored: null };
          }
          const DRIBBLE_CROWD_RADIUS = 8;
          let dribblePressLoad = 0;
          for (const p of s.players) {
            if (p.team === attacker.team) continue;
            if (p.id === defender.id) continue;
            if (isPlayerInRecovery(p)) continue;
            const d = Math.sqrt((p.x - attacker.x) ** 2 + (p.y - attacker.y) ** 2);
            if (d >= DRIBBLE_CROWD_RADIUS) continue;
            const decType = s.decisions[p.id]?.type;
            const weight = decType === "press" ? 1 : 0.5;
            dribblePressLoad += weight * (1 - d / DRIBBLE_CROWD_RADIUS);
          }
          dribblePressLoad = Math.min(1, dribblePressLoad);
          const { attackerWins, winProb } = resolveDribble(attacker, defender, dribblePressLoad);
          gameBus.emit("dribble", { player: attacker.id, targetId: defender.id, success: attackerWins, chance: winProb });
          if (attackerWins) {
            s = {
              ...s,
              players: s.players.map((p) => {
                if (p.id === defender.id) return { ...p, recoveryTime: DUEL_DRIBBLE_LOSS_RECOVERY };
                if (p.id === attacker.id) return { ...p, recoveryTime: DUEL_DRIBBLE_WIN_RECOVERY };
                return p;
              })
            };
            return { state: s, passCompleted: false, tackled: false, goalScored: null };
          } else {
            const prevHolderId = s.ballHolderId;
            s = onPossessionTransfer({
              ...s,
              ballHolderId: defender.id,
              possessionTime: 0,
              players: s.players.map(
                (p) => p.id === attacker.id ? { ...p, recoveryTime: DUEL_DRIBBLE_LOSS_RECOVERY } : p
              )
            }, prevHolderId);
            return { state: s, passCompleted: false, tackled: true, goalScored: null };
          }
        }
      }
      return { state: startPass(s), passCompleted: false, tackled: false, goalScored: null };
    }
    const activePass = s.pass;
    const PASS_YARDS_PER_SEC = 28;
    const distanceSpeed = activePass.distance > 0 ? PASS_YARDS_PER_SEC / activePass.distance : passSpeed;
    if (s.tackleCooldown === 0) {
      const ballPos2 = getBallPos(s);
      const targetPos = activePass.kind === "through" || activePass.toId === null ? { x: activePass.toX, y: activePass.toY } : s.players.find((p) => p.id === activePass.toId) ?? { x: activePass.toX, y: activePass.toY };
      for (const player of s.players) {
        if (player.team === holder.team) continue;
        const d = Math.sqrt((player.x - ballPos2.x) ** 2 + (player.y - ballPos2.y) ** 2);
        if (d > MAX_INTERCEPTION_CORRIDOR) continue;
        const corridor = playerInterceptionCorridor(player);
        const perpDist = getInterceptionPerpDist(player, ballPos2, targetPos, corridor);
        if (perpDist === null) continue;
        s = {
          ...s,
          tackleCooldown: TACKLE_COOLDOWN,
          players: applyStaminaCost(s.players, player.id, "interception")
        };
        const interceptorNow = s.players.find((p) => p.id === player.id);
        const passer = s.players.find((p) => p.id === activePass.fromId);
        const passerSkill = passer?.runtimeStats.withBall.passingSkill ?? 0;
        const { success, chance } = resolveInterception(interceptorNow, perpDist, corridor, passerSkill);
        gameBus.emit("interception", { player: player.id, success, chance });
        if (success) {
          if (activePass.kind === "through") {
            gameBus.emit("throughBallLostInFlight", { player: activePass.fromId, interceptorId: player.id });
            debugLog("throughBall", `Through ball intercepted by ${interceptorNow.name}`, {
              playerId: player.id,
              data: { from: activePass.fromId }
            });
          } else {
            gameBus.emit("passFailed", { player: activePass.fromId, toId: activePass.toId ?? activePass.fromId });
          }
          const prevHolderId = s.ballHolderId;
          return {
            state: onPossessionTransfer(
              { ...s, pass: null, ballHolderId: player.id, possessionTime: 0, lastPasserId: null },
              prevHolderId
            ),
            passCompleted: false,
            tackled: true,
            goalScored: null
          };
        }
        break;
      }
    }
    const newT = activePass.t + dt * distanceSpeed;
    if (newT >= 1) {
      if (activePass.kind === "through") {
        const landingX = activePass.toX;
        const landingY = activePass.toY;
        const passer = s.players.find((p) => p.id === activePass.fromId);
        const passerTeam = passer?.team ?? "A";
        const dx = landingX - (passer?.x ?? landingX);
        const dy = landingY - (passer?.y ?? landingY);
        const len = Math.hypot(dx, dy);
        const initSpeed = THROUGH_BALL_CONFIG.LOOSE_BALL_INITIAL_SPEED;
        const vx = len > 1e-3 ? dx / len * initSpeed : 0;
        const vy = len > 1e-3 ? dy / len * initSpeed : 0;
        gameBus.emit("looseBallStarted", {
          x: landingX,
          y: landingY,
          fromPasserId: activePass.fromId
        });
        debugLog("throughBall", `Through ball lands \u2192 loose ball at (${landingX.toFixed(1)}, ${landingY.toFixed(1)})`, {
          playerId: activePass.fromId
        });
        return {
          state: {
            ...s,
            pass: null,
            looseBall: {
              x: landingX,
              y: landingY,
              vx,
              vy,
              startTime: s.matchTime,
              fromPasserId: activePass.fromId,
              fromTeamLastTouch: passerTeam,
              intendedRunnerId: activePass.intendedRunnerId,
              receiverOffside: activePass.receiverOffside
            }
          },
          passCompleted: false,
          tackled: false,
          goalScored: null
        };
      }
      const receiver = s.players.find((p) => p.id === activePass.toId);
      if (activePass.receiverOffside) {
        gameBus.emit("offsideCalled", { team: receiver.team, receiverId: receiver.id });
        gameBus.emit("passFailed", { player: activePass.fromId, toId: activePass.toId });
        const defenders = s.players.filter((p) => p.team !== receiver.team);
        const nearestDefender = defenders.reduce((best, p) => {
          const d = (p.x - receiver.x) ** 2 + (p.y - receiver.y) ** 2;
          const bd = (best.x - receiver.x) ** 2 + (best.y - receiver.y) ** 2;
          return d < bd ? p : best;
        });
        const defTeamFormation = nearestDefender.team === "A" ? s.formationA : s.formationB;
        const offsideLayout = getFormationSetPieces(defTeamFormation.id)?.offside_fk;
        let players = s.players;
        if (offsideLayout) players = applySetPieceToTeam(players, nearestDefender.team, offsideLayout);
        players = players.map(
          (p) => p.id === nearestDefender.id ? { ...p, x: receiver.x, y: receiver.y, targetPosition: { x: receiver.x, y: receiver.y } } : p
        );
        const prevHolderId = s.ballHolderId;
        return {
          state: onPossessionTransfer({
            ...s,
            pass: null,
            ballHolderId: nearestDefender.id,
            possessionTime: 0,
            lastPasserId: null,
            players,
            setPiece: {
              type: "offside_fk",
              takerId: nearestDefender.id,
              countdown: 2,
              position: { x: receiver.x, y: receiver.y }
            }
          }, prevHolderId),
          passCompleted: false,
          tackled: false,
          goalScored: null
        };
      }
      gameBus.emit("passCompleted", { player: activePass.fromId, toId: activePass.toId });
      return {
        state: reevaluateTeamIntents({
          ...s,
          ballHolderId: activePass.toId,
          pass: null,
          lastPasserId: activePass.fromId,
          players: s.players.map(
            (p) => p.id === activePass.toId ? { ...p, justReceivedTicks: 4 } : p
          )
        }),
        passCompleted: true,
        tackled: false,
        goalScored: null
      };
    }
    return {
      state: { ...s, pass: { ...activePass, t: newT } },
      passCompleted: false,
      tackled: false,
      goalScored: null
    };
  }
  function getBallPos(state) {
    if (state.shot) {
      const { fromX, fromY, toX: toX2, toY: toY2, t: t2 } = state.shot;
      const eased2 = t2 * t2 * (3 - 2 * t2);
      return {
        x: fromX + (toX2 - fromX) * eased2,
        y: fromY + (toY2 - fromY) * eased2
      };
    }
    if (state.looseBall) {
      return { x: state.looseBall.x, y: state.looseBall.y };
    }
    if (!state.pass) {
      const holder = state.players.find((p) => p.id === state.ballHolderId);
      return holder ? { x: holder.x, y: holder.y } : { x: PITCH_LENGTH / 2, y: PITCH_WIDTH / 2 };
    }
    const from = state.players.find((p) => p.id === state.pass.fromId);
    const t = state.pass.t;
    const eased = t * t * (3 - 2 * t);
    const toX = state.pass.kind === "through" || state.pass.toId === null ? state.pass.toX : state.players.find((p) => p.id === state.pass.toId)?.x ?? state.pass.toX;
    const toY = state.pass.kind === "through" || state.pass.toId === null ? state.pass.toY : state.players.find((p) => p.id === state.pass.toId)?.y ?? state.pass.toY;
    return {
      x: from.x + (toX - from.x) * eased,
      y: from.y + (toY - from.y) * eased
    };
  }

  // src/Data/players.json
  var players_default = [
    {
      id: "p001",
      name: "Garcia",
      age: 22,
      squadId: "team_red",
      preferredFoot: "right",
      positions: [
        "CM",
        "AM"
      ],
      stats: {
        passing: 8,
        vision: 7,
        finishing: 5,
        shotPower: 6,
        pressing: 8,
        tackling: 7,
        speed: 6,
        acceleration: 7,
        firstTouch: 8,
        dribbling: 7
      },
      profile: {
        summary: "Energetic midfielder with good passing and pressing. Better at creating play than finishing.",
        archetype: "Box-to-box playmaker"
      }
    },
    {
      id: "p002",
      name: "Martinez",
      age: 28,
      squadId: "team_red",
      preferredFoot: "left",
      positions: [
        "GK"
      ],
      stats: {
        passing: 6,
        vision: 6,
        finishing: 2,
        shotPower: 3,
        pressing: 4,
        tackling: 5,
        speed: 5,
        acceleration: 6,
        firstTouch: 7,
        dribbling: 4
      },
      profile: {
        summary: "Reliable shot-stopper with good distribution. Commands his area.",
        archetype: "Traditional goalkeeper"
      }
    },
    {
      id: "p003",
      name: "Silva",
      age: 26,
      squadId: "team_red",
      preferredFoot: "right",
      positions: [
        "CB"
      ],
      stats: {
        passing: 7,
        vision: 6,
        finishing: 3,
        shotPower: 5,
        pressing: 6,
        tackling: 9,
        speed: 6,
        acceleration: 5,
        firstTouch: 7,
        dribbling: 4
      },
      profile: {
        summary: "Composed centre-back who reads the game well. Strong in the air and in the tackle.",
        archetype: "Ball-playing defender"
      }
    },
    {
      id: "p004",
      name: "Okeke",
      age: 24,
      squadId: "team_red",
      preferredFoot: "right",
      positions: [
        "CB",
        "RB"
      ],
      stats: {
        passing: 6,
        vision: 5,
        finishing: 2,
        shotPower: 4,
        pressing: 7,
        tackling: 8,
        speed: 7,
        acceleration: 7,
        firstTouch: 6,
        dribbling: 5
      },
      profile: {
        summary: "Athletic defender who can step into midfield. Quick to close down and recover.",
        archetype: "Modern centre-back"
      }
    },
    {
      id: "p005",
      name: "Chen",
      age: 23,
      squadId: "team_red",
      preferredFoot: "left",
      positions: [
        "LM",
        "LW"
      ],
      stats: {
        passing: 7,
        vision: 7,
        finishing: 6,
        shotPower: 6,
        pressing: 7,
        tackling: 5,
        speed: 8,
        acceleration: 9,
        firstTouch: 8,
        dribbling: 8
      },
      profile: {
        summary: "Direct winger with explosive pace. Cuts inside to shoot or create.",
        archetype: "Inside forward"
      }
    },
    {
      id: "p006",
      name: "Reyes",
      age: 25,
      squadId: "team_red",
      preferredFoot: "right",
      positions: [
        "RM",
        "RW"
      ],
      stats: {
        passing: 8,
        vision: 8,
        finishing: 5,
        shotPower: 5,
        pressing: 6,
        tackling: 5,
        speed: 7,
        acceleration: 7,
        firstTouch: 8,
        dribbling: 7
      },
      profile: {
        summary: "Creative wide player who links play and delivers from the flank.",
        archetype: "Traditional winger"
      }
    },
    {
      id: "p007",
      name: "Okafor",
      age: 21,
      squadId: "team_red",
      preferredFoot: "right",
      positions: [
        "CDM",
        "CM"
      ],
      stats: {
        passing: 8,
        vision: 7,
        finishing: 4,
        shotPower: 5,
        pressing: 9,
        tackling: 8,
        speed: 6,
        acceleration: 6,
        firstTouch: 8,
        dribbling: 6
      },
      profile: {
        summary: "Tenacious defensive midfielder who breaks up play and recycles possession.",
        archetype: "Ball-winning midfielder"
      }
    },
    {
      id: "p008",
      name: "Vasquez",
      age: 27,
      squadId: "team_red",
      preferredFoot: "right",
      positions: [
        "AM",
        "CM"
      ],
      stats: {
        passing: 9,
        vision: 9,
        finishing: 6,
        shotPower: 6,
        pressing: 5,
        tackling: 4,
        speed: 6,
        acceleration: 7,
        firstTouch: 9,
        dribbling: 8
      },
      profile: {
        summary: "Playmaker who finds pockets of space and threads passes. Dictates tempo.",
        archetype: "Number 10"
      }
    },
    {
      id: "p009",
      name: "Santos",
      age: 29,
      squadId: "team_red",
      preferredFoot: "left",
      positions: [
        "ST",
        "CF"
      ],
      stats: {
        passing: 6,
        vision: 6,
        finishing: 9,
        shotPower: 8,
        pressing: 7,
        tackling: 3,
        speed: 7,
        acceleration: 6,
        firstTouch: 8,
        dribbling: 7
      },
      profile: {
        summary: "Clinical striker who thrives in the box. Holds the ball up and brings others in.",
        archetype: "Target man"
      }
    },
    {
      id: "p010",
      name: "Ndiaye",
      age: 20,
      squadId: "team_red",
      preferredFoot: "right",
      positions: [
        "ST",
        "LW"
      ],
      stats: {
        passing: 5,
        vision: 6,
        finishing: 8,
        shotPower: 7,
        pressing: 8,
        tackling: 4,
        speed: 9,
        acceleration: 9,
        firstTouch: 7,
        dribbling: 8
      },
      profile: {
        summary: "Rapid forward who runs in behind. Raw but dangerous in space.",
        archetype: "Speed merchant"
      }
    },
    {
      id: "p011",
      name: "Kim",
      age: 24,
      squadId: "team_red",
      preferredFoot: "right",
      positions: [
        "RB",
        "RWB"
      ],
      stats: {
        passing: 7,
        vision: 6,
        finishing: 3,
        shotPower: 4,
        pressing: 8,
        tackling: 7,
        speed: 8,
        acceleration: 8,
        firstTouch: 7,
        dribbling: 6
      },
      profile: {
        summary: "Overlapping full-back who contributes in attack. Solid defensively.",
        archetype: "Modern full-back"
      }
    },
    {
      id: "p012",
      name: "Hassan",
      age: 22,
      squadId: "team_red",
      preferredFoot: "left",
      positions: [
        "LB",
        "LWB"
      ],
      stats: {
        passing: 7,
        vision: 6,
        finishing: 3,
        shotPower: 5,
        pressing: 7,
        tackling: 7,
        speed: 7,
        acceleration: 7,
        firstTouch: 7,
        dribbling: 6
      },
      profile: {
        summary: "Balanced full-back who supports the winger and tucks inside when needed.",
        archetype: "Inverted full-back"
      }
    },
    {
      id: "p013",
      name: "Kowalski",
      age: 30,
      squadId: "team_blue",
      preferredFoot: "right",
      positions: [
        "GK"
      ],
      stats: {
        passing: 5,
        vision: 5,
        finishing: 1,
        shotPower: 2,
        pressing: 3,
        tackling: 4,
        speed: 4,
        acceleration: 5,
        firstTouch: 6,
        dribbling: 3
      },
      profile: {
        summary: "Experienced keeper with excellent reflexes. Good at saving penalties and organising the back line.",
        archetype: "Shot-stopper"
      }
    },
    {
      id: "p014",
      name: "Berg",
      age: 27,
      squadId: "team_blue",
      preferredFoot: "left",
      positions: [
        "CB"
      ],
      stats: {
        passing: 6,
        vision: 5,
        finishing: 2,
        shotPower: 4,
        pressing: 6,
        tackling: 8,
        speed: 5,
        acceleration: 5,
        firstTouch: 6,
        dribbling: 4
      },
      profile: {
        summary: "No-nonsense defender who clears his lines. Strong in the air and in one-v-one situations.",
        archetype: "Stopper"
      }
    },
    {
      id: "p015",
      name: "Torres",
      age: 23,
      squadId: "team_blue",
      preferredFoot: "right",
      positions: [
        "CB",
        "RB"
      ],
      stats: {
        passing: 7,
        vision: 6,
        finishing: 3,
        shotPower: 4,
        pressing: 7,
        tackling: 7,
        speed: 7,
        acceleration: 7,
        firstTouch: 7,
        dribbling: 5
      },
      profile: {
        summary: "Quick centre-back who steps up to intercept. Comfortable bringing the ball out.",
        archetype: "Ball-playing defender"
      }
    },
    {
      id: "p016",
      name: "Yamamoto",
      age: 25,
      squadId: "team_blue",
      preferredFoot: "right",
      positions: [
        "RB",
        "RWB"
      ],
      stats: {
        passing: 6,
        vision: 6,
        finishing: 4,
        shotPower: 5,
        pressing: 7,
        tackling: 6,
        speed: 8,
        acceleration: 8,
        firstTouch: 6,
        dribbling: 6
      },
      profile: {
        summary: "Attack-minded full-back who gets forward and delivers early crosses.",
        archetype: "Wing-back"
      }
    },
    {
      id: "p017",
      name: "Andersson",
      age: 26,
      squadId: "team_blue",
      preferredFoot: "left",
      positions: [
        "LB",
        "LWB"
      ],
      stats: {
        passing: 7,
        vision: 6,
        finishing: 3,
        shotPower: 5,
        pressing: 6,
        tackling: 7,
        speed: 7,
        acceleration: 6,
        firstTouch: 7,
        dribbling: 6
      },
      profile: {
        summary: "Solid left-back who defends first but supports attacks when safe.",
        archetype: "Defensive full-back"
      }
    },
    {
      id: "p018",
      name: "Diallo",
      age: 24,
      squadId: "team_blue",
      preferredFoot: "right",
      positions: [
        "CDM",
        "CM"
      ],
      stats: {
        passing: 7,
        vision: 6,
        finishing: 3,
        shotPower: 5,
        pressing: 8,
        tackling: 8,
        speed: 6,
        acceleration: 6,
        firstTouch: 7,
        dribbling: 5
      },
      profile: {
        summary: "Screening midfielder who shields the defence and keeps the ball moving.",
        archetype: "Defensive midfielder"
      }
    },
    {
      id: "p019",
      name: "Petrov",
      age: 28,
      squadId: "team_blue",
      preferredFoot: "right",
      positions: [
        "CM",
        "AM"
      ],
      stats: {
        passing: 8,
        vision: 8,
        finishing: 5,
        shotPower: 6,
        pressing: 6,
        tackling: 5,
        speed: 6,
        acceleration: 6,
        firstTouch: 8,
        dribbling: 7
      },
      profile: {
        summary: "All-round midfielder who links defence and attack. Can shoot from distance.",
        archetype: "Central midfielder"
      }
    },
    {
      id: "p020",
      name: "M\xFCller",
      age: 22,
      squadId: "team_blue",
      preferredFoot: "left",
      positions: [
        "LM",
        "LW"
      ],
      stats: {
        passing: 7,
        vision: 7,
        finishing: 6,
        shotPower: 6,
        pressing: 7,
        tackling: 4,
        speed: 8,
        acceleration: 8,
        firstTouch: 7,
        dribbling: 8
      },
      profile: {
        summary: "Skilful winger who takes on defenders and creates chances.",
        archetype: "Inverted winger"
      }
    },
    {
      id: "p021",
      name: "Ibrahim",
      age: 21,
      squadId: "team_blue",
      preferredFoot: "right",
      positions: [
        "RM",
        "RW"
      ],
      stats: {
        passing: 6,
        vision: 6,
        finishing: 7,
        shotPower: 7,
        pressing: 7,
        tackling: 4,
        speed: 9,
        acceleration: 9,
        firstTouch: 7,
        dribbling: 8
      },
      profile: {
        summary: "Lightning-quick winger who stretches defences and finishes when through.",
        archetype: "Wide forward"
      }
    },
    {
      id: "p022",
      name: "Rossi",
      age: 29,
      squadId: "team_blue",
      preferredFoot: "right",
      positions: [
        "ST",
        "CF"
      ],
      stats: {
        passing: 6,
        vision: 6,
        finishing: 8,
        shotPower: 8,
        pressing: 6,
        tackling: 3,
        speed: 6,
        acceleration: 6,
        firstTouch: 8,
        dribbling: 7
      },
      profile: {
        summary: "Poacher who comes alive in the box. Times runs and finishes clinically.",
        archetype: "Poacher"
      }
    },
    {
      id: "p023",
      name: "Johansson",
      age: 24,
      squadId: "team_blue",
      preferredFoot: "left",
      positions: [
        "AM",
        "LW"
      ],
      stats: {
        passing: 8,
        vision: 8,
        finishing: 6,
        shotPower: 6,
        pressing: 5,
        tackling: 4,
        speed: 7,
        acceleration: 7,
        firstTouch: 8,
        dribbling: 8
      },
      profile: {
        summary: "Creative attacker who drifts inside to find space and play key passes.",
        archetype: "False nine"
      }
    },
    {
      id: "p024",
      name: "O'Brien",
      age: 27,
      squadId: "team_blue",
      preferredFoot: "right",
      positions: [
        "CB",
        "CDM"
      ],
      stats: {
        passing: 7,
        vision: 6,
        finishing: 3,
        shotPower: 5,
        pressing: 7,
        tackling: 8,
        speed: 5,
        acceleration: 5,
        firstTouch: 7,
        dribbling: 4
      },
      profile: {
        summary: "Versatile defender who can slot into midfield. Reads the game and breaks up attacks.",
        archetype: "Utility defender"
      }
    }
  ];

  // src/Data/formations/4-3-3.json
  var __default = {
    id: "4-3-3",
    attacking: [
      { role: "GK", x: 10, y: 37 },
      { role: "LB", x: 36, y: 11 },
      { role: "CB", x: 38, y: 28 },
      { role: "CB", x: 38, y: 46 },
      { role: "RB", x: 36, y: 63 },
      { role: "CM", x: 72, y: 24 },
      { role: "CM", x: 72, y: 50 },
      { role: "CAM", x: 78, y: 37 },
      { role: "LW", x: 95, y: 8 },
      { role: "ST", x: 98, y: 37 },
      { role: "RW", x: 95, y: 66 }
    ],
    defending: [
      { role: "GK", x: 5, y: 37 },
      { role: "LB", x: 13, y: 11 },
      { role: "CB", x: 14, y: 28 },
      { role: "CB", x: 14, y: 46 },
      { role: "RB", x: 13, y: 63 },
      { role: "CM", x: 38, y: 24 },
      { role: "CM", x: 38, y: 50 },
      { role: "CAM", x: 36, y: 37 },
      { role: "LW", x: 50, y: 8 },
      { role: "ST", x: 60, y: 37 },
      { role: "RW", x: 50, y: 66 }
    ]
  };

  // bundle_entry.ts
  window.TouchLines = {
    createMatchState,
    tickState,
    getBallPos,
    playersJson: players_default,
    formation433Json: __default
  };
  console.log("TouchLines Engine Bundle Loaded!");
})();

</script>

<!-- TouchLines Canvas Viewer & Runner -->
<script>

/* ==========================================================================
   TOUCHLINES RUNNER & CANVAS RENDERER FOR KONZEPT FM
   Connects the compiled TouchLines Match Engine to Canvas & UI
   ========================================================================== */

(function() {
    'use strict';

    if (!window.TouchLines) {
        console.error("TouchLines bundle failed to load.");
        return;
    }

    const TL = window.TouchLines;
    const basePlayers = Object.values(TL.playersJson);

    // FC Bayern München Squad
    const bayernNames = [
        "Neuer", "Upamecano", "Kim", "Laimer", "Davies", 
        "Kimmich", "Goretzka", "Musiala", "Sané", "Gnabry", 
        "Kane", "Ulreich", "Müller", "Coman", "Tel", "Pavlovic"
    ];

    // Borussia Dortmund Squad
    const bvbNames = [
        "Kobel", "Hummels", "Schlotterbeck", "Ryerson", "Maatsen", 
        "Can", "Sabitzer", "Brandt", "Malen", "Adeyemi", 
        "Füllkrug", "Meyer", "Reus", "Gittens", "Nmecha", "Süle"
    ];

    const bayernRoster = basePlayers.slice(0, 16).map((p, i) => ({
        ...p,
        id: `fcb_${i+1}`,
        name: bayernNames[i] || `FCB ${i+1}`
    }));

    const bvbRoster = basePlayers.slice(0, 16).map((p, i) => ({
        ...p,
        id: `bvb_${i+1}`,
        name: bvbNames[i] || `BVB ${i+1}`
    }));

    // Create Match State
    let matchState = TL.createMatchState(
        bayernRoster, 
        TL.formation433Json, 
        bvbRoster, 
        TL.formation433Json
    );

    // Fast-forward presentation countdown so game starts in play
    matchState.presentationCountdown = 0.5;

    // Pitch Constants (TouchLines is 115 x 74 yards)
    const YARD_W = 115.0;
    const YARD_H = 74.0;
    const CANVAS_W = 1050;
    const CANVAS_H = 680;
    const SCALE_X = CANVAS_W / YARD_W; // 9.13 px/yd
    const SCALE_Y = CANVAS_H / YARD_H; // 9.19 px/yd

    function toPixelX(yardX) { return yardX * SCALE_X; }
    function toPixelY(yardY) { return yardY * SCALE_Y; }

    // Stats
    let matchStats = {
        homePossSec: 0,
        awayPossSec: 0,
        homeShots: 0,
        awayShots: 0,
        homePasses: 0,
        awayPasses: 0,
        homeTackles: 0,
        awayTackles: 0
    };

    let hadShotLastFrame = false;
    let momentum = 0.0;

    // Ticker Helper
    function addTicker(text, type) {
        const list = document.getElementById('tickerFeed');
        if (!list) return;

        const li = document.createElement('li');
        li.className = 'kfm-ticker-item is-' + (type || 'normal');
        const minVal = Math.min(90, Math.floor(matchState.matchTime / 60.0));
        const minStr = minVal + "'";

        let iconHtml = '<i class="fa-solid fa-futbol"></i>';
        if (type === 'goal') iconHtml = '<i class="fa-solid fa-fire text-amber-400"></i>';
        if (type === 'shot') iconHtml = '<i class="fa-solid fa-bullseye text-blue-400"></i>';
        if (type === 'duel') iconHtml = '<i class="fa-solid fa-shield text-emerald-400"></i>';
        if (type === 'whistle') iconHtml = '<i class="fa-solid fa-whistle text-slate-300"></i>';

        li.innerHTML = '<span class="kfm-tick-time">' + minStr + '</span>' +
                       '<span class="kfm-tick-icon">' + iconHtml + '</span>' +
                       '<span class="kfm-tick-text">' + text + '</span>';

        list.insertBefore(li, list.firstChild);
        if (list.children.length > 30) list.removeChild(list.lastChild);
    }

    addTicker("Anstoß in der Bundesliga: FC Bayern München gegen Borussia Dortmund!", "whistle");

    // Canvas Setup
    const canvas = document.getElementById('matchPitchCanvas');
    const ctx = canvas.getContext('2d', { alpha: false });

    function resizeCanvas() {
        const dpr = window.devicePixelRatio || 1;
        canvas.width = CANVAS_W * dpr;
        canvas.height = CANVAS_H * dpr;
        ctx.scale(dpr, dpr);
    }
    resizeCanvas();

    // Render Function
    function render() {
        ctx.clearRect(0, 0, CANVAS_W, CANVAS_H);

        // 1. Mowed Grass Stripes (10 stripes)
        const stripeW = CANVAS_W / 10;
        for (let i = 0; i < 10; i++) {
            ctx.fillStyle = (i % 2 === 0) ? '#184722' : '#1e5429';
            ctx.fillRect(i * stripeW, 0, stripeW, CANVAS_H);
        }

        // 2. Vignette
        const grad = ctx.createRadialGradient(CANVAS_W / 2, CANVAS_H / 2, CANVAS_W * 0.35, CANVAS_W / 2, CANVAS_H / 2, CANVAS_W * 0.75);
        grad.addColorStop(0, 'rgba(0,0,0,0)');
        grad.addColorStop(1, 'rgba(0,0,0,0.55)');
        ctx.fillStyle = grad;
        ctx.fillRect(0, 0, CANVAS_W, CANVAS_H);

        // 3. Markings
        ctx.strokeStyle = 'rgba(255, 255, 255, 0.88)';
        ctx.lineWidth = 2.5;

        // Outer & Center Line
        ctx.strokeRect(0, 0, CANVAS_W, CANVAS_H);
        ctx.beginPath();
        ctx.moveTo(CANVAS_W / 2, 0);
        ctx.lineTo(CANVAS_W / 2, CANVAS_H);
        ctx.stroke();

        // Center Circle (radius 10 yards)
        const ccRadius = toPixelX(10.0);
        ctx.beginPath();
        ctx.arc(CANVAS_W / 2, CANVAS_H / 2, ccRadius, 0, Math.PI * 2);
        ctx.stroke();

        ctx.fillStyle = '#ffffff';
        ctx.beginPath();
        ctx.arc(CANVAS_W / 2, CANVAS_H / 2, 4.0, 0, Math.PI * 2);
        ctx.fill();

        // Penalty Areas (18 yards deep, 44 yards wide: Y 15 to 59)
        const paDepth = toPixelX(18.0);
        const paTop = toPixelY(15.0);
        const paH = toPixelY(44.0);
        ctx.strokeRect(0, paTop, paDepth, paH);
        ctx.strokeRect(CANVAS_W - paDepth, paTop, paDepth, paH);

        // Goal Areas (6 yards deep, 18 yards wide: Y 28 to 46)
        const gaDepth = toPixelX(6.0);
        const gaTop = toPixelY(28.0);
        const gaH = toPixelY(18.0);
        ctx.strokeRect(0, gaTop, gaDepth, gaH);
        ctx.strokeRect(CANVAS_W - gaDepth, gaTop, gaDepth, gaH);

        // Penalty Spots (12 yards from goal line)
        ctx.beginPath(); ctx.arc(toPixelX(12.0), CANVAS_H / 2, 3.5, 0, Math.PI * 2); ctx.fill();
        ctx.beginPath(); ctx.arc(toPixelX(YARD_W - 12.0), CANVAS_H / 2, 3.5, 0, Math.PI * 2); ctx.fill();

        // Goal Nets (Y: 33 to 41 yards, width 8 yards, depth 2 yards)
        const goalTop = toPixelY(33.0);
        const goalH = toPixelY(8.0);
        const goalDepth = toPixelX(2.0);

        ctx.save();
        ctx.fillStyle = 'rgba(255, 255, 255, 0.08)';
        ctx.strokeStyle = 'rgba(255, 255, 255, 0.4)';
        ctx.lineWidth = 1.0;
        ctx.fillRect(-goalDepth, goalTop, goalDepth, goalH);
        ctx.strokeRect(-goalDepth, goalTop, goalDepth, goalH);
        ctx.fillRect(CANVAS_W, goalTop, goalDepth, goalH);
        ctx.strokeRect(CANVAS_W, goalTop, goalDepth, goalH);
        ctx.restore();

        // 4. Render Players
        const holderId = matchState.ballHolderId;
        matchState.players.forEach(p => {
            drawPlayer(p, p.id === holderId);
        });

        // 5. Render Ball
        drawBall();
    }

    function drawPlayer(p, hasBall) {
        const cx = toPixelX(p.x);
        const cy = toPixelY(p.y);
        const playerR = 14.0;
        const outerR = 17.5;
        const isTeamA = (p.team === 'A'); // Bayern (Red) vs BVB (Yellow)
        const isGk = (p.role === 'GK');

        // Drop shadow
        ctx.save();
        ctx.fillStyle = 'rgba(0, 0, 0, 0.35)';
        ctx.beginPath();
        ctx.ellipse(cx, cy + outerR * 0.45, outerR, outerR * 0.4, 0, 0, Math.PI * 2);
        ctx.fill();
        ctx.restore();

        // Possession Glow
        if (hasBall) {
            ctx.save();
            ctx.strokeStyle = isTeamA ? 'rgba(59, 130, 246, 0.85)' : 'rgba(250, 204, 21, 0.9)';
            ctx.lineWidth = 3.5;
            ctx.beginPath();
            ctx.arc(cx, cy, outerR + 4.0, 0, Math.PI * 2);
            ctx.stroke();
            ctx.restore();
        }

        // Recovery Stumble indicator (if recovering from tackle)
        if (p.recoveryTime > 0) {
            ctx.save();
            ctx.strokeStyle = 'rgba(239, 68, 68, 0.7)';
            ctx.lineWidth = 2.0;
            ctx.beginPath();
            ctx.arc(cx, cy, outerR + 1.0, 0, Math.PI * 2);
            ctx.stroke();
            ctx.restore();
        }

        // Jersey Fill
        ctx.save();
        const jerseyGrad = ctx.createRadialGradient(cx - 3, cy - 4, 1, cx, cy, playerR);
        if (isGk) {
            jerseyGrad.addColorStop(0, isTeamA ? '#14b8a6' : '#475569');
            jerseyGrad.addColorStop(1, isTeamA ? '#0f766e' : '#1e293b');
        } else if (isTeamA) {
            jerseyGrad.addColorStop(0, '#ef4444');
            jerseyGrad.addColorStop(1, '#991b1b');
        } else {
            jerseyGrad.addColorStop(0, '#fde047');
            jerseyGrad.addColorStop(1, '#ca8a04');
        }
        ctx.fillStyle = jerseyGrad;
        ctx.beginPath();
        ctx.arc(cx, cy, playerR, 0, Math.PI * 2);
        ctx.fill();

        ctx.strokeStyle = isTeamA ? '#ffffff' : '#111827';
        ctx.lineWidth = 1.8;
        ctx.stroke();

        // Condition Ring
        const energyPct = p.energy || 100;
        ctx.strokeStyle = (energyPct > 70) ? '#22c55e' : '#eab308';
        ctx.lineWidth = 1.5;
        ctx.beginPath();
        ctx.arc(cx, cy, outerR, 0, Math.PI * 2);
        ctx.stroke();

        // Role / Number Text
        ctx.fillStyle = (isTeamA || isGk) ? '#ffffff' : '#111827';
        ctx.font = 'bold 9.5px Inter, sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText(p.role, cx, cy + 0.5);

        // Name Pill
        const nameText = p.name;
        ctx.font = '600 10.5px Inter, sans-serif';
        const nameW = ctx.measureText(nameText).width;
        const pillW = nameW + 10;
        const pillH = 15;
        const pillX = cx - pillW / 2;
        const pillY = cy + outerR + 4;

        ctx.fillStyle = 'rgba(11, 19, 37, 0.88)';
        ctx.beginPath();
        ctx.roundRect(pillX, pillY, pillW, pillH, 4);
        ctx.fill();
        ctx.strokeStyle = 'rgba(255, 255, 255, 0.15)';
        ctx.lineWidth = 0.8;
        ctx.stroke();

        ctx.fillStyle = '#f8fafc';
        ctx.fillText(nameText, cx, pillY + pillH / 2 + 1);

        ctx.restore();
    }

    function drawBall() {
        const ballPos = TL.getBallPos(matchState);
        const bx = toPixelX(ballPos.x);
        const by = toPixelY(ballPos.y);

        // Parabolic Ball Height during Pass or Shot
        let height = 0.0;
        if (matchState.shot) {
            height = Math.sin(matchState.shot.t * Math.PI) * 16.0;
        } else if (matchState.pass) {
            height = Math.sin(matchState.pass.t * Math.PI) * 5.0;
        }

        const ballR = 6.0 + Math.min(5.0, height * 0.25);

        // Shadow on grass
        ctx.save();
        ctx.fillStyle = 'rgba(0, 0, 0, ' + Math.max(0.15, 0.5 - height * 0.02) + ')';
        ctx.beginPath();
        ctx.ellipse(bx - height * 0.3, by + height * 0.25, ballR * 1.1, ballR * 0.6, 0, 0, Math.PI * 2);
        ctx.fill();

        // Ball Body (drawn elevated)
        ctx.fillStyle = '#ffffff';
        ctx.beginPath();
        ctx.arc(bx, by - height, ballR, 0, Math.PI * 2);
        ctx.fill();

        ctx.strokeStyle = 'rgba(0, 0, 0, 0.4)';
        ctx.lineWidth = 1.0;
        ctx.stroke();

        ctx.fillStyle = '#1e293b';
        ctx.beginPath();
        ctx.arc(bx, by - height, ballR * 0.38, 0, Math.PI * 2);
        ctx.fill();

        ctx.restore();
    }

    // Main Engine Tick Loop
    let lastTime = performance.now();

    function engineLoop(currentTime) {
        const rawDt = Math.min(0.08, (currentTime - lastTime) / 1000.0);
        lastTime = currentTime;

        // Step TouchLines Engine
        if (rawDt > 0.001) {
            const res = TL.tickState(matchState, rawDt);
            matchState = res.state;

            // Track stats & Events
            const holder = matchState.players.find(p => p.id === matchState.ballHolderId);
            if (holder) {
                if (holder.team === 'A') matchStats.homePossSec += rawDt;
                else matchStats.awayPossSec += rawDt;
            }

            if (res.passCompleted) {
                if (holder && holder.team === 'A') matchStats.homePasses++;
                else matchStats.awayPasses++;
            }

            if (res.tackled) {
                if (holder && holder.team === 'A') matchStats.homeTackles++;
                else matchStats.awayTackles++;
                addTicker("Starkes Tackling! Balleroberung.", "duel");
            }

            if (matchState.shot && !hadShotLastFrame) {
                hadShotLastFrame = true;
                const isTeamA = (holder && holder.team === 'A') || (matchState.shot.fromX < 57.5);
                if (isTeamA) matchStats.homeShots++;
                else matchStats.awayShots++;
                addTicker("Gefährlicher Torschuss aufs Tor!", "shot");
            } else if (!matchState.shot) {
                hadShotLastFrame = false;
            }

            if (res.goalScored) {
                const scoringTeam = res.goalScored;
                if (scoringTeam === 'A') {
                    momentum = Math.min(10.0, momentum + 3.0);
                    addTicker("TOOOOR FÜR DEN FC BAYERN! Spielstand: " + matchState.score.A + ":" + matchState.score.B, "goal");
                } else {
                    momentum = Math.max(-10.0, momentum - 3.0);
                    addTicker("TOOOOR FÜR BORUSSIA DORTMUND! Spielstand: " + matchState.score.A + ":" + matchState.score.B, "goal");
                }
            }
        }

        render();
        updateHUD();
        requestAnimationFrame(engineLoop);
    }

    function updateHUD() {
        // Scoreboard
        document.getElementById('homeScore').textContent = matchState.score.A;
        document.getElementById('guestScore').textContent = matchState.score.B;

        // Clock
        const totalSec = Math.floor(matchState.matchTime);
        const m = Math.floor(totalSec / 60.0);
        const s = Math.floor(totalSec % 60.0);
        const clockEl = document.getElementById('matchClock');
        if (clockEl) {
            clockEl.textContent = (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s;
        }

        // Ball Owner
        const ownerEl = document.getElementById('ballOwnerName');
        if (ownerEl) {
            const holder = matchState.players.find(p => p.id === matchState.ballHolderId);
            if (holder) {
                ownerEl.textContent = holder.name + " (" + (holder.team === 'A' ? 'FCB' : 'BVB') + ")";
            } else if (matchState.shot) {
                ownerEl.textContent = "Torschuss in der Luft...";
            } else if (matchState.pass) {
                ownerEl.textContent = "Pass unterwegs...";
            } else {
                ownerEl.textContent = "Freier Ball";
            }
        }

        // Momentum Bar
        const homeBar = document.getElementById('momentumHomeBar');
        const awayBar = document.getElementById('momentumAwayBar');
        if (homeBar && awayBar) {
            const homePct = Math.max(10, Math.min(90, 50 + momentum * 4.0));
            homeBar.style.width = homePct + '%';
            awayBar.style.width = (100 - homePct) + '%';
        }

        // Live Stats
        const totalPoss = Math.max(1.0, matchStats.homePossSec + matchStats.awayPossSec);
        const fcbPoss = Math.round((matchStats.homePossSec / totalPoss) * 100);
        const bvbPoss = 100 - fcbPoss;

        const possEl = document.getElementById('statPossession');
        if (possEl) possEl.textContent = fcbPoss + '% - ' + bvbPoss + '%';
        const shotsEl = document.getElementById('statShots');
        if (shotsEl) shotsEl.textContent = matchStats.homeShots + ' - ' + matchStats.awayShots;
        const passEl = document.getElementById('statPasses');
        if (passEl) passEl.textContent = matchStats.homePasses + ' - ' + matchStats.awayPasses;
        const duelsEl = document.getElementById('statDuels');
        if (duelsEl) duelsEl.textContent = matchStats.homeTackles + ' - ' + matchStats.awayTackles;
    }

    window.restartLiveMatch = function() {
        matchState = TL.createMatchState(
            bayernRoster, 
            TL.formation433Json, 
            bvbRoster, 
            TL.formation433Json
        );
        matchState.presentationCountdown = 0.5;
        matchStats = { homePossSec: 0, awayPossSec: 0, homeShots: 0, awayShots: 0, homePasses: 0, awayPasses: 0, homeTackles: 0, awayTackles: 0 };
        momentum = 0.0;
        document.getElementById('homeScore').textContent = '0';
        document.getElementById('guestScore').textContent = '0';
        const list = document.getElementById('tickerFeed');
        if (list) list.innerHTML = '';
        addTicker("Anstoß in der Bundesliga: FC Bayern München gegen Borussia Dortmund!", "whistle");
    };

    window.setMatchView = function(view) {
        const btn2D = document.getElementById('btnView2D');
        const btnTicker = document.getElementById('btnViewTicker');
        const btnBoth = document.getElementById('btnViewBoth');
        const pitchSec = document.getElementById('pitchWrapper');
        const sideSec = document.getElementById('sidePanelWrapper');

        if (btn2D) btn2D.classList.remove('is-active');
        if (btnTicker) btnTicker.classList.remove('is-active');
        if (btnBoth) btnBoth.classList.remove('is-active');

        if (view === '2d') {
            if (btn2D) btn2D.classList.add('is-active');
            if (pitchSec) pitchSec.style.display = 'block';
            if (sideSec) sideSec.style.display = 'none';
        } else if (view === 'ticker') {
            if (btnTicker) btnTicker.classList.add('is-active');
            if (pitchSec) pitchSec.style.display = 'none';
            if (sideSec) sideSec.style.display = 'block';
        } else {
            if (btnBoth) btnBoth.classList.add('is-active');
            if (pitchSec) pitchSec.style.display = 'block';
            if (sideSec) sideSec.style.display = 'block';
        }
    };

    window.toggleFullscreenPitch = function() {
        const wrap = document.getElementById('pitchWrapper');
        if (!wrap) return;
        if (!document.fullscreenElement) {
            wrap.requestFullscreen().catch(err => alert("Fullscreen error: " + err.message));
        } else {
            document.exitFullscreen();
        }
    };

    // Start Animation Loop
    requestAnimationFrame(engineLoop);
})();

</script>
