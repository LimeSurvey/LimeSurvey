<?php
/* @var $this AdminController */

/* @var $dataProvider CActiveDataProvider */

$pageSize = Yii::app()->user->getState('pageSize', Yii::app()->params['defaultPageSize']);

// DO NOT REMOVE This is for automated testing to validate we see that page
echo viewHelper::getViewTestTag('surveyMenuEntries');

?>


<div class="ls-flex-row">
    <div class="col-12 ls-flex-item">
        <?php
        require_once Yii::getPathOfAlias('application.extensions.admin.grid.FloatingActionsWidget.actions.SurveyMenuEntriesMassiveActions') . '.php';
        $floatingActions = \actions\SurveyMenuEntriesMassiveActions::getActions();
        $this->widget('ext.admin.grid.FloatingActionsWidget.FloatingActionsWidget', [
            'pk' => 'id',
            'gridId' => 'surveymenu-entries-grid',
            'aActions' => $floatingActions,
        ]);

        $this->widget('application.extensions.admin.grid.CLSGridView', [
            'dataProvider' => $model->search(),
            'id' => 'surveymenu-entries-grid',
            'lsCaption' => gT('Survey menu entries'),
            'columns' => $model->getColumns(),
            'filter' => $model,
            'emptyText' => gT('No customizable entries found.'),
            'lsPageSizeCurrentValue' => $pageSize,
            'rowHtmlOptionsExpression' => '["data-surveymenu-entry-id" => $data->id]',
            'ajaxType' => 'POST',
            'ajaxUpdate' => 'surveymenu-entries-grid',
            'lsShowSelectionBar' => false,
            'lsAfterAjaxUpdate'        => ['surveyMenuEntryFunctions();'],
        ]);
        ?>
    </div>
</div>

<input type="hidden" id="surveymenu_open_url_selected_entry" value=""/>
<!-- modal! -->

<?php // The title is part of the form loaded by ajax (_form.php) ?>
<div class="modal fade" id="editcreatemenuentry" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="editcreatemenuentry-title editcreatemenuentry-title-dialogsr">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
        </div>
    </div>
</div>

<div class="modal fade" id="deletemodal" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="deletemodal-title deletemodal-title-dialogsr">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <?php
            Yii::app()->getController()->renderPartial(
                '/layouts/partial_modals/modal_header',
                ['modalTitle' => gT('Delete this survey menu entry'), 'modalTitleId' => 'deletemodal-title']
            );
            ?>
            <div class="modal-body">
                <?php eT("Please be careful - if you delete default entries you may not be able access some parts of the application."); ?>
            </div>
            <div class="modal-footer">
          <button type="button" class="btn btn-cancel" data-bs-dismiss="modal">
                    <?php eT('Cancel'); ?>
                </button>
                <button type="button" id="deletemodalentry-confirm" class="btn btn-danger">
                    <?php eT('Delete'); ?>
                </button>
            </div>
        </div>
    </div>
</div>
