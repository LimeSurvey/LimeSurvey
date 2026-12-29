<?php
/* @var $this UserRoleController */
/* @var $model Permissiontemplates */
/* @var $form CActiveForm */


if ($model->isNewRecord) {
    $modalTitle =  gT('Create user role');
    $buttonTitle = gT('Create');
} else {
    $modalTitle = sprintf(gT("Edit user role '%s'"), $model->name);
    $buttonTitle = gT('Save');
}
Yii::app()->getController()->renderPartial(
    '/layouts/partial_modals/modal_header',
    ['modalTitle' => $modalTitle, 'modalTitleId' => 'modalTitle-addedit']
);
?>

<?php $form = $this->beginWidget('TbActiveForm', array(
    'id' => 'RoleControl--modalform',
    'action' => App()->createUrl('userRole/applyEdit'),
    'enableAjaxValidation' => false,
)); ?>
<div class="modal-body">
    <div class="container">

            <div class="mb-3" id="RoleControl--errors">
            </div>
            <p class="note"><?php echo sprintf(gT('Fields with %s are required.'), '<span class="required">*</span>'); ?></p>
            <?php echo $form->hiddenField($model, 'ptid'); ?>

            <?php
            $nameFieldId = 'RoleControl_modalform_name';
            $nameLabelId = 'RoleControl_modalform_name_label';
            $descFieldId = 'RoleControl_modalform_description';
            $descLabelId = 'RoleControl_modalform_description_label';
            ?>
            <div class="mb-3">
                <?php
                echo CHtml::activeLabel($model, 'name', [
                    'id' => $nameLabelId,
                    'for' => $nameFieldId,
                    'required' => false,
                    'class' => 'form-label required',
                    'encode' => false,
                    'label' => $model->getAttributeLabel('name')
                        . ' <span class="required" aria-label="' . gT('Required') . '">*</span>',
                ]);
                ?>
                <?php echo $form->textField($model, 'name', [
                    'id' => $nameFieldId,
                    'size' => 60,
                    'maxlength' => 192,
                    'required' => 'required',
                    'class' => 'form-control',
                    'aria-required' => 'true',
                    'aria-labelledby' => $nameLabelId,
                ]); ?>
                <?php echo $form->error($model, 'name'); ?>
            </div>

            <div class="mb-3">
                <?php
                echo CHtml::activeLabel($model, 'description', [
                    'id' => $descLabelId,
                    'for' => $descFieldId,
                    'required' => false,
                    'class' => 'form-label required',
                    'encode' => false,
                    'label' => $model->getAttributeLabel('description')
                        . ' <span class="required" aria-label="' . gT('Required') . '">*</span>',
                ]);
                ?>
                <?php echo $form->textArea($model, 'description', [
                    'id' => $descFieldId,
                    'rows' => 6,
                    'cols' => 50,
                    'required' => 'required',
                    'class' => 'form-control',
                    'aria-required' => 'true',
                    'aria-labelledby' => $descLabelId,
                ]); ?>
                <?php echo $form->error($model, 'description'); ?>
            </div>

            <?php echo $form->hiddenField($model, 'renewed_last', ['value' => date('Y-m-d H:i:s')]); ?>
            
            <?php if ($model->isNewRecord) {
                    echo $form->hiddenField($model, 'created_at', ['value' =>  date('Y-m-d H:i:s')]);
                    echo $form->hiddenField($model, 'created_by', ['value' => Yii::app()->user->id]);
            }
            ?>
    </div>
</div>
<div class="modal-footer modal-footer-buttons" style="margin-top: 15px; ">
    <button class="btn btn-cancel" id="exitForm" data-bs-dismiss="modal">
        <?=gT('Cancel')?>
    </button>
    <button type="submit" class="btn btn-primary" id="submitForm">
        <?php echo $buttonTitle; ?>
    </button>
</div>
<?php $this->endWidget(); ?>
