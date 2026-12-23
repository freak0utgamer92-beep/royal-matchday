<?php
require_once __DIR__.'/TacticsV2Catalog.class.php';

/** Manager intent changes physical choices and positioning, never the outcome formulas. */
final class TacticsV2Service {
    public static function document(SimulationTeam $team): ?array {
        if (is_string($team->tacticsV2) && $team->tacticsV2 !== '') {
            $team->tacticsV2 = TacticsV2Catalog::normalize($team->tacticsV2);
        } elseif ($team->tacticsV2 === null || $team->tacticsV2 === '') {
            $team->tacticsV2 = self::buildDefaultDocument($team);
        }
        return !empty($team->tacticsV2['enabled']) ? $team->tacticsV2 : null;
    }

    public static function prepareLaboratoryDocument(SimulationTeam $team): void {
        $team->tacticsV2 = self::buildDefaultDocument($team,true);
    }

    /** Generates a formation- and squad-aware Tactics V2 plan when none was explicitly saved. */
    private static function buildDefaultDocument(SimulationTeam $team,bool $laboratory=false): ?array {
        $players = array();
        if (is_array($team->positionsAndPlayers)) {
            foreach ($team->positionsAndPlayers as $line) {
                if (!is_array($line)) continue;
                foreach ($line as $p) {
                    if ($p instanceof SimulationPlayer) {
                        $players[] = $p;
                    }
                }
            }
        }
        if (count($players) < 7) {
            return null;
        }
        $off = (int) ($team->offensive ?? 50);
        $mentality = $off >= 75 ? 'very_attacking' : ($off >= 60 ? 'attacking' : ($off <= 30 ? 'very_defensive' : ($off <= 42 ? 'defensive' : 'balanced')));
        $tDef = (string) ($team->tacticDef ?? 'deep_line');
        $tMid = (string) ($team->tacticMid ?? 'short_passing');
        $tAtt = (string) ($team->tacticAtt ?? 'wings');
        $avgPress = ((int)($team->pressDef ?? 1) + (int)($team->pressMid ?? 1) + (int)($team->pressAtt ?? 1)) / 3.0;
        $tempo = !empty($team->counterattacks) || $tAtt === 'counter' ? 'high' : (($team->tempo ?? 'normal') === 'calm' ? 'calm' : (($team->tempo ?? 'normal') === 'high' ? 'high' : 'normal'));
        $passing = $tMid === 'short_passing' ? 'short' : (($tMid === 'long_balls' || !empty($team->longPasses)) ? 'direct' : 'mixed');
        $pressHeight = $avgPress >= 1.8 ? 'very_high' : ($avgPress >= 1.2 ? 'high' : ($avgPress <= 0.4 ? 'deep' : 'mid'));
        $pressIntensity = $avgPress >= 1.8 ? 'high' : ($avgPress <= 0.4 ? 'low' : 'normal');
        $defLine = $tDef === 'high_line' ? 'high' : ($tDef === 'deep_line' ? 'deep' : 'normal');
        $attackWidth = in_array($tAtt, array('wings', 'wing_play', 'wide_play'), true) ? 'wide' : ($tMid === 'center_play' ? 'narrow' : 'normal');
        $attackFocus = in_array($tAtt, array('center', 'center_play'), true) || $tMid === 'center_play' ? 'center' : 'balanced';
        $afterGain = (!empty($team->counterattacks) || $tAtt === 'counter') ? 'counter' : ($tMid === 'short_passing' ? 'secure' : 'build');
        $afterLoss = $avgPress >= 1.4 ? 'counterpress' : ($tDef === 'deep_line' ? 'retreat' : 'hold');

        $slots = array();
        $slotIndex = 1;
        foreach (array_slice($players, 0, 11) as $p) {
            $pos = strtr((string) $p->mainPosition, array('LA' => 'LS', 'RA' => 'RS'));
            $roles = TacticsV2Catalog::roles($pos);
            if (!$roles) {
                $pos = $p->position === PLAYER_POSITION_GOALY ? 'T' : ($p->position === PLAYER_POSITION_DEFENCE ? 'IV' : ($p->position === PLAYER_POSITION_STRIKER ? 'MS' : 'ZM'));
                $roles = TacticsV2Catalog::roles($pos);
            }
            if (!$roles) continue;
            $roleKeys = array_keys($roles);
            $flank = in_array($pos,array('LV','RV','LM','RM','LS','RS'),true);
            $roleIndex = $laboratory ? ($flank ? 0 : $slotIndex-1) : abs((int)$p->id);
            $chosenRole = $roleKeys[$roleIndex % count($roleKeys)];
            if ($pos === 'T' && (int)$p->strengthTech >= 74 && isset($roles['sweeper_keeper'])) $chosenRole = 'sweeper_keeper';
            elseif ($pos === 'IV' && $tMid === 'short_passing' && (int)$p->strengthTech >= 72 && isset($roles['ball_playing_defender'])) $chosenRole = 'ball_playing_defender';
            elseif (($pos === 'LV' || $pos === 'RV') && $off >= 60 && isset($roles['attacking_fullback'])) $chosenRole = 'attacking_fullback';
            elseif ($pos === 'DM' && $tMid === 'short_passing' && (int)$p->strengthTech >= 74 && isset($roles['deep_lying_playmaker'])) $chosenRole = 'deep_lying_playmaker';

            $duties = $roles[$chosenRole]['duties'];
            $chosenDuty = $duties[0];
            if (in_array($pos, array('OM', 'LS', 'RS', 'MS'), true) && $off >= 55 && in_array('attack', $duties, true)) $chosenDuty = 'attack';
            elseif (in_array('support', $duties, true) && !in_array($pos, array('T', 'IV'), true)) $chosenDuty = 'support';
            elseif ($pos === 'IV' && in_array('defend', $duties, true)) $chosenDuty = 'defend';

            $instr = array();
            $allowed = TacticsV2Catalog::instructions($pos);
            if ($pos === 'T') {
                if (($afterGain === 'counter' || $tempo === 'high') && isset($allowed['keeper_speed'])) $instr['keeper_speed'] = 'quick';
                elseif ($tMid === 'short_passing' && isset($allowed['keeper_speed'])) $instr['keeper_speed'] = 'calm';
                if ($chosenRole === 'sweeper_keeper' && isset($allowed['keeper_risk'])) $instr['keeper_risk'] = 'bold';
            } else {
                if (in_array($chosenRole, array('ball_winner_cm', 'ball_winner', 'destroyer'), true) && isset($allowed['tackling'])) $instr['tackling'] = 'aggressive';
                if (in_array($chosenRole, array('playmaker', 'deep_lying_playmaker', 'number_ten', 'wide_playmaker'), true) && isset($allowed['passing'])) $instr['passing'] = 'risky';
                elseif ($tMid === 'short_passing' && $pos === 'IV' && isset($allowed['passing'])) $instr['passing'] = 'safe';
                if (in_array($chosenRole, array('poacher', 'complete_forward', 'inside_forward'), true) && isset($allowed['runs'])) $instr['runs'] = 'depth';
                elseif (in_array($chosenRole, array('target_man', 'deep_lying_forward'), true) && isset($allowed['runs'])) $instr['runs'] = 'come_short';
                if (in_array($chosenRole, array('winger', 'attacking_fullback', 'wingback'), true) && isset($allowed['crossing'])) $instr['crossing'] = ($tAtt === 'wings' ? 'more' : 'early');
                if ((int)$p->strengthTech >= 75 && in_array($pos, array('OM', 'LS', 'RS', 'LM', 'RM'), true) && isset($allowed['dribbling'])) $instr['dribbling'] = 'more';
                if ($avgPress >= 1.5 && isset($allowed['pressing'])) $instr['pressing'] = 'high';
                if (in_array($chosenRole, array('inverted_winger', 'inverted_fullback'), true) && isset($allowed['positioning'])) $instr['positioning'] = 'inside';
                elseif ($chosenRole === 'free_attacker' && isset($allowed['positioning'])) $instr['positioning'] = 'free';
            }

            $p->tacticsV2Slot = $slotIndex;
            $slots[$slotIndex] = array(
                'player_id' => (int) $p->id,
                'position' => $pos,
                'role' => $chosenRole,
                'duty' => $chosenDuty,
                'instructions' => $instr,
            );
            $slotIndex++;
        }

        return TacticsV2Catalog::normalize(array(
            'version' => 1,
            'enabled' => true,
            'name' => 'KI-Matchplan',
            'team' => array(
                'mentality' => $mentality,
                'tempo' => $tempo,
                'passing' => $passing,
                'buildup_risk' => $off >= 65 ? 'risky' : ($off <= 38 ? 'safe' : 'balanced'),
                'attack_focus' => $attackFocus,
                'attacking_width' => $attackWidth,
                'press_height' => $pressHeight,
                'press_intensity' => $pressIntensity,
                'defensive_line' => $defLine,
                'offside_trap' => $tDef === 'offside_trap' ? 'on' : 'off',
                'after_gain' => $afterGain,
                'after_loss' => $afterLoss,
            ),
            'slots' => $slots,
            'plans' => array(),
        ));
    }

    public static function beginMinute(SimulationMatch $match): void {
        foreach (array($match->homeTeam,$match->guestTeam) as $team) {
            $document = self::document($team);
            if (!$document) {
                if($team->tacticsV2Effective!==null) {
                    self::queueChange($team,$team->tacticsV2Effective,array('enabled'=>false));
                    $team->tacticsV2Source='manual';
                }
                $team->tacticsV2Effective=null;
                continue;
            }
            $opponent = $team === $match->homeTeam ? $match->guestTeam : $match->homeTeam;
            $effective = $document;
            $chosen = null;
            if (!$team->tacticsV2Manual) {
                $clock = MatchClockService::snapshot($match);
                $minute = (int) explode('+',$clock['label'])[0];
                $delta = $team->getGoals() - $opponent->getGoals();
                $ownRed = self::redCards($team);
                $otherRed = self::redCards($opponent);
                $applicable = array_filter($document['plans'], static function($plan) use($minute,$delta,$ownRed,$otherRed) {
                    if ($minute < $plan['minute']) return false;
                    return array('any'=>true,'leading'=>$delta>0,'trailing'=>$delta<0,'draw'=>$delta===0,'own_red'=>$ownRed>0,'opponent_red'=>$otherRed>0)[$plan['condition']];
                });
                usort($applicable,static fn($a,$b) => array($b['priority'],$b['condition']!=='any',$b['minute'],-$b['id'])
                    <=> array($a['priority'],$a['condition']!=='any',$a['minute'],-$a['id']));
                $chosen = $applicable[0] ?? null;
                if ($chosen) {
                    $effective['team'] = array_replace($effective['team'],$chosen['changes']);
                    foreach ($chosen['duties'] as $slot=>$duty) $effective['slots'][$slot]['duty']=$duty;
                }
            }
            $previous = $team->tacticsV2Effective;
            $team->tacticsV2Effective = $effective;
            $source = $team->tacticsV2Manual ? 'manual' : ($chosen ? 'plan:'.$chosen['id'] : 'base');
            if($previous!==null)self::queueChange($team,$previous,$effective);
            elseif($team->tacticsV2Manual)self::queueChange($team,array('enabled'=>false),$effective);
            $team->tacticsV2Source = $source;
            // Existing temporary freshness is the engine's fatigue input.
            $intensity = $effective['team']['press_intensity'];
            if (in_array($intensity,array('high','very_high'),true) && $match->minute % ($intensity==='very_high'?5:10)===0) {
                foreach ($team->positionsAndPlayers as $players) foreach ($players as $player) {
                    if ($player->position===PLAYER_POSITION_GOALY || $player->medicalAbsence) continue;
                    $player->strengthFreshness=max(1,$player->strengthFreshness-1);
                    $player->markStrengthDirty();
                }
            }
        }
    }

    private static function queueChange(SimulationTeam $team,array $before,array $after): void {
        $state=static fn($value)=>array('enabled'=>!empty($value['enabled']),'team'=>$value['team']??array(),'slots'=>$value['slots']??array());
        $before=$state($before);$after=$state($after);
        if($before==$after)return;
        // Keep an unreported change over stoppage/halftime; consume it once in the normal ticker path.
        $first=$team->tacticsV2Change['before']['tactics_v2']??json_encode($before,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        $last=json_encode($after,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        $team->tacticsV2Change=array('before'=>array('tactics_v2'=>$first),'after'=>array('tactics_v2'=>$last),'changed_fields'=>array('tactics_v2'));
        $team->tacticsV2Changed=$first!==$last;
        if(!$team->tacticsV2Changed)$team->tacticsV2Change=null;
    }

    private static function redCards(SimulationTeam $team): int {
        return count(array_filter($team->removedPlayers,static fn($p)=>!empty($p->redCard) || $p->yellowCards>=2));
    }

    public static function team(SimulationTeam $team): ?array {
        if (!self::document($team)) return null;
        return $team->tacticsV2Effective['team'] ?? $team->tacticsV2['team'];
    }

    public static function player(SimulationPlayer $player): ?array {
        $document = self::document($player->team);
        if (!$document) return null;
        $slots = $player->team->tacticsV2Effective['slots'] ?? $document['slots'];
        $slot = null;
        foreach ($slots as $candidate) if ((int)$candidate['player_id']===(int)$player->id) { $slot=$candidate; break; }
        if (!$slot && $player->tacticsV2Slot !== null) $slot=$slots[$player->tacticsV2Slot] ?? null;
        if (!$slot || $slot['position']!==strtr($player->mainPosition,array('LA'=>'LS','RA'=>'RS'))) return null;
        $role = TacticsV2Catalog::get()['roles'][$slot['role']];
        $intent = array_replace(array_fill_keys(array('forward','wide','inside','run','hold','passing','direct','dribble','shoot','press','tackle','cross','roam'),0),$role['intent']);
        $intent['forward'] += array('defend'=>-1,'support'=>0,'attack'=>1)[$slot['duty']];
        // A replacement inherits both the position role and the slot's tactical instructions.
        $instructions = is_array($slot['instructions'] ?? null) ? $slot['instructions'] : array();
        $runs = $instructions['runs'] ?? 'situational';
        $intent['run'] += array('hold'=>-2,'situational'=>0,'more'=>1,'depth'=>2,'come_short'=>-1)[$runs];
        $intent['forward'] += $runs==='depth'?1:($runs==='come_short'?-1:0);
        $intent['hold'] += $runs==='hold'?2:0;
        $intent['direct'] += array('safe'=>-2,'balanced'=>0,'risky'=>2)[$instructions['passing'] ?? 'balanced'];
        $intent['dribble'] += array('less'=>-2,'normal'=>0,'more'=>2)[$instructions['dribbling'] ?? 'normal'];
        $intent['shoot'] += array('less'=>-2,'normal'=>0,'more'=>2)[$instructions['shooting'] ?? 'normal'];
        $intent['press'] += array('low'=>-1,'normal'=>0,'high'=>1)[$instructions['pressing'] ?? 'normal'];
        $intent['tackle'] += array('careful'=>-1,'normal'=>0,'aggressive'=>1)[$instructions['tackling'] ?? 'normal'];
        $positioning = $instructions['positioning'] ?? 'hold';
        $intent['wide'] += $positioning==='wide'?2:0;
        $intent['inside'] += $positioning==='inside'?2:0;
        $intent['roam'] += $positioning==='free'?1:0;
        if(array_key_exists('positioning',$instructions)) {
            if($positioning==='hold') {$intent['hold']++;$intent['roam']=0;$intent['wide']=0;$intent['inside']=0;}
            if($positioning==='wide')$intent['inside']=0;
            if($positioning==='inside')$intent['wide']=0;
            if($positioning==='free')$intent['hold']=0;
        }
        $intent['cross'] += array('less'=>-2,'normal'=>0,'more'=>2,'early'=>2,'byline'=>1)[$instructions['crossing'] ?? 'normal'];
        return array('role'=>$slot['role'],'duty'=>$slot['duty'],'intent'=>$intent,'instructions'=>$instructions);
    }

    public static function shape(SimulationMatch $match, SimulationPlayer $player, array $anchor, bool $own, array $ball): array {
        $team = self::team($player->team);
        if (!$team) return $anchor;
        $profile = self::player($player);
        $intent = $profile['intent'] ?? array_fill_keys(array('forward','inside','wide','run','hold','roam','press'),0);
        $mentality = array('very_defensive'=>-2,'defensive'=>-1,'balanced'=>0,'attacking'=>1,'very_attacking'=>2)[$team['mentality']];
        if ($player->position===PLAYER_POSITION_GOALY) {
            $risk=$profile['instructions']['keeper_risk']??'normal';
            return array(max(0,min(3,$anchor[0]+$intent['forward']+($risk==='bold'?1:($risk==='careful'?-1:0)))),2);
        }
        // Mentality changes attacking commitment. Defensive pressure has its own independent controls.
        $anchor[0] += $intent['forward'] + ($own ? $mentality : 0);
        $line=array('very_deep'=>-2,'deep'=>-1,'normal'=>0,'high'=>1,'very_high'=>2)[$team['defensive_line']];
        if (!$own) {
            if($team['defensive_width']==='narrow')$anchor[1]=max(1,min(3,$anchor[1]));
            elseif($team['defensive_width']==='wide' && DiscretePitchState::anchor($player)[1]!==2)$anchor[1]=DiscretePitchState::anchor($player)[1];
            $anchor[0]+=$line;
            if ($team['offside_trap']==='on' && $player->position===PLAYER_POSITION_DEFENCE) $anchor[0]++;
            $height=array('deep'=>3,'mid'=>6,'high'=>8,'very_high'=>10)[$team['press_height']];
            $press=array('low'=>0,'normal'=>1,'high'=>2,'very_high'=>3)[$team['press_intensity']]+$intent['press'];
            if ($ball[0]<=$height && $press>0) {
                $anchor[0]+=($ball[0]<=>$anchor[0]);
                $anchor[1]+=($ball[1]<=>$anchor[1]);
            }
            $transition=$match->spatialState['transition']??null;
            if ($transition && $transition['team_id']!==$player->team->id && $match->spatialState['tick']-$transition['start_tick']<=5) {
                if ($team['after_loss']==='retreat') $anchor[0]--;
                if ($team['after_loss']==='counterpress') {
                    $anchor[0]+=($ball[0]<=>$anchor[0]);$anchor[1]+=($ball[1]<=>$anchor[1]);
                }
            }
            if ($team['press_trap']==='inside') $anchor[1]+=($ball[1]===2?0:($ball[1]<2?-1:1));
            if ($team['press_trap']==='outside') $anchor[1]+=(2<=>$anchor[1]);
        } else {
            $width=$team['attacking_width'];
            if ($width==='very_narrow') $anchor[1]=2;
            if($width==='narrow')$anchor[1]=max(1,min(3,$anchor[1]));
            if(in_array($width,array('wide','very_wide'),true)) {
                $base=DiscretePitchState::anchor($player);
                if($base[1]!==2)$anchor[1]=$base[1];
                elseif(in_array($player->mainPosition,array('ZM','OM'),true) && $intent['hold']<2) {
                    $central=array();
                    foreach($player->team->positionsAndPlayers as $linePlayers)foreach($linePlayers as $candidate)
                        if(in_array($candidate->mainPosition,array('ZM','OM'),true) && !empty($candidate->tacticsV2Slot) && (self::player($candidate)['intent']['hold']??0)<2)$central[]=$candidate;
                    usort($central,static fn($a,$b)=>(int)$a->tacticsV2Slot<=>(int)$b->tacticsV2Slot);
                    if(count($central)>1)foreach($central as $rank=>$candidate)if((int)$candidate->id===(int)$player->id) {
                        $extent=$width==='very_wide'?2:1;
                        $anchor[1]=(int)round(2-$extent+2*$extent*$rank/(count($central)-1));break;
                    }
                }
            }
            if ($intent['inside']>0) $anchor[1]+=(2<=>$anchor[1]);
            if ($intent['wide']>0 && $anchor[1]!==2) $anchor[1]=$anchor[1]<2?0:4;
            elseif($intent['wide']>0 && ($profile['instructions']['positioning']??'')==='wide') $anchor[1]=$ball[1]<2?0:($ball[1]>2?4:((int)$player->id%2?0:4));
            if(($profile['instructions']['positioning']??'')!=='wide') {
                if($width==='very_narrow')$anchor[1]=2;
                elseif($width==='narrow')$anchor[1]=max(1,min(3,$anchor[1]));
            }
            if ($intent['run']>0) $anchor[0]++;
            if ($intent['hold']>0) $anchor[0]=min($anchor[0],DiscretePitchState::anchor($player)[0]+1);
            $left=in_array($player->mainPosition,array('LV','LM'),true);
            $right=in_array($player->mainPosition,array('RV','RM'),true);
            if (($left || $right) && ($team['overlap']==='both' || ($left && $team['overlap']==='left') || ($right && $team['overlap']==='right'))) {
                $anchor[0]++;$anchor[1]=$left?0:4;
            }
            if ($team['overlap']==='rare' && ($left || $right)) $anchor[0]=min($anchor[0],6);
            if ($intent['roam']>0) $anchor[1]+=($ball[1]<=>$anchor[1]);
            $focus=array('left'=>0,'half_left'=>1,'center'=>2,'half_right'=>3,'right'=>4)[$team['attack_focus']]??null;
            if ($focus!==null && $player->position===PLAYER_POSITION_MIDFIELD && $intent['hold']<2) $anchor[1]+=($focus<=>$anchor[1]);
        }
        return array(max(1,min(11,$anchor[0])),max(0,min(4,$anchor[1])));
    }

    public static function receiverWeight(SimulationMatch $match, SimulationPlayer $passer, SimulationPlayer $receiver, array $from, array $to): int {
        $team=self::team($passer->team);
        if (!$team) return 0;
        $intent=self::player($passer)['intent']??array('direct'=>0,'passing'=>0,'cross'=>0);
        $progress=$to[0]-$from[0];$distance=DiscretePitchState::distance($from,$to);
        $weight=2*(self::player($receiver)['intent']['passing']??0);
        $weight+=$team['passing']==='short'?(3-$distance):($team['passing']==='direct'?($distance-3):0);
        $weight+=$intent['direct']*($progress<=>0);
        if ($team['buildup_route']==='centre_backs' && $receiver->mainPosition==='IV') $weight+=3;
        if ($team['buildup_route']==='midfield' && in_array($receiver->mainPosition,array('DM','ZM'),true)) $weight+=3;
        if ($team['buildup_route']==='full_backs' && in_array($receiver->mainPosition,array('LV','RV'),true)) $weight+=3;
        $focus=array('left'=>0,'half_left'=>1,'center'=>2,'half_right'=>3,'right'=>4)[$team['attack_focus']]??null;
        if ($focus!==null) $weight+=3-abs($focus-$to[1])*2;
        $crossing=$from[0]>=7 && abs($from[1]-2)>=1 && $to[0]>=8 && $to[1]!==$from[1];
        if ($crossing) $weight+=$intent['cross']*2+($team['attack_behavior']==='crosses'?4:0);
        if (($self=self::player($passer)) && ($self['instructions']['crossing']??'')==='byline' && $crossing && $from[0]<10) $weight-=5;
        if ($team['attack_behavior']==='work_box' && $to[0]>=10) $weight+=4;
        $transition=$match->spatialState['transition']??null;
        if ($transition && $transition['team_id']===$passer->team->id && $match->spatialState['tick']-$transition['start_tick']<=5) {
            $weight+=$team['after_gain']==='secure'?-max(0,$progress):($team['after_gain']==='counter'?$progress:0);
        }
        if ($passer->position===PLAYER_POSITION_GOALY) $weight+=$team['keeper_distribution']==='short'?(3-$distance):($team['keeper_distribution']==='long'?($distance-3):0);
        return max(-10,min(10,$weight));
    }

    public static function tendency(SimulationPlayer $player, string $action): float {
        $team=self::team($player->team);
        $behavior=match($action) {
            'shoot'=>'attempt_long_shot','dribble'=>'attempt_dribble','run'=>'deep_run','press'=>'press_attempt',default=>null
        };
        $styleFactor=$behavior && class_exists('PlayerPlayingStyleService')
            ?1+PlayerPlayingStyleService::behaviorAdjustPercent($player,$behavior)/100:1;
        if (!$team) return $styleFactor;
        $intent=self::player($player)['intent']??array('shoot'=>0,'dribble'=>0,'run'=>0);
        $value=1+0.18*($intent[$action]??0);
        if ($action==='press') {
            $value*=array('low'=>0.7,'normal'=>1.0,'high'=>1.3,'very_high'=>1.6)[$team['press_intensity']];
            $value*=max(0.5,$player->strengthFreshness/100);
        }
        if ($action==='shoot') $value*=array('patient'=>0.65,'balanced'=>1,'early'=>1.4,'crosses'=>0.8,'work_box'=>0.65)[$team['attack_behavior']];
        // Familiarity changes the strength of the existing instruction, never the base ability.
        $familiarity = max(0.0,min(1.0,(float)($player->team->trainingTacticalFamiliarity ?? 0.0)));
        if ($familiarity>0) $value += ($value-1.0)*0.06*$familiarity;
        return max(0.35,min(1.8,$value*$styleFactor));
    }

    public static function depthRunChoice(SimulationPlayer $passer,array $runners): array {
        $base=max(5,min(25,$passer->strengthTech-45));
        if(!self::team($passer->team))return array('chance_percent'=>$base,'weights'=>array_fill(0,count($runners),1));
        $weights=array_map(static fn($runner)=>max(1,(int)round(100*self::tendency($runner,'run'))),$runners);
        $factor=$weights?array_sum($weights)/(100*count($weights)):0;
        return array('chance_percent'=>max(2,min(40,(int)round($base*$factor))),'weights'=>$weights);
    }

    public static function aptitude(array $row, string $position, string $instruction): array {
        $definition=TacticsV2Catalog::instructions($position)[$instruction]??null;
        if (!$definition) return array('label'=>'Nicht verfügbar','attributes'=>array());
        $known=array();
        $slots=PlayerAttributeDefinitionService::getSlotDefinitions($position);
        foreach ($definition['skill'] as $key) {
            $value=$row['ga_'.$key]??null;
            if(!is_numeric($value) || $value<1 || $value>99)$value=null;
            foreach ($slots as $index=>$slot) if ($slot['key']===$key && $value===null) $value=$row['pa_'.($index+1)]??null;
            if (is_numeric($value) && $value>=1 && $value<=99) $known[$key]=(float)$value;
        }
        if (!$known) return array('label'=>'Attribute nicht erfasst','attributes'=>array());
        $average=array_sum($known)/count($known);
        return array('label'=>$average>=75?'Gut':($average>=55?'Passend':'Anspruchsvoll'),'attributes'=>$known);
    }
}
