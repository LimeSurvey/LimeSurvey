<?php
/**
* This file render the list of surveys
* It use the Survey model search method to build the data provider.
*
* @var $model  Survey
*/

// DO NOT REMOVE This is for automated testing to validate we see that page
echo viewHelper::getViewTestTag('listSurveys');

?>
<div class="ls-space list-surveys">
    <ul class="nav nav-tabs" id="surveysystem" role="tablist">
        <?php // The list items are only containers of the tabs: without a role they are announced as items outside of a list ?>
        <li class="nav-item" role="presentation"><a class="nav-link active" id="surveys-tab" href="#surveys" aria-controls="surveys" aria-selected="true" role="tab" data-bs-toggle="tab"><?php eT('Survey list'); ?></a></li>
        <li class="nav-item" role="presentation"><a class="nav-link" id="surveygroups-tab" href="#surveygroups" aria-controls="surveygroups" aria-selected="false" role="tab" data-bs-toggle="tab"><?php eT('Survey groups'); ?></a></li>
    </ul>
    <div class="tab-content">
        <div id="surveys" class="tab-pane show active" role="tabpanel" aria-labelledby="surveys-tab">
            <!-- Survey List widget -->
            <?php $this->widget('ext.admin.survey.ListSurveysWidget.ListSurveysWidget', array(
                        'pageSize' => Yii::app()->user->getState('pageSize', Yii::app()->params['defaultPageSize']),
                        'model' => $model,
                ));
                                                                                                                                                                                                    ?>
        </div>

        <div id="surveygroups" class="tab-pane" role="tabpanel" aria-labelledby="surveygroups-tab">
            <h2 class="pagetitle h3 ls-space margin top-25"><?php eT('Survey groups'); ?></h2>
            <div class="row">
                <div class="col-12 content-right">
                    <?php
                    $this->widget('application.extensions.admin.grid.CLSGridView', [
                        'id'               => 'surveygroups--gridview',
                        'lsCaption'        => gT('List of survey groups', 'unescaped'),
                        'dataProvider'     => $groupModel->search(),
                        'lsAfterAjaxUpdate'          => [],
                        'columns'          => $groupModel->columns,
                        'lsRowLink' => 'App()->createUrl("admin/surveysgroups/sa/update/",array("id"=>$data->gsid))',
                        'lsPageSizeCurrentValue'     => Yii::app()->user->getState('pageSizeTemplateView', Yii::app()->params['defaultPageSize']),
                    ]);
                    ?>
                </div>
            </div>
        </div>
    </div>
</div>
<script type="text/javascript">
    $('#surveysystem a').on('shown.bs.tab', function () {
        var tabId = $(this).attr('href');
        $('.tab-dependent-button:not([data-tab="' + tabId + '"])').toggleClass("d-none");
        $('.tab-dependent-button[data-tab="' + tabId + '"]').toggleClass("d-none");
    });
    $(document).on('ready pjax:scriptcomplete', function(){
        if(window.location.hash){
            $('#surveysystem').find('a[href='+window.location.hash+']').trigger('click');
        }
    })
</script>
<!-- To update rows per page via ajax -->
<script type="text/javascript">
    //show tooltip for gridview icons
    var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'))
    var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl)
    })
</script>
