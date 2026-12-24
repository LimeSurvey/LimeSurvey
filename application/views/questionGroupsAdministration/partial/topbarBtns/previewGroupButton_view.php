

<?php if ($hasSurveyContentReadPermission) : ?>
    <?php
    $languagesDropDownItems = '';
    if (count($surveyLanguages) > 1) {
        $languagesDropDownItems = '<ul class="dropdown-menu" style="min-width : 252px;">';
        $languagesDropDownItems .= $this->renderPartial(
            '/surveyAdministration/partial/topbar/languagesDropdownItems',
            [
                'surveyLanguages' => $surveyLanguages,
                'type' => 'questionGroup',
                'sid' => $surveyid,
                'gid' => $gid,
            ],
            true
        );
        $languagesDropDownItems .= '</ul>';
    }
    ?>
<!-- Preview group -->
    <?php
    $this->widget('ext.ButtonWidget.ButtonWidget', [
        'name' => 'ls-group-preview-button',
        'id' => 'ls-group-preview-button',
        'text' => gT('Preview question group'),
        'icon' => 'ri-eye-fill',
        'isDropDown' => count($surveyLanguages) > 1,
        'dropDownContent' => $languagesDropDownItems,
        'link' => Yii::App()->createUrl("survey/index/action/previewgroup/sid/$surveyid/gid/$gid/"),
        'htmlOptions' => [
            // No button role: without the language dropdown this is a link that opens the preview in a new tab
            'class' => 'btn btn-secondary btntooltip',
            'target' => '_blank',
        ],
    ]); ?>
<?php endif; ?>

