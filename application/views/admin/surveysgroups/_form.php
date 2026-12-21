<?php
/* @var $this SurveysGroupsController */

/* @var $model SurveysGroups */
/* @var $form CActiveForm */
?>
<div class="form col-lg-5">
    <?php $updateRigth = $aRigths['update'] ?>

    <?php
    $form = $this->beginWidget('TbActiveForm', array(
        'id' => 'surveys-groups-form',
        'action' => $action,
        // Please note: When you enable ajax validation, make sure the corresponding
        // controller action is handling ajax validation correctly.
        // There is a call to performAjaxValidation() commented in generated controller code.
        // See class documentation of CActiveForm for details on this.
        'enableAjaxValidation' => false,
        // Errors are only shown after saving, so aria-invalid and the error messages rendered by the server stay correct
        'enableClientValidation' => false,
    ));
    ?>

    <p class="note"><?php echo sprintf(gT('Fields with %s are required.'), '<span class="required">*</span>'); ?></p>


    <?php // Focusable, so the error summary is read after the page reloaded with input errors ?>
    <div id="surveys-groups-form-errors" tabindex="-1">
        <?php
        $this->widget('ext.AlertWidget.AlertWidget', ['errorSummaryModel' => $model]);
        ?>
    </div>
    <?php if ($model->hasErrors()) : ?>
        <script>
            $(function () {
                $('#surveys-groups-form-errors').trigger('focus');
            });
        </script>
    <?php endif; ?>

    <?php echo $form->hiddenField($model, 'owner_id'); ?>
    <?php echo $form->hiddenField($model, 'gsid'); ?>

    <div class="mb-3">
        <?php echo $form->labelEx($model, 'name', array('required' => $model->isNewRecord && $updateRigth)); ?>
        <?php echo $form->textField($model, 'name', array('size' => 60, 'maxlength' => 100, 'readonly' => !$model->isNewRecord || !$updateRigth, 'aria-required' => $model->isNewRecord && $updateRigth ? 'true' : null, 'aria-invalid' => $model->hasErrors('name') ? 'true' : null, 'aria-describedby' => $model->hasErrors('name') ? CHtml::activeId($model, 'name') . '_em_' : null)); ?>
        <?php echo $form->error($model, 'name', array('errorCssClass' => 'text-danger', 'id' => CHtml::activeId($model, 'name') . '_em_')); ?>
    </div>
    <div class="mb-3">
        <?php echo $form->labelEx($model, 'title', array('required' => $updateRigth)); ?>
        <?php echo $form->textField($model, 'title', array('size' => 60, 'maxlength' => 100, 'readonly' => !$updateRigth, 'aria-required' => $updateRigth ? 'true' : null, 'aria-invalid' => $model->hasErrors('title') ? 'true' : null, 'aria-describedby' => $model->hasErrors('title') ? CHtml::activeId($model, 'title') . '_em_' : null)); ?>
        <?php echo $form->error($model, 'title', array('errorCssClass' => 'text-danger', 'id' => CHtml::activeId($model, 'title') . '_em_')); ?>
    </div>

    <div class="mb-3">
        <?php echo $form->labelEx($model, 'description'); ?>
        <?php echo $form->textArea($model, 'description', array('rows' => 6, 'cols' => 50, 'readonly' => !$updateRigth, 'aria-describedby' => $model->hasErrors('description') ? CHtml::activeId($model, 'description') . '_em_' : null)); ?>
        <?php echo $form->error($model, 'description', array('errorCssClass' => 'text-danger', 'id' => CHtml::activeId($model, 'description') . '_em_')); ?>
    </div>

    <div class="mb-3">
        <?php
        // Only prefill a new group, so a submitted empty value or 0 isn't replaced
        if ($model->isNewRecord && $model->sortorder === null) {
            $model->sortorder = $model->getNextOrderPosition();
        }
        ?>
        <?php echo $form->labelEx($model, 'sortorder', array('required' => $updateRigth)); ?>
        <?php echo $form->textField($model, 'sortorder', array('readonly' => !$updateRigth, 'aria-required' => $updateRigth ? 'true' : null, 'aria-invalid' => $model->hasErrors('sortorder') ? 'true' : null, 'aria-describedby' => $model->hasErrors('sortorder') ? CHtml::activeId($model, 'sortorder') . '_em_' : null)); ?>
        <?php echo $form->error($model, 'sortorder', array('errorCssClass' => 'text-danger', 'id' => CHtml::activeId($model, 'sortorder') . '_em_')); ?>
    </div>

    <!-- should be a selector based on group name -->
    <div class="mb-3">
        <?php echo $form->labelEx($model, 'parent_id'); ?>
        <?php echo $form->dropDownList($model, 'parent_id', $model->getParentGroupOptions($model->gsid), array('disabled' => !$updateRigth, 'class' => 'form-select', 'aria-invalid' => $model->hasErrors('parent_id') ? 'true' : null, 'aria-describedby' => $model->hasErrors('parent_id') ? CHtml::activeId($model, 'parent_id') . '_em_' : null)); ?>
        <?php echo $form->error($model, 'parent_id', array('errorCssClass' => 'text-danger', 'id' => CHtml::activeId($model, 'parent_id') . '_em_')); ?>
    </div>

    <!-- User list -->
    <div class="mb-3">
        <?php echo $form->labelEx($model, 'owner_id', array('for' => CHtml::activeId($model, 'owner_id') . '_select')); ?>
        <?php echo $form->dropDownList($model, 'owner_id', CHtml::listData($oUsers, 'uid', 'full_name'), array('disabled' => !$aRigths['owner_id'], 'class' => 'form-select', 'id' => CHtml::activeId($model, 'owner_id') . '_select', 'aria-invalid' => $model->hasErrors('owner_id') ? 'true' : null, 'aria-describedby' => $model->hasErrors('owner_id') ? CHtml::activeId($model, 'owner_id') . '_em_' : null)); ?>
        <?php echo $form->error($model, 'owner_id', array('errorCssClass' => 'text-danger', 'id' => CHtml::activeId($model, 'owner_id') . '_em_')); ?>
    </div>

    <!-- User list -->
    <div class="form-check">
        <?php echo $form->checkBox($model, 'alwaysavailable', array('disabled' => !$updateRigth || $model->gsid == 1, 'class' => 'form-check-input', 'aria-invalid' => $model->hasErrors('alwaysavailable') ? 'true' : null, 'aria-describedby' => $model->hasErrors('alwaysavailable') ? CHtml::activeId($model, 'alwaysavailable') . '_em_' : null)); ?>
        <?php echo $form->labelEx($model, 'alwaysavailable', array('class' => 'form-check-label')); ?>
        <?php echo $form->error($model, 'alwaysavailable', array('errorCssClass' => 'text-danger', 'id' => CHtml::activeId($model, 'alwaysavailable') . '_em_')); ?>
        <div class="form-text"><?= gT("When public mode is active, any user can see the survey group. This allows any user to put surveys in this group."); ?></div>
        <?php if ($model->gsid == 1) : ?>
            <div class="form-text"><?= gT("The default group is always public."); ?></div>
        <?php endif; ?>
    </div>

    <?php if ($updateRigth) : ?>
        <div class="d-none">
            <?php echo TbHtml::submitButton($model->isNewRecord ? 'Create' : 'Save', array('class' => 'btn btn-primary col-lg-2 col-md-4', "id" => "surveys-groups-form-submit")); ?>
        </div>
    <?php endif ?>

    <?php $this->endWidget(); ?>

</div><!-- form -->
