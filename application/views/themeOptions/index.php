<?php
/**
 * @var ThemeOptionsController $this
 * @var CActiveDataProvider $dataProvider
 * @var bool $canImport
 * @var string $importErrorMessage
 * @var object $oQuestionTheme
 * @var TemplateConfig $oSurveyTheme
 * @var int $pageSize
 * @var array $aAdminThemes
 * @var array $aTemplatesWithoutDB
 */

// TODO: rename to template_list.php and move to template controller

// DO NOT REMOVE This is for automated testing to validate we see that page
echo viewHelper::getViewTestTag('templateOptions');
?>
<div class="list-themes">
    <ul class="nav nav-tabs" id="themelist" role="tablist">
        <li class="nav-item" role="presentation">
            <a class="nav-link active" id="surveythemes-tab" href="#surveythemes" data-bs-toggle="tab" role="tab" aria-controls="surveythemes" aria-selected="true">
                <?php eT('Survey themes'); ?>
            </a>
        </li>
        <li class="nav-item" role="presentation">
            <a class="nav-link" id="adminthemes-tab" href="#adminthemes" data-bs-toggle="tab" role="tab" aria-controls="adminthemes" aria-selected="false">
                <?php eT('Admin themes'); ?>
            </a>
        </li>
        <li class="nav-item" role="presentation">
            <a class="nav-link" id="questionthemes-tab" href="#questionthemes" data-bs-toggle="tab" role="tab" aria-controls="questionthemes" aria-selected="false">
                <?php eT('Question themes'); ?>
            </a>
        </li>
    </ul>
    <div class="tab-content" id="themelistContent">
        <div id="surveythemes" class="tab-pane active" role="tabpanel" aria-labelledby="surveythemes-tab">
            <div class="list-surveys">
                <h2 class="h3"><?= gT('Installed survey themes:') ?></h2>
                <?php $this->renderPartial('./surveythemelist', [
                        'oSurveyTheme' => $oSurveyTheme,
                        'pageSize'     => $pageSize
                    ]); ?>
                <!-- Available Themes -->
                <?php if (!empty($aTemplatesWithoutDB['valid'])) : ?>
                    <h3><?php eT('Available survey themes:'); ?></h3>
                    <div id="templates_no_db" >
                        <table class="items table table-hover">
                            <caption class="visually-hidden"><?php eT('Available survey themes:'); ?></caption>
                            <thead>
                            <tr>
                                <th><?php eT('Preview'); ?></th>
                                <th><?php eT('Folder'); ?></th>
                                <th><?php eT('Description'); ?></th>
                                <th><?php eT('Type'); ?></th>
                                <th><?php eT('Extends'); ?></th>
                                <th><?php eT('Action'); ?></th>
                            </tr>
                            </thead>

                            <tbody>
                            <?php /** @var TemplateManifest $oTemplate */ ?>
                            <?php $surveyThemeIterator = 0 ?>
                            <?php foreach ($aTemplatesWithoutDB['valid'] as $key => $oTemplate) : ?>
                                <tr class="odd">
                                    <td class="col-lg-1"><?php echo $oTemplate->getPreview(); ?></td>
                                    <td class="col-lg-2"><?php echo CHtml::encode($oTemplate->sTemplateName); ?></td>
                                    <td class="col-lg-3"><?php echo $oTemplate->getDescription(); ?></td>
                                    <td class="col-lg-2"><?php eT('XML themes'); ?></td>
                                    <td class="col-lg-1"><?php echo $oTemplate->config->metadata->extends; ?></td>
                                    <?php if (TemplateConfig::isCompatible($oTemplate->path . 'config.xml')) : ?>
                                        <td class="col-lg-2"><?php echo $oTemplate->getButtons(); ?></td>
                                    <?php else : ?>
                                        <td class="col-lg-2">
                                            <div class="d-grid gap-2">
                                                <button type="button" class="btn btn-danger btn-sm" data-bs-toggle="modal"
                                                        data-bs-target="#templates_no_db_error_<?= $surveyThemeIterator ?>"
                                                        aria-label="<?= CHtml::encode(sprintf(gT('Show errors for theme %s', 'unescaped'), $oTemplate->sTemplateName)) ?>">
                                                    <i class="ri-error-warning-fill"></i><?= gT('Show errors') ?>
                                                </button>
                                                <div class="modal fade" id="templates_no_db_error_<?= $surveyThemeIterator ?>" tabindex="-1"
                                                     aria-labelledby="templates_no_db_error_title_<?= $surveyThemeIterator ?>" aria-hidden="true">
                                                    <div class="modal-dialog modal-lg">
                                                        <div class="modal-content">
                                                            <div class="modal-header">
                                                                <h5 class="modal-title" id="templates_no_db_error_title_<?= $surveyThemeIterator ?>"><?= gT('Errors') ?></h5>
                                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                            </div>
                                                            <div class="modal-body">
                                                                <p><?= gT('The theme is not compatible with your version of LimeSurvey.') ?><br>
                                                                    <a class="ls-link" href="https://www.limesurvey.org/manual/Extension_compatibility" target="_blank">
                                                                        <?= gT('For more information consult our manual.') ?>
                                                                    </a>
                                                                </p>
                                                                <p><?= gT('Custom theme options set for this theme have been reset to the default.') ?></p>
                                                            </div>
                                                            <div class="modal-footer">
                                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= gT('Close') ?></button>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                                <!-- Export -->
                                                <?php if (Permission::model()->hasGlobalPermission('templates', 'export') && class_exists('ZipArchive')) : ?>
                                                    <a class="btn btn-outline-secondary btn-sm" id="template_export_link_<?= CHtml::encode($oTemplate->sTemplateName) ?>"
                                                       href="<?php echo $this->createUrl('admin/themes/sa/templatezip/templatename/' . $oTemplate->sTemplateName) ?>"
                                                       aria-label="<?= CHtml::encode(sprintf(gT('Export theme %s', 'unescaped'), $oTemplate->sTemplateName)) ?>">
                                                        <span class="ri-upload-fill"></span>
                                                        <?php eT("Export"); ?>
                                                    </a>
                                                <?php endif; ?>
                                                <!-- Delete -->
                                                <?php if (Permission::model()->hasGlobalPermission('templates', 'delete')) : ?>
                                                    <a id="template_delete_link_<?= CHtml::encode($oTemplate->sTemplateName) ?>"
                                                       href="<?php echo Yii::app()->getController()->createUrl('admin/themes/sa/deleteAvailableTheme/') ?>"
                                                       data-post='{ "templatename": "<?= CHtml::encode($oTemplate->sTemplateName) ?>" }'
                                                       data-text="<?php eT('Are you sure you want to delete this theme?'); ?>"
                                                       data-button-no="<?= gT('Cancel'); ?>"
                                                       data-button-yes="<?= gT('Delete'); ?>"
                                                       title="<?php eT('Delete'); ?>"
                                                       aria-label="<?= CHtml::encode(sprintf(gT('Delete theme %s', 'unescaped'), $oTemplate->sTemplateName)) ?>"
                                                       class="btn btn-danger btn-sm selector--ConfirmModal"
                                                       role="button">
                                                        <span class="ri-delete-bin-fill"></span>
                                                        <?php eT('Delete'); ?>
                                                    </a>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                                <?php $surveyThemeIterator++ ?>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
                <!-- End Available Themes -->
                <!-- Broken Themes  -->
                <?php if (!empty($aTemplatesWithoutDB['invalid'])) : ?>
                    <h3><?php eT('Broken survey themes'); ?></h3>
                    <div id="thembes_broken" >
                        <table class="items table table-hover">
                            <caption class="visually-hidden"><?php eT('Broken survey themes'); ?></caption>
                            <thead>
                            <tr>
                                <th><?php eT('Name'); ?></th>
                                <th><?php eT('Error message'); ?></th>
                                <th><?php eT('Action'); ?></th>
                            </tr>
                            </thead>

                            <tbody>
                            <?php foreach ($aTemplatesWithoutDB['invalid'] as $sName => $oBrokenTheme) : ?>
                                <tr class="odd">
                                    <td class="col-lg-1 text-danger"><?= $sName ?></td>
                                    <td class="col-lg-8 ">
                                        <blockquote><?= $oBrokenTheme['error'] ?? '' ?></blockquote>
                                    </td>
                                    <td class="col-lg-2">
                                        <div class="d-grid gap-2">
                                            <!-- Export -->
                                            <?php if (Permission::model()->hasGlobalPermission('templates', 'export') && class_exists('ZipArchive')) : ?>
                                                <a class="btn btn-outline-secondary btn-sm" id="broken_template_export_link_<?= CHtml::encode($sName) ?>"
                                                   href="<?php echo $this->createUrl('admin/themes/sa/brokentemplatezip/templatename/' . $sName) ?>"
                                                   aria-label="<?= CHtml::encode(sprintf(gT('Export theme %s', 'unescaped'), $sName)) ?>">
                                                    <span class="ri-upload-fill"></span>
                                                    <?php eT("Export"); ?>
                                                </a>
                                            <?php endif; ?>
                                            <!-- Delete -->
                                            <?php if (Permission::model()->hasGlobalPermission('templates', 'delete')) : ?>
                                                <a id="broken_template_delete_link_<?= CHtml::encode($sName) ?>"
                                                   href="<?php echo Yii::app()->getController()->createUrl('admin/themes/sa/deleteBrokenTheme/'); ?>"
                                                   data-post='{ "templatename": "<?php echo CHtml::encode($sName); ?>" }'
                                                   data-text="<?php eT('Are you sure you want to delete this theme?'); ?>"
                                                   data-button-no="<?= gT('Cancel'); ?>"
                                                   data-button-yes="<?= gT('Delete'); ?>"
                                                   title="<?php eT('Delete'); ?>"
                                                   aria-label="<?= CHtml::encode(sprintf(gT('Delete theme %s', 'unescaped'), $sName)) ?>"
                                                   class="btn btn-danger btn-sm selector--ConfirmModal"
                                                   role="button">
                                                    <span class="ri-delete-bin-fill"></span>
                                                    <?php eT('Delete'); ?>
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
                <!-- End Broken Themes -->
                <!-- Deprecated Themes -->
                <?php $aDeprecatedThemes = Template::getDeprecatedTemplates(); ?>
                <?php if (count($aDeprecatedThemes) > 0) : ?>
                    <h3><?php eT('Deprecated survey themes:'); ?></h3>
                    <div id="deprecatedThemes" >
                        <table class="items table table-hover">
                            <caption class="visually-hidden"><?php eT('Deprecated survey themes:'); ?></caption>
                            <thead>
                            <tr>
                                <th><?php eT('Name'); ?></th>
                                <th><?php eT('Export'); ?></th>
                            </tr>
                            </thead>

                            <tbody>
                            <?php foreach ($aDeprecatedThemes as $aDeprecatedTheme) : ?>
                                <tr class="odd">
                                    <td class="col-lg-9"><?php echo $aDeprecatedTheme['name']; ?></td>
                                    <td class="col-lg-2">
                                        <div class="d-grid gap-2">
                                            <?php if (Permission::model()->hasGlobalPermission('templates', 'export') && class_exists('ZipArchive')) : ?>
                                                <a class="btn btn-outline-secondary btn-sm" id="deprecated_template_export_link_<?= CHtml::encode($aDeprecatedTheme['name']) ?>"
                                                   href="<?php echo $this->createUrl('admin/themes/sa/deprecatedtemplatezip/templatename/' . $aDeprecatedTheme['name']) ?>"
                                                   aria-label="<?= CHtml::encode(sprintf(gT('Export theme %s', 'unescaped'), $aDeprecatedTheme['name'])) ?>"
                                                   role="button">
                                                    <span class="ri-upload-fill"></span>
                                                    <?php eT("Export"); ?>
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
                <!-- End Deprecated Themes -->
            </div>
        </div>
        <div id="adminthemes" class="tab-pane" role="tabpanel" aria-labelledby="adminthemes-tab">
            <div class="list-surveys">
                <h2 class="h3"><?php eT('Available admin themes:'); ?></h2>
                <div id="admin_themes">
                    <table class="items table table-hover">
                        <caption class="visually-hidden"><?php eT('Available admin themes:'); ?></caption>
                        <thead>
                        <tr>
                            <th><?php eT('Preview'); ?></th>
                            <th><?php eT('Folder'); ?></th>
                            <th><?php eT('Description'); ?></th>
                            <th><?php eT('Type'); ?></th>
                            <th><?php eT('Action'); ?></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php $adminThemeIterator = 0 ?>
                        <?php foreach ($aAdminThemes as $key => $oTheme) : ?>
                            <tr class="odd">
                                <td class="col-lg-1"><?php echo $oTheme->preview; ?></td>
                                <td class="col-lg-2"><?php echo CHtml::encode($oTheme->metadata->name); ?></td>
                                <td class="col-lg-3"><?php echo CHtml::encode($oTheme->metadata->description); ?></td>
                                <td class="col-lg-2"><?php eT('Core admin theme'); ?></td>
                                <td class="col-lg-1">
                                    <?php if (TemplateConfig::isCompatible($oTheme->path . 'config.xml')) : ?>
                                        <?php if ($oTheme->name === App()->getConfig('admintheme')) : ?>
                                            <h3 role="presentation"><strong class="text-info"><?php eT("Selected") ?></strong></h3>
                                        <?php else : ?>
                                            <a href="<?= $this->createUrl("themeOptions/setAdminTheme/", ['sAdminThemeName' => $oTheme->name]) ?>"
                                               aria-label="<?= CHtml::encode(sprintf(gT('Select theme %s', 'unescaped'), $oTheme->metadata->name)) ?>"
                                               class="btn btn-outline-secondary btn-sm">
                                                <?= gT("Select") ?>
                                            </a>
                                        <?php endif; ?>
                                    <?php else : ?>
                                        <button type="button" class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#admin_theme_error_<?= $adminThemeIterator ?>"
                                                aria-label="<?= CHtml::encode(sprintf(gT('Show errors for theme %s', 'unescaped'), $oTheme->metadata->name)) ?>">
                                            <i class="ri-error-warning-fill"></i><?= gT('Show errors') ?>
                                        </button>
                                        <div class="modal fade" id="admin_theme_error_<?= $adminThemeIterator ?>" tabindex="-1"
                                             aria-labelledby="admin_theme_error_title_<?= $adminThemeIterator ?>" aria-hidden="true">
                                            <div class="modal-dialog modal-lg">
                                                <div class="modal-content">
                                                    <div class="modal-header">
                                                        <h5 class="modal-title" id="admin_theme_error_title_<?= $adminThemeIterator ?>"><?= gT('Errors') ?></h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                    </div>
                                                    <div class="modal-body">
                                                        <p><?= gT('The theme is not compatible with your version of LimeSurvey.') ?></p>
                                                        <a href="https://www.limesurvey.org/manual/Extension_compatibility" target="_blank">
                                                            <?= gT('For more information consult our manual.') ?>
                                                        </a>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= gT('Close') ?></button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php $adminThemeIterator++?>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div id="questionthemes" class="tab-pane" role="tabpanel" aria-labelledby="questionthemes-tab">
            <div class="col-12 list-surveys">
                <?php echo '<h2 class="h3">' . gT('Question themes:') . '</h2>'; ?>
                <!-- Installed Question Themes -->
                <?php $this->renderPartial('./installedthemelist', array('oQuestionTheme' => $oQuestionTheme, 'pageSize' => $pageSize)); ?>
                <!-- Available Question Themes and broken question themes-->
                <?php $this->renderPartial('./availablethemelist', array('oQuestionTheme' => $oQuestionTheme, 'pageSize' => $pageSize)); ?>
            </div>
        </div>
    </div>
</div>

<?php $this->renderPartial(
    './surveythememenu',
    [
            'canImport' => $canImport,
            'importErrorMessage' => $importErrorMessage,
            'importModal' => 'importSurveyModal',
            'importTemplate' => 'importSurveyTemplate',
            'themeType' => 'survey'
        ]
); ?>

<?php $this->renderPartial(
    './surveythememenu',
    [
            'canImport' => $canImport,
            'importErrorMessage' => $importErrorMessage,
            'importModal' => 'importQuestionModal',
            'importTemplate' => 'importQuestionTemplate',
            'themeType' => 'question'
        ]
); ?>
</div>
<script>
    $('#themelist a').click(function (e) {
        var target = $(e.target).attr("href");
        $("#uploadandinstall").css('visibility', 'visible');
        if (target === "#questionthemes") {
            $("#uploadandinstall").attr('data-bs-target', '#importQuestionModal');
        }
        if (target === "#surveythemes") {
            $("#uploadandinstall").attr('data-bs-target', '#importSurveyModal');
        }
        if(target === "#adminthemes") { //no upload$install for adminthemes
            $("#uploadandinstall").attr('data-bs-target', '');
            $("#uploadandinstall").css('visibility', 'hidden');
        }
    });
</script>
