<?php

/**
 * Deutsche/englische Missionstexte (Titel + Beschreibung) für den Missionskatalog.
 */
class ManagerMissionCatalogTexts {

	/**
	 * @param string $missionKey
	 * @param string $field title|description
	 * @param string $lang de|en
	 */
	public static function get($missionKey, $field, $lang = 'de') {
		$missionKey = (string) $missionKey;
		$field = ($field === 'description') ? 'desc' : 'title';
		$lang = ($lang === 'en') ? 'en' : 'de';
		$bundle = ($lang === 'en') ? self::textsEn() : self::textsDe();
		if (!isset($bundle[$missionKey][$field])) {
			return '';
		}
		return (string) $bundle[$missionKey][$field];
	}

	/**
	 * @return array<string,array{title:string,desc:string}>
	 */
	private static function textsDe() {
		static $cache = null;
		if ($cache !== null) {
			return $cache;
		}
		$t = function ($title, $desc) {
			return array('title' => $title, 'desc' => $desc);
		};
		$cache = array(
			'act_login_w3' => $t('Täglicher Login', 'Logge dich an 3 verschiedenen Tagen dieser Woche ein.'),
			'act_login_w5' => $t('Aktive Woche', 'Logge dich an 5 verschiedenen Tagen dieser Woche ein.'),
			'act_login_w7' => $t('Stammgast', 'Logge dich an 7 verschiedenen Tagen dieser Woche ein.'),
			'act_formation_w3' => $t('Vereinsmanager', 'Speichere deine Aufstellung 3-mal diese Woche.'),
			'act_formation_w5' => $t('Taktikplaner', 'Speichere deine Aufstellung 5-mal diese Woche.'),
			'act_formation_w7' => $t('Aufstellungs-Profi', 'Speichere deine Aufstellung 7-mal diese Woche.'),
			'act_shoutbox_w3' => $t('Shoutbox-Stimme', 'Schreibe 3 Nachrichten in der Shoutbox diese Woche.'),
			'act_shoutbox_w5' => $t('Aktiver Manager', 'Schreibe 5 Shoutbox-Beiträge diese Woche.'),
			'act_shoutbox_w10' => $t('Community-Star', 'Schreibe 10 Shoutbox-Beiträge diese Woche.'),
			'act_transfer_w1' => $t('Transfermarkt aktiv', 'Schließe 1 Transfer diese Woche ab.'),
			'act_transfer_w3' => $t('Clever verhandelt', 'Schließe 3 Transfers diese Woche ab.'),
			'act_transfer_offer_w3' => $t('Verhandlungsführer', 'Gib 3 Transferangebote diese Woche ab.'),
			'act_training_w3' => $t('Talentförderung', 'Starte 3 Trainings diese Woche.'),
			'act_training_w5' => $t('Trainingslager', 'Starte 5 Trainings diese Woche.'),
			'act_training_w10' => $t('Fitness-Camp', 'Starte 10 Trainings diese Woche.'),
			'act_messages_w3' => $t('Kontaktfreudig', 'Sende 3 Nachrichten diese Woche.'),
			'act_messages_w5' => $t('Kommunikation', 'Sende 5 Nachrichten diese Woche.'),
			'act_messages_w10' => $t('Netzwerker', 'Sende 10 Nachrichten diese Woche.'),
			'act_tm_open_w3' => $t('Transferbörse', 'Sei an 3 Tagen am Transfermarkt aktiv.'),
			'act_tm_open_w5' => $t('Transfer-Jäger', 'Sei an 5 Tagen am Transfermarkt aktiv.'),
			'act_activity_cat_w5' => $t('Vielseitiger Manager', 'Nutze 5 verschiedene Spielbereiche diese Woche.'),
			'act_forum_w3' => $t('Forum aktiv', 'Schreibe 3 Forenbeiträge diese Woche.'),
			'act_friendly_w3' => $t('Freundschaftsspiele', 'Bestreite 3 Freundschaftsspiele diese Woche.'),
			'act_news_w1' => $t('Vereinsnews', 'Erstelle 1 Vereinsnews diese Woche.'),
			'act_login_p10' => $t('10 Tage aktiv', 'An 10 verschiedenen Tagen eingeloggt.'),
			'act_login_p30' => $t('30 Tage aktiv', 'An 30 verschiedenen Tagen eingeloggt.'),
			'act_login_p100' => $t('100 Tage aktiv', 'An 100 verschiedenen Tagen eingeloggt.'),
			'act_shoutbox_p10' => $t('Shoutbox-Einsteiger', '10 Shoutbox-Beiträge insgesamt.'),
			'act_shoutbox_p25' => $t('Shoutbox-Veteran', '25 Shoutbox-Beiträge insgesamt.'),
			'act_shoutbox_p50' => $t('Community-Stimme', '50 Shoutbox-Beiträge insgesamt.'),
			'act_forum_p10' => $t('Forum-Einsteiger', '10 Forenbeiträge insgesamt.'),
			'act_forum_p25' => $t('Community-Manager', '25 Forenbeiträge insgesamt.'),
			'dev_points_w4_small' => $t('Punktesammler', 'Hole 4 Ligapunkte diese Woche (Aufbauverein).'),
			'dev_points_w5' => $t('Punktejagd', 'Hole 5 Ligapunkte diese Woche.'),
			'dev_points_w7_small' => $t('Formstark', 'Hole 7 Ligapunkte diese Woche (Aufbauverein).'),
			'dev_points_w10_small' => $t('Punkteregen', 'Hole 10 Ligapunkte diese Woche (Aufbauverein).'),
			'dev_points_w4_mid' => $t('Mittelfeld-Punkte', 'Hole 6 Ligapunkte diese Woche.'),
			'dev_points_w10_mid' => $t('Starker Rücklauf', 'Hole 10 Ligapunkte diese Woche.'),
			'dev_points_w12_mid' => $t('Punkteflut', 'Hole 12 Ligapunkte diese Woche.'),
			'dev_clean_w1' => $t('Defensivbollwerk', 'Spiele 1-mal zu Null diese Woche.'),
			'dev_clean_w2' => $t('Mauer', 'Spiele 2-mal zu Null diese Woche.'),
			'dev_clean_w3' => $t('Defensivfestung', 'Spiele 3-mal zu Null diese Woche.'),
			'dev_upset_w1' => $t('Überraschungsteam', 'Besiege einen stärkeren Gegner diese Woche.'),
			'dev_upset_w2' => $t('Underdog', 'Besiege 2 stärkere Gegner diese Woche.'),
			'dev_unbeaten_w3' => $t('Serie ohne Niederlage', 'Bleibe 3 Spiele ungeschlagen.'),
			'dev_unbeaten_w5' => $t('Unbesiegbar', 'Bleibe 5 Spiele ungeschlagen.'),
			'dev_unbeaten_w7_small' => $t('Lange Serie', 'Bleibe 7 Spiele ungeschlagen (Aufbauverein).'),
			'dev_goals_w5' => $t('Torgefährlich', 'Erziele 5 Tore diese Woche.'),
			'dev_goals_w3_match' => $t('Torjäger', 'Erziele 3+ Tore in einem Ligaspiel diese Woche.'),
			'dev_goals_w8_mid' => $t('Offensivdrang', 'Erziele 8 Tore diese Woche.'),
			'dev_wins_w1' => $t('Erster Sieg', 'Gewinne 1 Ligaspiel diese Woche.'),
			'dev_wins_w2_small' => $t('Doppelsieg', 'Gewinne 2 Ligaspiele diese Woche.'),
			'dev_wins_w3_mid' => $t('Siegeserie', 'Gewinne 3 Ligaspiele diese Woche.'),
			'dev_home_win_w1' => $t('Heimsieg', 'Gewinne 1 Heimspiel diese Woche.'),
			'dev_away_win_w1' => $t('Auswärtssieg', 'Gewinne 1 Auswärtsspiel diese Woche.'),
			'dev_youth_w2' => $t('Jugendförderung', 'Befördere diese Woche einen Jugendspieler in den Profikader.'),
			'dev_sell_profit_w1' => $t('Wirtschaftsexperte', 'Verkaufe einen Spieler mit Gewinn diese Woche.'),
			'perf_wins_w3_strong' => $t('Formstark', 'Gewinne 3 Ligaspiele diese Woche (Spitzenverein).'),
			'perf_wins_w3_top' => $t('Dominanz', 'Gewinne 3 Ligaspiele diese Woche (Topverein).'),
			'perf_wins_w5_strong' => $t('Siegesserie', 'Gewinne 5 Ligaspiele diese Woche.'),
			'perf_wins_w7_top' => $t('Unaufhaltsam', 'Gewinne 7 Ligaspiele diese Woche (Topverein).'),
			'perf_goals_w8' => $t('Offensivmaschine', 'Erziele 8 Tore diese Woche.'),
			'perf_goals_w10_strong' => $t('Torrausch', 'Erziele 10 Tore diese Woche.'),
			'perf_goals_w12_top' => $t('Torfestival', 'Erziele 12 Tore diese Woche (Topverein).'),
			'perf_goals_w15_top' => $t('Tor-Hurrikan', 'Erziele 15 Tore diese Woche (Topverein).'),
			'perf_unbeaten_w5_strong' => $t('Defensivstark', 'Bleibe 5 Spiele ungeschlagen.'),
			'perf_unbeaten_w7_strong' => $t('Defensivdominanz', 'Bleibe 7 Spiele ungeschlagen.'),
			'perf_unbeaten_w10_top' => $t('Meisterschaftskandidat', 'Bleibe 10 Spiele ungeschlagen.'),
			'perf_clean_w3_strong' => $t('Null zu Null', '3 Spiele ohne Gegentor diese Woche.'),
			'perf_clean_w5_top' => $t('Defensivweltmeister', '5 Spiele ohne Gegentor diese Woche.'),
			'perf_points_w12_top' => $t('Punkteflut', 'Hole 12+ Ligapunkte diese Woche (Topverein).'),
			'win_streak_3' => $t('3 Siege in Folge', 'Gewinne 3 Ligaspiele hintereinander.'),
			'win_streak_5' => $t('5 Siege in Folge', 'Gewinne 5 Ligaspiele hintereinander.'),
			'win_streak_7' => $t('7 Siege in Folge', 'Gewinne 7 Ligaspiele hintereinander.'),
			'win_streak_10' => $t('10 Siege in Folge', 'Gewinne 10 Ligaspiele hintereinander.'),
			'week_wins_2' => $t('2 Ligasiege', 'Diese Woche 2 Ligaspiele gewinnen.'),
			'week_wins_3' => $t('3 Ligasiege', 'Diese Woche 3 Ligaspiele gewinnen.'),
			'week_goals_5' => $t('5 Tore', 'Diese Woche 5 Tore erzielen.'),
			'week_goals_8' => $t('8 Tore', 'Diese Woche 8 Tore erzielen.'),
			'week_clean_2' => $t('2× die Null', 'Diese Woche 2 Spiele ohne Gegentor gewinnen.'),
			'week_unbeaten_5' => $t('5 Spiele ungeschlagen', 'Diese Woche 5 Pflichtspiele ohne Niederlage.'),
			'week_points_7' => $t('7 Punkte', 'Hole 7 Ligapunkte diese Woche.'),
			'season_champion' => $t('Meister', 'Werde Meister mit deinem Hauptverein.'),
			'season_champion_mid' => $t('Meister (Mittelfeld)', 'Meisterschaft mit einem Mittelfeldverein.'),
			'season_promoted' => $t('Aufstieg', 'Steige mit dem Hauptverein auf.'),
			'season_survival' => $t('Klassenerhalt', 'Halte die Liga (Aufbauverein).'),
			'season_survival_mid' => $t('Klassenerhalt', 'Halte die Liga (Mittelfeldverein).'),
			'season_cup_win' => $t('Pokalsieger', 'Gewinne den nationalen Pokal.'),
			'season_table_goal' => $t('Saisonziel', 'Erfülle das Tabellenziel deines Vereins.'),
			'season_intl_win' => $t('Internationaler Titel', 'Gewinne ein internationales Finale.'),
			'transfer_sales_50m' => $t('Transfer-Mogul', 'Verkaufe Spieler im Gesamtwert von 50 Mio. €.'),
			'transfer_sales_10m' => $t('Transfer-Profi', 'Verkaufe Spieler im Gesamtwert von 10 Mio. €.'),
			'transfer_sales_5m' => $t('Transfer-Händler', 'Verkaufe Spieler im Gesamtwert von 5 Mio. €.'),
			'youth_promote_3' => $t('Jugendcoach', 'Befördere 3 Jugendspieler.'),
			'youth_promote_5' => $t('Talententwickler', 'Befördere 5 Jugendspieler.'),
			'youth_promote_10' => $t('Jugendförderer', 'Befördere 10 Jugendspieler.'),
			'monthly_login_30' => $t('Monatsstammgast', '30 Login-Tage im Kalendermonat.'),
			'event_derby_win' => $t('Derby-Sieger', 'Gewinne ein Derby diese Woche.'),
			'event_form_change_w2' => $t('Taktikfuchs', 'Ändere deine Formation 2-mal diese Woche.'),
			'event_train_week' => $t('Trainingswoche', '5 Trainings in einer Woche.'),
			'login_days_10' => $t('10 Tage aktiv', 'An 10 verschiedenen Tagen eingeloggt.'),
			'login_days_30' => $t('30 Tage aktiv', 'An 30 verschiedenen Tagen eingeloggt.'),
			'login_days_100' => $t('100 Tage aktiv', 'An 100 verschiedenen Tagen eingeloggt.'),
			'shoutbox_50' => $t('Community-Stimme', '50 Shoutbox-Beiträge insgesamt.'),
		);
		return $cache;
	}

	/**
	 * @return array<string,array{title:string,desc:string}>
	 */
	private static function textsEn() {
		static $cache = null;
		if ($cache !== null) {
			return $cache;
		}
		$de = self::textsDe();
		$cache = array();
		foreach ($de as $key => $pair) {
			$cache[$key] = array(
				'title' => $pair['title'],
				'desc' => $pair['desc'],
			);
		}
		// Kurze EN-Overrides für häufige Begriffe
		$en = array(
			'act_login_w3' => array('title' => 'Daily login', 'desc' => 'Log in on 3 different days this week.'),
			'dev_points_w4_small' => array('title' => 'Point collector', 'desc' => 'Earn 4 league points this week (developing club).'),
			'perf_unbeaten_w10_top' => array('title' => 'Title contender', 'desc' => 'Stay unbeaten for 10 league matches this week.'),
			'season_champion' => array('title' => 'Champion', 'desc' => 'Win the league with your main club.'),
		);
		foreach ($en as $key => $pair) {
			$cache[$key] = $pair;
		}
		return $cache;
	}
}
