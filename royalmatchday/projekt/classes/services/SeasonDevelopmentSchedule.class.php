<?php

final class SeasonDevelopmentSchedule {
    public const MODES=['automatic'=>'Vollautomatisch','approval'=>'Automatisch nach Freigabe','manual'=>'Manuelle Sonderausführung'];
    public const STAGES=['waiting'=>'Wartet auf Saisonperiode','preview'=>'Vorschau','planned'=>'Geplant',
        'draining'=>'Laufende Vorgänge abschließen','sealing'=>'Vorschau festschreiben','applying'=>'Spielerprofile aktualisieren',
        'checking'=>'Abschlussprüfung','economy'=>'Marktwerte aktualisieren','restoring'=>'Wiederherstellung','failed'=>'Unterbrochen',
        'notify'=>'Kaderberichte','done'=>'Abgeschlossen'];

    private static function q(DbConnection $db,string $sql,array $args=[]): array {
        return RmdSpotlightService::query($db,$sql,$args);
    }

    public static function get(DbConnection $db,int $cycle,string $phase): array {
        return self::q($db,'SELECT * FROM rmd_evolution_schedule WHERE cycle_id=? AND phase=?',[$cycle,$phase])[0]??[];
    }

    public static function register(DbConnection $db,int $cycle,string $phase,int $deadline=0): void {
        self::q($db,'INSERT INTO rmd_evolution_schedule(cycle_id,phase,deadline_at,updated_at)
            VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE deadline_at=IF(stage IN (\'waiting\',\'preview\',\'planned\'),VALUES(deadline_at),deadline_at)',
            [$cycle,$phase,$deadline,time()]);
    }

    public static function stage(DbConnection $db,array $key,string $stage,array $blockers=[]): void {
        self::q($db,'UPDATE rmd_evolution_schedule SET stage=?,blockers=?,updated_at=? WHERE cycle_id=? AND phase=?',
            [$stage,json_encode($blockers,JSON_THROW_ON_ERROR),time(),...$key]);
    }

    public static function calendar(DbConnection $db,int $cycle): array {
        $world=self::q($db,'SELECT start_date,planned_end_date,completed_at FROM season_cycle WHERE id=?',[$cycle])[0]??[];
        $senior=self::q($db,"SELECT MAX(IF(M.spieltag<=F.half,M.datum,NULL)) first_end,
            MIN(IF(M.spieltag>F.half,M.datum,NULL)) second_start,MAX(M.datum) last_match,
            SUM(M.spieltag<=F.half AND COALESCE(M.berechnet,'0')<>'1') pending
            FROM spiel M JOIN saison S ON S.id=M.saison_id JOIN liga L ON L.id=S.liga_id
            JOIN (SELECT M.saison_id,FLOOR(MAX(M.spieltag)/2) half FROM spiel M
                JOIN saison S ON S.id=M.saison_id WHERE S.season_cycle_id=? AND M.spieltyp='Ligaspiel' GROUP BY M.saison_id) F
                ON F.saison_id=M.saison_id WHERE S.season_cycle_id=? AND M.spieltyp='Ligaspiel'
                AND COALESCE(L.visibility_mode,'active')='active' AND F.half>=1",[$cycle,$cycle])[0];
        $youth=self::q($db,"SELECT MAX(IF(M.youth_spieltag<=F.half,M.matchdate,NULL)) first_end,
            MIN(IF(M.youth_spieltag>F.half,M.matchdate,NULL)) second_start,MAX(M.matchdate) last_match,
            SUM(M.youth_spieltag<=F.half AND COALESCE(M.simulated,'0')<>'1') pending
            FROM youthmatch M JOIN saison S ON S.id=M.youth_saison_id
            JOIN (SELECT M.youth_saison_id,M.youth_league_id,FLOOR(MAX(M.youth_spieltag)/2) half
                FROM youthmatch M JOIN saison S ON S.id=M.youth_saison_id WHERE S.season_cycle_id=?
                AND M.youth_league_match=1 GROUP BY M.youth_saison_id,M.youth_league_id) F
                ON F.youth_saison_id=M.youth_saison_id AND F.youth_league_id=M.youth_league_id
            WHERE S.season_cycle_id=? AND M.youth_league_match=1 AND F.half>=1",[$cycle,$cycle])[0];
        $returnDates=array_filter([(int)$senior['second_start'],(int)$youth['second_start']]);
        $return=$returnDates?min($returnDates):0;
        $first=max((int)$senior['first_end'],(int)$youth['first_end']);
        $activeCups=SeasonSchedulerService::activeCupFixtureFilter($db,'M.');
        $cups=self::q($db,"SELECT MAX(M.datum) last_match,MAX(IF(M.datum>=? AND M.datum<?,M.datum,NULL)) first_end
            FROM spiel M JOIN saison S ON S.id=M.saison_id
            WHERE S.season_cycle_id=? AND M.spieltyp='Pokalspiel' $activeCups",[$first,$return,$cycle])[0];
        $internationalYouth=(new CompetitionCenterData($db))->has('youthmatch','international_phase')
            ? self::q($db,"SELECT MAX(M.matchdate) last_match,MAX(IF(M.matchdate>=? AND M.matchdate<?,M.matchdate,NULL)) first_end
                FROM youthmatch M JOIN saison S ON S.id=M.youth_saison_id WHERE S.season_cycle_id=?
                AND M.international_phase IS NOT NULL",[$first,$return,$cycle])[0] : [];
        return ['start'=>(int)($world['start_date']??0),'winter_cutoff'=>$first?max($first,(int)$cups['first_end'],(int)($internationalYouth['first_end']??0)):0,
            'return'=>$return,'first_pending'=>(int)$senior['pending']+(int)$youth['pending'],
            'end'=>max((int)$senior['last_match'],(int)$youth['last_match'],(int)$cups['last_match'],(int)($internationalYouth['last_match']??0)),
            'change'=>(int)($world['completed_at']??0)];
    }

    private static function hasTable(DbConnection $db,string $table): bool {
        return (bool)self::q($db,'SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$table]);
    }

    public static function periodBlockers(DbConnection $db,int $cycle,string $phase,int $cutoff): array {
        $errors=[];
        $end=$phase==='final';
        $offset=$end?'':'AND M.datum<='.(int)$cutoff;
        $activeCups=SeasonSchedulerService::activeCupFixtureFilter($db,'M.');
        if (self::q($db,"SELECT M.id FROM spiel M JOIN saison S ON S.id=M.saison_id JOIN liga L ON L.id=S.liga_id
            WHERE S.season_cycle_id=? AND COALESCE(M.berechnet,'0')<>'1' AND M.spieltyp IN ('Ligaspiel','Pokalspiel')
            AND COALESCE(L.visibility_mode,'active')='active' $offset $activeCups LIMIT 1",[$cycle])) {
            $errors[]='Offene Liga-, Pokal- oder internationale Pflichtspiele';
        }
        $offset=$end?'':'AND M.matchdate<='.(int)$cutoff;
        $youthInternational = class_exists('DatabaseMigrationService') && DatabaseMigrationService::isMigrationApplied($db,'202612100006');
        $youthMatch = $youthInternational
            ? '(M.youth_league_match=1 OR M.international_phase IS NOT NULL)' : 'M.youth_league_match=1';
        if (self::q($db,"SELECT M.id FROM youthmatch M JOIN saison S ON S.id=M.youth_saison_id
            WHERE S.season_cycle_id=? AND $youthMatch AND COALESCE(M.simulated,'0')<>'1' $offset LIMIT 1",[$cycle])) {
            $errors[]='Offene Jugendpflichtspiele';
        }
        if ($end && $youthInternational && self::q($db,"SELECT Q.season_id
            FROM international_competition_qualification Q JOIN saison S ON S.id=Q.season_id
            WHERE S.season_cycle_id=? AND Q.competition='youth' AND NOT EXISTS (
                SELECT 1 FROM youthmatch M WHERE M.youth_saison_id=Q.season_id AND M.international_phase=5
                AND M.simulated='1' AND M.international_winner>0) LIMIT 1",[$cycle])) {
            $errors[]='Das Finale der UEFA Youth League steht noch aus';
        }
        if ($end && RmdAwardCeremony::enabled($db,$cycle)) {
            if (!self::q($db,"SELECT id FROM rmd_ceremony WHERE cycle_id=? AND scope='global' AND scheduled_at>0",[$cycle])
                || self::q($db,'SELECT A.ceremony_id FROM rmd_ceremony_award A JOIN rmd_ceremony C ON C.id=A.ceremony_id
                    WHERE C.cycle_id=? AND A.released_at=0 LIMIT 1',[$cycle])) {
                $errors[]='Liga-Awards und Golden Night stehen noch aus';
            }
        }
        return $errors;
    }

    public static function conflicts(DbConnection $db,int $at,int $until,string $phase): array {
        $now=(int)getNowAsTimestamp();
        $end=$until+$now-time();
        $errors=[];
        $activeCups=SeasonSchedulerService::activeCupFixtureFilter($db,'M.');
        if (self::q($db,"SELECT M.id FROM spiel M LEFT JOIN liga L ON L.id=M.liga_id
            WHERE M.datum>0 AND M.datum<? AND COALESCE(M.berechnet,'0')<>'1'
            AND COALESCE(L.visibility_mode,'active')='active' $activeCups
            ORDER BY M.datum LIMIT 1",[$end])) $errors[]='Angesetzte oder laufende Spiele';
        if (self::q($db,"SELECT id FROM youthmatch WHERE matchdate>0 AND matchdate<?
            AND COALESCE(simulated,'0')<>'1' ORDER BY matchdate LIMIT 1",[$end])) $errors[]='Angesetzte oder laufende Jugendspiele';
        if (self::hasTable($db,'fmtv_show')
            && self::q($db,"SELECT id FROM fmtv_show WHERE status='live' OR
                (status='scheduled' AND scheduled_at<? AND scheduled_at+expected*spacing+60>?) LIMIT 1",[$until,$at])) $errors[]='fmTV-Übertragung';
        if (self::hasTable($db,'rmd_award_ballot')
            && self::q($db,'SELECT id FROM rmd_award_ballot WHERE released=1
                AND ((starts_at<? AND ends_at>?) OR publish_at BETWEEN ? AND ?) LIMIT 1',[$until,$at,$at,$until])) {
            $errors[]='Community-Abstimmung oder Liga-Award';
        }
        if (self::hasTable($db,'rmd_ceremony')) {
            $day=(new DateTimeImmutable('@'.$at))->setTimezone(new DateTimeZone(date_default_timezone_get()))->setTime(0,0);
            $lower=$phase==='final'?$day->getTimestamp():$at-900;
            $upper=$phase==='final'?max($until,$day->modify('+1 day')->getTimestamp()):$until;
            if (self::q($db,'SELECT id FROM rmd_ceremony WHERE scheduled_at BETWEEN ? AND ? LIMIT 1',[$lower,$upper])) {
                $errors[]='Liga-Gala oder Golden Night';
            }
        }
        return $errors;
    }

    public static function window(DbConnection $db,int $players): int {
        $state=self::q($db,'SELECT interval_seconds FROM core_job_state WHERE job_id=?',[SeasonMaintenanceService::JOB])[0]??[];
        $interval=max(60,(int)($state['interval_seconds']??60));
        return max(1200,((int)ceil($players/100)*4+5)*$interval+300);
    }

    public static function updatePlan(DbConnection $db,array $event): void {
        $key=[(int)$event['cycle_id'],$event['phase']];
        $plan=self::get($db,...$key);
        $now=time();
        $start=(int)$plan['planned_at'];
        $duration=self::window($db,(int)$plan['total']);
        $deadline=(int)$plan['deadline_at'];
        $errors=self::periodBlockers($db,$key[0],$key[1],(int)$event['cutoff']);
        if (!$start || self::conflicts($db,max($now,$start),max($now,$start)+$duration,$key[1])) {
            $start=$now+900;
            $horizon=min($deadline?:PHP_INT_MAX,$now+7*86400);
            for ($step=0;$step<24 && $start+$duration<=$horizon
                && self::conflicts($db,$start,$start+$duration,$key[1]);$step++) $start+=1800;
            if ($start+$duration>$horizon || self::conflicts($db,$start,$start+$duration,$key[1])) {
                self::withdrawNotice($db,$key);
                self::q($db,'UPDATE rmd_evolution_schedule SET planned_at=0 WHERE cycle_id=? AND phase=?',$key);
                self::stage($db,$key,'planned',array_merge($errors,['Kein Wartungsfenster vor der nächsten Saisonabhängigkeit. Termin im Saisonplaner prüfen.']));
                return;
            }
            self::q($db,'UPDATE rmd_evolution_schedule SET planned_at=? WHERE cycle_id=? AND phase=?',[$start,...$key]);
        }
        $errors=array_merge($errors,self::conflicts($db,max($now,$start),max($now,$start)+$duration,$key[1]));
        if ($deadline && max($now,$start)+$duration>$deadline) $errors[]='Das Fenster reicht bis in die nächste Saisonphase.';
        if ((string)getConfig('offline','online')==='offline') $errors[]='Der manuelle Wartungsmodus ist aktiv.';
        $unapproved=$plan['mode']!=='automatic' && !(int)$plan['approved_at'];
        if (!$errors && !$unapproved) self::announce($db,$event,$start,$duration);
        if ($unapproved) $errors[]=$plan['mode']==='manual'?'Sonderausführung wartet auf Start im AdminCenter.':'Wartet auf Adminfreigabe.';
        if ($errors || $start>$now) {
            self::stage($db,$key,'planned',$errors);
            return;
        }
        $count=self::q($db,'SELECT COUNT(*) total,COUNT(forecast) previewed
            FROM rmd_evolution_item WHERE cycle_id=? AND phase=?',$key)[0];
        if ((int)$count['total']!==(int)$count['previewed'] || (int)$count['total']!==(int)$plan['total']
            || !self::hasTable($db,'rmd_evolution_restore')
            || self::q($db,"SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
                AND TABLE_NAME IN ('rmd_evolution_restore','rmd_evolution_item','player_market_value_season_peak',
                    'player_market_value_career_extremes') AND ENGINE<>'InnoDB'")) {
            self::stage($db,$key,'failed',['Vorschau oder transaktionaler Wiederherstellungsspeicher ist unvollständig.']);
            return;
        }
        TrainingCenterService::atomic($db,static function()use($db,$key) {
            SeasonMaintenanceService::close($db,...$key);
            $owner=SeasonMaintenanceService::active($db);
            if ((int)($owner['cycle_id']??0)===$key[0] && ($owner['phase']??null)===$key[1]) self::stage($db,$key,'draining');
        });
    }

    private static function announce(DbConnection $db,array $event,int $start,int $duration): void {
        if (!RmdSpotlightService::ready($db)) return;
        $key=[(int)$event['cycle_id'],$event['phase']];
        if ((int)self::get($db,...$key)['announced_for']===$start) return;
        $target='?page=home#entwicklung-'.$key[0].'-'.$key[1];
        $title='Geplante Wartung · '.PlayerEvolutionCycleService::PHASES[$key[1]];
        $body='Das spielweltweite Entwicklungsupdate beginnt voraussichtlich am '.date('d.m.Y um H:i',$start).' Uhr.';
        TrainingCenterService::atomic($db,static function()use($db,$target,$title,$body,$start,$duration,$key) {
            $row=self::q($db,'SELECT id,countdown_at,state FROM rmd_spotlight WHERE kind=\'update\' AND destination=? AND created_by=0 LIMIT 1',[$target])[0]??null;
            if ($row && ((int)$row['countdown_at']!==$start || $row['state']!=='published')) self::q($db,"UPDATE rmd_spotlight
                SET description=?,countdown_at=?,ends_at=?,updated_at=?,state='published',revision=revision+1 WHERE id=?",
                [$body,$start,$start+$duration,time(),(int)$row['id']]);
            elseif (!$row) self::q($db,"INSERT INTO rmd_spotlight(kind,title,description,icon,destination,image,button_label,theme,
                starts_at,ends_at,priority,pinned,state,audience,audience_value,countdown_at,dismissible,created_by,updated_at)
                VALUES('update',?,?,'gear',?,'','','light',?,?,2,0,'published','all','',?,0,0,?)",
                [$title,$body,$target,time(),$start+$duration,$start,time()]);
            self::q($db,'UPDATE rmd_evolution_schedule SET announced_for=? WHERE cycle_id=? AND phase=?',[$start,...$key]);
        });
    }

    public static function withdrawNotice(DbConnection $db,array $key): void {
        if (RmdSpotlightService::ready($db)) self::q($db,"UPDATE rmd_spotlight SET state='archived',updated_at=?
            WHERE kind='update' AND destination=? AND created_by=0",[time(),'?page=home#entwicklung-'.$key[0].'-'.$key[1]]);
        self::q($db,'UPDATE rmd_evolution_schedule SET announced_for=0 WHERE cycle_id=? AND phase=?',$key);
    }

    public static function command(DbConnection $db,int $cycle,string $phase,int $actor,string $command,array $input): void {
        if (!isset(PlayerEvolutionCycleService::PHASES[$phase]) || !$actor || !self::get($db,$cycle,$phase)) {
            throw new DomainException('Bitte ein vorhandenes Entwicklungsupdate auswählen.');
        }
        PlayerEvolutionCycleService::locked($db,static function()use($db,$cycle,$phase,$actor,$command,$input) {
            $key=[$cycle,$phase];
            $row=self::get($db,...$key);
            $event=PlayerEvolutionCycleService::event($db,...$key);
            $owner=SeasonMaintenanceService::active($db);
            $owns=(int)($owner['cycle_id']??0)===$cycle && ($owner['phase']??null)===$phase;
            if ($owns && $command==='restore' && in_array($row['stage'],['failed','applying','checking','economy'],true)) {
                if (($input['confirm_restore']??null)!=='1') throw new DomainException('Bitte Wiederherstellung bestätigen.');
                TrainingCenterService::atomic($db,static function()use($db,$key) {
                    self::q($db,"UPDATE rmd_evolution_event SET status='restoring' WHERE cycle_id=? AND phase=?",$key);
                    self::stage($db,$key,'restoring');
                });
            } elseif ($command==='resume' && $row['stage']==='failed') {
                self::q($db,'UPDATE rmd_evolution_schedule SET failures=0 WHERE cycle_id=? AND phase=?',$key);
                if (($event['status']??'')==='checking') self::q($db,'UPDATE rmd_evolution_restore SET verified=0 WHERE cycle_id=? AND phase=?',$key);
                self::stage($db,$key,match($event['status']) {
                    'checking'=>'checking','restoring'=>'restoring','sealing'=>'sealing','preview'=>'preview','ready'=>'planned',
                    'economy'=>'economy','notify'=>'notify',default=>'applying',
                });
            } elseif (!$owns && in_array($row['stage'],['waiting','preview','planned'],true) && $command==='plan') {
                $mode=is_string($input['evolution_mode']??null)?$input['evolution_mode']:'';
                $value=is_string($input['planned_at']??null)?$input['planned_at']:'';
                $at=$value!==''?RmdSpotlightService::date($value):0;
                if (!isset(self::MODES[$mode]) || ($value!=='' && (!$at || $at<=time()))) throw new DomainException('Bitte einen gültigen Modus und gegebenenfalls einen künftigen Termin angeben.');
                $duration=self::window($db,(int)$row['total']);
                if ($at && ((int)$row['deadline_at'] && $at+$duration>(int)$row['deadline_at']
                    || self::conflicts($db,$at,$at+$duration,$phase))) throw new DomainException('Das gewählte Wartungsfenster kollidiert mit dem Saisonplan.');
                self::q($db,'UPDATE rmd_evolution_schedule SET mode=?,planned_at=?,approved_at=0,approved_by=0,updated_at=?
                    WHERE cycle_id=? AND phase=?',[$mode,$at,time(),...$key]);
                self::withdrawNotice($db,$key);
            } elseif (!$owns && !$owner && $row['stage']==='planned' && ($event['status']??'')==='ready'
                && in_array($command,['approve','start'],true) && $row['mode']===($command==='start'?'manual':'approval')) {
                self::q($db,'UPDATE rmd_evolution_schedule SET approved_at=?,approved_by=?,updated_at=? WHERE cycle_id=? AND phase=?',
                    [time(),$actor,time(),...$key]);
                if ($command==='start') self::q($db,'UPDATE rmd_evolution_schedule SET planned_at=? WHERE cycle_id=? AND phase=?',[time(),...$key]);
            } else {
                throw new DomainException('Die Aktion ist im aktuellen Verarbeitungsschritt nicht verfügbar.');
            }
        },true);
    }
}
