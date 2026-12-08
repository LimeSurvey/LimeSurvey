<?php
/**
 * @var $tgis AdminController
 */
?>

<script type="text/javascript">
    var sImageURL = '';
    var duplicatelabelcode = '<?php eT('Error: You are trying to use duplicate label codes.', 'js'); ?>';
    var otherisreserved = '<?php eT("Error: 'other' is a reserved keyword.", 'js'); ?>';
    var quickaddtitle = '<?php eT('Quick-add subquestion or answer items', 'js'); ?>';
</script>

<div class="col-12 list-surveys">
    <?= // DO NOT REMOVE This is for automated testing to validate we see that page
    viewHelper::getViewTestTag('createLabelSets') ?>

    <div class="row">
        <div class="col-12 content-right">
            <!-- Tabs -->
            <ul class="nav nav-tabs" id="edit-survey-text-element-language-selection" role="tablist" aria-label="<?= gT('Label set') ?>">
                <li class="nav-item" role="presentation">
                    <a class="nav-link active"
                       id="editlabel-tab-0"
                       href="#neweditlblset0"
                       role="tab"
                       data-bs-toggle="tab"
                       aria-controls="neweditlblset0"
                       aria-selected="true">
                        <?php echo $tabitem; ?>
                    </a>
                </li>
                <?php if ($action === "newlabelset" && Permission::model()->hasGlobalPermission('labelsets', 'import')) : ?>
                    <li class="nav-item" role="presentation">
                        <a class="nav-link"
                           id="editlabel-tab-1"
                           href="#neweditlblset1"
                           role="tab"
                           data-bs-toggle="tab"
                           aria-controls="neweditlblset1"
                           aria-selected="false">
                            <?php eT("Import label set(s)"); ?>
                        </a>
                    </li>
                <?php endif; ?>
            </ul>


            <!-- Tabs content -->
            <div class="tab-content">
                <div id="neweditlblset0" class="tab-pane fade show active" role="tabpanel" aria-labelledby="editlabel-tab-0">
                    <!-- Form -->
                    <?php echo CHtml::form(["admin/labels/sa/process"], 'post', ['class' => 'form form30 ', 'id' => 'labelsetform', 'onsubmit' => "return isEmpty(document.getElementById('label_name'), '" . gT("Error: You have to enter a name for this label set.", "js") . "')"]); ?>
                    <!-- Set name -->
                    <div class="row">
                        <div class="mb-3 col-lg-6">
                            <label class="form-label required" for='label_name'><?php eT("Set name:"); ?> <span class="required" aria-hidden="true">*</span></label>
                            <div class="">
                                <?php echo CHtml::textField('label_name', $lbname ?? "", ['maxlength' => 100, 'size' => 50, 'class' => 'form-control', 'aria-required' => 'true']); ?>
                            </div>
                        </div>

                        <!-- Languages -->
                        <div class="mb-3 col-lg-6">
                            <label class="form-label required" id="languageids-label" for="languageids"><?php eT("Languages:"); ?> <span class="required" aria-hidden="true">*</span></label>
                            <div class="">
                                <?php
                                $aAllLanguages = getLanguageDataRestricted(false, 'short');
                                if (isset($esrow)) {
                                    unset($aAllLanguages[$esrow['language']]);
                                }
                                Yii::app()->getController()->widget(
                                    'yiiwheels.widgets.select2.WhSelect2',
                                    [
                                        'asDropDownList' => true,
                                        'htmlOptions'    => [
                                            'id' => 'languageids',
                                            'multiple' => 'multiple',
                                            'style' => "width: 80%",
                                            'required' => 'required',
                                            'aria-labelledby' => 'languageids-label',
                                        ],
                                        'data'           => $aAllLanguages,
                                        'value'          => $langidsarray,
                                        'name'           => 'languageids',
                                        'pluginOptions'  => [
                                            'placeholder' => gT('Select languages', 'unescaped'),
                                        ]
                                    ]
                                ); ?>
                                <input type='hidden' name='oldlanguageids' id='oldlanguageids' value='<?php echo $langids; ?>'/>
                                <?php // Shown instead of the browser message of the (hidden) select, and announced to screen readers ?>
                                <div id="languageids-error" class="text-danger mt-1" role="alert"
                                     data-message="<?= CHtml::encode(gT('Please select at least one language.', 'unescaped')) ?>"></div>
                            </div>
                        </div>
                    </div>
                    <p class="note"><?php printf(gT('Fields with %s*%s are required.'), '<span class="required">', '</span>'); ?></p>


                    <p>
                    <input type='submit' class="d-none" value='<?php if ($action === "newlabelset") {
                            eT("Save");
                                                               } else {
                                                                   eT("Update");
                                                               } ?>'/>
                        <input type='hidden' name='action' value='<?php if ($action === "newlabelset") {
                            echo "insertlabelset";
                                                                  } else {
                                                                      echo "updateset";
                                                                  } ?>'/>

                        <?php if ($action === "editlabelset") { ?>
                            <input type='hidden' name='lid' value='<?php echo $lblid; ?>'/>
                        <?php } ?>
                    </p>
                    <?php echo CHtml::endForm() ?>
                </div>
                <!-- Import -->
                <?php if ($action === "newlabelset" && Permission::model()->hasGlobalPermission('labelsets', 'import')) : ?>
                    <div id="neweditlblset1" class="tab-pane fade" role="tabpanel" aria-labelledby="editlabel-tab-1">
                        <?php echo CHtml::form(["admin/labels/sa/import"], 'post', ['enctype' => 'multipart/form-data', 'class' => 'form', 'id' => 'importlabels', 'name' => "importlabels"]); ?>
                        <?php // Full width on small screens, so the file field and its "No file chosen" text are not cut off ?>
                        <div class="mb-3 col-12 col-md-6">
                            <label class="form-label" for='the_file'>
                                <?php echo gT("Select label set file (*.lsl):");
                                if (isFileUploadSizeLimited()) {
                                    echo '<br>' . sprintf(gT("(Maximum file size: %01.2f MB)"), getMaximumFileUploadSize() / 1024 / 1024);
                                } ?>
                            </label>
                            <input id='the_file' class="form-control col" name='the_file' type='file' accept=".lsl"/>
                            <div class="col"></div>
                            <div class="col"></div>
                        </div>
                        <div class="mb-3">
                            <label class=" form-label" for='checkforduplicates'>
                                <?php eT("Don't import if label set already exists:"); ?>
                            </label>
                            <input id="ytcheckforduplicates" name="checkforduplicates" type="hidden" value="0" >
                            <input id="checkforduplicates" name="checkforduplicates" type="checkbox" value="1" checked>
                        </div>

                        <div class="mb-3">
                            <div class="">
                            <input type='submit' class='btn btn-outline-secondary' value='<?php eT("Import label set(s)"); ?>'/>
                                <input type='hidden' name='action' value='importlabels'/>
                            </div>
                        </div>
                        <?php echo CHtml::endForm() ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php
App()->getClientScript()->registerScript('LabelSetLanguagesRequired', "
(function () {
    var \$languages = $('#languageids');
    var \$error = $('#languageids-error');
    // The field the keyboard focus goes to is the search field of Select2
    var searchField = function () {
        return \$languages.next('.select2-container').find('.select2-search__field');
    };
    var markRequired = function () {
        searchField().attr('aria-required', 'true').attr('aria-describedby', 'languageids-error');
        // The combobox that is named by the \"Languages\" label
        \$languages.next('.select2-container').find('.select2-selection').attr('aria-required', 'true');
    };
    markRequired();
    \$languages.on('invalid', function (e) {
        // Replaces the browser message, which is attached to the hidden select
        e.preventDefault();
        \$error.text(\$error.data('message'));
        searchField().attr('aria-invalid', 'true').trigger('focus');
        $('#ls-loading').hide();
    });
    \$languages.on('change', function () {
        markRequired();
        if (\$languages.val() && \$languages.val().length) {
            \$error.text('');
            searchField().removeAttr('aria-invalid');
        }
    });
})();
", LSYii_ClientScript::POS_POSTSCRIPT);
?>
