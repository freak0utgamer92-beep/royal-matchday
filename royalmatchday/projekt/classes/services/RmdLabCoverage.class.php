<?php

final class RmdLabCoverage {
    private array $seen = [];
    public ?Closure $sceneObserver = null;
    public array $counts = ['categories'=>[],'texts'=>[],'output'=>[],'physical'=>[],'families'=>[]];

    public function __construct(private bool $recordTexts=true,private bool $diagnose=true,private bool $enabled=true,
        private bool $rotateVariants=false) {}

    public function leastTriedVariants(array $candidates): array {
        if (!$this->rotateVariants || !$this->enabled) return $candidates;
        $shortlist=[];
        $best=null;
        foreach ($candidates as $candidate) {
            $counts=$this->counts['texts'][$candidate['message_id']]??[];
            $category=$candidate['category'];
            $order=[!empty($candidate['text_contract']['valid'])?0:1,
                (int)($counts['rendered']??0),(int)($counts['selected']??0),
                (int)($this->counts['category_rendered'][$category]??0)];
            if ($best===null || $order<$best) {
                $best=$order;
                $shortlist=[];
            }
            if ($order===$best) $shortlist[]=$candidate;
        }
        return $shortlist;
    }

    public function enabled(): bool {
        return $this->enabled;
    }

    public function physical(string $type,string $outcome=''): void {
        if (!$this->enabled) return;
        $this->counts['physical'][$type] = ($this->counts['physical'][$type]??0)+1;
        if ($this->diagnose) {
            $this->counts['event_outcomes'][$type][$outcome] = ($this->counts['event_outcomes'][$type][$outcome]??0)+1;
        }
    }

    public function category(string $key): void {
        if (!$this->enabled) return;
        $category = &$this->counts['categories'][$key];
        $category['attempts'] = ($category['attempts']??0)+1;
        if (!isset($this->seen[$key])) {
            $category['matches'] = ($category['matches']??0)+1;
            $this->seen[$key] = true;
        }
    }

    public function allowed(string $key): void {
        if (!$this->enabled) return;
        $this->counts['categories'][$key]['allowed'] = ($this->counts['categories'][$key]['allowed']??0)+1;
    }

    public function families(array $families,array $scene): void {
        if (!$this->enabled) return;
        foreach (array_unique($families) as $family) {
            $entry = &$this->counts['families'][$family];
            $entry['matches_context'] = ($entry['matches_context']??0)+1;
            $entry['example'] ??= ['event'=>$scene['event_type'],'minute'=>$scene['minute'],'outcome'=>$scene['event_subtype']];
            unset($entry);
        }
    }

    public function tacticalCandidates(array $candidates): void {
        if (!$this->enabled || !$this->diagnose) return;
        foreach ($candidates as $candidate) {
            $family=$candidate['category'];
            $this->counts['tactical_candidates'][$family]=($this->counts['tactical_candidates'][$family]??0)+1;
        }
    }

    public function nextMatch(): void {
        $this->seen = [];
    }

    public function text(int $id,string $key): void {
        if (!$this->enabled || !$this->recordTexts || (!$this->diagnose && !in_array($key,['offered','eligible','selected','rendered'],true))) return;
        $text = &$this->counts['texts'][$id];
        $text[$key] = ($text[$key]??0)+1;
    }

    public function reject(array $rows,string $reason): void {
        if (!$this->diagnose || !$this->recordTexts) return;
        foreach ($rows as $row) $this->text((int)$row['id'],$reason);
    }

    public function output(array $result): void {
        if (!$this->enabled) return;
        $reason = $result['reason'] ?? $result['commentary_source'] ?? 'unclassified';
        $this->counts['output'][$reason] = ($this->counts['output'][$reason]??0)+1;
        $scene = $result['scene_context'] ?? null;
        if ($this->diagnose && $scene) {
            // Decisions may be revisited when the current possession ends.
            $beforeSelection = empty($result['visible']) && !isset($result['selection_diagnostics'])
                && $reason !== 'unproven_final_claim';
            foreach (TickerV2TextFamily::sceneFamilies($scene) as $family) {
                $audit = &$this->counts['scene_audit'][$family];
                $source = $scene['event_type'].' · '.$scene['event_subtype'];
                $audit['sources'][$source] = ($audit['sources'][$source]??0)+1;
                if (TickerV2ContentBinding::allows($scene,$family)) {
                    $audit['bound'] = ($audit['bound']??0)+1;
                    if ($beforeSelection) {
                        $audit['gates'][$reason] = ($audit['gates'][$reason]??0)+1;
                    }
                }
                unset($audit);
            }
        }
        if (!empty($result['visible']) && (!empty($result['library_text_used']) || ($result['commentary_source']??'')==='database')) {
            $rendered = trim((string)$result['text']);
            if ($rendered!=='' && !self::placeholders($rendered) && !empty($result['category'])) {
                $key=$result['category'];
                $this->counts['category_rendered'][$key]=($this->counts['category_rendered'][$key]??0)+1;
            }
            $this->text((int)$result['message_id'],$rendered===''?'empty_render':(self::placeholders($rendered)?'unexpanded_placeholder':'rendered'));
        }
    }

    private static function relatedEvents(string $name): array {
        // Related events only describe the general action, not the subtype.
        return match (explode('_',$name,2)[0]) {
            'Abseits'=>['offside'],
            'Abstoss','Abstoß'=>['goal_kick'],
            'Einwurf'=>['throw_in'],
            'Dribbling','Zweikampf','Duell'=>['dribble_completed','duel_ball_won','one_vs_one'],
            'Sprintduell'=>['sprint_duel'],
            'Behandlung','Behandlungspause','Verletzung'=>['injury','treatment'],
            'Torwart','Parade','Sweeper','Keeper'=>['goalkeeper_sweep','goalkeeper_control','goalkeeper_parry','shot'],
            'Flanke','Flankenblock'=>['pass_completed','pass_intercepted','goalkeeper_control','goalkeeper_sweep'],
            'Torschuss','Schussblock','Abfaelschung'=>['shot'],
            'Tor'=>['goal','penalty','free_kick','indirect_free_kick'],
            'Freistoss'=>['free_kick','indirect_free_kick'],
            'Ecke'=>['corner'],
            'Elfmeter'=>['penalty'],
            'VAR'=>['var_review'],
            'Foul'=>['foul'],
            'Karte'=>match (explode('_',$name,3)[1]??'') {
                'gelb'=>str_starts_with($name,'Karte_gelb_rot')?['second_yellow_card']:['yellow_card'],
                'rot'=>['red_card'],
                default=>['yellow_card','second_yellow_card','red_card'],
            },
            'Auswechslung'=>['substitution','substitution_preparation'],
            'Taktikaenderung'=>['tactical_change'],
            'Taktik','Formation'=>['tactical_observation'],
            'Spielphase'=>['match_phase'],
            'Pass','Spielaufbau','Ballbesitz'=>['pass_completed','long_pass_completed','pass_intercepted','ball_carry','possession','build_up'],
            'Pressing','Defensive'=>['pressing','defensive_action','tactical_observation'],
            'ZweiterBall'=>['second_ball','sprint_duel','goalkeeper_parry'],
            'Angriff','Konter','Attacking','Between','Decoy','Overlap','Underlap','Pre','Third','Run','Line','Seitenwechsel'
                =>['pass_completed','long_pass_completed','ball_carry','pass_intercepted','shot','goal'],
            'Box','Recovery','Runner','Isolation'=>['pass_completed','ball_carry','defensive_action','sprint_duel'],
            'Cutback'=>['pass_completed','pass_intercepted','defensive_action','pass_out'],
            'Elfmeterschiessen'=>['penalty','match_boundary'],
            'Nachspielzeit'=>['match_boundary'],
            'Gegenpressing','Pressingfalle','pressing'=>['pass_intercepted','duel_ball_won','pressing'],
            'Wetter'=>['weather'],
            default=>match ($name) {
                'Schlusspfiff nach Entscheidungstor','Spätes Entscheidungstor'=>['goal','match_boundary'],
                'Vorteil_weitergespielt'=>['foul'],
                'Gegentor bei Torwartstandard vorne'=>['goal','corner','free_kick'],
                'Rot_nach_Tätlichkeit_extrem'=>['red_card'],
                default=>[],
            },
        };
    }

    private static function categoryAudit(array $category,array $counts,bool $diagnose,?string $scenario): array {
        $audit = $counts['scene_audit'][$category['name']] ?? [];
        $sources = $audit['sources'] ?? [];
        $gates = $audit['gates'] ?? [];
        arsort($sources);
        arsort($gates);
        $tacticalCandidates=(int)($counts['tactical_candidates'][$category['name']]??0);
        if ($tacticalCandidates>0) $gates['Taktisch belegte Kandidaten vor Auswahl']=$tacticalCandidates;
        $related = [];
        foreach (self::relatedEvents($category['name']) as $type) {
            $related[$type] = (int)($counts['physical'][$type]??0);
        }
        $measured = $diagnose && isset($counts['event_outcomes']);
        $needsKnockout=str_starts_with($category['name'],'Elfmeterschiessen_')
            || str_starts_with($category['name'],'Nachspielzeit_Verlaengerung_');
        $status = match (true) {
            empty($category['active'])=>'Ohne aktive Texte',
            $category['used']>0=>'Text ausgegeben',
            $category['allowed']>0=>'Familie passend, Textauswahl prüfen',
            $category['attempts']>0 && $category['allowed']!==null=>'Familienbindung abgelehnt',
            $category['attempts']>0=>'Angeboten',
            !$measured=>'Auswahlweg in diesem Lauf nicht gemessen',
            $needsKnockout && $scenario!==null && !in_array($scenario,['knockout','coverage_mix'],true)
                =>'Szenario hat keine Verlängerung und kein Elfmeterschießen',
            !empty($audit['gates'])=>'Passende Szene vor Textauswahl zurückgehalten',
            $tacticalCandidates>0=>'Taktisch belegt, für Meldung nicht ausgewählt',
            !empty($audit['bound'])=>'Passender Kontext ohne Textangebot',
            !empty($sources)=>'Erkannte Szenen passen nicht zur Familienbindung',
            array_sum($related)>0=>'Verwandte Ereignisse vorhanden, kein Familienkontext',
            $related!==[]=>'Im Lauf kein verwandtes Ereignis erfasst',
            default=>'Kein Familienkontext, Ereignisquelle ungeklärt',
        };
        return ['status'=>$status,'related'=>$related,'sources'=>$sources,'gates'=>$gates,'measured'=>$measured];
    }

    private static function key(string $text): string {
        return preg_replace('/[^\pL\pN]/u','',mb_strtolower($text)) ?? '';
    }

    private static function placeholders(string $text): array {
        preg_match_all('/\{([a-z][a-z0-9_]*)\}/iu',$text,$markers);
        return array_values(array_unique($markers[1]));
    }

    /** Separate from live coverage. Exercises token expansion, never increments a match counter. */
    public static function checkInventory(array $inventory): array {
        require_once __DIR__.'/RmdTickerFixtures.class.php';
        $bindings=RmdTickerFixtures::bindings($inventory['categories']);
        $summary=[];
        foreach ($inventory['categories'] as $name=>$_) {
            $summary[$name]=['name'=>$name,'binding'=>$bindings[$name]??'','total'=>0,'active'=>0,'expanded'=>0,'extended'=>0,'errors'=>[]];
        }
        $scene=['event_type'=>'fixture','minute'=>71,'acting_team_name'=>'Labor Heim','opponent_team_name'=>'Labor Gast',
            'acting_team_id'=>1,'opponent_team_id'=>2,'roles'=>[],'flags'=>['weather_temperature'=>16,'weather_wind'=>12]];
        $total=$expanded=$active=$extended=0;
        foreach ($inventory['texts'] as $id=>$row) {
            $key=$row['aktion'];
            $item=&$summary[$key];
            $total++; $item['total']++;
            if (!empty($row['active'])) { $active++; $item['active']++; }
            $slots=TickerV2ContentBinding::namesForEvent(['roles'=>[],'flags'=>[]],$key,true);
            $names=[];
            foreach ($slots as $i=>$role) $names[$i]='Testspieler '.($i+1).' ('.$role.')';
            $values=['{score}'=>'2:1','{scoreline}'=>'2:1','{club}'=>'Labor Heim'];
            $typed=match($key) {
                'Formation_Geaendert'=>['4-4-2','4-3-3'],
                'Formation_Position_Geaendert'=>['Winter','RM','RA'],
                'Formation_Mehrere_Positionen_Geaendert'=>['Winter','Brandt','RM','RA','LM','LA'],
                'Auswechslung_Vorbereitung','Auswechslung_Vorbereitung_Taktisch'=>['Winter','RM'],
                'Auswechslung_Vorbereitung_Verletzung'=>['Winter','Brandt','RM'],
                'Auswechslung_Vorbereitung_Doppelwechsel'=>['Winter','Brandt'],
                'Auswechslung_Vorbereitung_Dreifachwechsel'=>['Winter','Brandt','Klein'],
                default=>str_starts_with($key,'Nachspielzeit_')?['4']:null,
            };
            if ($typed!==null) $names=$typed;
            $text=(string)$row['nachricht'];
            if (preg_match_all('/\{sp([1-9][0-9]*)\}/u',$text,$matches)) {
                $max=max(array_map('intval',$matches[1]));
                if ($max>count($names) && $max<=9 && $typed===null) {
                    $extended++; $item['extended']++;
                    // Missing participants are a failed test, even with synthetic fixtures.
                }
            }
            $output=TickerV2Pipeline::expand($text,$names,$scene,$values);
            if (trim(strip_tags($output))!=='' && !str_contains($output,'}')) {
                $expanded++; $item['expanded']++;
            } else $item['errors'][]=(int)$id;
            unset($item);
        }
        return ['bound'=>count(array_intersect_key($bindings,$summary)),'total'=>$total,'expanded'=>$expanded,'active'=>$active,'extended'=>$extended,
            'populated'=>count(array_filter($summary,static fn($item)=>$item['active']>0)),
            'categories'=>array_values($summary)];
    }

    public static function inventory(DbConnection $db): array {
        $registered = array_merge(MatchTickerVariantService::getAllActionCodesForAdmin(),TacticalObservationService::allCategories());
        $categories = [];
        foreach ($registered as $key) $categories[$key] = true;
        $extra = LivetickerTextContextService::schemaAvailable($db) ? ',context_hard,context_soft,selection_weight' : '';
        $rows = $db->querySelect('id,aktion,nachricht,active,competition_type,competition_phase'.$extra,'spiel_text','1=1 ORDER BY id');
        $texts = [];
        while ($row = $rows->fetch_array(MYSQLI_ASSOC)) {
            $categories[$row['aktion']] ??= false;
            $row['nachricht']=R31LibrarySceneContract::roleTemplate($row['aktion'],(string)$row['nachricht']);
            $texts[(int)$row['id']] = $row;
        }
        $rows->free();
        ksort($categories,SORT_NATURAL|SORT_FLAG_CASE);
        return ['categories'=>$categories,'texts'=>$texts];
    }

    public static function report(array $inventory,array $counts,int $games,bool $diagnose,?string $scenario=null): array {
        $categories = [];
        foreach ($inventory['categories'] as $name=>$registered) {
            $categories[$name] = ['name'=>$name,'registered'=>$registered,'active'=>0,'texts'=>0,'used'=>0,'issues'=>0,'entries'=>[]];
        }
        foreach ($counts['categories'] as $name=>$data) {
            $categories[$name] ??= ['name'=>$name,'registered'=>false,'active'=>0,'texts'=>0,'used'=>0,'issues'=>0,'entries'=>[]];
            $categories[$name] += $data;
        }
        foreach ($counts['families']??[] as $name=>$data) {
            $categories[$name] ??= ['name'=>$name,'registered'=>false,'active'=>0,'texts'=>0,'used'=>0,'issues'=>0,'entries'=>[]];
            $categories[$name] += $data;
        }
        $canonical = [];
        foreach ($categories as $name=>$category) {
            if ($category['registered'] || !empty($category['matches_context'])) $canonical[self::key($name)][] = $name;
        }
        $duplicates = $similar = $reasons = [];
        $unoffered=[];
        foreach ($categories as $name=>$item) {
            if (!empty($item['attempts']) || !$diagnose) continue;
            $audit=self::categoryAudit(array_replace($item,['active'=>1,'attempts'=>0,'allowed'=>0]),$counts,true,$scenario);
            if ($audit['measured']) $unoffered[$name]=$audit['status'];
        }
        $used = $issues = $eligibleTexts = 0;
        foreach ($inventory['texts'] as $id=>$row) {
            $category = &$categories[$row['aktion']];
            $category['texts']++;
            $category['active'] += (int)$row['active'];
            $metrics = $counts['texts'][$id] ?? [];
            $hits = (int)($metrics['rendered']??0);
            $used += (int)($hits>0);
            $eligibleTexts += (int)!empty($metrics['eligible']);
            $category['used'] += (int)($hits>0);
            $entry = ['id'=>$id,'active'=>(int)$row['active'],'text'=>$row['nachricht'],'metrics'=>$metrics,
                'weight'=>$row['selection_weight']??null,'competition_type'=>$row['competition_type']??null,
                'competition_phase'=>$row['competition_phase']??null,'context_hard'=>$row['context_hard']??null,
                'context_soft'=>$row['context_soft']??null];
            if (!$diagnose) {
                $category['entries'][] = $entry;
                continue;
            }
            $findings = [];
            $normalized = mb_strtolower(trim(preg_replace('/\s+/u',' ',strip_tags($row['nachricht'])) ?? ''));
            $key = $row['aktion'].'|'.$normalized;
            if ($normalized==='') $findings['error'][] = 'Leerer Text';
            elseif (isset($duplicates[$key])) $findings['notice'][] = 'Identisch mit #'.$duplicates[$key];
            else {
                $duplicates[$key] = $id;
                $plain = $row['aktion'].'|'.self::key(preg_replace('/\{[a-z][a-z0-9_]*\}/iu',' variable ',$normalized));
                if (isset($similar[$plain])) $findings['notice'][] = 'Sehr ähnliche Wortfolge wie #'.$similar[$plain];
                else $similar[$plain] = $id;
            }
            foreach (['context_hard','context_soft'] as $field) {
                if (!empty($row[$field]) && !is_array(json_decode($row[$field],true))) $findings['error'][] = 'Ungültiges JSON in '.$field;
            }
            if (isset($row['selection_weight']) && (float)$row['selection_weight']<0) $findings['error'][] = 'Negatives Auswahlgewicht';
            if (!empty($metrics['unexpanded_placeholder'])) $findings['error'][] = 'Nicht aufgelöster Platzhalter in gemessener Ausgabe';
            if (!empty($metrics['empty_render'])) $findings['error'][] = 'Leere Ausgabe im Lauf';
            if (!$category['registered'] && empty($category['matches_context'])) {
                $matches = $canonical[self::key($row['aktion'])] ?? [];
                $findings['notice'][] = count($matches)===1 ? 'Schlüssel prüfen. Ähnliche Zuordnung '.$matches[0] : 'Anbindung ungeklärt';
            }
            $blocked = array_diff_key($metrics,array_flip(['offered','eligible','selected','rendered']));
            foreach (array_keys($blocked) as $reason) {
                if (str_starts_with($reason,'missing_variable:')) {
                    if (!empty($metrics['eligible']) || $hits>0) {
                        $findings['notice'][]='Variable {'.substr($reason,17).'} fehlt in einzelnen Szenen';
                    } else {
                        $findings['error'][]='Fehlende Variable {'.substr($reason,17).'} im gemessenen Auswahlkontext';
                    }
                }
            }
            arsort($blocked);
            $main = match (true) {
                !empty($findings['error'])=>$findings['error'][0],
                !(int)$row['active']=>'Text deaktiviert',
                $hits>0=>'Ausgegeben',
                !empty($metrics['composer_replacement'])=>'Ausgewählt, durch Szenenbericht ersetzt',
                !empty($metrics['selected'])=>'Ausgewählt, Ausgabe fehlte',
                !empty($metrics['eligible'])=>'Verfügbar, andere Variante ausgewählt',
                !empty($blocked)=>array_key_first($blocked),
                isset($unoffered[$row['aktion']])=>$unoffered[$row['aktion']],
                empty($category['attempts']) && LivetickerCoverageDiagnosticsService::actionExpectation($row['aktion'])==='selten'
                    =>'Seltene Kategorie im Lauf nicht angeboten',
                !empty($category['matches_context']) && empty($category['attempts'])=>'Kategorie erreicht, keine aktive Variante angeboten',
                empty($category['attempts'])=>'Kategorie im Lauf nicht angeboten',
                default=>'Ursache ungeklärt',
            };
            if (!$hits) $reasons[$main] = ($reasons[$main]??0)+1;
            if (!empty($findings['error'])) {$issues++;$category['issues']++;}
            $category['entries'][] = $entry+['main'=>$main,'findings'=>$findings,'placeholders'=>self::placeholders($row['nachricht']),
                'blocked'=>$blocked];
        }
        unset($category);
        $active = $triggered = $activeTriggered = $reached = $reachedTriggered = 0;
        foreach ($categories as &$category) {
            $category += ['attempts'=>0,'matches'=>0,'allowed'=>empty($counts['measures_binding'])?null:0];
            $category['audit'] = self::categoryAudit($category,$counts,$diagnose,$scenario);
            $category['per_match'] = $games ? $category['attempts']/$games : 0;
            $category['match_percent'] = $games ? 100*$category['matches']/$games : 0;
            $active += (int)($category['active']>0);
            $triggered += (int)($category['attempts']>0);
            $activeTriggered += (int)($category['active']>0 && $category['attempts']>0);
            $reached += (int)(!empty($category['matches_context']) || $category['attempts']>0);
            $reachedTriggered += (int)($category['attempts']>0);
        }
        unset($category);
        arsort($reasons);
        $groups = [];
        foreach ($categories as $category) {
            $group = isset($category['example']['event']) ? StandardMatchEventType::group($category['example']['event']) : 'ungeklärt';
            $groups[$group]['total'] = ($groups[$group]['total']??0)+1;
            $groups[$group]['offered'] = ($groups[$group]['offered']??0)+(int)($category['attempts']>0);
        }
        return ['categories'=>array_values($categories),'category_count'=>count($categories),'active'=>$active,
            'triggered'=>$triggered,'active_triggered'=>$activeTriggered,'reached'=>$reached,'reached_triggered'=>$reachedTriggered,
            'published_categories'=>count(array_filter($categories,static fn($cat)=>$cat['used']>0)),
            'eligible_texts'=>$eligibleTexts,
            'used'=>$used,'text_count'=>count($inventory['texts']),
            'issues'=>$issues,'reasons'=>$reasons,'groups'=>$groups,'output'=>$counts['output'],'physical'=>$counts['physical'],
            'event_outcomes'=>$counts['event_outcomes']??[]];
    }
}

