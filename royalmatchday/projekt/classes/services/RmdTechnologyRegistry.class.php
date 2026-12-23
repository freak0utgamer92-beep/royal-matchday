<?php

final class RmdTechnologyRegistry {
    /** Status describes the integration. A service found on disk is a dependency check, not an acceptance test. */
    public static function entries(): array {
        $items = [
            'matchcore'=>['MatchCore','icon-play','Spielsimulation, Spielereignisse, Statistiken und Spielberichte.',
                'Die bestehende Match-Engine liefert Ergebnisse und Ereignisse an Auswertung und Liveticker.',
                'Teilweise integriert','1.0',['MatchEngineCalibrationService','MatchTacticsAnalyticsService'],['match','livematch'],
                ['datacore','football-iq','performancecore'],['match.completed.v1'],['match-engine','liveticker']],
            'football-iq'=>['Football IQ','icon-screenshot','Formationen, Rollen, taktische Anweisungen und Analysen.',
                'Taktische Auswertungen basieren auf den Vorgaben aus der Taktikzentrale und den Daten des Spiels.',
                'Teilweise integriert','1.0',['TacticsV2Service','MatchTacticalAnalysisV2Service'],['tactics','formation'],
                ['matchcore','datacore'],[],['taktik','spielanalyse']],
            'playerevolution'=>['PlayerEvolution','icon-signal','Langfristige Spielerentwicklung und Potenzial.',
                'Pflichtspiele und reale Alterung liefern Fortschritt. Der Season Scheduler plant zwei spielweltweite, überprüfbare Entwicklungsupdates mit dem Job Runner und dem Wartungsmodus.',
                'In Prüfung','3.0',['GamePlayerDevelopmentService','PlayerDevelopmentPipelineService','PlayerEvolutionCycleService','SeasonDevelopmentSchedule','SeasonMaintenanceService'],['player','youthplayer','scouting-watchlist'],
                ['datacore','matchcore','seasonflow'],['player.developed.v1'],['spielerentwicklung','scouting']],
            'worlddynamics'=>['WorldDynamics','icon-globe','Ligareputation und langfristige Entwicklung der Fußballwelt.',
                'Ligen beginnen mit RMD-Balancingwerten. Abschlüsse speichern saisonbezogene Wertungen aus der Spielwelt.',
                'In Prüfung','1.0',['LeagueReputationService','ClubWorldRankingService'],['public-world','club-world-ranking'],
                ['datacore','seasonflow','economycore','playerevolution','fanpulse'],['season.completed.v1'],['spielwelt','rmd-worlddynamics']],
            'economycore'=>['EconomyCore','icon-briefcase','Vereinsfinanzen, Sponsoring und saisonbezogene Zahlungen.',
                'Bestehende Finanzservices verwalten Buchungen und stellen sie in der Finanzübersicht bereit.',
                'Teilweise integriert','1.0',['BankAccountDataService','FinanceSeasonSettlementService','SponsorCenterService'],['finances','fanshop'],
                ['datacore','seasonflow'],['transfer.completed.v1'],['vereinsfinanzen','sponsoringzentrale','fanshop']],
            'fanpulse'=>['FanPulse','icon-group','Fanentwicklung, Stimmung und Reaktionen.',
                'Bestehende Fanservices werten sportliche und wirtschaftliche Ereignisse aus.',
                'Teilweise integriert','1.0',['FanEcosystemService','TransferHypeService'],['fan-ecosystem'],
                ['datacore','transferlogic','matchcore'],['transfer.completed.v1','season.completed.v1'],['fans']],
            'transferlogic'=>['TransferLogic','icon-exchange','Transfers, Verträge und Transferhistorie.',
                'Bestätigte Transfers laufen über die vorhandene Abwicklung und liefern Ereignisse an weitere Spielbereiche.',
                'Teilweise integriert','1.0',['DirectTransfersDataService','TransferNegotiationService','TransferCompletionService'],['transferoffers','transfer-negotiation'],
                ['datacore','economycore','seasonflow'],['transfer.completed.v1','player.contract_extended.v1'],['transfermarkt','negotiation-center','transfer-signing-day']],
            'datacore'=>['DataCore','icon-hdd','Gemeinsame Stammdaten, Datenqualität und Historie.',
                'Die vorhandene Spielwelt-Datenbank liefert Stammdaten. Historische Ligawertungen sind nach Saison abrufbar.',
                'Teilweise integriert','1.0',['PlayersDataService','TeamsDataService','CoreDomainEventProjectionService'],[],
                [],['season.completed.v1'],['spielerdaten','rmd-data-core']],
            'mediadynamics'=>['MediaDynamics','icon-file','Redaktion, Journalisten und Meldungen zur Spielwelt.',
                'Das Medienzentrum verarbeitet bestätigte Spielweltmeldungen und gekennzeichnete Berichte.',
                'Teilweise integriert','1.0',['MediaCenterDataService','MediaEventService'],['media-center'],
                ['datacore','transferlogic','matchcore'],['transfer.completed.v1'],['medien','fmtv']],
            'clubdna'=>['ClubDNA','icon-book','Vereinsidentität und dauerhaft dokumentierte Vereinsgeschichte.',
                'Vorhandene Vereins-, Museums- und Historienfunktionen bilden die Grundlage einer langfristigen Vereinsidentität.',
                'Teilweise integriert','0.1',['ClubHistoryService','ClubMuseumService'],['club-history'],
                ['datacore','fanpulse'],['manager.changed_club.v1'],['club-culture','vereinsmuseum']],
            'performancecore'=>['PerformanceCore','icon-heart','Kondition, Belastung, Frische und Regeneration.',
                'Die vorhandene Trainingslogik beeinflusst die kurzfristige Leistungsfähigkeit.',
                'Teilweise integriert','1.0',['TrainingPhysicalService','TrainingCenterService'],['training','individual-training'],
                ['datacore','matchcore'],[],['training']],
            'seasonflow'=>['SeasonFlow','icon-calendar','Saisonplanung, Spielplan, Saisonabschluss und Folgesaison.',
                'Der bestehende Saisonablauf löst einmalige Folgeprozesse für abgeschlossene Saisons aus.',
                'Teilweise integriert','1.0',['SeasonSchedulerService','RmdLeagueSeasonClose','RmdSeasonExecution','SeasonDevelopmentSchedule'],['season-center'],
                ['datacore','matchcore'],['season.completed.v1','competition.completed.v1'],['rmd-season-center']],
        ];
        foreach ($items as $key=>$values) {
            $items[$key] = array_combine(['name','icon','summary','description','status','version','services','pages','dependencies','events','roadmap'],$values)
                + ['updated'=>$key==='playerevolution'?'2026-12-10':'2026-12-07','config'=>match($key) {
                    'worlddynamics'=>['Gewichtungen','Startwerte','Saisonobergrenze'],
                    'playerevolution'=>['Entwicklungsgrenzen je Update, Saison und zwölf reale Monate'],
                    default=>[],
                }];
        }
        return $items;
    }

    public static function technologyForPage(?string $page): ?array {
        if (!$page) return null;
        foreach (self::entries() as $key=>$entry) {
            if (in_array($page,$entry['pages'],true)) return ['key'=>$key,'name'=>$entry['name']];
        }
        return null;
    }
}
