<?php
/**
 * @var AdminController $this
 * @var CActiveDataProvider $dataProvider
 * @var Surveymenu $model
 * @var SurveymenuEntries $entries_model
 */

$pageSize = Yii::app()->user->getState('pageSize', Yii::app()->params['defaultPageSize']);

// DO NOT REMOVE This is for automated testing to validate we see that page
echo viewHelper::getViewTestTag('surveyMenus');

?>

<div class="row">
    <div class="col-12">
        <!-- Tabs -->
        <ul class="nav nav-tabs" id="menueslist" role="tablist">
            <li class="nav-item">
                <a id="menueslist-tab-surveymenues" class="nav-link active" role="tab" data-bs-toggle="tab" href="#surveymenues" aria-controls="surveymenues" aria-selected="true" tabindex="0">
                    <?php eT('Survey menus'); ?>
                </a>
            </li>
            <li class="nav-item">
                <a id="menueslist-tab-surveymenuentries" class="nav-link" role="tab" data-bs-toggle="tab" href="#surveymenuentries" aria-controls="surveymenuentries" aria-selected="false" tabindex="-1">
                    <?php eT('Survey menu entries'); ?>
                </a>
            </li>
        </ul>
        <!-- Tab Content -->
        <div class="tab-content">
            <!-- Survey Menu -->
            <div id="surveymenues" class="tab-pane show active" role="tabpanel" aria-labelledby="menueslist-tab-surveymenues">
                <div class="col-12 ls-space margin top-15">
                    <div class="col-12 ls-flex-item">
                        <?php
                        require_once Yii::getPathOfAlias('application.extensions.admin.grid.FloatingActionsWidget.actions.SurveyMenuListMassiveActions') . '.php';
                        $floatingActions = \actions\SurveyMenuListMassiveActions::getActions();
                        $this->widget('ext.admin.grid.FloatingActionsWidget.FloatingActionsWidget', [
                            'pk' => 'id',
                            'gridId' => 'surveymenu-grid',
                            'aActions' => $floatingActions,
                        ]);

                        $this->widget(
                            'application.extensions.admin.grid.CLSGridView',
                            [
                                'dataProvider' => $model->search(),
                                'id' => 'surveymenu-grid',
                                'lsCaption' => gT('Survey menus'),
                                'columns' => $model->getColumns(),
                                'filter' => $model,
                                'emptyText' => gT('No customizable entries found.'),
                                'lsPageSizeCurrentValue' => $pageSize,
                                'rowHtmlOptionsExpression' => '["data-surveymenu-id" => $data->id]',
                                'ajaxType' => 'POST',
                                'ajaxUpdate' => 'surveymenu-grid',
                                'lsShowSelectionBar' => false,
                                'lsAfterAjaxUpdate'  => ['surveyMenuFunctions();'],
                            ]
                        ); ?>
                    </div>
                </div>
            </div>

            <!-- Survey Menu Entries -->
            <div id="surveymenuentries" class="tab-pane" role="tabpanel" aria-labelledby="menueslist-tab-surveymenuentries">
                <?php App()->getController()->renderPartial('surveymenu_entries/index', ['model' => $entries_model]); ?>
            </div>
        </div>
    </div>
</div>

<input type="hidden" id="surveymenu_open_url_selected_entry" value="0"/>
<!-- modal! -->

<?php // The title is part of the form loaded by ajax (_form.php) ?>
<div class="modal fade" id="editcreatemenu" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="editcreatemenu-title editcreatemenu-title-dialogsr">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
        </div>
    </div>
</div>
<div class="modal fade" id="deletesurveymenumodal" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h5"><?php eT("Delete this survey menu?"); ?></h2>
            </div>
            <div class="modal-body">
                <?php eT("All menu entries of this menu will also be deleted."); ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-cancel" data-bs-dismiss="modal"><?php eT('Cancel'); ?></button>
                <button type="button" id="deletemodal-confirm" class="btn btn-danger">
                    <?php eT('Delete'); ?>
                </button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="restoremodalsurveymenu" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h5"><?php eT("Really restore the default survey menus (survey menu entries)?"); ?></h2>
            </div>
            <div class="modal-body">
                <p>
                    <?php eT("All custom menus will be lost."); ?>
                </p>
                <p>
                    <?php eT("Please do a backup of the menu (menu entries) you want to keep."); ?>
                </p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-cancel" data-bs-dismiss="modal">
                    <?php eT('Cancel'); ?>
                </button>
                <button
                    type="button"
                    id="reset-menus-confirm"
                    class="btn btn-danger"
                    data-urlmenu="<?= Yii::app()->getController()->createUrl('/admin/menus/sa/restore'); ?>"
                    data-urlmenuentry="<?= Yii::app()->getController()->createUrl('/admin/menuentries/sa/restore'); ?>"
                >
                    <?php eT('Restore default'); ?>
                </button>
            </div>
        </div>
    </div>
</div>

<script>
    $('#menueslist a').on('shown.bs.tab', function () {
        var tabId = $(this).attr('href');
        $('.tab-dependent-button:not([data-tab="' + tabId + '"])').hide();
        $('.tab-dependent-button[data-tab="' + tabId + '"]').show();
    });
    $(document).on('ready pjax:scriptcomplete', function () {
        if (window.location.hash) {
            $('#menueslist').find('a[href=' + window.location.hash + ']').trigger('click');
        }
    });

    var surveyMenuFunctions = function () {
        getBindActionForSurveymenus('#editcreatemenu', 'surveymenu-grid', {
            loadSurveyEntryFormUrl: "<?php echo Yii::app()->urlManager->createUrl('/admin/menus/sa/getsurveymenuform') ?>",
            deleteEntryUrl: "<?php echo Yii::app()->getController()->createUrl('/admin/menus/sa/delete'); ?>"
        })
    }
    surveyMenuFunctions();

    var surveyMenuEntryFunctions = function () {
        getBindActionForSurveymenuEntries('#editcreatemenuentry', 'surveymenu-entries-grid', {
            loadSurveyEntryFormUrl: "<?php echo Yii::app()->urlManager->createUrl('/admin/menuentries/sa/getsurveymenuentryform') ?>",
            restoreEntriesUrl: "<?php echo Yii::app()->getController()->createUrl('/admin/menuentries/sa/restore'); ?>",
            reorderEntriesUrl: "<?php echo Yii::app()->getController()->createUrl('/admin/menuentries/sa/reorder'); ?>",
            deleteEntryUrl: "<?php echo Yii::app()->getController()->createUrl('/admin/menuentries/sa/delete'); ?>"
        })
    }
    surveyMenuEntryFunctions();

    // The create / edit dialogs are opened by script: give the focus back to the control that opened them
    // (for an action of a row menu, which is hidden again, to the button of that menu)
    $('#editcreatemenu, #editcreatemenuentry').on('show.bs.modal', function () {
        var opener = document.activeElement;
        var $menu = $(opener).closest('.dropdown-menu[data-for-ls-dropdown-toggle-id]');
        if ($menu.length) {
            opener = document.querySelector('[data-ls-dropdown-toggle-id="' + $menu.attr('data-for-ls-dropdown-toggle-id') + '"]');
        }
        $(this).data('opener', opener);
    }).on('hidden.bs.modal', function () {
        var opener = $(this).data('opener');
        if (opener && document.body.contains(opener) && $(opener).is(':visible')) {
            opener.focus();
        }
    });
</script>

