<?php
$fmLayout=$fmLayout??'new';
$fmStored=$fmStored??[];
?>
<section class="tg-source-card">
    <h3>FMInside · Stärke und Potenzial</h3>
    <input type="hidden" name="fm_squads_present" value="1">
    <div class="tg-source-grid">
        <?php foreach (PlayerDataEngineService::SQUADS as $fmSquad=>$fmLabel):
            if ($fmLayout==='new' && $fmSquad==='reserve') continue; ?>
        <fieldset class="tg-source-card">
            <legend><?=acEsc($fmLabel)?></legend>
            <label class="tg-check"><input type="checkbox" name="fm_squad[<?=acEsc($fmSquad)?>]" value="1" checked> In Vorschau einbeziehen</label>
            <?php if (!empty($fmArchived[$fmSquad])): ?>
                <p>Der gespeicherte Quelltext wird mit diesem Link erneut verarbeitet. Neuer eingefügter Quelltext wird vor dem Speichern geprüft.</p>
            <?php endif; ?>
            <label>FMInside-Vereinslink
                <input type="url" class="form-control" name="fm[<?=acEsc($fmSquad)?>][url]" value="<?=acEsc($fmStored[$fmSquad]??'')?>" placeholder="https://fminside.net/clubs/…" maxlength="255">
            </label>
            <details>
                <summary>Seitenquelltext einfügen</summary>
                <label>Vollständiger FMInside-Quelltext
                    <textarea class="form-control" name="fm[<?=acEsc($fmSquad)?>][html]" rows="4"></textarea>
                </label>
            </details>
        </fieldset>
        <?php endforeach; ?>
    </div>
    <details class="tg-extra">
        <summary>Freigegebene Spielerprofile ergänzen</summary>
        <p>Profilquelltexte können Geburtsdaten und Originalattribute ergänzen. Der erlaubte Live-Abruf ergänzt fehlende Identitätsdaten. Bei Zugriffsbeschränkungen kann freigegebener Quelltext verwendet werden.</p>
        <?php if ($fmLayout==='existing' && getConfig('player_data_engine_allow_live_fetch',false)): ?>
            <label class="tg-check"><input type="checkbox" name="fm_fetch_missing" value="1"> Fehlende Profile bei FMInside abrufen</label>
        <?php endif; ?>
        <label>FMInside-Spielerlink<input class="form-control" type="url" name="fm_player_url" maxlength="255" placeholder="https://fminside.net/players/…"></label>
        <label>Spielerprofil-Quelltext<textarea class="form-control" name="fm_player_html" rows="4"></textarea></label>
        <label>Weitere Spielerprofile als HTML-Dateien<input class="form-control" type="file" name="fm_profiles[]" accept=".html,.htm,.txt" multiple></label>
        <label>Ganzen Kader als ZIP mit Spielerprofilen hochladen<input class="form-control" type="file" name="fm_profile_zip" accept=".zip,application/zip"></label>
    </details>
    <?php if ($fmLayout==='new'): ?>
    <p>RMD erzeugt fehlende Attribute lokal. Bereits verfügbare und freigegebene Originalattribute haben Vorrang.</p>
    <?php else: ?>
    <label>Nachimport
        <select class="form-select" name="fm_apply_mode">
            <option value="rating">Kader neu bewerten</option>
            <option value="reference">Quellen und Zuordnungen speichern</option>
        </select>
    </label>
    <label>Kaderbereich der Neubewertung
        <select class="form-select" name="fm_rating_squad">
            <option value="first">Profis</option><option value="reserve">Reserve</option><option value="youth">Jugend</option>
        </select>
    </label>
    <label class="tg-check"><input type="checkbox" name="rating_allow_book_value" value="1"> Für die Neubewertung vorhandene Bestandsmarktwerte freigeben, falls ein datierter Transfermarkt-Beleg fehlt.</label>
    <label class="tg-check"><input type="checkbox" name="rating_reset_initial" value="1"> Einmalige Neufestlegung für die Testphase vorbereiten</label>
    <?php endif; ?>
    <label class="tg-check"><input type="checkbox" name="fm_authorized" value="1"> Die verwendeten FMInside-Daten sind für diesen Import freigegeben.</label>
</section>
