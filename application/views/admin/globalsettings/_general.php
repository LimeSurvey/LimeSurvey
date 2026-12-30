<?php

/**
 * This view generate the 'general' tab inside global settings.
 * @var array $globalGeneralSettings array of settings to be fetched from the beforeGlobalGeneralSettings event
 */

use LimeSurvey\Libraries\FormExtension\FormExtensionWidget;
use LimeSurvey\Libraries\FormExtension\Inputs\GlobalSettingsRenderer;

?>
<?php
$thisdefaulttheme                = Yii::app()->getConfig('defaulttheme');
$templatenames                   = array_keys(Template::getTemplateList());
$thisadmintheme                  = Yii::app()->getConfig('admintheme');
$thisdefaulthtmleditormode       = Yii::app()->getConfig('defaulthtmleditormode');
$thismaintenancemode             = !empty(Yii::app()->getConfig('maintenancemode')) ? Yii::app()->getConfig('maintenancemode') : 'off';
$thisdefaultquestionselectormode = Yii::app()->getConfig('defaultquestionselectormode');
$thisdefaultthemeteeditormode    = Yii::app()->getConfig('defaultthemeteeditormode');
$dateformatdata                  = getDateFormatData(Yii::app()->session['dateformat']);
$defaultBreadcrumbMode           = Yii::app()->getConfig('defaultBreadcrumbMode');
?>

<div class="container">
<div class="row">
    <?php // One column on small screens (WCAG 1.4.10 Reflow) ?>
    <div class="col-12 col-md-6">
        <!-- Global sitename -->
        <div class="mb-3">
            <label class="col-12 form-label" for='sitename'>
                <?php eT("Site name:");
                echo((Yii::app()->getConfig("demoMode") == true) ? '*' : ''); ?>
            </label>
            <div class="col-12">
                <input class="form-control" type='text' size='50' id='sitename' name='sitename' value="<?php echo htmlspecialchars((string) Yii::app()->getConfig('sitename')); ?>"/>
            </div>
        </div>

        <!-- Default Template -->
        <div class="mb-3">
            <label class="col-12 form-label" for="defaulttheme">
                <?php eT("Theme for public survey list and error pages:");
                echo((Yii::app()->getConfig("demoMode") == true) ? '*' : ''); ?>
            </label>
            <div class="col-12">
                <select class="form-select" name="defaulttheme" id="defaulttheme" aria-describedby="defaulttheme-hint">
                    <?php foreach ($templatenames as $templatename) : ?>
                        <option value='<?php echo CHtml::encode($templatename); ?>' <?php echo ($thisdefaulttheme == $templatename) ? "selected='selected'" : "" ?> >
                            <?php echo CHtml::encode($templatename); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 form-label ">
                <span class="hint" id="defaulttheme-hint">
                <?php printf(
                    gT("Also used as a fallback if a survey theme is missing. To set the theme for new surveys, use %sGlobal survey settings > General > Theme%s."),
                    '<a href="' . CHtml::encode(App()->createUrl('admin/globalsettings/sa/surveysettings', ['partial' => '_generaloptions_panel'])) . '">',
                    '</a>'
                ); ?>
                </span>
            </div>
        </div>

        <!-- Autocreate group and question -->
        <div class="mb-3">
            <label class="col-12 form-label" for="createsample">
                <?php eT("Create example question group and question:"); ?>
            </label>
            <div class="col-12">
                <?php $this->widget('ext.ButtonGroupWidget.ButtonGroupWidget', [
                    'name' => 'createsample',
                    'ariaLabel' => gT('Create example question group and question:'),
                    'checkedOption' => Yii::app()->getConfig('createsample'),
                    'selectOptions' => [
                        '1' => gT('On'),
                        '0' => gT('Off'),
                    ],
                ]); ?>
            </div>
        </div>

        <!-- Administrative Template -->
        <div class="mb-3">
            <label class="col-12 form-label" for="admintheme">
                <?php eT("Administration theme:"); ?>
            </label>
            <div class="col-12">
                <select class="form-select" name="admintheme" id="admintheme" aria-describedby="admintheme-hint">
                    <?php foreach ($aListOfThemeObjects as $templatename => $templateconfig) : ?>
                        <option value='<?php echo CHtml::encode($templatename); ?>' <?php echo ($thisadmintheme == $templatename) ? "selected='selected'" : "" ?> >
                            <?php echo CHtml::encode($templateconfig->metadata->name); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if (Permission::model()->hasGlobalPermission('superadmin', 'read')) : ?>
                <div class="col-12 form-label ">
                    <span class="hint" id="admintheme-hint">
                    <?php eT("You can add your custom themes in upload/admintheme"); ?>
                    </span>
                </div>
            <?php endif; ?>
        </div>

        <!-- Personal administration theme -->
        <div class="mb-3">
            <label class="col-12 form-label" id="allowpersonaladmintheme-label">
                <?php eT("Users can choose their own administration theme:"); ?>
            </label>
            <div class="col-12">
                <?php $this->widget('ext.ButtonGroupWidget.ButtonGroupWidget', [
                    'name' => 'allowpersonaladmintheme',
                    'ariaLabelledBy' => 'allowpersonaladmintheme-label',
                    'checkedOption' => AdminTheme::isPersonalAdminThemeAllowed() ? '1' : '0',
                    'selectOptions' => [
                        '1' => gT('On'),
                        '0' => gT('Off'),
                    ],
                    'htmlOptions' => [
                        'aria-describedby' => 'allowpersonaladmintheme-hint',
                    ],
                ]); ?>
            </div>
            <div class="col-12 form-label ">
                <span class="hint" id="allowpersonaladmintheme-hint">
                <?php eT("If off, all users get the administration theme selected above."); ?>
                </span>
            </div>
        </div>

        <!-- Default appearance mode -->
        <div class="mb-3">
            <label class="col-12 form-label" for="defaultappearancemode">
                <?php eT("Default appearance mode:"); ?>
            </label>
            <div class="col-12">
                <?php echo CHtml::dropDownList(
                    'defaultappearancemode',
                    AdminTheme::getDefaultAppearanceMode(),
                    AdminTheme::getAppearanceModeList(),
                    ['class' => 'form-select', 'aria-describedby' => 'defaultappearancemode-hint']
                ); ?>
            </div>
            <div class="col-12 form-label ">
                <span class="hint" id="defaultappearancemode-hint">
                <?php eT("\"System\" follows the light or dark mode of the user's device. Users can choose their own appearance mode in their personal settings."); ?>
                </span>
            </div>
        </div>

        <!-- Time zone selector -->
        <div class="mb-3">
            <label class="col-12 form-label" for='displayTimezone'>
                <?php eT("Default time zone:"); ?>
            </label>
            <div class="col-md-4">
                <span>
                    <select class="form-select" name="displayTimezone" id="displayTimezone" aria-describedby="displayTimezone-hint">
                    <?php // show a select box with all available time zones
                    $displayTimezone = App()->getConfig('displayTimezone');
                    ?>
                    <option value=""<?php if (empty($displayTimezone)) {
                        echo " selected='selected'"; 
                                    } ?>><?php eT("UTC (default)"); ?></option>
                    <?php foreach (DateTimeZone::listIdentifiers() as $timezone) {
                        echo "<option value='" . $timezone . "'";
                        if ($displayTimezone == $timezone) {
                            echo " selected='selected'";
                        }
                        echo ">" . $timezone . "</option>";
                    } ?>
                    </select>                  
                </span>
            </div>                
            <div class="col-12 form-label ">
                <span class="hint" id="displayTimezone-hint">
                <?php eT("Determines what time zone is used for displaying dates and times in surveys."); ?>  
                </span>
            </div>
        </div>

        <div class="mb-3">
            <label class="col-12 form-label" for='iSessionExpirationTime'>
                <?php eT("Session lifetime (seconds):"); ?>
            </label>
            <div class="col-12">
                <input class="form-control" type='text' size='10' id='iSessionExpirationTime' name='iSessionExpirationTime'
                       aria-describedby="iSessionExpirationTime-hint"
                       value="<?php echo htmlspecialchars((string) Yii::app()->getConfig('iSessionExpirationTime')); ?>"/>
            </div>
            <div class="col-12 form-label">
                <span class="hint" id="iSessionExpirationTime-hint">
                    <?php eT("Applies to the survey editor, and to surveys only if sessions are stored in the database."); ?>
                </span>
            </div>
        </div>

        <div class="mb-3">
            <label class="col-12 form-label" for='ipInfoDbAPIKey'>
                <?php eT("IP Info DB API Key:"); ?>
            </label>
            <div class="col-12">
                <input class="form-control" type='text' size='35' id='ipInfoDbAPIKey' name='ipInfoDbAPIKey' value="<?php echo htmlspecialchars((string) Yii::app()->getConfig('ipInfoDbAPIKey')); ?>"/>
            </div>
        </div>

        <div class="mb-3">
            <label class="col-12 form-label" for='googleMapsAPIKey'>
                <?php eT("Google Maps API key:"); ?>
            </label>
            <div class="col-12">
                <input class="form-control" type='text' size='35' id='googleMapsAPIKey' name='googleMapsAPIKey' value="<?php echo htmlspecialchars((string) Yii::app()->getConfig('googleMapsAPIKey')); ?>"/>
            </div>
        </div>

        <div class="mb-3">
            <label class="col-12 form-label" for='googleanalyticsapikey'>
                <?php eT("Google Analytics Tracking ID:"); ?>
            </label>
            <div class="col-12">
                <input class="form-control" type='text' size='35' id='googleanalyticsapikey' name='googleanalyticsapikey'
                       value="<?php echo htmlspecialchars((string) Yii::app()->getConfig('googleanalyticsapikey')); ?>"/>
            </div>
        </div>

        <div class="mb-3">
            <label class="col-12 form-label" for='googletranslateapikey'>
                <?php eT("Google Translate API key:"); ?>
            </label>
            <div class="col-12">
                <input class="form-control" type='text' size='35' id='googletranslateapikey' name='googletranslateapikey'
                       value="<?php echo htmlspecialchars((string) Yii::app()->getConfig('googletranslateapikey')); ?>"/>
            </div>
        </div>

        <div class="mb-3">
            <label class='col-12 form-label' for='characterset'>
                <?php eT("Character set for file import/export:") ?>
            </label>
            <div class='col-12'>
                <select class='form-select' name='characterset' id='characterset'>
                    <?php foreach ($aEncodings as $code => $charset) : ?>
                        <option value='<?php echo $code; ?>'
                            <?php if (array_key_exists($thischaracterset, $aEncodings) && $code == $thischaracterset) : ?>
                                selected='selected'
                            <?php elseif (!array_key_exists($thischaracterset, $aEncodings) && $code == "auto") : ?>
                                selected='selected'
                            <?php endif; ?>
                        >
                            <?php echo $charset; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
    </div>

    <?php // One column on small screens (WCAG 1.4.10 Reflow) ?>
    <div class="col-12 col-md-6">

        <!-- Maintenance mode -->
        <div class="mb-3">
            <label class="col-12 form-label" for="maintenancemode">
                <?php eT("Maintenance mode"); ?>
            </label>
            <div class="col-12">
                <?php $this->widget('ext.ButtonGroupWidget.ButtonGroupWidget', [
                    'name'          => 'maintenancemode',
                    'ariaLabel' => gT('Maintenance mode'),
                    'htmlOptions'   => ['aria-describedby' => 'maintenancemode-help'],
                    'checkedOption' => $thismaintenancemode,
                    'selectOptions' => [
                        "off"  => gT("Off", 'unescaped'),
                        "soft" => gT("Soft lock", 'unescaped'),
                        "hard" => gT("Full lock", 'unescaped')
                    ]
                ]); ?>
                <div id="maintenancemode-help" class="form-text text-body"><?php echo nl2br(CHtml::encode(gT('Maintenance modes:
Off
Soft lock - participants are able to finish started surveys, no new participants are allowed
Full lock - none of participants are allowed to take survey, even if they already started to take it', 'unescaped'))); ?></div>
            </div>
        </div>

        <!-- Refresh assets -->
        <?php if (Permission::model()->hasGlobalPermission('templates', 'create')) : ?>
            <div class="mb-3">
                <div class="col-12 form-label" id="clearcache-label">
                    <?php eT("Clear frontend cache"); ?> <small>(<?php echo Yii::app()->getConfig('customassetversionnumber'); ?>)</small>
                </div>
                <div class="col-12">
                    <?php // Submits its own form "clearcache-form" (globalSettings_view.php), which sits outside the settings form ?>
                    <button type="submit" form="clearcache-form" id="clearcache" aria-describedby="clearcache-label"
                       class="btn btn-outline-dark btn-large">
                        <?php eT("Clear now"); ?>
                    </button>
                </div>
            </div>
        <?php endif; ?>

        <!-- Default Editor mode -->
        <div class="mb-3">
            <label class="col-12 form-label" for='defaulthtmleditormode'>
                <?php eT("Default HTML editor mode");
                echo((Yii::app()->getConfig("demoMode") == true) ? '*' : ''); ?>
            </label>
            <div class="col-12">
                <?php $this->widget(
                    'ext.ButtonGroupWidget.ButtonGroupWidget',
                    [
                        'name'          => 'defaulthtmleditormode',
                        'ariaLabel' => gT('Default HTML editor mode'),
                        'checkedOption' => $thisdefaulthtmleditormode,
                        'selectOptions' => [
                            "inline" => gT("Inline", 'unescaped'),
                            "popup"  => gT("Pop-up", 'unescaped'),
                            "none"   => gT("HTML source", 'unescaped')
                        ]
                    ]
                ); ?>
            </div>
        </div>

        <!-- Side menu behaviour -->
        <?php /* This setting is just remaining here for compatibility reasons. It is not yet implemented into the new admmin panel */ ?>
        <div class="mb-3" style="display: none;">
            <label class='col-12 form-label' for='sideMenuBehaviour'>
                <?php eT("Side-menu behaviour"); ?>
            </label>
            <div class='col-md-4'>
                <?php $this->widget('ext.ButtonGroupWidget.ButtonGroupWidget', [
                    'name'          => 'sideMenuBehaviour',
                    'ariaLabel' => gT('Side-menu behaviour'),
                    'checkedOption' => $sideMenuBehaviour,
                    'selectOptions' => [
                        "adaptive"     => gT("Adaptive", 'unescaped'),
                        "alwaysOpen"   => gT("Always open", 'unescaped'),
                        "alwaysClosed" => gT("Always closed", 'unescaped')
                    ]
                ]); ?>
            </div>
        </div>

        <!-- Default question type selector mode -->
        <div class="mb-3">
            <label class="col-12 form-label" for='defaultquestionselectormode'>
                <?php eT("Question type selector");
                echo((Yii::app()->getConfig("demoMode") == true) ? '*' : ''); ?>
            </label>
            <div class="col-12">
                <?php $this->widget('ext.ButtonGroupWidget.ButtonGroupWidget', [
                    'name'          => 'defaultquestionselectormode',
                    'ariaLabel' => gT('Question type selector'),
                    'checkedOption' => $thisdefaultquestionselectormode,
                    'selectOptions' => [
                        "default" => gT("Full", 'unescaped'),
                        "none"    => gT("Simple", 'unescaped')
                    ]
                ]); ?>
            </div>
        </div>

        <!-- Default theme editor mode -->
        <div class="mb-3">
            <label class="col-12 form-label" for='defaultthemeteeditormode'>
                <?php eT("Template editor");
                echo((Yii::app()->getConfig("demoMode") == true) ? '*' : ''); ?>
            </label>
            <div class="col-12">
                <?php $this->widget('ext.ButtonGroupWidget.ButtonGroupWidget', [
                    'name'          => 'defaultthemeteeditormode',
                    'ariaLabel' => gT('Template editor'),
                    'checkedOption' => $thisdefaultthemeteeditormode,
                    'selectOptions' => [
                        "default" => gT("Full", 'unescaped'),
                        "none"    => gT("Simple", 'unescaped')
                    ]
                ]); ?>
            </div>
        </div>

        <!-- Default breadcrumb mode -->
        <div class="mb-3">
            <label class="col-12 form-label" for='defaultBreadcrumbMode'>
                <?php eT("Default breadcrumb mode");
                echo((Yii::app()->getConfig("demoMode") == true) ? '*' : ''); ?>
            </label>
            <div class="col-12">
                <?php $this->widget('ext.ButtonGroupWidget.ButtonGroupWidget', [
                    'name'          => 'defaultBreadcrumbMode',
                    'ariaLabel' => gT('Default breadcrumb mode'),
                    'checkedOption' => $defaultBreadcrumbMode,
                    'selectOptions' => [
                        "short" => gT("Short", 'unescaped'),
                        "long"  => gT("Long", 'unescaped')
                    ]
                ]); ?>
            </div>
        </div>

        <!-- Default theme editor mode -->
        <div class="mb-3">
            <label class="col-12 form-label" for='javascriptdebugbcknd'>
                <?php eT("JS-Debug mode [Backend]");
                echo((Yii::app()->getConfig("demoMode") == true) ? '*' : ''); ?>
            </label>
            <div class="col-12">
                <?php $this->widget('ext.ButtonGroupWidget.ButtonGroupWidget', [
                    'name' => 'javascriptdebugbcknd',
                    'ariaLabel' => gT('JS-Debug mode [Backend]'),
                    'checkedOption' => Yii::app()->getConfig('javascriptdebugbcknd'),
                    'selectOptions' => [
                        '1' => gT('On'),
                        '0' => gT('Off'),
                    ],
                ]); ?>
            </div>
        </div>

        <!-- Default theme editor mode -->
        <div class="mb-3">
            <label class="col-12 form-label" for='javascriptdebugfrntnd'>
                <?php eT("JS-Debug mode [Frontend]");
                echo((Yii::app()->getConfig("demoMode") == true) ? '*' : ''); ?>
            </label>
            <div class="col-12">
                <?php $this->widget('ext.ButtonGroupWidget.ButtonGroupWidget', [
                    'name' => 'javascriptdebugfrntnd',
                    'ariaLabel' => gT('JS-Debug mode [Frontend]'),
                    'checkedOption' => Yii::app()->getConfig('javascriptdebugfrntnd'),
                    'selectOptions' => [
                        '1' => gT('On'),
                        '0' => gT('Off'),
                    ],
                ]); ?>
            </div>
        </div>

        <!-- Allow unstable extension updates (only visible for super admin)-->
        <?php if (Permission::model()->hasGlobalPermission('superadmin', 'read')) : ?>
            <div class="mb-3">
                <label class="col-12 form-label" for='allow_unstable_extension_update'>
                    <?php eT('Allow unstable extension updates'); ?>
                </label>
                <div class="col-12">
                    <?php $this->widget('ext.ButtonGroupWidget.ButtonGroupWidget', [
                        'name' => 'allow_unstable_extension_update',
                        'ariaLabel' => gT('Allow unstable extension updates'),
                        'checkedOption' => Yii::app()->getConfig('allow_unstable_extension_update'),
                        'selectOptions' => [
                            '1' => gT('On'),
                            '0' => gT('Off'),
                        ],
                    ]); ?>
                </div>
                <div class="col-12 form-label ">
                        <span class="hint">
                            <?php eT("Enabling unstable updates will allow you to try alpha and beta versions of extensions. Talk to the extension author for more information."); ?>
                        </span>
                </div>
            </div>
        <?php endif; ?>
    </div>
    <?php foreach ($globalGeneralSettings as $globalGeneralSetting) : ?>
        <?php if ($globalGeneralSetting['type'] === 'ButtonGroupWidget') : ?>
            <div class="mb-3">
                <label class="col-12 form-label" for='<?= $globalGeneralSetting['name'] ?>'>
                    <?= $globalGeneralSetting['label'] ?>:
                </label>
                <div class="col-12">
                    <?php $this->widget('ext.ButtonGroupWidget.ButtonGroupWidget', [
                        'name'          => $globalGeneralSetting['name'],
                        'ariaLabel'     => strip_tags((string) $globalGeneralSetting['label']),
                        'checkedOption' => $globalGeneralSetting['checkedOption'],
                        'selectOptions' => $globalGeneralSetting['selectOptions'],
                        'htmlOptions'   => $globalGeneralSetting['htmlOptions'] ?? [],
                    ]); ?>
                </div>
                <div class="col-12 form-label">
                    <span class="hint"><?= $globalGeneralSetting['description'] ?></span>
                </div>
            </div>
        <?php endif; ?>
    <?php endforeach; ?>

    <div class="ls-flex-column ls-space padding left-5 right-5 col-md-7">
        <?= FormExtensionWidget::render(
            App()->formExtensionService->getAll('globalsettings.general'),
            new GlobalSettingsRenderer()
        ); ?>
    </div>

</div>
</div>

<?php if (Yii::app()->getConfig("demoMode") == true) : ?>
    <p>
        <?php eT("Note: Demo mode is activated. Marked (*) settings can't be changed."); ?>
    </p>
<?php endif; ?>
