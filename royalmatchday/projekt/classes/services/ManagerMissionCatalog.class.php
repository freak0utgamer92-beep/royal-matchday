<?php

/**
 * Standard-Missionskatalog: Aktivität, Entwicklung, Leistung, Events.
 * Belohnungen bewusst moderat (Fokus Legacy-Punkte).
 */
class ManagerMissionCatalog {

	/**
	 * @return array<int,array<string,string>>
	 */
	public static function allDefinitions() {
		$rows = array();
		$add = function (
			$key,
			$goalType,
			$period,
			$clubTier,
			$tier,
			$metric,
			$target,
			$money,
			$legacy,
			$icon = 'fa-trophy',
			$sort = 0
		) use (&$rows) {
			$rows[] = array(
				'mission_key' => (string) $key,
				'category' => (string) $goalType,
				'goal_type' => (string) $goalType,
				'period_type' => (string) $period,
				'club_tier' => (string) $clubTier,
				'tier' => (string) $tier,
				'title_key' => 'manager_mission_' . $key . '_title',
				'description_key' => 'manager_mission_' . $key . '_desc',
				'metric' => (string) $metric,
				'target_value' => (string) (int) $target,
				'reward_money' => (string) (int) $money,
				'reward_legacy' => (string) (int) $legacy,
				'reward_badge' => '',
				'icon' => (string) $icon,
				'enabled' => '1',
				'sort_order' => (string) (int) $sort,
			);
		};

		// —— Aktivität (für alle Vereine) ——
		$add('act_login_w3', 'activity', 'weekly', 'all', 'bronze', 'login_days_week', 3, 50000, 5, 'fa-sign-in', 10);
		$add('act_login_w7', 'activity', 'weekly', 'all', 'silver', 'login_days_week', 7, 100000, 10, 'fa-sign-in', 11);
		$add('act_formation_w3', 'activity', 'weekly', 'all', 'bronze', 'formation_saves_week', 3, 35000, 4, 'fa-sitemap', 12);
		$add('act_formation_w7', 'activity', 'weekly', 'all', 'silver', 'formation_saves_week', 7, 75000, 8, 'fa-sitemap', 13);
		$add('act_shoutbox_w5', 'activity', 'weekly', 'all', 'bronze', 'shoutbox_posts_week', 5, 25000, 3, 'fa-comments', 14);
		$add('act_shoutbox_w10', 'activity', 'weekly', 'all', 'silver', 'shoutbox_posts_week', 10, 50000, 6, 'fa-comments', 15);
		$add('act_transfer_w1', 'activity', 'weekly', 'all', 'bronze', 'transfers_week', 1, 75000, 6, 'fa-exchange', 16);
		$add('act_transfer_w3', 'activity', 'weekly', 'all', 'silver', 'transfers_week', 3, 150000, 15, 'fa-exchange', 17);
		$add('act_training_w3', 'activity', 'weekly', 'all', 'bronze', 'training_week', 3, 60000, 6, 'fa-heartbeat', 18);
		$add('act_training_w10', 'activity', 'weekly', 'all', 'silver', 'training_week', 10, 120000, 12, 'fa-heartbeat', 19);
		$add('act_messages_w5', 'activity', 'weekly', 'all', 'bronze', 'messages_week', 5, 30000, 3, 'fa-envelope', 20);
		$add('act_tm_open_w5', 'activity', 'weekly', 'all', 'bronze', 'tm_views_week', 5, 40000, 5, 'fa-shopping-cart', 21);

		$add('act_login_p10', 'activity', 'permanent', 'all', 'bronze', 'login_days', 10, 100000, 10, 'fa-calendar', 30);
		$add('act_login_p30', 'activity', 'permanent', 'all', 'silver', 'login_days', 30, 250000, 25, 'fa-calendar-check-o', 31);
		$add('act_login_p100', 'activity', 'permanent', 'all', 'gold', 'login_days', 100, 1000000, 100, 'fa-calendar', 32);
		$add('act_shoutbox_p50', 'activity', 'permanent', 'all', 'silver', 'shoutbox_posts', 50, 100000, 8, 'fa-comments', 33);
		$add('act_forum_p10', 'activity', 'permanent', 'all', 'bronze', 'forum_posts', 10, 75000, 8, 'fa-pencil', 34);

		// —— Entwicklung (kleine / mittlere Vereine) ——
		$add('dev_points_w4_small', 'development', 'weekly', 'small', 'bronze', 'league_points_week', 4, 100000, 10, 'fa-line-chart', 100);
		$add('dev_points_w7_small', 'development', 'weekly', 'small', 'silver', 'league_points_week', 7, 200000, 18, 'fa-line-chart', 101);
		$add('dev_points_w4_mid', 'development', 'weekly', 'mid', 'bronze', 'league_points_week', 6, 120000, 10, 'fa-line-chart', 102);
		$add('dev_points_w10_mid', 'development', 'weekly', 'mid', 'silver', 'league_points_week', 10, 250000, 20, 'fa-line-chart', 103);
		$add('dev_clean_w1', 'development', 'weekly', 'all', 'bronze', 'clean_sheets_week', 1, 75000, 8, 'fa-shield', 104);
		$add('dev_clean_w3', 'development', 'weekly', 'all', 'silver', 'clean_sheets_week', 3, 150000, 15, 'fa-shield', 105);
		$add('dev_upset_w1', 'development', 'weekly', 'all', 'bronze', 'upset_wins_week', 1, 150000, 12, 'fa-bolt', 106);
		$add('dev_unbeaten_w3', 'development', 'weekly', 'small', 'bronze', 'unbeaten_week', 3, 120000, 12, 'fa-shield', 107);
		$add('dev_unbeaten_w5', 'development', 'weekly', 'mid', 'silver', 'unbeaten_week', 5, 200000, 18, 'fa-shield', 108);
		$add('dev_goals_w5', 'development', 'weekly', 'small', 'bronze', 'goals_week', 5, 80000, 8, 'fa-futbol-o', 109);
		$add('dev_wins_w2_small', 'development', 'weekly', 'small', 'bronze', 'wins_week', 2, 100000, 10, 'fa-trophy', 110);
		$add('dev_wins_w3_mid', 'development', 'weekly', 'mid', 'bronze', 'wins_week', 3, 150000, 12, 'fa-trophy', 111);
		$add('dev_youth_w2', 'development', 'weekly', 'all', 'bronze', 'youth_promotions_week', 1, 80000, 8, 'fa-child', 112);
		$add('dev_sell_profit_w1', 'development', 'weekly', 'all', 'silver', 'profitable_sales_week', 1, 125000, 10, 'fa-money', 113);

		// —— Leistung (starke / Top-Vereine) ——
		$add('perf_wins_w3_strong', 'performance', 'weekly', 'strong', 'silver', 'wins_week', 3, 250000, 20, 'fa-fire', 200);
		$add('perf_wins_w3_top', 'performance', 'weekly', 'top', 'silver', 'wins_week', 3, 300000, 22, 'fa-fire', 201);
		$add('perf_goals_w8', 'performance', 'weekly', 'strong', 'silver', 'goals_week', 8, 200000, 18, 'fa-futbol-o', 202);
		$add('perf_goals_w12_top', 'performance', 'weekly', 'top', 'gold', 'goals_week', 12, 350000, 28, 'fa-futbol-o', 203);
		$add('perf_unbeaten_w5_strong', 'performance', 'weekly', 'strong', 'silver', 'unbeaten_week', 5, 300000, 25, 'fa-shield', 204);
		$add('perf_unbeaten_w10_top', 'performance', 'weekly', 'top', 'gold', 'unbeaten_week', 10, 500000, 40, 'fa-shield', 205);

		$add('win_streak_3', 'performance', 'permanent', 'all', 'bronze', 'win_streak', 3, 150000, 10, 'fa-fire', 210);
		$add('win_streak_5', 'performance', 'permanent', 'all', 'silver', 'win_streak', 5, 300000, 25, 'fa-fire', 211);
		$add('win_streak_7', 'performance', 'permanent', 'top', 'gold', 'win_streak', 7, 750000, 50, 'fa-fire', 212);
		$add('win_streak_10', 'performance', 'permanent', 'top', 'gold', 'win_streak', 10, 1500000, 100, 'fa-star', 213);

		// —— Wöchentlich (sport, alle Stufen – Legacy-Kompatibilität) ——
		$add('week_wins_2', 'weekly', 'weekly', 'all', 'bronze', 'wins_week', 2, 100000, 8, 'fa-futbol-o', 300);
		$add('week_goals_8', 'weekly', 'weekly', 'all', 'silver', 'goals_week', 8, 120000, 10, 'fa-futbol-o', 301);
		$add('week_clean_2', 'weekly', 'weekly', 'all', 'bronze', 'clean_sheets_week', 2, 80000, 6, 'fa-shield', 302);
		$add('week_unbeaten_5', 'weekly', 'weekly', 'mid', 'silver', 'unbeaten_week', 5, 200000, 15, 'fa-shield', 303);

		// —— Saison ——
		$add('season_champion', 'season', 'season', 'top', 'gold', 'season_champion', 1, 2000000, 100, 'fa-trophy', 400);
		$add('season_champion_mid', 'season', 'season', 'mid', 'gold', 'season_champion', 1, 1000000, 75, 'fa-trophy', 401);
		$add('season_promoted', 'season', 'season', 'all', 'silver', 'season_promoted', 1, 500000, 40, 'fa-level-up', 402);
		$add('season_survival', 'season', 'season', 'small', 'bronze', 'season_survival', 1, 250000, 15, 'fa-life-ring', 403);
		$add('season_survival_mid', 'season', 'season', 'mid', 'bronze', 'season_survival', 1, 350000, 20, 'fa-life-ring', 404);
		$add('season_cup_win', 'season', 'season', 'all', 'gold', 'season_cup_win', 1, 1500000, 75, 'fa-glass', 405);
		$add('season_table_goal', 'season', 'season', 'all', 'silver', 'season_table_goal', 1, 400000, 25, 'fa-bullseye', 406);
		$add('season_intl_win', 'season', 'season', 'top', 'gold', 'season_intl_win', 1, 2500000, 120, 'fa-globe', 407);

		// —— Dauerhaft / Transfer / Jugend ——
		$add('transfer_sales_50m', 'permanent', 'permanent', 'all', 'gold', 'transfer_sales_total', 50000000, 1000000, 75, 'fa-exchange', 500);
		$add('youth_promote_10', 'permanent', 'permanent', 'all', 'silver', 'youth_promotions', 10, 400000, 30, 'fa-child', 501);
		$add('monthly_login_30', 'permanent', 'permanent', 'all', 'silver', 'monthly_login_bonus', 1, 0, 25, 'fa-calendar-plus-o', 502);

		// —— Events (rotierend / besonders) ——
		$add('event_derby_win', 'event', 'weekly', 'all', 'gold', 'derby_wins_week', 1, 300000, 25, 'fa-users', 600);
		$add('event_form_change_w2', 'event', 'weekly', 'all', 'bronze', 'formation_saves_week', 2, 30000, 4, 'fa-random', 601);
		$add('event_train_week', 'event', 'weekly', 'all', 'silver', 'training_week', 5, 50000, 6, 'fa-heartbeat', 602);

		// —— Aktivität (Ergänzungen) ——
		$add('act_login_w5', 'activity', 'weekly', 'all', 'bronze', 'login_days_week', 5, 75000, 7, 'fa-sign-in', 22);
		$add('act_formation_w5', 'activity', 'weekly', 'all', 'bronze', 'formation_saves_week', 5, 50000, 5, 'fa-sitemap', 23);
		$add('act_shoutbox_w3', 'activity', 'weekly', 'all', 'bronze', 'shoutbox_posts_week', 3, 20000, 2, 'fa-comments', 24);
		$add('act_transfer_offer_w3', 'activity', 'weekly', 'all', 'bronze', 'transfer_offers_week', 3, 60000, 6, 'fa-handshake-o', 25);
		$add('act_messages_w10', 'activity', 'weekly', 'all', 'silver', 'messages_week', 10, 50000, 6, 'fa-envelope', 26);
		$add('act_messages_w3', 'activity', 'weekly', 'all', 'bronze', 'messages_week', 3, 25000, 3, 'fa-envelope', 27);
		$add('act_training_w5', 'activity', 'weekly', 'all', 'bronze', 'training_week', 5, 80000, 7, 'fa-heartbeat', 28);
		$add('act_tm_open_w3', 'activity', 'weekly', 'all', 'bronze', 'tm_views_week', 3, 30000, 4, 'fa-shopping-cart', 29);
		$add('act_activity_cat_w5', 'activity', 'weekly', 'all', 'silver', 'activity_categories_week', 5, 60000, 8, 'fa-th', 35);
		$add('act_forum_w3', 'activity', 'weekly', 'all', 'bronze', 'forum_posts_week', 3, 50000, 5, 'fa-pencil', 36);
		$add('act_friendly_w3', 'activity', 'weekly', 'all', 'silver', 'friendlies_week', 3, 100000, 10, 'fa-users', 37);
		$add('act_news_w1', 'activity', 'weekly', 'all', 'bronze', 'club_news_week', 1, 40000, 4, 'fa-newspaper-o', 38);
		$add('act_shoutbox_p10', 'activity', 'permanent', 'all', 'bronze', 'shoutbox_posts', 10, 50000, 5, 'fa-comments', 39);
		$add('act_shoutbox_p25', 'activity', 'permanent', 'all', 'silver', 'shoutbox_posts', 25, 80000, 8, 'fa-comments', 40);
		$add('act_forum_p25', 'activity', 'permanent', 'all', 'silver', 'forum_posts', 25, 100000, 10, 'fa-pencil', 41);

		// —— Entwicklung (Ergänzungen) ——
		$add('dev_points_w5', 'development', 'weekly', 'all', 'bronze', 'league_points_week', 5, 90000, 8, 'fa-line-chart', 115);
		$add('dev_points_w10_small', 'development', 'weekly', 'small', 'silver', 'league_points_week', 10, 200000, 18, 'fa-line-chart', 116);
		$add('dev_points_w12_mid', 'development', 'weekly', 'mid', 'silver', 'league_points_week', 12, 280000, 22, 'fa-line-chart', 117);
		$add('dev_clean_w2', 'development', 'weekly', 'all', 'bronze', 'clean_sheets_week', 2, 100000, 10, 'fa-shield', 118);
		$add('dev_upset_w2', 'development', 'weekly', 'all', 'silver', 'upset_wins_week', 2, 200000, 15, 'fa-bolt', 119);
		$add('dev_unbeaten_w7_small', 'development', 'weekly', 'small', 'silver', 'unbeaten_week', 7, 220000, 20, 'fa-shield', 120);
		$add('dev_goals_w3_match', 'development', 'weekly', 'all', 'bronze', 'goals_single_match_week', 3, 80000, 8, 'fa-futbol-o', 121);
		$add('dev_goals_w8_mid', 'development', 'weekly', 'mid', 'silver', 'goals_week', 8, 180000, 16, 'fa-futbol-o', 122);
		$add('dev_wins_w1', 'development', 'weekly', 'all', 'bronze', 'wins_week', 1, 75000, 7, 'fa-trophy', 123);
		$add('dev_home_win_w1', 'development', 'weekly', 'all', 'bronze', 'home_wins_week', 1, 75000, 7, 'fa-home', 124);
		$add('dev_away_win_w1', 'development', 'weekly', 'all', 'bronze', 'away_wins_week', 1, 100000, 9, 'fa-plane', 125);
		// —— Leistung (Ergänzungen) ——
		$add('perf_wins_w5_strong', 'performance', 'weekly', 'strong', 'silver', 'wins_week', 5, 350000, 28, 'fa-fire', 214);
		$add('perf_wins_w7_top', 'performance', 'weekly', 'top', 'gold', 'wins_week', 7, 750000, 50, 'fa-fire', 215);
		$add('perf_goals_w10_strong', 'performance', 'weekly', 'strong', 'silver', 'goals_week', 10, 280000, 22, 'fa-futbol-o', 216);
		$add('perf_goals_w15_top', 'performance', 'weekly', 'top', 'gold', 'goals_week', 15, 750000, 45, 'fa-futbol-o', 217);
		$add('perf_unbeaten_w7_strong', 'performance', 'weekly', 'strong', 'silver', 'unbeaten_week', 7, 400000, 30, 'fa-shield', 218);
		$add('perf_clean_w3_strong', 'performance', 'weekly', 'strong', 'silver', 'clean_sheets_week', 3, 250000, 20, 'fa-shield', 219);
		$add('perf_clean_w5_top', 'performance', 'weekly', 'top', 'gold', 'clean_sheets_week', 5, 500000, 35, 'fa-shield', 220);
		$add('perf_points_w12_top', 'performance', 'weekly', 'top', 'gold', 'league_points_week', 12, 600000, 40, 'fa-line-chart', 221);

		// —— Woche (sportlich, ergänzt) ——
		$add('week_wins_3', 'weekly', 'weekly', 'all', 'silver', 'wins_week', 3, 150000, 12, 'fa-futbol-o', 304);
		$add('week_goals_5', 'weekly', 'weekly', 'all', 'bronze', 'goals_week', 5, 90000, 8, 'fa-futbol-o', 305);
		$add('week_points_7', 'weekly', 'weekly', 'all', 'silver', 'league_points_week', 7, 180000, 15, 'fa-line-chart', 306);

		// —— Transfer / Jugend (ergänzt) ——
		$add('transfer_sales_10m', 'permanent', 'permanent', 'all', 'silver', 'transfer_sales_total', 10000000, 400000, 40, 'fa-exchange', 503);
		$add('transfer_sales_5m', 'permanent', 'permanent', 'all', 'bronze', 'transfer_sales_total', 5000000, 250000, 25, 'fa-exchange', 504);
		$add('youth_promote_3', 'permanent', 'permanent', 'all', 'bronze', 'youth_promotions', 3, 150000, 15, 'fa-child', 505);
		$add('youth_promote_5', 'permanent', 'permanent', 'all', 'silver', 'youth_promotions', 5, 250000, 22, 'fa-child', 506);

		return $rows;
	}
}
