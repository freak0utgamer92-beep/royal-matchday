<?php

final class PlayerAssessmentReviewQueries {
    private static function query(DbConnection $db,string $sql): array {
        return TrainingCenterService::rows($db,$sql);
    }

    private static function dataSet(DbConnection $db,bool $historicalOnly=false): string {
        static $portraits;
        $portraits??=new WeakMap();
        if (!isset($portraits[$db->connection])) {
            $portraits[$db->connection]=(bool)self::query($db,"SHOW COLUMNS FROM youthplayer LIKE 'portrait_url'");
        }
        $youthPicture=$portraits[$db->connection]?'Y.portrait_url':'NULL';
        $preferSofascore=$historicalOnly?'S.id IS NOT NULL AND H.id IS NULL':'S.id IS NOT NULL';
        $today=gmdate('Y-m-d',getNowAsTimestamp());
        return "WITH roster AS (
            SELECT 'player' AS scope,P.id,TRIM(CONCAT_WS(' ',P.vorname,P.nachname)) AS name,P.verein_id AS club_id,
                IF(P.geburtstag>'1900-01-01',TIMESTAMPDIFF(YEAR,P.geburtstag,'$today'),P.age) AS age,
                P.position_main AS position,P.w_staerke AS strength,P.potenzial AS potential,P.picture,P.transfermarkt_player_id AS tm
                FROM spieler P WHERE P.status=1
            UNION ALL
            SELECT 'youthplayer',Y.id,TRIM(CONCAT_WS(' ',Y.firstname,Y.lastname)),Y.team_id,
                IF(Y.geburtstag>'1900-01-01',TIMESTAMPDIFF(YEAR,Y.geburtstag,'$today'),Y.age),
                Y.position_main,Y.strength,Y.potenzial,$youthPicture,0 FROM youthplayer Y
        ), historical AS (
            SELECT player_id, IF(player_type='youth','youthplayer','player') AS scope,MAX(id) AS id
            FROM core_player_development_run WHERE evaluation_type='initial_assessment' AND status='completed' GROUP BY player_id,player_type
        ), assessments AS (
            SELECT P.*,V.name AS club,V.liga_id AS league_id,L.name AS league,L.land AS country,
            S.id AS sofa,COALESCE(NULLIF(P.tm,0),S.transfermarkt_id,T.tm,0) AS tm_id,
            CASE WHEN $preferSofascore THEN CONCAT('s:',S.id) WHEN H.id IS NOT NULL THEN CONCAT('h:',H.id)
                ELSE CONCAT(IF(P.scope='player','p:','y:'),P.id) END AS case_key,
            CASE WHEN $preferSofascore THEN JSON_EXTRACT(S.result,'$.proposal') ELSE D.result_json END AS proposal,
            COALESCE(S.updated_at,D.finished_at,0) AS assessed_at
            FROM roster P LEFT JOIN verein V ON V.id=P.club_id LEFT JOIN liga L ON L.id=V.liga_id
            LEFT JOIN (SELECT internal_type,internal_id,MIN(CAST(external_id AS UNSIGNED)) AS id
                FROM external_import_mapping WHERE source='sofascore' AND entity_type='player' AND internal_id>0
                GROUP BY internal_type,internal_id HAVING COUNT(*)=1) M ON M.internal_type=P.scope AND M.internal_id=P.id
            LEFT JOIN sofascore_player S ON S.id=M.id
            LEFT JOIN (SELECT internal_type,internal_id,MIN(CAST(external_id AS UNSIGNED)) AS tm
                FROM external_import_mapping WHERE source='transfermarkt' AND entity_type='player' AND internal_id>0
                GROUP BY internal_type,internal_id HAVING COUNT(*)=1) T ON T.internal_type=P.scope AND T.internal_id=P.id
            LEFT JOIN historical H ON H.scope=P.scope AND H.player_id=P.id
            LEFT JOIN core_player_development_run D ON D.id=H.id
        ), valueset AS (
            SELECT A.*,
                CAST(JSON_UNQUOTE(JSON_EXTRACT(A.proposal,'$.strength_proposal')) AS SIGNED) AS proposed,
                CASE WHEN JSON_UNQUOTE(JSON_EXTRACT(A.proposal,'$.review_potential_supported'))='true'
                    THEN CAST(JSON_UNQUOTE(JSON_EXTRACT(A.proposal,'$.potential_proposal')) AS SIGNED) END AS potential_proposed,
                COALESCE(JSON_LENGTH(JSON_EXTRACT(A.proposal,'$.seasons')),0) AS seasons,
                COALESCE(JSON_UNQUOTE(JSON_EXTRACT(A.proposal,'$.review_quality')),
                    IF(JSON_TYPE(A.proposal)='OBJECT' AND COALESCE(JSON_EXTRACT(A.proposal,'$.confidence'),0)>=0.025,'low','insufficient')) AS quality,
                COALESCE(IF(R.updated_at>=A.assessed_at,R.status,NULL),'open') AS review_status
            FROM assessments A LEFT JOIN player_assessment_review R ON BINARY R.case_key=BINARY A.case_key
        ), review_list AS (
            SELECT *,proposed-strength AS difference,
                (ABS(proposed-strength)>=7 OR (proposed>=85 AND age<=18 AND quality<>'high')
                    OR (CAST(JSON_UNQUOTE(JSON_EXTRACT(proposal,'$.potential_proposal')) AS SIGNED)>=93
                        AND (CAST(JSON_UNQUOTE(JSON_EXTRACT(proposal,'$.potential_proposal')) AS SIGNED)-strength>=15 OR quality<>'high'))
                    OR (proposed IS NOT NULL AND COALESCE(JSON_LENGTH(JSON_EXTRACT(proposal,'$.attributes')),0)=0)) AS flagged
            FROM valueset
        )";
    }

    public static function list(DbConnection $db,array $filters,int $page=1,int $limit=35): array {
        $conditions=[];
        foreach (['club_id','league_id','age','strength','proposed','difference','seasons'] as $field) {
            $value=$filters[$field]??'';
            if (is_scalar($value) && preg_match('/^-?\d{1,9}$/D',(string)$value)) $conditions[]="$field=".(int)$value;
        }
        foreach (['country','position','quality','review_status'] as $field) {
            $value=$filters[$field]??'';
            if (is_string($value) && $value!=='') $conditions[]="$field=".TrainingCenterService::quote($db,mb_substr($value,0,80));
        }
        if (($filters['flagged']??'')==='1') $conditions[]='flagged=1';
        if (($filters['flagged']??'')==='0') $conditions[]='COALESCE(flagged,0)=0';
        $source=$filters['source']??'';
        if ($source==='sofascore') $conditions[]='sofa IS NOT NULL';
        if ($source==='transfermarkt') $conditions[]='tm_id>0';
        if ($source==='historical') $conditions[]="case_key LIKE 'h:%'";
        if ($source==='none') $conditions[]='sofa IS NULL AND tm_id=0 AND proposed IS NULL';
        $sort=$filters['sort']??'name';
        if (!in_array($sort,['name','age','club','strength','proposed','difference','quality','assessed_at','review_status'],true)) $sort='name';
        $order=($filters['direction']??'')==='desc'?'DESC':'ASC';
        $where=$conditions?' WHERE '.implode(' AND ',$conditions):'';
        $offset=(max(1,min(10000,$page))-1)*$limit;
        $more=$limit+1;
        $rows=self::query($db,self::dataSet($db,$source==='historical')." SELECT scope,id,name,club_id,club,league,country,age,position,strength,potential,picture,tm_id,
            sofa,case_key,proposed,potential_proposed,seasons,quality,review_status,difference,flagged,assessed_at
            FROM review_list$where ORDER BY $sort $order,scope,id LIMIT $more OFFSET $offset");
        return ['rows'=>array_slice($rows,0,$limit),'more'=>count($rows)>$limit];
    }

    public static function counts(DbConnection $db,int $clubId=0): array {
        $where=$clubId?' WHERE club_id='.$clubId:'';
        return self::query($db,self::dataSet($db)." SELECT COUNT(*) AS players,COALESCE(SUM(sofa IS NOT NULL),0) AS sofa,
            COALESCE(SUM(tm_id>0),0) AS tm,COALESCE(SUM(proposed IS NOT NULL),0) AS proposals,
            COALESCE(SUM(quality='insufficient'),0) AS incomplete,
            COALESCE(SUM(proposed IS NOT NULL AND review_status IN ('open','draft','deferred')),0) AS pending,
            COALESCE(SUM(flagged=1),0) AS flagged,COALESCE(SUM(review_status='approved'),0) AS approved,
            COALESCE(SUM(review_status='rejected'),0) AS rejected,
            COALESCE(SUM(review_status<>'open'),0) AS reviewed,ROUND(AVG(difference),2) AS average_difference FROM review_list$where")[0];
    }

    public static function stats(DbConnection $db): array {
        $buckets=[
            'Stärkeverteilung'=>"CASE WHEN strength<60 THEN '< 60' WHEN strength<70 THEN '60–69' WHEN strength<80 THEN '70–79'
                WHEN strength<85 THEN '80–84' WHEN strength<90 THEN '85–89' WHEN strength<93 THEN '90–92' ELSE '93+' END",
            'Stärkedifferenz'=>"CASE WHEN difference IS NULL THEN 'Kein Vorschlag' WHEN difference<=-7 THEN '−7 oder weniger'
                WHEN difference<0 THEN '−6 bis −1' WHEN difference=0 THEN '0' WHEN difference<7 THEN '+1 bis +6' ELSE '+7 oder mehr' END",
            'Position'=>"COALESCE(NULLIF(position,''),'Unbekannt')",
            'Liga'=>"COALESCE(league,'Ohne Liga')",
            'Alter'=>"CASE WHEN age<18 THEN 'U18' WHEN age<22 THEN '18–21' WHEN age<28 THEN '22–27' WHEN age<33 THEN '28–32' ELSE '33+' END",
            'Quelle und Datenqualität'=>"CONCAT(IF(sofa IS NOT NULL,'Sofascore',IF(case_key LIKE 'h:%','Historische Engine',IF(tm_id>0,'Transfermarkt','Ohne Quelle'))),' / ',
                CASE quality WHEN 'high' THEN 'Hoch' WHEN 'medium' THEN 'Mittel' WHEN 'low' THEN 'Niedrig' ELSE 'Unzureichend' END)",
        ];
        $parts=[];
        $order=0;
        foreach ($buckets as $label=>$expression) {
            $name=TrainingCenterService::quote($db,$label);
            $parts[]="SELECT $order AS sort_order,$name AS category,$expression AS label,COUNT(*) AS total,COUNT(proposed) AS proposals,
                SUM(review_status='approved') AS approved FROM review_list GROUP BY label";
            $order++;
        }
        return self::query($db,self::dataSet($db).' '.implode(' UNION ALL ',$parts).' ORDER BY sort_order,label');
    }

    public static function options(DbConnection $db): array {
        return [
            'clubs'=>self::query($db,'SELECT V.id,V.name,L.name AS league FROM verein V LEFT JOIN liga L ON L.id=V.liga_id ORDER BY V.name,V.id'),
            'leagues'=>self::query($db,"SELECT id,name,land FROM liga ORDER BY land,name"),
            'countries'=>self::query($db,"SELECT DISTINCT land FROM liga WHERE land IS NOT NULL AND land<>'' ORDER BY land"),
        ];
    }

    public static function conflicts(DbConnection $db,int $page=1,int $limit=35): array {
        $offset=(max(1,min(10000,$page))-1)*$limit;
        $where="NOT EXISTS(SELECT 1 FROM external_import_mapping M WHERE M.source='sofascore' AND M.entity_type='player'
            AND M.external_id COLLATE utf8mb4_unicode_ci=CAST(S.id AS CHAR CHARACTER SET utf8mb4) COLLATE utf8mb4_unicode_ci
            AND M.internal_id>0)
            OR COALESCE(JSON_UNQUOTE(JSON_EXTRACT(S.result,'$.status')),'unmapped')<>'linked'";
        $rows=self::query($db,"SELECT S.id,S.name,S.birthday,S.transfermarkt_id,S.profile,S.result,COALESCE(R.status,'open') AS review_status
            FROM sofascore_player S LEFT JOIN player_assessment_review R ON BINARY R.case_key=BINARY CONCAT('s:',S.id)
            WHERE $where ORDER BY S.updated_at DESC,S.id DESC LIMIT ".($limit+1)." OFFSET $offset");
        $count=self::query($db,"SELECT COUNT(*) AS total FROM sofascore_player S WHERE $where")[0]['total'];
        return ['rows'=>array_slice($rows,0,$limit),'more'=>count($rows)>$limit,'total'=>(int)$count];
    }

    public static function logs(DbConnection $db,int $page=1,int $limit=35,string $filter=''): array {
        $offset=(max(1,min(10000,$page))-1)*$limit;
        $where=$filter!==''?'WHERE action='.TrainingCenterService::quote($db,$filter):'';
        $rows=self::query($db,"SELECT id,case_key,admin_name,action,mode,reason,created_at,player_id,
            JSON_UNQUOTE(JSON_EXTRACT(data,'$.name')) AS player_name,JSON_UNQUOTE(JSON_EXTRACT(data,'$.error')) AS error
            FROM player_assessment_review_log $where ORDER BY id DESC LIMIT ".($limit+1)." OFFSET $offset");
        return ['rows'=>array_slice($rows,0,$limit),'more'=>count($rows)>$limit];
    }

    public static function activity(DbConnection $db): array {
        $imports=self::query($db,"SELECT id,created_at,applied_count,status FROM external_import_queue WHERE source='sofascore' ORDER BY id DESC LIMIT 8");
        $updates=self::query($db,"SELECT CONCAT('s:',S.id) AS case_key,S.name,S.updated_at FROM sofascore_player S
            WHERE JSON_TYPE(JSON_EXTRACT(S.result,'$.proposal'))='OBJECT'
            UNION ALL SELECT CONCAT('h:',D.id),
            COALESCE(TRIM(CONCAT_WS(' ',P.vorname,P.nachname,Y.firstname,Y.lastname)),CONCAT('#',D.player_id)),D.finished_at
            FROM core_player_development_run D LEFT JOIN spieler P ON D.player_type='senior' AND P.id=D.player_id
            LEFT JOIN youthplayer Y ON D.player_type='youth' AND Y.id=D.player_id
            WHERE D.evaluation_type='initial_assessment' AND D.status='completed'
            ORDER BY updated_at DESC,case_key DESC LIMIT 8");
        return ['imports'=>$imports,'updates'=>$updates,'approvals'=>self::logs($db,1,6,'approved')['rows'],
            'errors'=>self::logs($db,1,6,'failed')['rows']];
    }
}
