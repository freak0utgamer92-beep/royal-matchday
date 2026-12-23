<section class="teamsgenerator-tab-panel ac-settings-card" data-teamsgenerator-panel="strength" hidden>
  <h2>RMD Stärkenbalancing</h2>
  <?php if (empty($admin['r_admin']) || !empty($admin['r_demo'])): ?>
    <p>Für das Stärkenbalancing sind Administratorrechte erforderlich.</p></section>
  <?php return; endif; ?>
  <?php if (!CompetitionStrengthService::ready($db)): ?>
    <p><a href="?site=database-migrations#rmd-migrations">Migration 202612090004 einrichten</a></p></section>
  <?php return; endif; ?>
  <?php
  $csLeagues=array_column(RmdSpotlightService::query($db,'SELECT * FROM liga ORDER BY land,name'),null,'id');
  $csLeague=(int)($_GET['cs_league']??$_POST['cs_league']??0);
  if (!isset($csLeagues[$csLeague])) $csLeague=(int)(array_key_first($csLeagues)??0);
  $csUrl='?site=teamsgenerator&cs_league='.$csLeague.'#tg-tab-strength';
  $csSeason=CompetitionStrengthService::season($db);
  $csCsrf=(string)$_SESSION['admincenter_csrf'];
  $csDraft=null;
  $csFlash='';
  $csError='';
  $csStats=null;
  $csOpen=isset($_GET['cs_league']) || isset($_POST['cs_action']);
  if ($csLeague && $csOpen) {
      try {
          $csStats=CompetitionStrengthService::statistics($db,$csLeague);
          if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['cs_action'])) {
              $token=$_POST['admincenter_csrf']??null;
              if (!is_string($token) || !hash_equals($csCsrf,$token)) throw new DomainException('Ungültige Formularbestätigung.');
              $action=$_POST['cs_action'];
              if ($action==='apply') {
                  $pending=$_SESSION['cs_draft']??[];
                  if (empty($pending['token']) || !hash_equals($pending['token'],(string)($_POST['cs_token']??''))
                      || $pending['league']!==$csLeague || $pending['admin']!==(int)$admin['id']) {
                      throw new DomainException('Bitte eine neue Vorschau erstellen.');
                  }
                  if ($pending['season']!==$csSeason) throw new DomainException('Die Saison wurde geändert.');
                  if (isset($pending['reference'])) {
                      [$club,$scope,$label,$country]=$pending['reference'];
                      CompetitionStrengthService::rememberReference($db,$club,$scope,$scope==='youth'?0:$csLeague,$label,$country);
                  } else {
                      CompetitionStrengthService::save($db,$csLeague,$csSeason,(int)$admin['id'],$pending['profile'],$pending['revision']);
                  }
                  unset($_SESSION['cs_draft']);
                  $csFlash='Gespeichert. Die Konfiguration gilt für künftige Schätzungen.';
              } elseif (in_array($action,['preview','calibrate','reference'],true)) {
                  $csDraft=['token'=>bin2hex(random_bytes(24)),'league'=>$csLeague,'season'=>$csSeason,'admin'=>(int)$admin['id']];
                  if ($action==='reference') {
                      $club=(int)($_POST['cs_club']??0);
                      $scope=$_POST['cs_scope']??'';
                      $team=RmdSpotlightService::query($db,'SELECT id,name FROM verein WHERE id=?',[$club])[0]??null;
                      if (!$team || !in_array($scope,['reserve','youth'],true)) throw new DomainException('Bitte Verein und Mannschaft auswählen.');
                      $liga=RmdSpotlightService::query($db,'SELECT name,land FROM liga WHERE id=?',[$csLeague])[0];
                      if ($scope==='youth') {
                          $youthCode=(string)($_POST['cs_youth_league']??'');
                          $youthLeagues=array_column(RmdYouthCompetitionPlan::profiles(),null,'code');
                          if (!isset($youthLeagues[$youthCode])) throw new DomainException('Bitte einen Jugendwettbewerb auswählen.');
                          $liga=$youthLeagues[$youthCode];
                      }
                      $csDraft['reference']=[$club,$scope,$liga['name'],$liga['land']];
                      $csDraft['team']=$team['name'];
                  } else {
                      $profile=CompetitionStrengthService::input($_POST);
                      if ($action==='calibrate') {
                          $sample=$csStats['fm'];
                          if ($sample['n']<5) throw new DomainException('Für einen Kalibrierungsvorschlag sind mindestens fünf FMInside-Stärken erforderlich.');
                          $profile['mean_value']=(int)round($sample['mean']);
                          $profile['spread']=max(1,min(35,(int)round($sample['spread'])));
                          $profile['confidence']=min(100,2*$sample['n']);
                          $profile['source']='FMInside · '.$sample['n'].' gespeicherte Stärken';
                      }
                      $csDraft['profile']=$profile;
                      $csDraft['revision']=(int)(CompetitionStrengthService::latest($db,$csLeague,$csSeason)['revision']??0);
                  }
                  $_SESSION['cs_draft']=$csDraft;
              }
          }
      } catch (DomainException $error) {
          $csError=$error->getMessage();
          $csDraft=null;
      } catch (Throwable $error) {
          error_log('Stärkenbalancing: '.$error->getMessage());
          $csError='Das Wettbewerbsprofil konnte nicht verarbeitet werden.';
          $csDraft=null;
      }
  }
  ?>
  <p>Die Spielerstärke liegt weltweit zwischen 1 und 100. Wettbewerbsprofile liefern Schätzwerte für Spieler ohne verlässliche Ausgangsstärke.</p>
  <details class="ac-settings-card">
    <summary>Nationale Nachwuchsprofile · <?= acEsc(CompetitionStrengthService::RATING_MODEL) ?></summary>
    <p>Vorläufige Referenzen für 18-jährige Spieler ohne bestätigte FMInside-Stärke.</p>
    <div class="table-responsive"><table class="table">
      <thead><tr><th>Nation</th><th>Jugendliga</th><th>Referenzmittel</th><th>Orientierungsbereich</th></tr></thead>
      <tbody><?php foreach (RmdYouthCompetitionPlan::profiles() as $youthLeague):
        $youthProfile=CompetitionStrengthService::youthReference($youthLeague['name'],$youthLeague['land']); ?>
        <tr><td><?= acEsc($youthLeague['land']) ?></td><td><?= acEsc($youthLeague['name']) ?></td>
          <td><?= acEsc(PlayerRatingService::format($youthProfile['mean_value'])) ?></td>
          <td><?= acEsc(PlayerRatingService::format($youthProfile['mean_value']-$youthProfile['spread']).' – '.PlayerRatingService::format($youthProfile['mean_value']+$youthProfile['spread'])) ?></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
  </details>
  <form method="get" class="form-inline">
    <input type="hidden" name="site" value="teamsgenerator">
    <label for="cs-league">Land und Wettbewerb</label>
    <select name="cs_league" id="cs-league" class="form-control">
      <?php
      foreach ($csLeagues as $liga): ?>
      <option value="<?= (int)$liga['id'] ?>" <?= (int)$liga['id']===$csLeague?'selected':'' ?>><?= acEsc($liga['land'].' · '.$liga['name']) ?></option>
      <?php endforeach; ?>
    </select>
    <button class="btn btn-primary" type="submit">Wettbewerb öffnen</button>
  </form>
  <?php if ($csError!==''): ?><p class="alert alert-danger" role="alert"><?= acEsc($csError) ?></p><?php endif; ?>
  <?php if ($csFlash!==''): ?><p class="alert alert-success" role="status"><?= acEsc($csFlash) ?></p><?php endif; ?>
  <?php if ($csStats && $csLeague):
    $csCurrent=CompetitionStrengthService::latest($db,$csLeague,$csSeason);
    $csLiga=$csLeagues[$csLeague];
    $csBase=$csCurrent??CompetitionStrengthService::starter($csLiga['name'],$csLiga['land'],(int)($csLiga['league_level']??0));
    $csProfile=$csDraft['profile']??$csBase;
    $csCurves=['engine'=>'Ausdauer und Belastbarkeit','air'=>'Sprungkraft und Kopfball',
      'control'=>'Technik, Passspiel und Abschluss','mental'=>'Mentale Fähigkeiten','keeper'=>'Torwartfähigkeiten'];
    $csFields=['index_value'=>['Wettbewerbsindex',1,100],'mean_value'=>['Zielmittelwert',1,100],'spread'=>['Streuung',1,35],
      'club_bias'=>['Anpassung für das Vereinsniveau',-20,20],'youth_bias'=>['Anpassung für den Jugendwettbewerb',-25,15],
      'tail_pct'=>['Anteil der Ausreißer in Prozent',0,35],'academy_chance'=>['Akademietalent-Chance in Prozent',0,30],
      'confidence'=>['Zuverlässigkeit in Prozent',0,100]];
    $csDistributions=['Aktuelle RMD-Stärken'=>$csStats['current'],'FMInside-Ausgangsstärken'=>$csStats['fm'],
        'Reserve im zugeordneten Wettbewerb'=>CompetitionStrengthService::statistics($db,$csLeague,'reserve')['current'],
        'Jugend der Vereine dieser Profiliga'=>CompetitionStrengthService::statistics($db,$csLeague,'youth')['current']];
    foreach (['Profikader'=>'first','Reservekader'=>'reserve','Jugendakademie'=>'youth'] as $label=>$scope) {
      $bins=[];
      $simulationProfile=$scope==='youth'?CompetitionStrengthService::youthReference('',$csLiga['land'],[
          'rating_low'=>$csProfile['mean_value'],'rating_high'=>$csProfile['mean_value']]):$csProfile;
      for ($i=1;$i<=500;$i++) {
          $age=$scope==='youth'?15+$i%5:($scope==='reserve'?17+$i%19:18+$i%20);
          $sample=CompetitionStrengthService::estimate(['id'=>$i,'generation_team'=>$scope,'academy_generated'=>$scope==='youth',
              'generation_role_status'=>$i%3===0?'starter':($i%3===1?'backup':'')],$age,$simulationProfile);
          $sample=(string)round($sample,1);
          $bins[$sample]=($bins[$sample]??0)+1;
      }
      $csDistributions['Simulation · '.$label]=CompetitionStrengthService::distribution($bins);
    }
    ?>
    <h3><?= acEsc($csLiga['name']) ?> · Saison <?= $csSeason ?: 'ohne aktive Saison' ?></h3>
    <div class="table-responsive"><table class="table">
      <thead><tr><th>Verteilung</th><th>Anzahl</th><th>Ø</th><th>Median</th><th>Streuung</th><th>P10–P90</th><th>Ausreißer</th></tr></thead>
      <tbody>
      <?php foreach ($csDistributions as $label=>$sample): ?>
        <tr><th scope="row"><?= acEsc($label) ?></th><td><?= $sample['n'] ?></td><td><?= $sample['mean']??'–' ?></td>
          <td><?= $sample['median']??'–' ?></td><td><?= $sample['spread']??'–' ?></td>
          <td><?= $sample['low']===null?'–':($sample['low'].'–'.$sample['high']) ?></td><td><?= $sample['outliers'] ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php if ($csDraft): ?>
    <form method="post" action="<?= acEsc($csUrl) ?>" class="ac-settings-card">
      <h3>Vorschau zur Freigabe</h3>
      <?php if (isset($csDraft['reference'])): ?>
      <p><?= acEsc($csDraft['team'].' · '.($csDraft['reference'][1]==='youth'?'Jugend':'Reserve').' · '.$csDraft['reference'][2]) ?></p>
      <?php else: ?>
      <dl><?php foreach ($csFields as $key=>[$label]): ?>
        <dt><?= acEsc($label) ?></dt><dd><?= acEsc((string)($csBase[$key]??'–').' → '.$csProfile[$key]) ?></dd>
      <?php endforeach; ?><dt>Tempo nach Altersgruppe</dt><dd><?= acEsc(implode(' · ',$csProfile['age_limits'])) ?></dd>
        <?php foreach ($csProfile['age_deltas'] as $family=>$deltas):
            $oldDeltas=$csBase['age_deltas'][$family]??[0,0,0];
            if ($deltas===$oldDeltas) continue; ?>
          <dt><?= acEsc($csCurves[$family]) ?></dt><dd><?= acEsc(implode(' / ',$oldDeltas).' → '.implode(' / ',$deltas)) ?></dd>
        <?php endforeach; ?>
        <?php foreach ($csProfile['position_bias'] as $position=>$bias):
            $oldBias=$csBase['position_bias'][$position]??0;
            if ($bias===$oldBias) continue; ?>
          <dt><?= acEsc($position) ?></dt><dd><?= (int)$oldBias ?> → <?= (int)$bias ?></dd>
        <?php endforeach; ?>
      </dl>
      <?php endif; ?>
      <input type="hidden" name="admincenter_csrf" value="<?= acEsc($csCsrf) ?>">
      <input type="hidden" name="cs_token" value="<?= acEsc($csDraft['token']) ?>">
      <button class="btn btn-danger" name="cs_action" value="apply">Vorschau übernehmen</button>
    </form>
    <?php endif; ?>
    <form method="post" action="<?= acEsc($csUrl) ?>" class="ac-settings-card">
      <h3>Wettbewerbsprofil bearbeiten</h3>
      <input type="hidden" name="admincenter_csrf" value="<?= acEsc($csCsrf) ?>">
      <div class="row">
      <?php foreach ($csFields as $key=>[$label,$min,$max]): ?>
        <label class="col-md-3"><?= acEsc($label) ?>
        <input class="form-control" name="<?= $key ?>" type="number" min="<?= $min ?>" max="<?= $max ?>" value="<?= acEsc((string)($csProfile[$key]??$csProfile['mean_value'])) ?>" required></label>
      <?php endforeach; ?>
      </div>
      <label>Datenbasis <input class="form-control" name="source" maxlength="160" value="<?= acEsc($csProfile['source']) ?>" required></label>
      <details>
        <summary>Alterskurven bearbeiten</summary>
        <h4>Tempo und Antritt · Richtgrenzen</h4>
        <div class="row"><?php foreach (['Bis 16','17–19','20–23','24–28','29–31','32–34','35–36','37–39','Ab 40'] as $i=>$band): ?>
          <label class="col-md-2"><?= $band ?><input class="form-control" type="number" name="age_limits[]" min="30" max="100" required value="<?= (int)$csProfile['age_limits'][$i] ?>"></label>
        <?php endforeach; ?></div>
        <h4>Weitere Attribute · Abweichung vom Grundprofil</h4>
        <?php foreach ($csCurves as $family=>$label): ?>
          <fieldset><legend><?= acEsc($label) ?></legend><div class="row">
          <?php foreach (['Bis 19','20–31','Ab 32'] as $i=>$band): ?>
            <label class="col-md-3"><?= $band ?><input class="form-control" type="number" name="age_deltas[<?= $family ?>][]" min="-12" max="12" required value="<?= (int)($csProfile['age_deltas'][$family][$i]??0) ?>"></label>
          <?php endforeach; ?></div></fieldset>
        <?php endforeach; ?>
      </details>
      <details>
        <summary>Positionsprofile · Spezialisierung</summary>
        <p>Höhere Werte betonen die für die Position wichtigen Attribute stärker. Die RMD-Positionsbewertung prüft weiterhin die Zielstärke.</p>
        <div class="row"><?php foreach (CompetitionStrengthService::positions() as $position): ?>
          <label class="col-md-2"><?= acEsc($position) ?><input class="form-control" type="number" name="position_bias[<?= acEsc($position) ?>]" min="-6" max="6" required value="<?= (int)($csProfile['position_bias'][$position]??0) ?>"></label>
        <?php endforeach; ?></div>
      </details>
      <button class="btn btn-primary" name="cs_action" value="preview">Änderungen prüfen</button>
      <button class="btn btn-secondary" name="cs_action" value="calibrate">FMInside-Kalibrierung vorschlagen</button>
    </form>
    <form method="post" action="<?= acEsc($csUrl) ?>" class="ac-settings-card">
      <h3>Realen Wettbewerb für Reserve oder Jugend zuordnen</h3>
      <input type="hidden" name="admincenter_csrf" value="<?= acEsc($csCsrf) ?>">
      <label>Verein <select class="form-control" name="cs_club" required>
        <?php foreach (RmdSpotlightService::query($db,'SELECT id,name FROM verein WHERE COALESCE(nationalteam,0)=0 ORDER BY name') as $club): ?>
          <option value="<?= (int)$club['id'] ?>"><?= acEsc($club['name']) ?></option>
        <?php endforeach; ?>
      </select></label>
      <label>Mannschaft <select class="form-control" name="cs_scope"><option value="reserve">Reserve</option><option value="youth">Jugend</option></select></label>
      <label>Jugendwettbewerb <select class="form-control" name="cs_youth_league">
        <option value="">Bitte auswählen, wenn Jugend gewählt ist</option>
        <?php foreach (RmdYouthCompetitionPlan::profiles() as $youthLeague): ?>
          <option value="<?= acEsc($youthLeague['code']) ?>"><?= acEsc($youthLeague['land'].' · '.$youthLeague['name']) ?></option>
        <?php endforeach; ?>
      </select></label>
      <button class="btn btn-primary" name="cs_action" value="reference">Zuordnung prüfen</button>
    </form>
    <details>
      <summary>Saisonverlauf</summary>
      <ul><?php foreach (RmdSpotlightService::query($db,'SELECT season_id,profile,observed FROM rmd_competition_strength WHERE league_id=? ORDER BY season_id DESC,id DESC LIMIT 20',[$csLeague]) as $history):
        $past=json_decode($history['profile'],true)?:[];
        $observed=json_decode($history['observed'],true)?:[];
        ?><li><?= acEsc('Saison '.$history['season_id'].' · Index '.($past['index_value']??'–').' · Ø Ziel '.($past['mean_value']??'–').' · Ø Ist '.($observed['current']['mean']??'–')) ?></li><?php endforeach; ?></ul>
    </details>
  <?php endif; ?>
  <p><a href="?site=teamsgenerator&amp;ag_club=0#tg-tab-attributes">Vereinsattribute generieren</a> ·
     <a href="?site=rmd-simulation-lab">Match- und Karrieresimulationen öffnen</a></p>
</section>
