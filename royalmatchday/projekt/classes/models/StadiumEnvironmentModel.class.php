<?php
/******************************************************

  This file is part of OpenWebSoccer-Sim.

  OpenWebSoccer-Sim is free software: you can redistribute it
  and/or modify it under the terms of the
  GNU Lesser General Public License
  as published by the Free Software Foundation, either version 3 of
  the License, or any later version.

  OpenWebSoccer-Sim is distributed in the hope that it will be
  useful, but WITHOUT ANY WARRANTY; without even the implied
  warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
  See the GNU Lesser General Public License for more details.

  You should have received a copy of the GNU Lesser General Public
  License along with OpenWebSoccer-Sim.
  If not, see <http://www.gnu.org/licenses/>.

******************************************************/

/**
 * Provides available and built buildings of current club.
 */
class StadiumEnvironmentModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	/**
	 * (non-PHPdoc)
	 * @see IModel::renderView()
	 */
	public function renderView() {
		return TRUE;
	}

	/**
	 * (non-PHPdoc)
	 * @see IModel::getTemplateParameters()
	 */
	public function getTemplateParameters() {

		$teamId = $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		if ($teamId < 1) {
			throw new Exception(getMessage("feature_requires_team"));
		}

		$groundEditor=new ClubGroundEditorService($this->_db);
        $publishedGrounds=$groundEditor->published($teamId,true);
        // get existing buildings
		$existingBuildings = array();
		$result = $this->_db->querySelect('*', 'buildings_of_team INNER JOIN stadiumbuilding ON id = building_id',
				'team_id = %d ORDER BY construction_deadline DESC', $teamId);
		$now = getNowAsTimestamp();
		while ($building = $result->fetch_array()) {
			$building['under_construction'] = $now < $building['construction_deadline'];
			$building = $this->prepareBuilding($building, $now);
			$existingBuildings[] = $building;
		}
		$result->free();

		// Only expose the next buildable level of each building chain.
		$availableBuildings = array();
		$result = $this->_db->querySelect('*', 'stadiumbuilding',
				'id NOT IN (SELECT building_id FROM buildings_of_team WHERE team_id = %d) ' .
				' ORDER BY name ASC', $teamId);
		while ($building = $result->fetch_array()) {

			// i18n of name and description
			if (hasMessage($building['name'])) {
				$building['name'] = getMessage($building['name']);
			}
			if (hasMessage($building['description'])) {
				$building['description'] = getMessage($building['description']);
			}
			$building = $this->prepareBuilding($building, $now);
			$requirement = CampusConstructionService::getRequirementState($this->_db, $teamId, $building, $now);
			if (empty($requirement['ready'])) {
				continue;
			}
			$building['requirement'] = $requirement;
			$building['can_build'] = true;
            try {$groundEditor->assertBuildAllowed($teamId,$building,$publishedGrounds);}catch(RuntimeException $e){$building['can_build']=false;$building['ground_block_reason']=$e->getMessage();}
			$availableBuildings[] = $building;
		}
		$result->free();

        $campus = $this->buildCampusView($teamId, $existingBuildings, $availableBuildings, $now);
        $team = TeamsDataService::getTeamById($this->_websoccer, $this->_db, $teamId);
        $ground = ClubGroundViewService::prepare($team, $campus, $existingBuildings, $availableBuildings,
            (string)$this->_websoccer->getRequestParameter('ground_tab'), (string)$this->_websoccer->getRequestParameter('site'), $now);
        $ground=ClubGroundPublishedViewService::apply($ground,$campus,$publishedGrounds,(string)$this->_websoccer->getRequestParameter('site'),$now,$existingBuildings,$availableBuildings);
        try {
            $masterWorld = ClubGroundWorldPublic::payload($this->_db, $teamId);
            if ($masterWorld) {
                $ground['panorama'] = [];
                $masterWorld['economy'] = $this->masterWorldEconomy($masterWorld, $campus['slots'], $now);
                $masterWorld['economy']['home_matchday'] = $this->hasHomeMatchToday($masterWorld, (int)$teamId, $now);
                $masterWorld['economy']['training_activity'] = $this->masterTrainingActivity($masterWorld, (int)$teamId, $now);
                $ground['master_world_json'] = json_encode($masterWorld, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
            }
        } catch (Throwable $e) {
            error_log('Published master world unavailable: ' . $e->getMessage());
        }
        if (!empty($ground['panorama'])) {
            $focus = (string)$this->_websoccer->getRequestParameter('focus');
            if ($focus === '') {
                $requestedSite = (string)$this->_websoccer->getRequestParameter('site');
                if ($requestedSite !== '') {
                    foreach ($ground['panorama']['areas'] as $role => $area) {
                        if ($area['site'] === $ground['site']) {
                            $focus = $role;
                            break;
                        }
                    }
                }
            }
            $ground['panorama']['focus'] = isset($ground['panorama']['areas'][$focus]) ? $focus : '';
        }
        if(isset($ground['scene_runtime'])){
            try{$matches=MatchesDataService::getNextMatches($this->_websoccer,$this->_db,$teamId,10,$now-10800,$now+10800);
                foreach($matches as$match)if((int)$match['match_home_id']===(int)$teamId)$ground['scene_runtime']['matchday']=true;
            }catch(Throwable $e){}
        }
		return array(
            'ground' => $ground,
			'existingBuildings' => $existingBuildings,
			'availableBuildings' => $availableBuildings,
			'campus' => $campus
		);
	}

    public static function groundLayoutSlots(){return (new self(null,null,null))->baseSlots();}

    private function hasHomeMatchToday(array $world, int $teamId, int $now): bool {
        $document = $world['document'];
        $stadiumRegion = null;
        foreach ($document['facility_bindings'] as $binding) {
            if ($binding['key'] === 'STADIUM') {
                $stadiumRegion = $binding['region_id'];
                break;
            }
        }
        if ($stadiumRegion === null) {
            return false;
        }
        $regions = array_column($world['regions'], 'meta', 'id');
        try {
            $timezone = new DateTimeZone($regions[$stadiumRegion]['timezone'] ?? 'UTC');
            $day = (new DateTimeImmutable('@' . $now))->setTimezone($timezone)->setTime(0, 0);
            $start = $day->getTimestamp();
            $end = $day->modify('+1 day')->getTimestamp();
            $result = $this->_db->querySelect('id', 'spiel',
                'home_verein = %d AND datum >= %d AND datum < %d AND neutral_venue = 0',
                [$teamId, $start, $end], 1);
            $present = (bool) $result->fetch_row();
            $result->free();
            return $present;
        } catch (Throwable $e) {
            error_log('Club grounds matchday unavailable: ' . $e->getMessage());
            return false;
        }
    }

    private function masterWorldEconomy(array $world, array $slots, int $now): array {
        $economy = ['now' => $now, 'construction' => []];
        $master = $world['document']['composition']['master'];
        $regions = array_column($master['regions'], 'frame', 'region_id');
        $bindings = array_column($world['document']['facility_bindings'], null, 'key');
        $image = $world['visual']['master']['image'];
        $anchors = [];
        foreach ($master['markers'] as $marker) {
            if ($marker['points'] && !empty($marker['review']['confirmed'])) {
                $key = implode('/', [$marker['region_id'], $marker['source_id'], $marker['type'], $marker['target_id']]);
                $anchors[$key] = $marker['points'];
            }
        }
        foreach ($slots as $slot) {
            $building = $slot['building'] ?? [];
            $deadline = (int) ($building['construction_deadline'] ?? 0);
            $binding = $bindings[$slot['slot']] ?? null;
            if (!$deadline || $deadline <= $now - 5) {
                continue;
            }
            $regionId = $binding['region_id'] ?? null;
            $points = [];
            if ($binding) {
                foreach ([$binding['primary'], ...$binding['aliases']] as $source) {
                    $key = implode('/', [$regionId, $source['source_id'], $source['type'], $source['id']]);
                    if (isset($anchors[$key])) {
                        $points = $anchors[$key];
                        break;
                    }
                }
            }
            if (!$points) {
                [$regionId, $points] = $this->constructionSlotAnchor($world['regions'], $anchors, $slot['slot'], $building);
            }
            $frame = $regions[$regionId] ?? null;
            if (!$frame || !$points) {
                continue;
            }
            $started = (int) ($building['construction_started'] ?? 0);
            if ($started <= 0) {
                $started = $deadline - (int) $building['construction_time_days'] * 86400;
            }
            if ($started >= $deadline) {
                continue;
            }
            $economy['construction'][] = [
                'x' => ($frame['x'] + array_sum(array_column($points, 'x')) / count($points) * $frame['width']) / $image['width'],
                'y' => ($frame['y'] + array_sum(array_column($points, 'y')) / count($points) * $frame['height']) / $image['height'],
                'deadline' => $deadline,
                'started_at' => $started,
            ];
        }
        return $economy;
    }

    private function masterTrainingActivity(array $world, int $teamId, int $now): array {
        $trainingRegion = null;
        foreach ($world['document']['facility_bindings'] as $binding) {
            if ($binding['key'] === 'TRAINING_CENTER') {
                $trainingRegion = $binding['region_id'];
                break;
            }
        }
        if ($trainingRegion === null) {
            return [];
        }
        $pitches = [];
        foreach ($world['regions'] as $region) {
            if ($region['id'] !== $trainingRegion) {
                continue;
            }
            foreach ($region['views'] as $view) {
                foreach ($view['scene']['objects'] as $object) {
                    if ($object['kind'] === 'training' && ($object['geo']['tags']['leisure'] ?? 'pitch') === 'pitch') {
                        $pitches[$view['source_id']][$object['id']] = true;
                    }
                }
            }
        }
        $ids = [];
        foreach ($world['document']['composition']['master']['recognition']['items'] ?? [] as $item) {
            $target = $item['binding'] ?? [];
            if ($item['category'] === 'pitch' && $item['status'] === 'accepted'
                && ($target['type'] ?? null) === 'object' && $target['region_id'] === $trainingRegion
                && isset($pitches[$target['source_id']][$target['target_id']])) {
                $ids[] = $item['id'];
            }
        }
        if (!$ids) {
            return [];
        }
        try {
            $executed = (int) TrainingDataService::getLatestTrainingExecutionTime($this->_websoccer, $this->_db, $teamId);
        } catch (Throwable $e) {
            error_log('Club grounds training unavailable: ' . $e->getMessage());
            return [];
        }
        // This short visual response follows a recorded training action. The game executes training immediately.
        $visibleUntil = $executed + 180;
        return $executed > 0 && $executed <= $now && $now < $visibleUntil
            ? ['pitch_ids' => $ids, 'visible_until' => $visibleUntil]
            : [];
    }

    private function constructionSlotAnchor(array $regions, array $anchors, string $function, array $building): array {
        $matches = [];
        foreach ($regions as $region) {
            foreach ($region['views'] as $view) {
                foreach ($view['scene']['slots'] as $slot) {
                    if (!$slot['released'] || !$slot['reviewed'] ||
                        (int) ($building['campus_level'] ?? 1) > (int) $slot['max_level']) {
                        continue;
                    }
                    if ($slot['slot_key'] !== $function &&
                        !in_array((int) $building['id'], array_map('intval', $slot['building_ids']), true)) {
                        continue;
                    }
                    $key = implode('/', [$region['id'], $view['source_id'], 'slot', $slot['id']]);
                    if (isset($anchors[$key])) {
                        $matches[] = [$region['id'], $anchors[$key]];
                    }
                }
            }
        }
        return count($matches) === 1 ? $matches[0] : [null, []];
    }

    public static function groundDescriptor(array $building) {
        $model=new self(null,null,null);
        return array('slot'=>$model->detectSlot($building),'level'=>$model->detectLevel($building));
    }

	private function prepareBuilding($building, $now) {
		$building['display_name'] = $this->translate($building['name']);
		$building['display_description'] = $this->translate($building['description']);
		$building['campus_slot'] = $this->detectSlot($building);
		$building['campus_category'] = $this->detectCategory($building, $building['campus_slot']);
		$building['campus_icon'] = $this->iconForSlot($building['campus_slot']);
		$building['campus_level'] = $this->detectLevel($building);
		$building['campus_points'] = max(25, $building['campus_level'] * 5 + (int) $building['effect_training'] * 18 + (int) $building['effect_youthscouting'] * 18 + abs((int) $building['effect_income']) / 2500);
		$building['campus_phase'] = $this->phaseForLevel($building['campus_level']);
		$building['campus_tier_label'] = $this->tierLabel($building['campus_slot'], $building['campus_phase']);
		$building['campus_asset'] = $this->assetForSlot($building['campus_slot'], $building['campus_phase']);
		if (!empty($building['under_construction'])) {
			$totalSeconds = max(1, (int) $building['construction_time_days'] * 24 * 3600);
			$start = (int) ($building['construction_started'] ?? 0);
			if ($start < 1) {
				$start = (int) $building['construction_deadline'] - $totalSeconds;
			}
			$building['construction_progress'] = min(99, max(1, (int) round(($now - $start) / $totalSeconds * 100)));
			$building['construction_remaining_seconds'] = max(0, (int) $building['construction_deadline'] - (int) $now);
			$building['cancel_refund_pct'] = CampusConstructionService::cancelRefundPercent();
			$building['cancel_refund'] = CampusConstructionService::calculateCancelRefund($building);
			$building['cancel_refund_label'] = getMessage(
				'stadiumenvironment_cancel_refund',
				array(
					$building['cancel_refund_pct'],
					number_format($building['cancel_refund'], 0, ',', ' '),
					getConfig('game_currency', '€')
				)
			);
			$building['campus_asset'] = $this->constructionAssetForSlot($building['campus_slot']);
		} else {
			$building['construction_progress'] = 100;
			$building['construction_remaining_seconds'] = 0;
		}
		return $building;
	}

	private function buildCampusView($teamId, $existingBuildings, $availableBuildings, $now) {
		$slots = $this->baseSlots();
		$activeProjects = array();
		$projectsByCategory = array('fans' => array(), 'stadium' => array(), 'youth' => array(), 'club' => array(), 'special' => array());
		$categoryScores = array('fans' => 0, 'stadium' => 0, 'youth' => 0, 'club' => 0, 'special' => 0);
		$infrastructureValue = 0;
		$effectTotals = array(
			'training' => 0,
			'youthscouting' => 0,
			'tickets' => 0,
			'fanpopularity' => 0,
			'injury' => 0,
			'income_per_home_match' => 0
		);

		foreach ($existingBuildings as $building) {
			$slotKey = $building['campus_slot'];
			if (isset($slots[$slotKey])) {
				$current = isset($slots[$slotKey]['building']) ? $slots[$slotKey]['building'] : null;
				$replace = !$current
					|| (int) $building['campus_level'] > (int) $current['campus_level']
					|| ((int) $building['campus_level'] === (int) $current['campus_level']
						&& !empty($building['under_construction']) && empty($current['under_construction']));
				if ($replace) {
					$slots[$slotKey]['building'] = $building;
					$slots[$slotKey]['state'] = !empty($building['under_construction']) ? 'construction' : 'built';
				}
			}
			$infrastructureValue += (int) $building['campus_points'];
			$categoryScores[$building['campus_category']] += (int) $building['campus_points'];
			if (!empty($building['under_construction'])) {
				$activeProjects[] = $building;
			} else {
				$effectTotals['training'] += (int) ($building['effect_training'] ?? 0);
				$effectTotals['youthscouting'] += (int) ($building['effect_youthscouting'] ?? 0);
				$effectTotals['tickets'] += (int) ($building['effect_tickets'] ?? 0);
				$effectTotals['fanpopularity'] += (int) ($building['effect_fanpopularity'] ?? 0);
				$effectTotals['injury'] += (int) ($building['effect_injury'] ?? 0);
				$effectTotals['income_per_home_match'] += (int) ($building['effect_income'] ?? 0);
			}
		}

		foreach ($availableBuildings as $building) {
			$category = $building['campus_category'];
			if (!isset($projectsByCategory[$category])) {
				$category = 'special';
			}
			$projectsByCategory[$category][] = $building;
			$slotKey = $building['campus_slot'];
			if (isset($slots[$slotKey]) && empty($slots[$slotKey]['building'])) {
				$currentPreview = isset($slots[$slotKey]['preview']) ? $slots[$slotKey]['preview'] : null;
				$isBetterPreview = !$currentPreview
					|| (!empty($building['can_build']) && empty($currentPreview['can_build']))
					|| ((bool) !empty($building['can_build']) === (bool) !empty($currentPreview['can_build'])
						&& (int) $building['campus_level'] < (int) $currentPreview['campus_level']);
				if ($isBetterPreview) {
					$slots[$slotKey]['preview'] = $building;
					$slots[$slotKey]['state'] = !empty($building['can_build']) ? 'available' : 'locked';
				}
			}
		}

		$stadiumSlot = $this->buildStadiumSlot($teamId);
		if ($stadiumSlot) {
			$slots['STADIUM']['building'] = $stadiumSlot;
			$slots['STADIUM']['state'] = 'built';
			$infrastructureValue += (int) $stadiumSlot['campus_points'];
			$categoryScores['stadium'] += (int) $stadiumSlot['campus_points'];
		}

		$totalSlots = count($slots);
		$filledSlots = 0;
		foreach ($slots as $slot) {
			if (!empty($slot['building'])) {
				$filledSlots++;
			}
		}
		$campusLevel = max(1, min(20, (int) floor($infrastructureValue / 500) + 1));
		foreach ($slots as $slotKey => $slot) {
			if (empty($slot['building']) && empty($slot['preview'])) {
				$slots[$slotKey]['state'] = $campusLevel >= (int) $slot['unlock_level'] ? 'empty' : 'locked';
			}
			$slots[$slotKey]['asset'] = $this->assetForSlotState($slots[$slotKey]);
		}
		$buildoutStatus = (int) round($filledSlots / max(1, $totalSlots) * 100);
		$categories = $this->categories($categoryScores, $projectsByCategory);

		return array(
			'slots' => array_values($slots),
			'categories' => $categories,
			'activeProjects' => $activeProjects,
			'infrastructureValue' => $infrastructureValue,
			'campusLevel' => $campusLevel,
			'buildoutStatus' => $buildoutStatus,
			'occupiedSlots' => $filledSlots,
			'totalSlots' => $totalSlots,
			'activeProjectCount' => count($activeProjects),
			'effectTotals' => $effectTotals
		);
	}

	private function translate($value) {
		$value = (string) $value;
		return (strlen($value) && hasMessage($value)) ? getMessage($value) : $value;
	}

	private function buildStadiumSlot($teamId) {
		if (!class_exists('StadiumsDataService')) {
			return null;
		}
		$stadium = StadiumsDataService::getStadiumByTeamId($this->_websoccer, $this->_db, $teamId);
		if (!$stadium) {
			return null;
		}
		$capacity = (int) (isset($stadium['places_stands']) ? $stadium['places_stands'] : 0)
			+ (int) (isset($stadium['places_seats']) ? $stadium['places_seats'] : 0)
			+ (int) (isset($stadium['places_stands_grand']) ? $stadium['places_stands_grand'] : 0)
			+ (int) (isset($stadium['places_seats_grand']) ? $stadium['places_seats_grand'] : 0)
			+ (int) (isset($stadium['places_vip']) ? $stadium['places_vip'] : 0);
		$level = min(20, max(1, (int) ceil($capacity / 4000)));
		return array(
			'id' => 0,
			'display_name' => strlen((string) (isset($stadium['name']) ? $stadium['name'] : '')) ? (string) $stadium['name'] : 'Stadion',
			'display_description' => number_format($capacity, 0, ',', ' ') . ' Plätze',
            'capacity' => $capacity,
			'campus_slot' => 'STADIUM',
			'campus_category' => 'stadium',
			'campus_icon' => 'fa fa-circle-o',
			'campus_level' => $level,
			'campus_points' => max(150, $level * 35),
			'campus_phase' => $this->phaseForLevel($level),
			'campus_tier_label' => $this->tierLabel('STADIUM', $this->phaseForLevel($level)),
			'campus_asset' => $this->assetForSlot('STADIUM', $this->phaseForLevel($level)),
			'picture' => (string) (isset($stadium['picture']) ? $stadium['picture'] : ''),
			'effect_income' => 0,
			'effect_training' => 0,
			'effect_youthscouting' => 0,
			'effect_tickets' => 0,
			'effect_fanpopularity' => 0,
			'effect_injury' => 0,
			'construction_progress' => 100
		);
	}

	private function baseSlots() {
		return array(
			'TRAINING_CENTER' => array('slot' => 'TRAINING_CENTER', 'label' => 'Trainingszentrum', 'x' => 23.5, 'y' => 22.5, 'w' => 190, 'h' => 52, 'asset_w_pct' => 26, 'construction_w_pct' => 24, 'state' => 'empty', 'category' => 'youth', 'icon' => 'fa fa-line-chart', 'unlock_level' => 1),
			'YOUTH_CENTER' => array('slot' => 'YOUTH_CENTER', 'label' => 'Jugendzentrum', 'x' => 63, 'y' => 18, 'w' => 180, 'h' => 52, 'asset_w_pct' => 23, 'construction_w_pct' => 22, 'state' => 'empty', 'category' => 'youth', 'icon' => 'fa fa-users', 'unlock_level' => 2),
			'FANSHOP' => array('slot' => 'FANSHOP', 'label' => 'Fanshop', 'x' => 17.5, 'y' => 58.5, 'w' => 150, 'h' => 50, 'asset_w_pct' => 18, 'construction_w_pct' => 18, 'state' => 'empty', 'category' => 'fans', 'icon' => 'fa fa-shopping-cart', 'unlock_level' => 3),
			'CATERING' => array('slot' => 'CATERING', 'label' => 'Catering', 'x' => 76, 'y' => 55.5, 'w' => 145, 'h' => 50, 'asset_w_pct' => 19, 'construction_w_pct' => 19, 'state' => 'empty', 'category' => 'fans', 'icon' => 'fa fa-cutlery', 'unlock_level' => 4),
			'STADIUM' => array('slot' => 'STADIUM', 'label' => 'Stadion', 'x' => 50, 'y' => 56, 'w' => 170, 'h' => 52, 'asset_w_pct' => 18, 'construction_w_pct' => 17, 'state' => 'empty', 'category' => 'stadium', 'icon' => 'fa fa-camera', 'unlock_level' => 1),
			'MUSEUM' => array('slot' => 'MUSEUM', 'label' => 'Museum', 'x' => 32.5, 'y' => 78.5, 'w' => 150, 'h' => 48, 'asset_w_pct' => 24, 'construction_w_pct' => 22, 'state' => 'empty', 'category' => 'special', 'icon' => 'fa fa-university', 'unlock_level' => 5),
			'VIP_LOUNGE' => array('slot' => 'VIP_LOUNGE', 'label' => 'VIP-Lounge', 'x' => 84, 'y' => 39, 'w' => 145, 'h' => 50, 'asset_w_pct' => 22, 'construction_w_pct' => 21, 'state' => 'empty', 'category' => 'club', 'icon' => 'fa fa-star', 'unlock_level' => 6),
			'MEDIA_CENTER' => array('slot' => 'MEDIA_CENTER', 'label' => 'Medienzentrum', 'x' => 61, 'y' => 79.5, 'w' => 175, 'h' => 48, 'asset_w_pct' => 21, 'construction_w_pct' => 21, 'state' => 'empty', 'category' => 'club', 'icon' => 'fa fa-newspaper-o', 'unlock_level' => 7),
			'HOTEL' => array('slot' => 'HOTEL', 'label' => 'Vereinshotel', 'x' => 84, 'y' => 58, 'w' => 155, 'h' => 50, 'asset_w_pct' => 21, 'construction_w_pct' => 21, 'state' => 'empty', 'category' => 'club', 'icon' => 'fa fa-bed', 'unlock_level' => 8),
			'PARKING' => array('slot' => 'PARKING', 'label' => 'Parkhaus', 'x' => 88, 'y' => 79, 'w' => 140, 'h' => 48, 'asset_w_pct' => 19, 'construction_w_pct' => 19, 'state' => 'empty', 'category' => 'fans', 'icon' => 'fa fa-product-hunt', 'unlock_level' => 10),
			'SCOUTING_CENTER' => array('slot' => 'SCOUTING_CENTER', 'label' => 'Scouting', 'x' => 18, 'y' => 81, 'w' => 140, 'h' => 48, 'asset_w_pct' => 17, 'construction_w_pct' => 16, 'state' => 'empty', 'category' => 'youth', 'icon' => 'fa fa-search', 'unlock_level' => 9),
			'SPONSOR_CENTER' => array('slot' => 'SPONSOR_CENTER', 'label' => 'Sponsoren', 'x' => 84, 'y' => 25, 'w' => 140, 'h' => 48, 'asset_w_pct' => 17, 'construction_w_pct' => 16, 'state' => 'empty', 'category' => 'club', 'icon' => 'fa fa-briefcase', 'unlock_level' => 6)
		);
	}

	private function categories($scores, $projectsByCategory) {
		$defs = array(
			'fans' => 'Fans',
			'stadium' => 'Stadion',
			'youth' => 'Nachwuchs',
			'club' => 'Verein',
			'special' => 'Spezial'
		);
		$categories = array();
		foreach ($defs as $key => $label) {
			$categories[] = array(
				'key' => $key,
				'label' => $label,
				'score' => min(100, (int) round(((int) $scores[$key]) / 12)),
				'projects' => $projectsByCategory[$key]
			);
		}
		return $categories;
	}

	private function detectSlot($building) {
		$name = strtolower($this->translate($building['name']));
		$area = strtolower((string) (isset($building['infra_area']) ? $building['infra_area'] : ''));
		$areaSlots = array(
			'stadium' => 'STADIUM', 'training' => 'TRAINING_CENTER', 'youth' => 'YOUTH_CENTER',
			'fanshop' => 'FANSHOP', 'catering' => 'CATERING', 'museum' => 'MUSEUM',
			'vip' => 'VIP_LOUNGE', 'media' => 'MEDIA_CENTER', 'hotel' => 'HOTEL',
			'parking' => 'PARKING', 'transport' => 'PARKING', 'scouting' => 'SCOUTING_CENTER',
			'sponsor' => 'SPONSOR_CENTER'
		);
		if (isset($areaSlots[$area])) return $areaSlots[$area];
		if (strpos($name, 'training') !== false) return 'TRAINING_CENTER';
		if (strpos($name, 'jugend') !== false || strpos($name, 'akadem') !== false || strpos($name, 'internat') !== false) return 'YOUTH_CENTER';
		if (strpos($name, 'fan') !== false && strpos($name, 'shop') !== false) return 'FANSHOP';
		if (strpos($name, 'catering') !== false || strpos($name, 'gastronomie') !== false) return 'CATERING';
		if (strpos($name, 'museum') !== false || strpos($name, 'hall of fame') !== false) return 'MUSEUM';
		if (strpos($name, 'vip') !== false || strpos($name, 'loge') !== false || strpos($name, 'business') !== false) return 'VIP_LOUNGE';
		if (strpos($name, 'medien') !== false || strpos($name, 'media') !== false || $area === 'media') return 'MEDIA_CENTER';
		if (strpos($name, 'hotel') !== false) return 'HOTEL';
		if (strpos($name, 'park') !== false || $area === 'parking' || $area === 'transport') return 'PARKING';
		if (strpos($name, 'scout') !== false) return 'SCOUTING_CENTER';
		if (strpos($name, 'sponsor') !== false) return 'SPONSOR_CENTER';
		if ($area === 'floodlight' || $area === 'security' || strpos($name, 'flutlicht') !== false || strpos($name, 'sicher') !== false || strpos($name, 'video') !== false || strpos($name, 'dach') !== false) return 'STADIUM';
		return 'SPONSOR_CENTER';
	}

	private function detectCategory($building, $slot) {
		if (in_array($slot, array('FANSHOP', 'CATERING', 'PARKING'))) return 'fans';
		if (in_array($slot, array('STADIUM'))) return 'stadium';
		if (in_array($slot, array('TRAINING_CENTER', 'YOUTH_CENTER', 'SCOUTING_CENTER'))) return 'youth';
		if (in_array($slot, array('VIP_LOUNGE', 'MEDIA_CENTER', 'HOTEL', 'SPONSOR_CENTER'))) return 'club';
		return 'special';
	}

	private function detectLevel($building) {
		$level = isset($building['infra_level']) ? (int) $building['infra_level'] : 0;
		if ($level > 0) return min(20, $level);
		$score = 1 + (int) $building['effect_training'] + (int) $building['effect_youthscouting'] + (int) $building['effect_tickets'] + (int) $building['effect_fanpopularity'] + (int) $building['effect_injury'];
		$score += (int) floor(abs((int) $building['effect_income']) / 50000);
		$score += (int) floor(max(0, (int) $building['costs']) / 2500000);
		return max(1, min(20, $score));
	}

	private function phaseForLevel($level) {
		if ($level >= 15) return 4;
		if ($level >= 10) return 3;
		if ($level >= 5) return 2;
		return 1;
	}

	private function tierLabel($slot, $phase) {
		$labels = array(
			'STADIUM' => array(1 => 'Kleines Stadion', 2 => 'Größeres Stadion', 3 => 'Moderne Arena', 4 => 'Internationale Arena'),
			'TRAINING_CENTER' => array(1 => 'Trainingsplatz', 2 => 'Kleines Gebäude', 3 => 'Trainingszentrum', 4 => 'Elite Campus'),
			'YOUTH_CENTER' => array(1 => 'Baugrundstück', 2 => 'Jugendhaus', 3 => 'Nachwuchsakademie', 4 => 'Elite Akademie'),
			'FANSHOP' => array(1 => 'Verkaufsstand', 2 => 'Shop', 3 => 'Großer Fanshop', 4 => 'Megastore')
		);
		if (isset($labels[$slot][$phase])) {
			return $labels[$slot][$phase];
		}
		return $phase === 4 ? 'Top-Ausbau' : ($phase === 3 ? 'Ausgebaut' : ($phase === 2 ? 'Entwickelt' : 'Basis'));
	}

	private function iconForSlot($slot) {
		$slots = $this->baseSlots();
		return isset($slots[$slot]) ? $slots[$slot]['icon'] : 'fa fa-building';
	}

	private function assetForSlotState($slot) {
		if (!empty($slot['building'])) {
			return $slot['building']['campus_asset'];
		}
		if (!empty($slot['preview'])) {
			return $slot['preview']['campus_asset'];
		}
		return $slot['state'] === 'locked'
			? 'img/assets/campus/plots/asset_locked_plot.webp'
			: 'img/assets/campus/plots/asset_empty_plot.webp';
	}

	private function assetForSlot($slot, $phase) {
		$folders = array(
			'STADIUM' => 'stadium',
			'TRAINING_CENTER' => 'training',
			'YOUTH_CENTER' => 'youth',
			'FANSHOP' => 'fanshop',
			'CATERING' => 'catering',
			'VIP_LOUNGE' => 'vip',
			'HOTEL' => 'hotel',
			'MEDIA_CENTER' => 'media',
			'MUSEUM' => 'museum',
			'PARKING' => 'parking',
			'SCOUTING_CENTER' => 'scouting',
			'SPONSOR_CENTER' => 'sponsor'
		);
		if (!isset($folders[$slot])) {
			return 'img/assets/campus/plots/asset_empty_plot.webp';
		}
		$folder = $folders[$slot];
		return 'img/assets/campus/' . $folder . '/asset_' . $folder . '_lvl' . max(1, min(4, (int) $phase)) . '.webp';
	}

	private function constructionAssetForSlot($slot) {
		if (in_array($slot, array('STADIUM', 'HOTEL', 'PARKING'))) {
			return 'img/assets/campus/construction/asset_construction_large.webp';
		}
		if (in_array($slot, array('TRAINING_CENTER', 'YOUTH_CENTER', 'VIP_LOUNGE', 'MEDIA_CENTER', 'MUSEUM', 'SPONSOR_CENTER'))) {
			return 'img/assets/campus/construction/asset_construction_medium.webp';
		}
		return 'img/assets/campus/construction/asset_construction_small.webp';
	}

}

?>
