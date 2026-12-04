<script type='text/javascript'>
    var duplicatelabelcode = '<?php eT('Error: You are trying to use duplicate label codes.', 'js'); ?>';
    var otherisreserved = '<?php eT("Error: 'other' is a reserved keyword.", 'js'); ?>';
</script>

<?php $hasUpdatePermission = $model->hasPermission('labelset', 'update'); ?>

<!-- quick add popup -->
<?php if ($hasUpdatePermission) : ?>
    <?php $this->renderPartial("./labels/_labelviewquickadd_view", []); ?>
<?php endif; ?>

<div class="col-12 labels">
    <h2 class="pagetitle h3">
        <?php eT("Labels") ?>
        <?php if (isset($model->label_name)) : ?>
            - <?php echo CHtml::encode($model->label_name); ?>
        <?php endif; ?>
    </h2>

    <!-- Main content -->
    <div class="col-12 content-right text-center">

        <!-- tabs -->
        <ul class="nav nav-tabs" role="tablist" aria-label="<?= gT('Languages') ?>">
            <?php foreach ($lslanguages as $i => $language) : ?>
                <li class="nav-item" role="presentation">
                    <a class="nav-link <?= $i === 0 ? 'active' : '' ?>"
                       id="labelview-lang-tab-<?= (int) $i ?>"
                       href="#neweditlblset<?= (int) $i ?>"
                       role="tab"
                       data-bs-toggle="tab"
                       aria-controls="neweditlblset<?= (int) $i ?>"
                       aria-selected="<?= $i === 0 ? 'true' : 'false' ?>">
                        <?php echo getLanguageNameFromCode($language, false); ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>

        <!-- FORM (only with update permission, else the labels are shown read-only) -->
        <?php if ($hasUpdatePermission) : ?>
            <?php echo CHtml::form(["admin/labels/sa/process"], 'post', ['id' => 'mainform', 'role' => 'presentation']); ?>
            <input type='hidden' name='lid' value='<?php echo $lid ?>'/>
            <input type='hidden' name='action' value='modlabelsetanswers'/>
        <?php endif; ?>

        <!-- tab content -->
        <?php $this->renderPartial("./labels/_labelviewtabcontent_view", ['lslanguages' => $lslanguages, 'results' => $results, 'action' => $action, 'updatePermission' => $hasUpdatePermission]); ?>
        <?php if ($hasUpdatePermission) : ?>
            <?php echo CHtml::endForm() ?>
        <?php endif; ?>

        <!-- For javascript -->
        <input
            type="hidden"
            id="add-label-input-javascript-datas"
            data-url="<?= $addRowUrl ?>"
            data-errormessage="An error occurred while processing the ajax request."
            data-languages='<?= json_encode($lslanguages) ?>'
            data-lid="<?= $lid ?>"
        />
    </div>

    <!-- Bottom content -->
    <?php if ($hasUpdatePermission) { ?>
        <?php $this->renderPartial("./labels/_labelviewrightcontent_view", ['lid' => $lid]); ?>
    <?php }; ?>
</div>
