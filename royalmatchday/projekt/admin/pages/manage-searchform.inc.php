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


$visibleFilters=array_filter($filterFields,static function($field){
 return !in_array($field['type'],array('date','timestamp'),true);
});
$primaryFilter=array_key_first($visibleFilters);
$smartMain=array_intersect_key($smartFilters['options']??[],array_flip(['sf_nation','sf_league','sf_club','sf_position','sf_team']));
$smartExtra=array_diff_key($smartFilters['options']??[],$smartMain);
$smartValues=$smartFilters['values']??[];
foreach ($clubFilters as $name=>[$label,$choices,$selected]) $smartValues[$name]=$selected;
$smartSelect=static function(string $name,array $field)use($smartValues) { ?>
 <label><?=acEsc($field[0])?>
 <select class="form-select" name="<?=acEsc($name)?>">
 <option value="">Alle</option>
 <?php foreach($field[1] as $id=>$row): ?><option value="<?=acEsc($id)?>"
     data-nation="<?=acEsc($row[1]??'')?>" data-league="<?=isset($row[2])?($row[2]?'l'.(int)$row[2]:'none'):''?>"
     <?=($smartValues[$name]??'')===(string)$id?'selected':''?>><?=acEsc($row[0])?></option><?php endforeach; ?>
 </select></label>
<?php };
?>
<form class="ac-entity-filter" name="frmSearch" method="get" action="<?=acEsc($_SERVER['PHP_SELF'])?>">
 <input type="hidden" name="site" value="<?=acEsc($site)?>">
 <input type="hidden" name="entity" value="<?=acEsc($entity)?>">
 <?php if ($smartMain): ?>
 <div class="ac-settings-grid">
 <label><?=acEsc($smartFilters['name_label'])?> <input type="search" name="sf_name" value="<?=acEsc($smartValues['sf_name']??'')?>"></label>
 <label>Verein in der Auswahl suchen <input type="search" name="sf_club_search" autocomplete="off" placeholder="Vereinsname"></label>
 <?php foreach($smartMain as $name=>$field) $smartSelect($name,$field); ?>
 <?php foreach($clubFilters as $name=>[$label,$choices,$selected]) $smartSelect($name,[$label,array_map(static fn($v)=>[$v],$choices)]); ?>
 </div>
 <script defer src="js/admin-entity-smart-filters.js?v=1"></script>
 <?php endif; ?>
 <div class="ac-filter-basic">
 <?php if($primaryFilter!==null && !$smartMain): ?>
 <?=FormBuilder::createFormGroup($i18n,$primaryFilter,$visibleFilters[$primaryFilter],$visibleFilters[$primaryFilter]['value'],'')?>
 <button class="btn btn-primary" type="submit"><?=getMessage('button_search')?></button>
 <?php elseif($smartMain): ?>
 <button class="btn btn-primary" type="submit">Filter anwenden</button>
 <a href="?site=<?=acEsc($site)?>&amp;entity=<?=acEsc($entity)?>&amp;filterreset=1" class="btn btn-secondary">Zurücksetzen</a>
 <?php endif; ?>
 </div>
 <?php if(count($visibleFilters)>1||$clubFilters||$smartFilters): ?>
 <details class="ac-filter-advanced">
 <summary>Weitere Filter<?=$activeFilterCount?' ('.$activeFilterCount.' aktiv)':''?></summary>
 <div class="ac-settings-grid">
 <?php foreach($visibleFilters as $key=>$info): if(!$smartMain && $key===$primaryFilter)continue; ?>
 <?=FormBuilder::createFormGroup($i18n,$key,$info,$info['value'],'')?>
 <?php endforeach; ?>
 <?php foreach($smartExtra as $name=>$option) $smartSelect($name,$option); ?>
 <?php foreach($smartFilters['numbers']??[] as $name=>[$label,$min,$max]): ?>
 <label><?=acEsc($label)?> <input type="number" step="any" name="<?=acEsc($name)?>" min="<?=$min?>" max="<?=$max?>" value="<?=acEsc($smartValues[$name]??'')?>"></label>
 <?php endforeach; ?>
 <?php foreach(!$smartMain?$clubFilters:[] as $field=>[$label,$choices,$value]): ?>
 <label><?=acEsc($label)?><select class="form-select" name="<?=acEsc($field)?>">
  <option value="">Alle</option>
  <?php foreach($choices as $choice=>$name): ?><option value="<?=acEsc($choice)?>" <?=$choice===$value?'selected':''?>><?=acEsc($name)?></option><?php endforeach; ?>
 </select></label>
 <?php endforeach; ?>
 </div>
 <?php if (!$smartMain): ?>
 <button class="btn btn-primary" type="submit">Filter anwenden</button>
 <a href="?site=<?=acEsc($site)?>&amp;entity=<?=acEsc($entity)?>&amp;filterreset=1" class="btn btn-secondary"><?=getMessage('button_reset')?></a>
 <?php endif; ?>
 </details>
 <?php elseif($activeFilterCount): ?>
 <a href="?site=<?=acEsc($site)?>&amp;entity=<?=acEsc($entity)?>&amp;filterreset=1" class="btn btn-secondary"><?=getMessage('button_reset')?></a>
 <?php endif; ?>
</form>
<?php if(array_filter($smartValues,static fn($value)=>$value!=='')): ?><p>Aktive Filter
<?php foreach($smartValues as $name=>$value):
 if ($value==='') continue;
 $field=$smartFilters['options'][$name]??(isset($clubFilters[$name])?[$clubFilters[$name][0],array_map(static fn($v)=>[$v],$clubFilters[$name][1])]:null);
 $label=$field[0]??$smartFilters['numbers'][$name][0]??($name==='sf_name'?$smartFilters['name_label']:$name);
 $title=$field[1][$value][0]??$value; ?>
 <a class="btn btn-small" href="?<?=acEsc(http_build_query(['site'=>$site,'entity'=>$entity,$name=>'']))?>" aria-label="<?=acEsc($label.' entfernen')?>"><?=acEsc($label.' · '.$title)?> ×</a>
<?php endforeach; ?></p><?php endif; ?>
