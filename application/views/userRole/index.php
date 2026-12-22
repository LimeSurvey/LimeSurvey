<?php
/**
 * @var UserRoleController $this
 * @var CActiveDataProvider $dataProvider
 * @var Permissiontemplates $model
 */

$pageSize = Yii::app()->user->getState('pageSize', Yii::app()->params['defaultPageSize']);
// DO NOT REMOVE This is for automated testing to validate we see that page
echo viewHelper::getViewTestTag('roles');

?>
<?php //$this->renderPartial('partials/_menubar', []); ?>
<div class="col-12">
    <div class="row">
        <div class="col-12">
            <?php
            require_once Yii::getPathOfAlias('application.extensions.admin.grid.FloatingActionsWidget.actions.UserRoleListMassiveActions') . '.php';
            $floatingActions = \actions\UserRoleListMassiveActions::getActions();
            $this->widget('ext.admin.grid.FloatingActionsWidget.FloatingActionsWidget', [
                'pk'       => 'selectedRole',
                'gridId'   => 'RoleControl--identity-gridPanel',
                'aActions' => $floatingActions,
            ]);

            $this->widget(
                'application.extensions.admin.grid.CLSGridView',
                [
                    'id' => 'RoleControl--identity-gridPanel',
                    'lsCaption' => gT('User roles'),
                    'htmlOptions' => ['class' => 'table-responsive grid-view-ls'],
                    'dataProvider' => $model->search(),
                    'columns' => $model->columns,
                    'filter' => $model,
                    'lsShowSelectionBar' => false,
                    'ajaxType' => 'POST',
                    'ajaxUpdate' => 'RoleControl--identity-gridPanel',
                    'lsAfterAjaxUpdate' => [
                        'LS.RoleControl.bindButtons();',
                        'LS.RoleControl.restoreFocus(true);',
                    ],
                    'ajaxUpdateError' => 'function(xhr, textStatus, errorThrown, err){LS.RoleControl.clearRestoreFocus();if(xhr.status !== 401 && err){alert(err);}}',
                    'lsPageSizeCurrentValue' => $pageSize,
                ]
            );
            ?>
        </div>
    </div>
    <div id='RoleControl-action-modal' class="modal fade RoleControl--selector--modal" tabindex="-1" role="dialog" aria-label="<?= CHtml::encode(gT('Loading...')) ?>" aria-modal="true">
        <div id="userrole-modal-dialog" class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
            </div>
        </div>
        <div id="RoleControl-action-modal-status" class="visually-hidden" role="status" data-loading-text="<?= CHtml::encode(gT('Loading...')) ?>"></div>
    </div>
</div>
