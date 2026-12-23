<?php

require_once __DIR__.'/../services/RmdCommunityAwards.class.php';
require_once __DIR__.'/../services/RmdAwardResults.class.php';
require_once __DIR__.'/../services/RmdAwardBallotPresentation.class.php';
require_once __DIR__.'/../services/FmtvAwardArtwork.class.php';
require_once __DIR__.'/../services/RmdCeremonyViews.class.php';

class CommunityAwardsModel implements IModel {
    private DbConnection $db;
    private WebSoccer $website;

    public function __construct($db, $i18n, $websoccer) {
        $this->db = $db;
        $this->website = $websoccer;
    }

    public function renderView() { return true; }

    public function getTemplateParameters() {
        $result = ['showGlobalSidebar'=>false, 'showDefaultPageHeading'=>false, 'awards_ready'=>false,'portalSections'=>RmdAwardPortal::sections()];
        if (!RmdCommunityAwards::ready($this->db)) return $result;
        $now = time();
        $userId = (int)$this->website->getUser()->id;
        $rows = RmdCommunityAwards::query($this->db, 'SELECT A.*, S.name AS season, L.name AS league
            FROM rmd_award_ballot A LEFT JOIN season_cycle S ON S.id=A.season_id LEFT JOIN liga L ON L.id=A.league_id
            WHERE A.released=1 ORDER BY A.starts_at DESC, A.id DESC');
        $pages = ['active'=>'Aktive Abstimmungen', 'upcoming'=>'Kommende Awards', 'winners'=>'Gewinner & Archiv'];
        $tab = $_GET['tab'] ?? '';
        if (!is_string($tab) || !isset($pages[$tab])) $tab = 'active';
        $selectedId = filter_var($_POST['award_id'] ?? $_GET['id'] ?? null, FILTER_VALIDATE_INT);
        $filters = [];
        $selected = null;
        $ballots = [];
        $artwork=[];
        $addTrophy=function(array $row) use (&$artwork): array {
            $league=(int)$row['league_id'];
            $artwork[$league]??=FmtvAwardArtwork::forScope($this->db,'league',$league,true);
            $row['trophy']=$artwork[$league][$row['category']]??'';
            return $row;
        };
        foreach ($rows as $ballot) {
            $ballot=$addTrophy($ballot);
            $ballot['category_label'] = RmdCommunityAwards::CATEGORIES[$ballot['category']] ?? $ballot['title'];
            $ballot['scope_label'] = $ballot['league'] ?: ($ballot['country'] ?: 'Alle Ligen');
            $ballot['tab'] = $now < $ballot['starts_at'] ? 'upcoming' : ($now < $ballot['ends_at'] ? 'active' : 'winners');
            foreach (['season_id'=>'season','league_id'=>'league','country'=>'country','category'=>'category_label'] as $key=>$label) {
                if ($ballot[$label]) $filters[$key][$ballot[$key]] = $ballot[$label];
            }
            if ($selectedId === (int)$ballot['id']) $selected = $ballot;
            $ballots[] = $ballot;
        }
        if (($_GET['section']??'')==='voting' || (isset($_GET['tab']) && !$selectedId)) {
            $q=fn($sql,$args=[])=>RmdCommunityAwards::query($this->db,$sql,$args);
            $counts=array_column($q('SELECT C.ballot_id,COUNT(*) AS total FROM rmd_award_candidate C
                JOIN rmd_award_ballot A ON A.id=C.ballot_id AND A.released=1 GROUP BY C.ballot_id'),'total','ballot_id');
            $saved=$userId>0 ? array_fill_keys(array_column($q('SELECT ballot_id FROM rmd_award_vote WHERE user_id=?',[$userId]),'ballot_id'),true) : [];
            $hasHybrid=RmdHybridAwards::ready($this->db);
            $hasResults=RmdAwardResults::ready($this->db);
            $hybrid=$hasHybrid ? array_column($q('SELECT ballot_id,manager_weight FROM rmd_award_hybrid'),'manager_weight','ballot_id') : [];
            $electors=$hasHybrid && $userId>0 ? array_fill_keys(array_column($q('SELECT ballot_id FROM rmd_award_elector WHERE user_id=?',[$userId]),'ballot_id'),true) : [];
            $closed=$hasResults ? array_fill_keys(array_column($q('SELECT ballot_id FROM rmd_award_closed'),'ballot_id'),true) : [];
            foreach ($ballots as &$row) {
                $id=(int)$row['id'];
                $row['nominee_count']=$row['tab']==='upcoming'?null:($counts[$id]??0);
                $row['saved']=isset($saved[$id]);
                $row['eligible']=$userId>0 && (!isset($hybrid[$id]) || ($hybrid[$id] && isset($electors[$id])))
                    && RmdCommunityAwards::eligible($this->db,$row,$userId);
                $row['public_result']=$row['tab']==='winners' && (!($hasResults) || isset($closed[$id]))
                    && $now>=$row['publish_at'] && RmdAwardGala::revealed($this->db,$row,$now);
            }
            unset($row);
            return array_replace($result,['awards_ready'=>true,'portalSection'=>'ballots','award_guest'=>$userId<1,
                'voteDesk'=>RmdAwardPortal::voteDesk($ballots,$_GET)]);
        }
        if ($selected) $tab = $selected['tab'];
        $filterValues = [];
        foreach ($filters as $key=>$options) {
            $value = $_GET[$key] ?? null;
            if (is_string($value) && isset($options[$value])) $filterValues[$key] = $value;
        }
        if (($_GET['section']??'')==='overview' || (!isset($_GET['tab']) && !$selectedId)) {
            $votes=[];
            $voted=[];
            $nominees=[];
            $open=array_values(array_filter($ballots,static fn($ballot)=>$ballot['tab']==='active'));
            $personalIds=$userId>0 ? array_fill_keys(array_column(RmdCommunityAwards::query($this->db,
                'SELECT ballot_id FROM rmd_award_vote WHERE user_id=?',[$userId]),'ballot_id'),true) : [];
            if ($userId>0) {
                $nominees=RmdCommunityAwards::query($this->db,'SELECT A.id,A.title,A.category,A.league_id,C.name_snapshot,L.name AS league
                    FROM rmd_award_ballot A JOIN rmd_award_candidate C ON C.ballot_id=A.id LEFT JOIN liga L ON L.id=A.league_id
                    WHERE A.released=1 AND A.starts_at<=? AND A.ends_at>? AND (C.owner_id=? OR C.other_owner_id=?)
                    ORDER BY A.ends_at,C.id LIMIT 15',[$now,$now,$userId,$userId]);
            }
            $nominees=array_map($addTrophy,$nominees);
            foreach ($open as $ballot) {
                if (isset($personalIds[$ballot['id']])) {
                    $voted[]=$ballot;
                    continue;
                }
                if (!RmdCommunityAwards::eligible($this->db,$ballot,$userId)) continue;
                $hybrid=RmdHybridAwards::snapshot($this->db,(int)$ballot['id']);
                if (!$hybrid || ($hybrid['manager_weight'] && RmdHybridAwards::listsUser($this->db,$hybrid,$userId))) $votes[]=$ballot;
            }
            $ceremonies=RmdCeremonyViews::payload($this->db,0,'');
            $winners=array_map($addTrophy,RmdAwardResults::winners($this->db,$now));
            return array_replace($result,['awards_ready'=>true,'portalSection'=>'overview',
                'portalOverview'=>RmdAwardPortal::overview($votes,$ceremonies['events']??[],$winners,$voted),
                'portalRecentlyReleased'=>RmdAwardPortal::recentAwards($this->db),
                'portalOpen'=>$open,'portalNews'=>RmdAwardPortal::news($this->db),'portalNominees'=>$nominees,'award_guest'=>$userId<1]);
        }
        $activeCount = count(array_filter($ballots, static fn($a) => $a['tab'] === 'active'));
        $visible = array_values(array_filter($ballots, static function ($a) use ($tab, $filterValues) {
            if ($a['tab'] !== $tab) return false;
            foreach ($filterValues as $key=>$value) if ((string)$a[$key] !== $value) return false;
            return true;
        }));
        if (!isset($_GET['id']) && !isset($_POST['award_id'])) $selected ??= $visible[0] ?? null;
        $candidates = [];
        $personal = null;
        $canVote = false;
        $remaining = [];
        $jury = null;
        $final = null;
        $personalRanks = [];
        $brand = [];
        $publishedBallots = [];
        $trophy = '';
        if ($selected) {
            $id = (int)$selected['id'];
            $leagueId = (int)$selected['league_id'];
            $brand = FmtvAwardArtwork::leagueBrand($this->db,$leagueId);
            $trophy = $selected['trophy'];
            $candidates = RmdCommunityAwards::candidates($this->db, $selected, $now);
            $hybrid = RmdHybridAwards::snapshot($this->db,$id);
            $revealed = $now >= max($selected['ends_at'],$selected['publish_at']) && RmdAwardGala::revealed($this->db,$selected,$now);
            if ($hybrid) {
                $rules = $hybrid['rules'];
                $weight = (int)$hybrid['manager_weight'];
                $jury = ['mode'=>!empty($rules['ranked'])?'Top 3 · 5 / 3 / 1':($weight === 100 ? 'Community' : ($weight === 0 ? 'Journalistenjury' : 'Hybrid')),
                    'community_only'=>!empty($rules['community_only']),'ranked'=>!empty($rules['ranked']),
                    'electorate'=>(int)$hybrid['electorate'],'jury_count'=>$weight < 100 ? $rules['jury_count'] : 0,
                    'reserve'=>$weight === 100 ? $rules['jury_count'] : 0,'manager_weight'=>$weight,'jury_weight'=>100-$weight,
                    'min_turnout'=>$rules['min_turnout'],'min_votes'=>$rules['min_votes'],'small_from'=>$rules['small_from'],
                    'medium_from'=>$rules['medium_from'],'small_weight'=>$rules['small_weight'],'medium_weight'=>$rules['medium_weight'],
                    'transfer_conflict'=>$rules['transfer_conflict'],'missing_jury'=>$rules['missing_jury']];
                $final = $revealed ? $hybrid['final'] : null;
                if ($final && $jury['ranked']) $publishedBallots=RmdRatedLeagueVoting::publishedBallots($this->db,$selected,$hybrid,$now);
                $jury['publish_manager_ballots']=!empty($rules['publish_manager_ballots']);
                $jury['jury_shortfall']=$rules['jury_shortfall']??0;
            }
            if ($revealed && RmdAwardResults::ready($this->db) && (!$hybrid || $final)) {
                $archived = RmdCommunityAwards::query($this->db,'SELECT C.*,R.votes,R.winner,R.prize_booked
                    FROM rmd_award_result R JOIN rmd_award_candidate C ON C.id=R.candidate_id
                    WHERE R.ballot_id=? ORDER BY R.votes DESC,C.id',[$id]);
                if ($archived) $candidates = $archived;
            }
            $personal = $userId > 0 ? RmdCommunityAwards::query($this->db,
                'SELECT candidate_id FROM rmd_award_vote WHERE ballot_id=? AND user_id=?', [$id,$userId])[0]['candidate_id'] ?? null : null;
            if ($personal && !empty($jury['ranked'])) {
                $saved = RmdCommunityAwards::query($this->db,
                    'SELECT ranks FROM rmd_award_ranked_vote WHERE ballot_id=? AND user_id=?',[$id,$userId])[0]['ranks'] ?? '';
                $personalRanks = json_decode($saved,true) ?: [(int)$personal];
            }
            $canVote = $tab === 'active' && RmdCommunityAwards::eligible($this->db,$selected,$userId)
                && (!$hybrid || ($jury['manager_weight'] > 0 && RmdHybridAwards::listsUser($this->db,$hybrid,$userId)));
            $scores = $final ? array_column($final['scores'],null,'id') : [];
            if ($scores) {
                $order = array_flip(array_keys($scores));
                usort($candidates,static fn($a,$b) => $order[$a['id']] <=> $order[$b['id']]);
            }
            $minutes = max(0, (int)ceil(($selected['ends_at'] - $now) / 60));
            $remaining = ['Tage'=>intdiv($minutes, 1440), 'Std.'=>intdiv($minutes % 1440,60), 'Min.'=>$minutes % 60];
            $highest = (int)($candidates[0]['votes'] ?? 0);
            $people = array_column(RmdAwardPortal::portraits($this->db,['ranking'=>$hybrid['rules']['ranked_candidates']??[]])['ranking'],null,'id');
            foreach ($candidates as &$candidate) {
                $candidate['conflict_reason'] = RmdHybridAwards::conflictReason($selected,$candidate,$userId,$hybrid);
                $candidate['own'] = $candidate['conflict_reason'] !== '';
                $candidate['winner'] = $final ? $final['winner'] === (int)$candidate['id']
                    : ($highest > 0 && (int)($candidate['votes'] ?? 0) === $highest);
                $candidate['score'] = $scores[$candidate['id']] ?? null;
                $candidate['name_snapshot'] = RmdCommunityAwards::displayName($selected,$candidate);
                if (str_starts_with($selected['category'],'coach_') && empty($jury['ranked'])) {
                    $candidate['details_snapshot'] = '';
                }
                $logo = $candidate['club_logo'];
                $candidate['logo_url'] = $logo && basename($logo) === $logo && is_file(BASE_FOLDER.'/uploads/club/'.$logo)
                    ? rtrim(getConfig('context_root'),'/').'/uploads/club/'.rawurlencode($logo) : '';
                $candidate = RmdAwardBallotPresentation::candidate($candidate,$people[$candidate['id']] ?? [],$selected['category']);
                unset($candidate['owner_id'], $candidate['other_owner_id']);
            }
            unset($candidate);
        }
        return array_replace($result, [
            'awards_ready'=>true,'award_tabs'=>$pages,'award_tab'=>$tab,'award_active_count'=>$activeCount,
            'award_filters'=>$filters,'award_filter_values'=>$filterValues,
            'award_list'=>$visible,'award'=>$selected,'award_candidates'=>$candidates,'award_personal'=>$personal,
            'award_personal_ranks'=>$personalRanks,
            'award_league_ranking'=>$final && !empty($jury['ranked']) ? RmdAwardBallotPresentation::ranking($candidates,$final['method']==='ranked') : [],
            'award_rank_fields'=>RmdAwardBallotPresentation::fields($candidates,$personalRanks),
            'award_brand'=>$brand,'award_trophy'=>$trophy,
            'award_published_ballots'=>$publishedBallots,
            'award_ballot_summary'=>$final && !empty($jury['ranked']) ? RmdAwardPortal::result([], $publishedBallots,true) : [],
            'award_jury'=>$jury,'award_final'=>$final,'award_eligible'=>$canVote,'award_countdown'=>$remaining,'award_guest'=>$userId < 1,
            'award_csrf'=>$userId > 0 ? ($_SESSION['rmd_awards_csrf'] ??= bin2hex(random_bytes(24))) : '',
        ]);
    }
}
