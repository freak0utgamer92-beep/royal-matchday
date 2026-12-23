<?php

final class ManageCampusCenterController implements IActionController {
    public function __construct(private I18n $i18n,private WebSoccer $env,private DbConnection $db) {}

    public function executeAction($parameters) {
        CampusCenterService::requirePost();
        if (!CampusCenterService::ready($this->db)) throw new RuntimeException('Für das Vereinsgelände fehlt die in der Administration registrierte Migration.');
        $user = $this->env->getUser();
        $club = (int)$user->getClubId($this->env,$this->db);
        $manager = (int)$user->id;
        $operation = $_POST['operation'] ?? '';
        if (in_array($operation,['build','cancel','demolish','maintain'],true)) {
            $id = CampusCenterMedia::integer($_POST['building'] ?? 0,1,PHP_INT_MAX,'Gebäude');
            CampusCenterProjects::change($this->env,$this->db,$club,$manager,$operation,$id);
        } else {
            $file = $_FILES['picture'] ?? [];
            $bytes = $operation==='image' && ($file['error'] ?? UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE
                ? CampusCenterMedia::data($file) : null;
            $this->db->connection->begin_transaction();
            try {
                CampusCenterService::lockClub($this->db,$club,$manager);
                if ($operation==='facility-settings' && CampusFacilityOperations::ready($this->db)) {
                    CampusFacilityOperations::savePreferences($this->db,$club,$_POST,getNowAsTimestamp());
                } elseif ($operation==='facility-event' && CampusFacilityOperations::ready($this->db)) {
                    CampusFacilityEvents::schedule($this->db,$club,$_POST,getNowAsTimestamp());
                } elseif ($operation==='cancel-facility-event' && CampusFacilityOperations::ready($this->db)) {
                    CampusFacilityEvents::cancel($this->db,$club,$_POST,getNowAsTimestamp());
                } elseif ($operation === 'site') {
                    CampusCenterMedia::saveSite($this->db,$club,$_POST);
                } elseif ($operation === 'image') {
                    CampusCenterMedia::saveImage($this->db,$club,$_POST,$bytes);
                } elseif ($operation === 'remove-image') {
                    $id = CampusCenterMedia::integer($_POST['image_id'] ?? 0,1,PHP_INT_MAX,'Bild');
                    $this->db->queryDelete('campus_v3_media','club_id=%d AND id=%d',[$club,$id]);
                } elseif ($operation === 'assign') {
                    $site = CampusCenterMedia::integer($_POST['site_id'] ?? 0,0,PHP_INT_MAX,'Standort');
                    $type = CampusCenterMedia::line($_POST['building_type'] ?? '',32,true);
                    $catalog = CampusCenterService::catalog($this->db,$club,getNowAsTimestamp());
                    if (!isset($catalog['cards'][$type])) throw new RuntimeException('Das Gebäude ist nicht verfügbar.');
                    if ($site) CampusCenterMedia::site($this->db,$club,$site);
                    $this->db->queryDelete('campus_v3_assignment',"club_id=%d AND type='%s'",[$club,$type]);
                    if ($site) $this->db->queryInsert(['club_id'=>$club,'type'=>$type,'site_id'=>$site],'campus_v3_assignment');
                } else {
                    throw new RuntimeException('Unbekannte Vereinsgelände-Aktion.');
                }
                $this->db->connection->commit();
            } catch (Throwable $error) {
                $this->db->connection->rollback();
                throw $error;
            }
        }
        $this->env->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,'Vereinsgelände gespeichert',''));
        return null;
    }
}

