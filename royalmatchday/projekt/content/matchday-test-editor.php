<?php
$escape=[PublicWebsiteService::class,'escape'];
$stored=MatchdayReportDemo::sessionReports($editorId);
$scenario=is_string($_POST['report_scenario']??null)?$_POST['report_scenario']:'opening';
$scenario=isset(MatchdayReportDemo::SCENARIOS[$scenario])?$scenario:'opening';
$title=is_string($_POST['test_title']??null)?mb_substr(trim($_POST['test_title']),0,240):'';
$intro=is_string($_POST['test_intro']??null)?trim($_POST['test_intro']):'';
$review=($_POST['report_kind']??'review')==='review';
$selected=max(0,min(8,(int)($_POST['fictional_match']??0)));
$edits=[];
foreach (array_chunk(MatchdayReportDemo::CLUBS,2) as $game=>$_pair) {
    foreach (['heading','text'] as $field) {
        $input=$_POST['test_edits'][$game][$field]??'';
        if (is_string($input)) $edits[$game][$field]=$field==='heading'?mb_substr(trim($input),0,240):trim($input);
    }
}
$message='';
$command=is_string($_POST['test_command']??null)?$_POST['test_command']:'';
if ($command!=='') {
    if (!$editorCanWrite || !is_string($_POST['matchday_editor_csrf']??null) || !hash_equals($editorToken,$_POST['matchday_editor_csrf'])) {
        $message='Die Aktion ist für diese Anfrage nicht freigegeben.';
        $scenario='opening'; $review=true; $title=$intro=''; $edits=[];
    } elseif (in_array($command,['publish','publish_both'],true) && $showNewsActions) {
        foreach ($command==='publish_both'?[false,true]:[$review] as $kind) {
            $key=$scenario.'-'.($kind?'review':'preview');
            $stored[$key]=['scenario'=>$scenario,'review'=>$kind,'title'=>$title,'intro'=>$intro,'edits'=>$edits,'created_at'=>time()];
        }
        $_SESSION['rmd_matchday_test'][$editorId]=$stored;
        $message='Die Testmeldung ist in deiner Sitzung unter „News aus der Spielwelt“ sichtbar.';
    } elseif ($showNewsActions && ($command==='delete_all' || str_starts_with($command,'delete:'))) {
        if ($command==='delete_all') $stored=[];
        else unset($stored[substr($command,7)]);
        $_SESSION['rmd_matchday_test'][$editorId]=$stored;
        $message='Die ausgewählten Testmeldungen wurden entfernt.';
    }
}
$newsHome=$editorWebsite->getInternalUrl('home');
?>
<style>
.rmd-test-editor{color:#1c2b45}.rmd-test-editor header{margin-bottom:14px}.rmd-test-editor h2{color:#0b1730}.rmd-test-editor-layout{display:grid;grid-template-columns:minmax(0,1.08fr) minmax(0,.92fr);gap:16px;align-items:start}.rmd-test-editor-card{background:#fff;border:1px solid #cbd9ea;border-radius:12px;padding:clamp(12px,2vw,22px);min-width:0}.rmd-test-fields,.rmd-test-actions,.rmd-test-format{display:flex;flex-wrap:wrap;gap:8px}.rmd-test-fields label{flex:1 1 11rem}.rmd-test-editor label{display:block;color:#1c2b45;font-weight:650;margin-bottom:8px}.rmd-test-editor input[type=text],.rmd-test-editor textarea,.rmd-test-editor select{display:block;width:100%;max-width:100%;box-sizing:border-box;padding:8px 10px;margin:4px 0 0;background:#f8fbff;color:#1c2b45;border:1px solid #acbfd8;border-radius:6px}.rmd-test-editor textarea{resize:vertical;min-height:110px}.rmd-test-editor details{margin:8px 0;background:#eaf3fc;border:1px solid #d3deec;border-radius:8px;padding:10px}.rmd-test-editor summary{cursor:pointer;font-weight:700}.rmd-test-actions{margin-top:12px}.rmd-test-action-primary{background:#c8102e!important;color:#fff!important;border-color:#c8102e!important}.rmd-test-format{margin:8px 0}.rmd-test-format button{padding:3px 8px}.rmd-test-editor textarea,.rmd-test-editor input{scroll-margin-top:100px}@media(max-width:980px){.rmd-test-editor-layout{grid-template-columns:1fr}}
</style>
<section class="rmd-test-editor" id="rmd-matchday-test">
    <header>
        <h2>Fiktiven Spieltagsbericht erstellen</h2>
        <p>Neun Begegnungen mit 18 fiktiven Vereinen. Änderungen an Testberichten gelten für deine Vorschau.</p>
        <?php if ($message): ?><p role="status"><?= $escape($message) ?></p><?php endif ?>
    </header>
    <div class="rmd-test-editor-layout">
        <form class="rmd-test-editor-card" method="post" action="<?= $escape($editorUrl) ?>">
            <input type="hidden" name="matchday_editor_csrf" value="<?= $escape($editorToken) ?>">
            <?php if (!empty($enableForumTest)): ?><input type="hidden" name="admincenter_csrf" value="<?= $escape($editorToken) ?>"><?php endif ?>
            <div class="rmd-test-fields">
                <label>Berichtsart<select name="report_kind"><option value="preview" <?= !$review?'selected':'' ?>>Vorbericht</option><option value="review" <?= $review?'selected':'' ?>>Nachbericht</option></select></label>
                <label>Testszenario<select name="report_scenario"><?php foreach (MatchdayReportDemo::SCENARIOS as $key=>$name): ?><option value="<?= $escape($key) ?>" <?= $key===$scenario?'selected':'' ?>><?= $escape($name) ?></option><?php endforeach ?></select></label>
            </div>
            <p><strong>Wettbewerb</strong> Fiktive Nordliga · <strong>Saison</strong> 2026/27 · <strong><?= $scenario==='league'?'5.':($scenario==='events'?'7.':'1.') ?> Spieltag</strong></p>
            <label>Hauptüberschrift<input name="test_title" type="text" maxlength="240" value="<?= $escape($title) ?>"></label>
            <label>Einleitung<textarea name="test_intro" rows="3"><?= $escape($intro) ?></textarea></label>
            <label>Begegnung<select name="fictional_match" data-test-match><?php foreach (array_chunk(MatchdayReportDemo::CLUBS,2) as $index=>[$home,$away]): ?><option value="<?= $index ?>" <?= $index===$selected?'selected':'' ?>><?= $escape($home.' – '.$away) ?></option><?php endforeach ?></select></label>
            <?php foreach (array_chunk(MatchdayReportDemo::CLUBS,2) as $index=>[$home,$away]): ?>
                <details data-test-match-editor="<?= $index ?>" <?= $index===$selected?'open':'' ?>>
                    <summary><?= $escape($home.' – '.$away) ?></summary>
                    <label>Überschrift der Begegnung<input type="text" name="test_edits[<?= $index ?>][heading]" maxlength="240" value="<?= $escape($edits[$index]['heading']??'') ?>"></label>
                    <div class="rmd-test-format" data-test-format>
                        <button class="btn" type="button" data-mark="**" title="Fett"><b>F</b></button>
                        <button class="btn" type="button" data-mark="_" title="Kursiv"><i>K</i></button>
                        <button class="btn" type="button" data-mark="## " title="Zwischenüberschrift">Überschrift</button>
                        <button class="btn" type="button" data-mark="- " title="Aufzählung">Liste</button>
                    </div>
                    <label>Individueller Bericht<textarea name="test_edits[<?= $index ?>][text]" rows="7"><?= $escape($edits[$index]['text']??'') ?></textarea></label>
                </details>
            <?php endforeach ?>
            <div class="rmd-test-actions">
                <button class="btn rmd-test-action-primary" name="test_command" value="preview">Vorschau</button>
                <?php if ($showNewsActions): ?>
                    <button class="btn" name="test_command" value="publish">Unter News testen</button>
                    <button class="btn" name="test_command" value="publish_both">Beide Berichte unter News testen</button>
                <?php else: ?>
                    <a class="btn" href="<?= $escape($editorWebsite->getInternalUrl('league-news-edit','matchday_test=1')) ?>">Ligaleiter-Testeditor in der Spielwelt öffnen</a>
                    <?php if (!empty($enableForumTest)): ?><button class="btn" name="action" value="test_comp_auto_news_forum">Szenario im privaten Forum testen</button><?php endif ?>
                <?php endif ?>
            </div>
            <?php if ($showNewsActions && $stored): ?>
                <h3>Eigene Testmeldungen</h3>
                <p><a href="<?= $escape($newsHome) ?>">News aus der Spielwelt öffnen</a></p>
                <ul><?php foreach ($stored as $key=>$report): ?><li>
                    <a href="<?= $escape($editorWebsite->getInternalUrl('league-news-details','matchday_test='.rawurlencode($key))) ?>">
                        <?= $escape(MatchdayReportDemo::SCENARIOS[$report['scenario']].' · '.($report['review']?'Nachbericht':'Vorbericht')) ?>
                    </a> <button class="btn" name="test_command" value="<?= $escape('delete:'.$key) ?>">Entfernen</button>
                </li><?php endforeach ?></ul>
                <button class="btn" name="test_command" value="delete_all">Alle eigenen Testmeldungen entfernen</button>
            <?php endif ?>
        </form>
        <div aria-label="Berichtsvorschau">
            <?= MatchdayReportDemo::render($editorWebsite,$review,-1,'','',$scenario,$edits,$title,$intro) ?>
        </div>
    </div>
</section>
<script>
(() => {
    const editor=document.getElementById('rmd-matchday-test');
    editor.querySelector('[data-test-match]').addEventListener('change',event=>{
        for(const detail of editor.querySelectorAll('[data-test-match-editor]')) detail.open=detail.dataset.testMatchEditor===event.target.value;
    });
    editor.querySelectorAll('[data-mark]').forEach(button=>button.addEventListener('click',()=>{
        const field=button.closest('details').querySelector('textarea');
        const mark=button.dataset.mark;
        const start=field.selectionStart;
        const end=field.selectionEnd;
        const selection=field.value.slice(start,end);
        const replacement=mark.endsWith(' ')?'\n'+mark+selection+'\n':mark+selection+mark;
        field.setRangeText(replacement,start,end,'end');
        field.focus();
    }));
})();
</script>
