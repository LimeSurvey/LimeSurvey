<?php
/**
 * @var $tgis AdminController
 */

// DO NOT REMOVE This is for automated testing to validate we see that page
echo viewHelper::getViewTestTag('globalsettings');

?>
<script type="text/javascript">
    var msgCantRemoveDefaultLanguage = '<?php eT("You can't remove the default language.", 'js'); ?>';
    var msgEmailPluginRequired = '<?php eT("Email method 'Plugin' requires a plugin to be selected.", 'js'); ?>';
</script>
<?php // Tabs pattern: each panel is named by its tab and can be focused, so Tab moves from the tab to its panel instead of skipping to the first field ?>
<ul class="nav nav-tabs" id="settingTabs" role="tablist">
    <li role="presentation" class="nav-item"><a role="tab" class="nav-link active" data-bs-toggle="tab" href='#overview' id='overview-tab' aria-controls='overview'><?php eT("Overview"); ?></a></li>
    <li role="presentation" class="nav-item"><a role="tab" class="nav-link" data-bs-toggle="tab" href='#general' id='general-tab' aria-controls='general'><?php eT("General"); ?></a></li>
    <li role="presentation" class="nav-item"><a role="tab" class="nav-link" data-bs-toggle="tab" href='#email' id='email-tab' aria-controls='email'><?php eT("Email settings"); ?></a></li>
    <li role="presentation" class="nav-item"><a role="tab" class="nav-link" data-bs-toggle="tab" href='#bounce' id='bounce-tab' aria-controls='bounce'><?php eT("Bounce settings"); ?></a></li>
    <li role="presentation" class="nav-item"><a role="tab" class="nav-link" data-bs-toggle="tab" href='#security' id='security-tab' aria-controls='security'><?php eT("Security"); ?></a></li>
    <li role="presentation" class="nav-item"><a role="tab" class="nav-link" data-bs-toggle="tab" href='#useradmin' id='useradmin-tab' aria-controls='useradmin'><?php eT("User administration"); ?></a></li>
    <li role="presentation" class="nav-item"><a role="tab" class="nav-link" data-bs-toggle="tab" href='#presentation' id='presentation-tab' aria-controls='presentation'><?php eT("Presentation"); ?></a></li>
    <li role="presentation" class="nav-item"><a role="tab" class="nav-link" data-bs-toggle="tab" href='#language' id='language-tab' aria-controls='language'><?php eT("Language"); ?></a></li>
    <li role="presentation" class="nav-item"><a role="tab" class="nav-link" data-bs-toggle="tab" href='#interfaces' id='interfaces-tab' aria-controls='interfaces'><?php eT("Interfaces"); ?></a></li>
    <li role="presentation" class="nav-item"><a role="tab" class="nav-link" data-bs-toggle="tab" href='#storage' id='storage-tab' aria-controls='storage'><?php eT("Storage"); ?></a></li>
    <li role="presentation" class="nav-item"><a role="tab" class="nav-link" data-bs-toggle="tab" href='#updates' id='updates-tab' aria-controls='updates'><?php eT("Updates"); ?></a></li>
</ul>
<?php echo CHtml::form(["admin/globalsettings"], 'post', ['class' => '', 'id' => 'frmglobalsettings', 'name' => 'frmglobalsettings', 'autocomplete' => 'off']); ?>
<div class="tab-content">
    <div id="overview" class="tab-pane show active col-lg-6 offset-lg-1" role="tabpanel" aria-labelledby="overview-tab" tabindex="0">
        <?php $this->renderPartial(
            "./globalsettings/_overview",
            [
                'usercount'          => $usercount,
                'surveycount'        => $surveycount,
                'activesurveycount'  => $activesurveycount,
                'deactivatedsurveys' => $deactivatedsurveys,
                'activetokens'       => $activetokens,
                'deactivatedtokens'  => $deactivatedtokens,
            ]
        ); ?>
    </div>

    <div id="general" class="tab-pane col-lg-10 offset-lg-1" role="tabpanel" aria-labelledby="general-tab" tabindex="0">
        <?php $this->renderPartial(
            "./globalsettings/_general",
            [
                'aListOfThemeObjects' => $aListOfThemeObjects,
                'aEncodings'          => $aEncodings,
                'thischaracterset'    => $thischaracterset,
                'sideMenuBehaviour'   => $sideMenuBehaviour,
                'globalGeneralSettings' => $globalGeneralSettings,
            ]
        ); ?>
    </div>

    <div id="email" class="tab-pane col-lg-10 offset-lg-1" role="tabpanel" aria-labelledby="email-tab" tabindex="0">
        <?php $this->renderPartial("./globalsettings/_email", [
            'emailPlugins' => $emailPlugins,
        ]); ?>
    </div>

    <div id="bounce" class="tab-pane col-lg-10 offset-lg-1" role="tabpanel" aria-labelledby="bounce-tab" tabindex="0">
        <?php $this->renderPartial("./globalsettings/_bounce"); ?>
    </div>

    <div id="security" class="tab-pane col-lg-10 offset-lg-1" role="tabpanel" aria-labelledby="security-tab" tabindex="0">
        <?php $this->renderPartial("./globalsettings/_security"); ?>
    </div>
    <div id="useradmin" class="tab-pane col-lg-10 offset-lg-1" role="tabpanel" aria-labelledby="useradmin-tab" tabindex="0">
        <?php $this->renderPartial(
            "./globalsettings/_useradministration",
            [
                'sSendAdminCreationEmail'     => $sGlobalSendAdminCreationEmail,
                'sAdminCreationEmailSubject'  => $sGlobalAdminCreationEmailSubject,
                'sAdminCreationEmailTemplate' => $sGlobalAdminCreationEmailTemplate,
            ]
        ); ?>
    </div>

    <div id="presentation" class="tab-pane col-lg-10 offset-lg-1" role="tabpanel" aria-labelledby="presentation-tab" tabindex="0">
        <?php $this->renderPartial("./globalsettings/_presentation"); ?>
    </div>

    <div id="language" class="tab-pane col-lg-10 offset-lg-1" role="tabpanel" aria-labelledby="language-tab" tabindex="0">
        <?php $this->renderPartial(
            "./globalsettings/_language",
            [
                'restrictToLanguages' => $restrictToLanguages,
                'allLanguages'        => $allLanguages,
                'excludedLanguages'   => $excludedLanguages
            ]
        ); ?>
    </div>

    <div id="interfaces" class="tab-pane col-lg-6 offset-lg-1" role="tabpanel" aria-labelledby="interfaces-tab" tabindex="0">
        <?php $this->renderPartial("./globalsettings/_interfaces"); ?>
    </div>

    <div id="storage" class="tab-pane col-lg-6 offset-lg-1" role="tabpanel" aria-labelledby="storage-tab" tabindex="0">
        <?php $this->renderPartial("./globalsettings/_storage"); ?>
    </div>

    <div id="updates" class="tab-pane col-lg-10 offset-lg-1" role="tabpanel" aria-labelledby="updates-tab" tabindex="0">
        <?php $this->renderPartial("./globalsettings/_updates"); ?>
    </div>
</div>
<input type='hidden' name='restrictToLanguages' id='restrictToLanguages' value='<?php echo implode(' ', $restrictToLanguages); ?>'/>
<input type='hidden' name='action' value='globalsettingssave'/>
<input type='submit' class="d-none"/>
<?php echo CHtml::endForm() ?>
<?php if (Permission::model()->hasGlobalPermission('templates', 'create')) : ?>
    <?php // Target of the "Clear now" button in _general.php (forms can't be nested) ?>
    <?php echo CHtml::form(["admin/globalsettings", "sa" => "clearAssetsAndCache"], 'post', ['id' => 'clearcache-form']); ?>
    <?php echo CHtml::endForm() ?>
<?php endif; ?>
