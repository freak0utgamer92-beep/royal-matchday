<?php

require_once __DIR__.'/../services/RmdTeamCenter.class.php';
require_once __DIR__.'/../services/RmdImportReviews.class.php';
require_once __DIR__.'/../services/RmdTeamReviews.class.php';
require_once __DIR__.'/../services/RmdEditorial.class.php';

class TeamCenterModel implements IModel {
    private DbConnection $db;
    private WebSoccer $website;

    public function __construct($db, $i18n, $websoccer) {
        $this->db = $db;
        $this->website = $websoccer;
    }

    public function renderView() { return true; }

    public function getTemplateParameters() {
        $user = $this->website->getUser();
        $userId = (int)$user->id;
        $now = time();
        $ready = $userId > 0 && RmdTeamCenter::ready($this->db);
        $assignments = $ready ? RmdTeamCenter::active($this->db,$userId,$now) : [];
        $isAdmin = $userId > 0 && $user->isAdmin();
        if (!$isAdmin && !$assignments) {
            http_response_code(403);
            throw new AccessDeniedException('Dieses Konto hat keine aktive TeamCenter-Zuweisung.');
        }
        $tasks = [];
        if ($assignments) {
            $ids = array_column($assignments,'id');
            $marks = implode(',',array_fill(0,count($ids),'?'));
            $import = RmdImportReviews::ready($this->db);
            $fields = $import ? ',R.status AS import_status,R.feedback AS import_feedback,V.name AS import_club' : '';
            $join = $import ? 'LEFT JOIN rmd_import_review R ON T.id=R.task_id LEFT JOIN verein V ON V.id=R.club_id' : '';
            $tasks = RmdSpotlightService::query($this->db, "SELECT T.* $fields FROM rmd_team_task T $join
                WHERE T.assignment_id IN ($marks) ORDER BY T.completed_at<>0,T.due_at=0,T.due_at,T.id DESC", $ids);
        }
        if (RmdMatchdayTask::ready($this->db)) foreach($tasks as &$task) {
            $report=RmdSpotlightService::query($this->db,'SELECT L.*,M.channel FROM competition_auto_news_log L LEFT JOIN home_shoutbox_message M ON M.id=L.chat_message_id WHERE L.task_id=?',[(int)$task['id']])[0]??null;
            if ($report) {$report['news_id']=(int)substr($report['news_ref'],7);$task['report']=$report;}
        }
        unset($task);
        foreach ($assignments as &$assignment) {
            $assignment['label'] = RmdTeamCenter::ROLES[$assignment['team_role']][0];
            $assignment['description'] = RmdTeamCenter::ROLES[$assignment['team_role']][1];
            $assignment['leagues'] = RmdTeamCenter::leagues($this->db,$assignment);
            $assignment['next_matchday'] = $assignment['team_role']==='league_editor'
                ? RmdTeamCenter::matchday($this->db,(int)$assignment['league_id']) : [];
        }
        unset($assignment);
        $reportLeagues=[];foreach($assignments as $assignment) if(in_array($assignment['team_role'],['league_director','league_editor'],true)) $reportLeagues=array_merge($reportLeagues,array_map('intval',array_column($assignment['leagues'],'id')));
        $reports=[];
        if (RmdMatchdayTask::ready($this->db) && ($isAdmin||$reportLeagues)) {
            $filter=$isAdmin?'1=1':"T.scope='league' AND T.scope_id IN (".implode(',',array_unique($reportLeagues)).')';
            $reports=RmdSpotlightService::query($this->db,"SELECT T.*,L.name competition,U.nick editor,M.channel,CAST(SUBSTRING(T.news_ref,8) AS UNSIGNED) news_id FROM competition_auto_news_log T LEFT JOIN liga L ON L.id=T.scope_id LEFT JOIN user U ON U.id=T.editor_user_id LEFT JOIN home_shoutbox_message M ON M.id=T.chat_message_id WHERE T.deadline>0 AND $filter ORDER BY (T.news_ref<>'' AND T.forum_thread_id>0),T.deadline DESC LIMIT 100");
        }
        $_SESSION['rmd_teamcenter_csrf'] ??= bin2hex(random_bytes(32));
        return [
            'showGlobalSidebar'=>false, 'showDefaultPageHeading'=>false,
            'team_admin'=>$isAdmin,'team_roles'=>$assignments,'team_tasks'=>$tasks,'team_reports'=>$reports,
            'team_awards'=>$assignments ? RmdTeamCenter::awardDrafts($this->db,$userId) : [],
            'team_ceremonies'=>in_array('league_director',array_column($assignments,'team_role'),true)
                ? RmdTeamCenter::ceremonies($this->db,$userId,$now) : [],
            'team_reviews'=>$assignments ? RmdTeamReviews::forUser($this->db,$userId) : [],
            'team_editorial'=>$assignments ? RmdEditorial::assignments($this->db,$userId) : [],
            'team_csrf'=>$_SESSION['rmd_teamcenter_csrf'],'team_now'=>$now,
        ];
    }
}
