<?php
require_once __DIR__.'/../services/RmdCeremonyProgram.class.php';

final class TeamCenterGalaDateController implements IActionController {
    public function __construct(I18n $i18n,private WebSoccer $website,private DbConnection $db) {}

    public function executeAction($parameters) {
        $token=$_SESSION['rmd_teamcenter_csrf']??'';
        $submitted=$_POST['csrf']??null;
        $operation=$_POST['gala_operation']??null;
        if ($_SERVER['REQUEST_METHOD']!=='POST' || $token==='' || !is_string($submitted) || !hash_equals($token,$submitted)
            || !in_array($operation,['confirm','postpone'],true)) {
            throw new DomainException('Bitte den Gala-Termin im TeamCenter erneut öffnen.');
        }
        $date=0;
        if ($operation==='postpone') {
            $raw=$_POST['scheduled_at']??null;
            if (!is_string($raw) || strlen($raw)!==16) throw new DomainException('Bitte einen neuen Termin wählen.');
            $date=RmdSpotlightService::date($raw);
        }
        RmdCeremonyProgram::manageDate($this->db,(int)$parameters['ceremony_id'],(int)$this->website->getUser()->id,$date);
        $title=$date?'Termin verschoben':'Termin freigegeben';
        $this->website->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,$title,'Der Gala-Termin ist im fmTV-Programm eingetragen.'));
        return 'team-center';
    }
}
