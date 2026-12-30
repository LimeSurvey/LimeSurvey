
<?php
/**
 * @var $oSurveyTheme TemplateConfiguration
 */

require_once Yii::getPathOfAlias('application.extensions.admin.grid.FloatingActionsWidget.actions.SurveyThemeMassiveActions') . '.php';

$aFloatingActions = \actions\SurveyThemeMassiveActions::getActions();
// Accessible name of the row checkboxes, e.g. "Select Fruity TwentyThree (fruity_twentythree)"
$selectThemeLabel = gT('Select %s (%s)', 'unescaped');
$this->widget(
    'application.extensions.admin.grid.CLSGridView',
    [
        'dataProvider' => $oSurveyTheme->searchGrid(),
        'filter' => $oSurveyTheme,
        'id' => 'themeoptions-grid',
        'lsCaption' => gT('Survey themes'),
        'lsPageSizeCurrentValue'  => $pageSize,
        'columns' => [
            [
                'id' => 'id',
                'class' => 'CCheckBoxColumn',
                'selectableRows' => '100',
                // Title and name together: An extended theme keeps the title of its parent
                'ariaLabel' => function ($data) use ($selectThemeLabel) {
                    return sprintf($selectThemeLabel, $data->template->title ?? $data->template_name, $data->template_name);
                },
            ],
            [
                'header' => gT('Preview'),
                'name' => 'preview',
                'value' => '$data->preview',
                'type' => 'raw',
                'htmlOptions' => ['class' => 'col-lg-1'],
                'filter' => false,
            ],

            [
                'header' => gT('Name'),
                'name' => 'template_name',
                'value' => function ($data) {
                    $outdatedBadge = Template::isOutdatedTemplate($data->template) ? TemplateConfig::getOutdatedBadge() : '';
                    return '<strong>' . CHtml::encode($data->template->title) . '</strong>' . $outdatedBadge . '<br>' . CHtml::encode($data->template_name);
                },
                'htmlOptions' => ['class' => 'col-lg-2'],
                'type' => 'raw',
            ],

            [
                'header' => gT('Description'),
                'name' => 'template_description',
                'value' => '$data->description',
                'htmlOptions' => ['class' => 'col-lg-3 can-contain-link'],
                'type' => 'raw',
            ],

            [
                'header' => gT('Type'),
                'name' => 'template_type',
                'value' => '$data->typeIcon',
                'type' => 'raw',
                'htmlOptions' => ['class' => 'col-lg-2 text-center'],
                'filter' => [
                    'core' => gT('Core theme', 'unescaped'),
                    'user' => gT('User theme', 'unescaped')
                ],
                'filterInputOptions' => ['prompt' => gT('All')],
            ],

            [
                'header' => gT('Extends'),
                'name' => 'template_extends',
                'value' => '$data->template->extends',
                'htmlOptions' => ['class' => 'col-lg-2 text-center'],
            ],

            [
                'header' => gT('Action'),
                'name' => 'actions',
                'value' => '$data->buttons',
                'type' => 'raw',
                'htmlOptions' => ['class' => 'col-lg-1  text-center'],
                'filter' => false,
            ],

        ],
        'lsShowSelectionBar' => false,
        'ajaxUpdate' => true,
        'ajaxType' => 'POST',
        'afterAjaxUpdate' => 'function(id, data){window.LS.doToolTip();}',
    ]
);

if (!empty($aFloatingActions)) {
    $this->widget(
        'ext.admin.grid.FloatingActionsWidget.FloatingActionsWidget',
        [
            'pk'       => 'id',
            'gridId'   => 'themeoptions-grid',
            'aActions' => $aFloatingActions,
        ]
    );
}
?>

<!-- To update rows per page via ajax setSession-->
<?php
$script = '
                jQuery(document).on("change", "#themeoptions-pageSize", function(){
                    $.fn.yiiGridView.update("themeoptions-grid",{ data:{ pageSize: $(this).val() }});
                });
                ';
App()->getClientScript()->registerScript('themeoptions-grid', $script, LSYii_ClientScript::POS_POSTSCRIPT);
?>


