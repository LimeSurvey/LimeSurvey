<?php if ($hasSurveyContentReadPermission) : ?>
    <?php
    $languagesDropDownItems = '';
    if (count($surveyLanguages) > 1) {
        $languagesDropDownItems = '<ul class="dropdown-menu" style="min-width : 252px;">';
        $languagesDropDownItems .= $this->renderPartial(
            '/surveyAdministration/partial/topbar/languagesDropdownItems',
            [
                'surveyLanguages' => $surveyLanguages,
                'type' => "question",
                'sid' => $surveyid,
                'gid' => $gid,
                'qid' => $qid
            ],
            true
        );
        $languagesDropDownItems .= '</ul>';
    }
    ?>
    <!-- Preview question -->
    <?php
    $this->widget('ext.ButtonWidget.ButtonWidget', [
        'name' => 'ls-preview-question',
        'id' => 'ls-preview-question',
        'text' => gT('Preview question'),
        'icon' => 'ri-eye-fill',
        'isDropDown' => count($surveyLanguages) > 1,
        'dropDownContent' => $languagesDropDownItems,
        'link' => Yii::App()->createUrl("survey/index/action/previewquestion/sid/$surveyid/gid/$gid/qid/$qid"),
        'htmlOptions' => [
            // No button role: without the language dropdown this is a link that opens the preview in a new tab
            'class' => 'btn btn-secondary btntooltip',
            'target' => '_blank',
        ],
    ]); ?>
<?php endif; ?>
