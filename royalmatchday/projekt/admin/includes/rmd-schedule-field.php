<?php
$state=RmdCompetitionTimes::formField($scheduleForm,$field,$fieldMode,$fieldValue,$commonScheduleDate,$fieldTime);
$validStandard=RmdCompetitionTimes::validTime($fieldTime);
$type=$fieldMode==='datetime'?'datetime-local':$fieldMode;
?>
<input type="<?=$type?>" name="<?=acEsc($field)?>" aria-label="<?=acEsc($fieldLabel)?>"
    value="<?=acEsc($state['value'])?>" data-schedule-field="<?=$fieldMode?>"
    data-standard-time="<?=acEsc($validStandard?$fieldTime:'')?>"
    data-parts="<?=acEsc($state['inherited'])?>" data-effective-date="<?=acEsc($state['date'])?>"
    data-effective-time="<?=acEsc($state['time'])?>">
<small class="d-block text-muted" data-schedule-source><?=
    !$validStandard && $fieldMode!=='date' ? 'Kein gültiger Standard gespeichert'
        : (!$state['inherited'] ? 'Individuell' : ($fieldMode==='date'?'Gemeinsamer Saisonstart':'Standard'))
?></small>
